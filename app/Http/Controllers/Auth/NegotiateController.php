<?php

namespace App\Http\Controllers\Auth;

use App\Auth\NtlmHandshake;
use App\Auth\WindowsSso;
use App\Auth\WindowsSsoLogin;
use App\Directory\DirectoryResolver;
use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * VERALTET: NTLM-"Negotiate"-Endpunkt. Ersetzt durch die echte Kerberos-
 * Anmeldung (KerberosController, Route auth.kerberos), die das Ticket
 * kryptografisch prüft. Dieser Endpunkt wird in einer späteren Version
 * entfernt. Bis dahin lässt er sich unter Administration, Anmeldung, Windows-Anmeldung abschalten.
 *
 * Er ist eine Alternative für Setups ohne IIS/Apache davor, in denen es kein
 * Kerberos gab (z. B. direkt hinter `php artisan serve` / Laravel Herd).
 *
 * SICHERHEITSHINWEIS: Dieser Endpunkt liest den Windows-Benutzernamen aus
 * einer NTLM-Type-3-Nachricht, prüft aber NICHT kryptografisch gegen den
 * Domain Controller, ob die Antwort stimmt (siehe NtlmHandshake). Er vertraut
 * dem Namen, den der Browser meldet. Es gibt bewusst keine IP-Freigabeliste
 * (das Netz hat keinen zuverlässig abgrenzbaren Bereich); die Begrenzung der
 * Versuche ist der einzige Missbrauchsschutz.
 *
 * @deprecated Durch Kerberos (KerberosController) ersetzt, wird entfernt.
 */
class NegotiateController extends Controller
{
    public function __construct(private readonly WindowsSsoLogin $login) {}

    public function __invoke(Request $request): Response
    {
        $response = $this->negotiate($request);

        // Maschinenlesbarer Hinweis für alle, die den Endpunkt noch nutzen.
        $response->headers->set('Deprecation', 'true');

        return $response;
    }

    private function negotiate(Request $request): Response
    {
        if (Auth::check()) {
            return response()->json(['success' => true, 'redirect' => $this->login->intendedUrl($request)]);
        }

        if (! SystemSetting::windowsSsoEnabled() || ! SystemSetting::ntlmLegacyEnabled()) {
            return response()->json(['error' => 'disabled'], 403);
        }

        if (! WindowsSso::networkAllows($request->ip())) {
            return response()->json(['error' => 'network_not_allowed'], 403);
        }

        if ($request->cookie('auth_manual') === '1' && ! WindowsSso::isExplicit($request)) {
            return response()->json(['error' => 'manual_logout'], 401);
        }

        $ip = $request->ip();
        $throttleKey = 'ntlm-negotiate|'.$ip;

        if (RateLimiter::tooManyAttempts($throttleKey, 20)) {
            return response()->json(['error' => 'too_many_attempts'], 429);
        }

        $authHeader = (string) $request->header('Authorization', '');

        if ($authHeader === '') {
            return response('', 401, ['WWW-Authenticate' => 'NTLM']);
        }

        if (! NtlmHandshake::isNtlmOrNegotiateToken($authHeader)) {
            RateLimiter::hit($throttleKey, 60);

            return response()->json(['error' => 'not_supported'], 401);
        }

        $token = NtlmHandshake::extractToken($authHeader);

        if ($token === null) {
            RateLimiter::hit($throttleKey, 60);

            return response('', 401, ['WWW-Authenticate' => 'NTLM']);
        }

        $messageType = NtlmHandshake::getMessageType($token);

        if ($messageType === 1) {
            $challenge = NtlmHandshake::generateChallenge();
            Cache::put("ntlm_challenge:{$ip}", base64_encode($challenge), 120);

            return response('', 401, [
                'WWW-Authenticate' => 'NTLM '.NtlmHandshake::buildType2Challenge($challenge),
            ]);
        }

        if ($messageType === 3) {
            Cache::forget("ntlm_challenge:{$ip}");

            $parsed = NtlmHandshake::parseType3($token);

            if (! $parsed || $parsed['username'] === '') {
                RateLimiter::hit($throttleKey, 60);

                return response()->json(['error' => 'parse_failed'], 401);
            }

            return $this->autoLogin($request, $parsed['username'], $parsed['domain'], $throttleKey);
        }

        RateLimiter::hit($throttleKey, 60);

        return response()->json(['error' => 'not_supported'], 401);
    }

    private function autoLogin(Request $request, string $username, string $domain, string $throttleKey): Response
    {
        $username = trim($username);
        $domain = trim($domain) ?: null;

        try {
            $directory = DirectoryResolver::resolveSingle($domain);

            if (! $directory || ! $directory->is_active) {
                RateLimiter::hit($throttleKey, 60);

                return response()->json(['error' => 'user_not_found'], 401);
            }

            $response = $this->login->attempt($request, $directory, $username, 'windows_sso_ntlm', $throttleKey, ['deprecated' => true]);

            if (Auth::check()) {
                Log::notice('Veraltet: Anmeldung über den NTLM-Endpunkt (/auth/negotiate), der den Namen nicht prüft. Auf Kerberos umstellen, siehe docs/KERBEROS.md.', ['username' => $username]);
            }

            return $response;
        } catch (Throwable $e) {
            Log::warning('NTLM-Auto-Login fehlgeschlagen', ['username' => $username, 'error' => $e->getMessage()]);

            return response()->json(['error' => 'directory_unavailable'], 401);
        }
    }
}
