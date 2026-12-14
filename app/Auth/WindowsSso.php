<?php

namespace App\Auth;

use App\Auth\Kerberos\KerberosService;
use App\Models\SystemSetting;
use App\Support\AccessRestrictions;
use Illuminate\Http\Request;

/**
 * Welche Wege der Windows-Anmeldung gibt es gerade? Eine Stelle für die
 * Anmeldeseite und die Verwaltung, damit beide dasselbe zeigen.
 *
 *  1. Kerberos direkt im System (empfohlen)
 *  2. Webserver (IIS, Apache) meldet den Benutzer als REMOTE_USER
 *  3. Alter NTLM-Endpunkt (veraltet, wird entfernt)
 */
class WindowsSso
{
    /** Gesamtschalter: Ist die automatische Windows-Anmeldung überhaupt an? */
    public static function enabled(): bool
    {
        return SystemSetting::windowsSsoEnabled();
    }

    /** Ist die Windows-Anmeldung auf bestimmte Netze beschränkt? */
    public static function restrictedToNetworks(): bool
    {
        return AccessRestrictions::parseIpRanges(SystemSetting::windowsSsoNetworks()) !== [];
    }

    /**
     * Darf diesem Client die Windows-Anmeldung angeboten werden? Ohne
     * eingetragene Netze: ja. Mit Netzen nur, wenn seine Adresse darin liegt;
     * von außerhalb gibt es dann gleich Passwort und Passkey.
     *
     * Die Adresse ist die, die Laravel für den Client ermittelt. Hinter einem
     * Reverse Proxy muss dafür TRUSTED_PROXIES gesetzt sein.
     */
    public static function networkAllows(?string $ip): bool
    {
        return AccessRestrictions::ipAllowed($ip, SystemSetting::windowsSsoNetworks());
    }

    public static function kerberosAvailable(): bool
    {
        return app(KerberosService::class)->isConfigured();
    }

    public static function ntlmAvailable(): bool
    {
        return SystemSetting::ntlmLegacyEnabled();
    }

    /**
     * Adressen, die die Anmeldeseite im Hintergrund abfragt, in der
     * Reihenfolge der Versuche. Leer, wenn die Windows-Anmeldung aus ist oder
     * kein Verfahren eingerichtet ist.
     *
     * @return list<string>
     */
    public static function endpoints(): array
    {
        if (! self::enabled() || ! self::networkAllows(request()->ip())) {
            return [];
        }

        return array_values(array_filter([
            self::kerberosAvailable() ? route('auth.kerberos') : null,
            self::ntlmAvailable() ? route('auth.negotiate') : null,
        ]));
    }

    /** Soll die Anmeldeseite den Button „Mit Windows anmelden“ zeigen? */
    public static function buttonVisible(): bool
    {
        return self::enabled()
            && SystemSetting::windowsLoginButtonEnabled()
            && self::endpoints() !== [];
    }

    /**
     * Hat der Benutzer die Anmeldung ausdrücklich angefordert (Klick auf den
     * Button)? Dann gilt die Sperre nach einer manuellen Abmeldung nicht: Sie
     * soll nur verhindern, dass man still wieder angemeldet wird.
     */
    public static function isExplicit(Request $request): bool
    {
        return $request->boolean('explicit');
    }
}
