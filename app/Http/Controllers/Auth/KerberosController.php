<?php

namespace App\Http\Controllers\Auth;

use App\Auth\Kerberos\KerberosException;
use App\Auth\Kerberos\KerberosService;
use App\Auth\WindowsSso;
use App\Auth\WindowsSsoLogin;
use App\Directory\DirectoryResolver;
use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Windows-Anmeldung per Kerberos/SPNEGO, direkt in der Anwendung.
 *
 * Der Browser schickt sein Kerberos-Ticket im Header
 * "Authorization: Negotiate <token>". Die Anwendung entschlüsselt es mit dem
 * Schlüssel aus dem Keytab des Dienstkontos und belegt damit kryptografisch,
 * wer der Benutzer ist (siehe KerberosValidator). Ein Webserver-Modul
 * (IIS, Apache) ist dafür nicht nötig, und ein Reverse Proxy davor ist
 * unproblematisch, weil Kerberos nicht an die Verbindung gebunden ist.
 *
 * Löst den veralteten NTLM-Endpunkt (NegotiateController) ab.
 */
class KerberosController extends Controller
{
    public function __construct(
        private readonly KerberosService $kerberos,
        private readonly WindowsSsoLogin $login,
    ) {}

    public function __invoke(Request $request): Response
    {
        if (Auth::check()) {
            return response()->json(['success' => true, 'redirect' => $this->login->intendedUrl($request)]);
        }

        if (! SystemSetting::windowsSsoEnabled()) {
            return response()->json(['error' => 'disabled'], 403);
        }

        if (! WindowsSso::networkAllows($request->ip())) {
            return response()->json(['error' => 'network_not_allowed'], 403);
        }

        if (! $this->kerberos->isConfigured()) {
            return response()->json(['error' => 'not_configured'], 503);
        }

        // Die Sperre nach manueller Abmeldung verhindert nur stilles Wiederanmelden,
        // nicht den Klick auf „Mit Windows anmelden“.
        if ($request->cookie('auth_manual') === '1' && ! WindowsSso::isExplicit($request)) {
            return response()->json(['error' => 'manual_logout'], 401);
        }

        $throttleKey = 'kerberos|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 20)) {
            return response()->json(['error' => 'too_many_attempts'], 429);
        }

        $authorization = (string) $request->header('Authorization', '');

        if ($authorization === '') {
            return response('', 401, ['WWW-Authenticate' => 'Negotiate']);
        }

        $token = self::tokenFrom($authorization);

        if ($token === null) {
            RateLimiter::hit($throttleKey, 60);

            return response()->json(['error' => 'not_supported'], 401);
        }

        try {
            $outcome = $this->kerberos->authenticate($token);
        } catch (KerberosException $e) {
            RateLimiter::hit($throttleKey, 60);

            Log::warning('Kerberos-Anmeldung abgelehnt: '.$e->getMessage(), ['reason' => $e->reason, 'ip' => $request->ip()]);

            return response()->json(['error' => 'kerberos_failed'], 401);
        }

        if (! $outcome->isAuthenticated()) {
            // SPNEGO-Aushandlung: der Browser soll mit Kerberos weitermachen.
            return response('', 401, ['WWW-Authenticate' => 'Negotiate '.base64_encode((string) $outcome->responseToken)]);
        }

        $identity = $outcome->identity;
        $directory = DirectoryResolver::resolveByKerberosRealm($identity->realm);

        if (! $directory) {
            RateLimiter::hit($throttleKey, 60);

            Log::warning("Kerberos-Anmeldung: Kein aktives Verzeichnis für den Realm {$identity->realm} (Feld \"Kerberos Realm\" am Verzeichnis prüfen).", ['principal' => $identity->principal()]);

            return response()->json(['error' => 'user_not_found'], 401);
        }

        $username = $identity->username();
        $upn = null;

        // Enterprise-Namen (name@upn-suffix) enthalten den UPN schon.
        if (str_contains($username, '@')) {
            $upn = $username;
            $username = explode('@', $username, 2)[0];
        } else {
            $upn = $username.'@'.strtolower($identity->realm);
        }

        $response = $this->login->attempt($request, $directory, $username, 'windows_sso_kerberos', $throttleKey, [
            'principal' => $identity->principal(),
            'service' => $identity->service,
            'encryption' => $identity->ticketEtype,
        ], $upn);

        // Gegenseitige Prüfung: dem Browser den Beweis zurückgeben, dass wir
        // den Dienstschlüssel kennen.
        if ($outcome->responseToken !== null) {
            $response->headers->set('WWW-Authenticate', 'Negotiate '.base64_encode($outcome->responseToken));
        }

        return $response;
    }

    /** Der Token-Teil eines "Negotiate <base64>"-Headers als Bytes, sonst null. */
    public static function tokenFrom(string $authorization): ?string
    {
        if (! preg_match('/^Negotiate\s+(\S+)$/i', trim($authorization), $matches)) {
            return null;
        }

        $decoded = base64_decode($matches[1], true);

        return ($decoded === false || $decoded === '') ? null : $decoded;
    }
}
