<?php

namespace App\Support;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * E-Mail-Versand (SMTP) aus den Systemeinstellungen. Ohne konfigurierten
 * Host bleibt der in .env gesetzte Mailer aktiv (Standard: "log").
 */
class MailSettings
{
    public const KEYS = [
        'mail_enabled', 'mail_host', 'mail_port', 'mail_encryption',
        'mail_username', 'mail_from_address', 'mail_from_name', 'mail_verify_peer',
    ];

    public static function configured(): bool
    {
        try {
            if (! Schema::hasTable('system_settings')) {
                return false;
            }

            return SystemSetting::get('mail_enabled') === '1'
                && filled(SystemSetting::get('mail_host'));
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Überträgt die gespeicherten SMTP-Werte in die Laufzeit-Konfiguration.
     * Wird beim Booten aufgerufen.
     */
    public static function apply(): void
    {
        if (! self::configured()) {
            return;
        }

        $encryption = SystemSetting::get('mail_encryption') ?: 'starttls';
        $port = (int) (SystemSetting::get('mail_port') ?: ($encryption === 'ssl' ? 465 : 587));

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => SystemSetting::get('mail_host'),
            'mail.mailers.smtp.port' => $port,
            'mail.mailers.smtp.username' => SystemSetting::get('mail_username') ?: null,
            'mail.mailers.smtp.password' => Secret::decrypt(SystemSetting::get('mail_password')) ?: null,
            'mail.mailers.smtp.scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp',
            'mail.mailers.smtp.verify_peer' => self::verifiesCertificate(),
            'mail.from.address' => SystemSetting::get('mail_from_address') ?: 'no-reply@localhost',
            'mail.from.name' => SystemSetting::get('mail_from_name') ?: (SystemSetting::get('system_name') ?: config('app.name')),
        ]);
    }

    /** Wird das Zertifikat des Mailservers geprüft? Standard: ja. */
    public static function verifiesCertificate(): bool
    {
        return SystemSetting::get('mail_verify_peer') !== '0';
    }

    /**
     * Stellt für diesen einen Versand SMTP-Werte ein, die noch nicht gespeichert
     * sind (Probeversand aus dem Formular). Ein leeres Passwort greift auf das
     * gespeicherte zurück.
     *
     * @param  array<string, mixed>  $values
     */
    public static function applyDraft(array $values): void
    {
        $encryption = $values['mail_encryption'] ?? 'starttls';
        $port = (int) ($values['mail_port'] ?? 0) ?: ($encryption === 'ssl' ? 465 : 587);
        $password = filled($values['mail_password'] ?? null)
            ? $values['mail_password']
            : Secret::decrypt(SystemSetting::get('mail_password'));

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => $values['mail_host'] ?? null,
            'mail.mailers.smtp.port' => $port,
            'mail.mailers.smtp.username' => ($values['mail_username'] ?? null) ?: null,
            'mail.mailers.smtp.password' => $password ?: null,
            'mail.mailers.smtp.scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp',
            'mail.mailers.smtp.verify_peer' => (($values['mail_verify_peer'] ?? '1') !== '0'),
            'mail.from.address' => ($values['mail_from_address'] ?? null) ?: 'no-reply@localhost',
            'mail.from.name' => ($values['mail_from_name'] ?? null) ?: (SystemSetting::get('system_name') ?: config('app.name')),
        ]);
    }

    /** Absenderadresse für ausgehende Mails (auch ohne SMTP-Konfiguration sinnvoll). */
    public static function fromAddress(): string
    {
        try {
            return SystemSetting::get('mail_from_address') ?: (string) config('mail.from.address', 'no-reply@localhost');
        } catch (Throwable) {
            return 'no-reply@localhost';
        }
    }
}
