<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Verständliche Bezeichnungen für die Ereignisnamen im Audit-Log.
 * Unbekannte Namen werden aus dem technischen Schlüssel abgeleitet.
 */
class AuditEventLabels
{
    private const MAP = [
        'login.success' => 'Anmeldung erfolgreich',
        'login.failed' => 'Anmeldung fehlgeschlagen',
        'login.2fa_required' => 'Zweiter Faktor angefordert',
        'login.2fa_failed' => 'Zweiter Faktor fehlgeschlagen',
        'login.2fa_skipped_trusted_device' => 'Zweiter Faktor übersprungen (vertrautes Gerät)',
        'login.windows_sso' => 'Anmeldung über Windows',
        'kerberos.keytab_uploaded' => 'Kerberos-Keytab hochgeladen',
        'kerberos.keytab_removed' => 'Kerberos-Keytab entfernt',
        'kerberos.settings_changed' => 'Einstellungen der Windows-Anmeldung geändert',
        'logout' => 'Abmeldung',
        'security.new_device' => 'Anmeldung von neuem Gerät',
        'oauth.token.refresh_denied' => 'Token-Erneuerung abgelehnt',

        'workflow.denied' => 'Von Workflow abgelehnt',
        'workflow.error' => 'Workflow-Fehler',
        'workflow.terms_accepted' => 'Nutzungsbedingungen akzeptiert',
        'workflow.terms_declined' => 'Nutzungsbedingungen abgelehnt',
        'workflow.action' => 'Workflow-Aktion ausgeführt',
        'workflow.webhook_failed' => 'Workflow-Webhook fehlgeschlagen',
        'admin.workflow_updated' => 'Workflow geändert',

        'password.changed' => 'Passwort geändert',

        'webauthn.login' => 'Anmeldung mit Passkey',
        'webauthn.registered' => 'Passkey hinzugefügt',
        'webauthn.removed' => 'Passkey entfernt',
        'webauthn.clone_detected' => 'Möglicher Passkey-Klon erkannt',

        'two_factor.enabled' => 'Authenticator-App aktiviert',
        'two_factor.disabled' => 'Authenticator-App deaktiviert',
        'two_factor.recovery_used' => 'Wiederherstellungscode verwendet',
        'two_factor.recovery_regenerated' => 'Wiederherstellungscodes neu erzeugt',
        'two_factor.device_trusted' => 'Gerät als vertraut gespeichert',
        'two_factor.device_untrusted' => 'Vertrautes Gerät entfernt',
        'two_factor.devices_untrusted' => 'Alle vertrauten Geräte entfernt',

        'oauth.application_created' => 'Anwendung angelegt',
        'oauth.application_updated' => 'Anwendung geändert',
        'oauth.application_deleted' => 'Anwendung gelöscht',
        'oauth.application_provider_attached' => 'Provider mit Anwendung verknüpft',
        'oauth.application_provider_detached' => 'Provider von Anwendung getrennt',
        'oauth.access_policy_created' => 'Zugriffsregel angelegt',
        'oauth.access_policy_deleted' => 'Zugriffsregel gelöscht',
        'scim.connection_saved' => 'SCIM-Verbindung gespeichert',
        'scim.connection_deleted' => 'SCIM-Verbindung entfernt',
        'scim.sync.completed' => 'SCIM-Synchronisierung abgeschlossen',
        'scim.sync.failed' => 'SCIM-Synchronisierung fehlgeschlagen',
        'oauth.provider_created' => 'Provider angelegt',
        'oauth.provider_updated' => 'Provider geändert',
        'oauth.provider_deleted' => 'Provider gelöscht',
        'oauth.client_secret_regenerated' => 'Client-Secret neu erzeugt',
        'oauth.authorize.success' => 'Autorisierung erteilt',
        'oauth.authorize.denied' => 'Autorisierung abgelehnt',
        'oauth.authorize.maintenance' => 'Autorisierung: Anwendung in Wartung',
        'oauth.authorize.restricted' => 'Autorisierung: Zugriffsbeschränkung (IP/Zeit)',
        'oauth.application_restrictions_updated' => 'Zugriffsbeschränkung geändert',
        'oauth.backchannel_logout.sent' => 'Back-Channel-Logout gesendet',
        'oauth.backchannel_logout.failed' => 'Back-Channel-Logout fehlgeschlagen',
        'oauth.consent.granted' => 'Zustimmung erteilt',
        'oauth.consent.denied' => 'Zustimmung abgelehnt',
        'oauth.consent.revoked_by_user' => 'Zugriff durch Nutzer entzogen',
        'oauth.token.issued' => 'Token ausgestellt',
        'oauth.token.failed' => 'Token-Anfrage fehlgeschlagen',
        'oauth.token.revoked' => 'Token widerrufen',
        'oauth.logout' => 'OIDC-Abmeldung',

        'oidc.key_rotated' => 'OIDC-Schlüssel rotiert',
        'saml.certificate_rotated' => 'SAML-Zertifikat rotiert',
        'saml.provider_created' => 'SAML-Provider angelegt',
        'saml.provider_updated' => 'SAML-Provider geändert',
        'saml.sso.success' => 'SAML-Anmeldung erfolgreich',
        'saml.sso.denied' => 'SAML-Anmeldung abgelehnt',
        'saml.sso.maintenance' => 'SAML-Anmeldung: Anwendung in Wartung',
        'saml.sso.restricted' => 'SAML-Anmeldung: Zugriffsbeschränkung (IP/Zeit)',
        'saml.slo.propagated' => 'SAML-Abmeldung an weitere Anwendungen weitergegeben',
        'saml.slo.request' => 'SAML-Abmeldung angefordert',
        'saml.authn_request.invalid_signature' => 'SAML-Anfrage: ungültige Signatur',
        'saml.authn_request.acs_mismatch' => 'SAML-Anfrage: ACS-URL stimmt nicht',
        'saml.slo.invalid_signature' => 'SAML-Abmeldung: ungültige Signatur',

        'admin.user_created' => 'Benutzer angelegt',
        'admin.user_deleted' => 'Benutzer gelöscht',
        'admin.user_admin_toggled' => 'Administrator-Rechte geändert',
        'admin.password_reset' => 'Passwort zurückgesetzt (Admin)',
        'admin.two_factor_reset' => 'Zwei-Faktor zurückgesetzt (Admin)',
        'admin.webauthn_removed' => 'Passkey entfernt (Admin)',
        'admin.avatar_reset' => 'Profilbild zurückgesetzt (Admin)',
        'admin.users_imported' => 'Benutzer importiert',
        'admin.users_bulk_action' => 'Massenaktion auf Benutzer',
        'admin.settings_updated' => 'Systemeinstellungen geändert',
        'admin.mail_test_sent' => 'Test-E-Mail gesendet',

        'system.installed' => 'System installiert',
        'system.restored_from_backup' => 'Aus Sicherung wiederhergestellt',

        'user.session_revoked' => 'Sitzung beendet',
        'user.sessions_revoked_others' => 'Andere Sitzungen beendet',
        'impersonate.start' => 'Als Benutzer angemeldet',
        'impersonate.stop' => 'Zurück zum Admin-Konto',

        'admin.auto_backup_configured' => 'Automatische Sicherung eingestellt',
        'admin.backup_auto_created' => 'Automatische Sicherung erstellt',
        'admin.backup_auto_failed' => 'Automatische Sicherung fehlgeschlagen',
        'admin.backup_created' => 'Sicherung erstellt',
        'admin.backup_restored' => 'Sicherung wiederhergestellt',
        'admin.backup_deleted' => 'Sicherung am Ziel gelöscht',
        'admin.directory_activated' => 'Verzeichnis aktiviert',
        'admin.directory_created' => 'Verzeichnis angelegt',
        'admin.directory_deactivated' => 'Verzeichnis deaktiviert',
        'admin.directory_deleted' => 'Verzeichnis gelöscht',
        'admin.directory_synced' => 'Verzeichnis synchronisiert',
        'admin.directory_updated' => 'Verzeichnis geändert',
        'admin.group_role_mapping_created' => 'Rollen-Zuordnung angelegt',
        'admin.group_role_mapping_deleted' => 'Rollen-Zuordnung gelöscht',
        'admin.impersonate_start' => 'Als Benutzer angemeldet',
        'admin.impersonate_stop' => 'Zurück zum Admin-Konto',
        'admin.mail_queue_cancelled' => 'E-Mail aus der Warteschlange entfernt',
        'admin.mail_queue_flush' => 'Fehlgeschlagene E-Mails gelöscht',
        'admin.mail_queue_retry' => 'E-Mail erneut versucht',
        'admin.session_revoked' => 'Sitzung widerrufen',
        'admin.user_updated' => 'Benutzer geändert',
        'password.reset_completed' => 'Passwort zurückgesetzt',
    ];

    public static function label(string $event): string
    {
        if (isset(self::MAP[$event])) {
            return self::MAP[$event];
        }

        return Str::of($event)->replace(['.', '_'], ' ')->squish()->ucfirst()->toString();
    }
}
