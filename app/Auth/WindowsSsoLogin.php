<?php

namespace App\Auth;

use App\Directory\DirectoryConnectionResolver;
use App\Directory\DirectorySyncService;
use App\Directory\GroupMembershipFilter;
use App\Models\AuditLog;
use App\Models\Directory;
use App\Services\SessionTracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use LdapRecord\Models\ActiveDirectory\User as LdapUser;
use Throwable;

/**
 * Gemeinsamer Abschluss der Windows-Anmeldung per Browser-Aushandlung
 * (Kerberos und der veraltete NTLM-Endpunkt): Der Benutzer ist ermittelt,
 * jetzt Verzeichnis abfragen, Konto abgleichen, Login-Workflow befragen und
 * anmelden. Die Antwort ist JSON, weil die Anmeldeseite sie per fetch() abruft.
 */
class WindowsSsoLogin
{
    public function __construct(private readonly LoginCompletion $completion) {}

    /**
     * @param  string  $method  z. B. windows_sso_kerberos oder windows_sso_ntlm
     * @param  array<string, mixed>  $audit  zusätzliche Angaben fürs Audit-Log
     * @param  ?string  $upn  alternative Suche über den UserPrincipalName, wenn der Kontoname nicht passt
     */
    public function attempt(
        Request $request,
        Directory $directory,
        string $username,
        string $method,
        string $throttleKey,
        array $audit = [],
        ?string $upn = null,
    ): JsonResponse {
        $username = trim($username);

        try {
            // Computerkonten (Name endet auf $) sind keine Benutzer.
            if ($username === '' || str_ends_with($username, '$')) {
                RateLimiter::hit($throttleKey, 60);

                return response()->json(['error' => 'user_not_found'], 401);
            }

            [$ldapUser, $connectionName] = $this->findLdapUser($directory, $username, $upn);

            if (! $ldapUser) {
                RateLimiter::hit($throttleKey, 60);

                return response()->json(['error' => 'user_not_found'], 401);
            }

            if (! GroupMembershipFilter::allows($directory, $connectionName, $ldapUser)) {
                RateLimiter::hit($throttleKey, 60);

                return response()->json(['error' => 'user_not_found'], 401);
            }

            $user = (new DirectorySyncService)->syncSingleUser($directory, $connectionName, $ldapUser);

            if (! $user) {
                RateLimiter::hit($throttleKey, 60);

                return response()->json(['error' => 'user_not_found'], 401);
            }

            if (! $user->is_active) {
                return response()->json(['error' => 'account_disabled'], 403);
            }

            RateLimiter::clear($throttleKey);

            // Der Login-Workflow entscheidet auch bei der Windows-Anmeldung.
            $result = $this->completion->gate($request, $user, $method);

            if ($result->isDeny()) {
                return response()->json(['error' => 'workflow_denied', 'message' => $result->message], 403);
            }

            if ($result->isInteract()) {
                return response()->json(['success' => true, 'redirect' => $this->completion->conclude($request, $result)->getTargetUrl()]);
            }

            $request->session()->regenerate();
            Auth::guard('web')->login($user);

            $user->forceFill([
                'last_login_at' => now(),
                'last_login_method' => $method,
            ])->save();

            AuditLog::record('login.windows_sso', $user, array_merge([
                'method' => $method,
                'username' => $username,
            ], $audit));

            app(SessionTracker::class)->record($user, $request, $method);

            cookie()->queue(cookie()->forget('auth_manual'));

            return response()->json(['success' => true, 'redirect' => $this->intendedUrl($request)]);
        } catch (Throwable $e) {
            Log::warning('Windows-Anmeldung fehlgeschlagen', ['method' => $method, 'username' => $username, 'error' => $e->getMessage()]);

            return response()->json(['error' => 'directory_unavailable'], 401);
        }
    }

    /**
     * Sucht den Benutzer im Verzeichnis, zuerst über den Kontonamen
     * (sAMAccountName), dann über den UserPrincipalName.
     *
     * @return array{0: ?LdapUser, 1: string} [Benutzer oder null, Verbindungsname]
     */
    public function findLdapUser(Directory $directory, string $username, ?string $upn = null): array
    {
        DirectoryConnectionResolver::connect($directory);
        $connectionName = DirectoryConnectionResolver::connectionName($directory);
        $searchDn = $directory->userSearchDn() ?? DirectoryConnectionResolver::resolveBaseDn($directory, $connectionName);

        $ldapUser = LdapUser::on($connectionName)
            ->in($searchDn)
            ->where('samaccountname', '=', $username)
            ->first();

        if (! $ldapUser && $upn !== null && $upn !== '') {
            $ldapUser = LdapUser::on($connectionName)
                ->in($searchDn)
                ->where('userprincipalname', '=', $upn)
                ->first();
        }

        return [$ldapUser, $connectionName];
    }

    /**
     * Entspricht dem, was redirect()->intended() bei einem normalen Formular-
     * Login tut: Wurde der Gast beim Aufruf einer geschützten Adresse (z. B.
     * /oauth/authorize) auf /login umgeleitet, steht diese Adresse in
     * `url.intended` und muss auch hier angesteuert werden. Sonst landet der
     * Benutzer nach der stillen Anmeldung auf dem Dashboard, statt den
     * OAuth-/SAML-Ablauf fortzusetzen.
     */
    public function intendedUrl(Request $request): string
    {
        if ($request->session()->has('saml.pending')) {
            return route('saml.sso.resume');
        }

        return $request->session()->pull('url.intended', route('dashboard'));
    }
}
