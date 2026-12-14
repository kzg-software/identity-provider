<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\OidcKey;
use App\Models\SamlCertificate;
use App\Models\SystemSetting;
use App\Oidc\OidcKeyService;
use App\Saml\SamlCertificateService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Automatische Erneuerung der Signaturschlüssel (OpenID Connect) und
 * Signaturzertifikate (SAML). Standardmäßig an.
 *
 *  - OIDC-Schlüssel gelten als ein Jahr alt, empfohlen wird der Wechsel danach.
 *    Erneuert wird 30 Tage vorher.
 *  - SAML-Zertifikate haben ein echtes Ablaufdatum. Erneuert wird 30 Tage vorher.
 *
 * Der alte Schlüssel bzw. das alte Zertifikat bleibt veröffentlicht, damit schon
 * ausgestellte Tokens und Signaturen prüfbar bleiben.
 */
class KeyRotation
{
    /** Ein OIDC-Schlüssel soll nach so vielen Tagen ersetzt sein. */
    public const OIDC_LIFETIME_DAYS = 365;

    /** So viele Tage vor dem Ende wird automatisch erneuert. */
    public const RENEW_BEFORE_DAYS = 30;

    public static function enabled(string $type): bool
    {
        return SystemSetting::get('auto_rotate_'.$type) !== '0';
    }

    public static function setEnabled(string $type, bool $on): void
    {
        SystemSetting::set('auto_rotate_'.$type, $on ? '1' : '0');
    }

    /** Wann der aktive OIDC-Schlüssel automatisch erneuert wird. */
    public static function oidcRenewalDate(?OidcKey $key): ?Carbon
    {
        $since = $key?->rotated_at ?? $key?->created_at;

        return $since?->copy()->addDays(self::OIDC_LIFETIME_DAYS - self::RENEW_BEFORE_DAYS);
    }

    /** Wann das aktive SAML-Zertifikat automatisch erneuert wird. */
    public static function samlRenewalDate(?SamlCertificate $certificate): ?Carbon
    {
        return $certificate?->expires_at?->copy()->subDays(self::RENEW_BEFORE_DAYS);
    }

    public static function lastRun(string $type): ?Carbon
    {
        $value = SystemSetting::get('auto_rotate_'.$type.'_last');

        return $value ? Carbon::parse($value) : null;
    }

    public static function lastError(string $type): ?string
    {
        return SystemSetting::get('auto_rotate_'.$type.'_error') ?: null;
    }

    /**
     * Erneuert, was fällig ist und eingeschaltet. Gibt zurück, was getan wurde.
     *
     * @return list<string> 'oidc' und/oder 'saml'
     */
    public static function runDue(): array
    {
        $done = [];

        if (self::enabled('oidc')) {
            $key = OidcKey::query()->where('is_active', true)->orderByDesc('id')->first();
            $due = self::oidcRenewalDate($key);

            if ($key && $due && $due->isPast() && self::attempt('oidc', function () use ($key) {
                $new = app(OidcKeyService::class)->rotate();
                AuditLog::record('oidc.key_rotated', null, ['kid' => $new->kid, 'automatic' => true, 'previous' => $key->kid]);
            })) {
                $done[] = 'oidc';
            }
        }

        if (self::enabled('saml')) {
            $cert = SamlCertificate::query()->where('type', 'signing')->where('is_active', true)->orderByDesc('id')->first();
            $due = self::samlRenewalDate($cert);

            if ($cert && $due && $due->isPast() && self::attempt('saml', function () use ($cert) {
                $new = app(SamlCertificateService::class)->rotate();
                AuditLog::record('saml.certificate_rotated', null, ['fingerprint' => $new->fingerprint, 'automatic' => true, 'previous' => $cert->fingerprint]);
            })) {
                $done[] = 'saml';
            }
        }

        return $done;
    }

    private static function attempt(string $type, \Closure $rotate): bool
    {
        try {
            $rotate();
            SystemSetting::set('auto_rotate_'.$type.'_last', now()->toIso8601String());
            SystemSetting::set('auto_rotate_'.$type.'_error', '');

            return true;
        } catch (Throwable $e) {
            Log::error('Automatische Erneuerung ('.$type.') fehlgeschlagen: '.$e->getMessage());
            SystemSetting::set('auto_rotate_'.$type.'_error', $e->getMessage());

            return false;
        }
    }
}
