<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Aufbau der Administration: wenige Bereiche, jeder mit ein paar Unterseiten.
 *
 * Die Seitenleiste zeigt nur die Bereiche. Die Unterseiten erscheinen als
 * Reiter über dem Seiteninhalt (siehe layouts/admin.blade.php). Dieselbe
 * Liste speist die Übersicht, damit überall dieselben Namen stehen.
 */
class AdminNavigation
{
    /**
     * @return array<string, array{label: string, icon: string, hint: string, items: list<array{route: string, match: string, label: string, hint: string}>}>
     */
    public static function sections(): array
    {
        return [
            'dashboard' => [
                'label' => 'Übersicht',
                'icon' => 'grid',
                'hint' => 'Der schnelle Blick auf das System.',
                'items' => [
                    ['route' => 'admin.dashboard', 'match' => 'admin.dashboard', 'label' => 'Übersicht', 'hint' => ''],
                ],
            ],
            'users' => [
                'label' => 'Benutzer',
                'icon' => 'users',
                'hint' => 'Konten anlegen, sperren und Rechte vergeben.',
                'items' => [
                    ['route' => 'admin.users.index', 'match' => 'admin.users.*', 'label' => 'Benutzer', 'hint' => 'Alle Konten, lokal und aus dem Verzeichnis.'],
                ],
            ],
            'login' => [
                'label' => 'Anmeldung',
                'icon' => 'login',
                'hint' => 'Woher die Konten kommen und wie man sich anmeldet.',
                'items' => [
                    ['route' => 'admin.directories.index', 'match' => 'admin.directories.*', 'label' => 'Verzeichnisse', 'hint' => 'Active Directory oder LDAP anbinden.'],
                    ['route' => 'admin.kerberos.index', 'match' => 'admin.kerberos.*', 'label' => 'Windows-Anmeldung', 'hint' => 'Ohne Passwort anmelden, wenn der PC in der Domäne ist.'],
                    ['route' => 'admin.group-role-mappings.index', 'match' => 'admin.group-role-mappings.*', 'label' => 'Rollen-Zuordnung', 'hint' => 'Aus Gruppen im Verzeichnis Rollen machen.'],
                    ['route' => 'admin.workflows.index', 'match' => 'admin.workflows.*', 'label' => 'Workflows', 'hint' => 'Zusätzliche Schritte bei der Anmeldung, z. B. Nutzungsbedingungen.'],
                ],
            ],
            'applications' => [
                'label' => 'Anwendungen',
                'icon' => 'building',
                'hint' => 'Programme, die sich über dieses System anmelden lassen.',
                'items' => [
                    ['route' => 'admin.applications.index', 'match' => 'admin.applications.*', 'label' => 'Anwendungen', 'hint' => 'Wer darf was öffnen, und wie sieht es im Portal aus.'],
                    ['route' => 'admin.providers.index', 'match' => 'admin.providers.*', 'label' => 'Provider', 'hint' => 'Die technische Anbindung (OpenID Connect oder SAML).'],
                    ['route' => 'admin.oidc-keys.index', 'match' => 'admin.oidc-keys.*', 'label' => 'OIDC-Schlüssel', 'hint' => 'Signaturschlüssel für OpenID Connect.'],
                    ['route' => 'admin.saml-certificates.index', 'match' => 'admin.saml-certificates.*', 'label' => 'SAML-Zertifikate', 'hint' => 'Signaturzertifikate für SAML.'],
                ],
            ],
            'logs' => [
                'label' => 'Protokoll',
                'icon' => 'journal',
                'hint' => 'Was passiert ist und wer gerade angemeldet ist.',
                'items' => [
                    ['route' => 'admin.audit-log.index', 'match' => 'admin.audit-log.*', 'label' => 'Audit-Log', 'hint' => 'Alle wichtigen Ereignisse, nachvollziehbar.'],
                    ['route' => 'admin.sessions.index', 'match' => 'admin.sessions.*', 'label' => 'Sitzungen', 'hint' => 'Aktive Anmeldungen, bei Bedarf beenden.'],
                ],
            ],
            'system' => [
                'label' => 'System',
                'icon' => 'cog',
                'hint' => 'Einstellungen, Zustand, Updates und Sicherung.',
                'items' => [
                    ['route' => 'admin.settings.edit', 'match' => 'admin.settings.*', 'label' => 'Einstellungen', 'hint' => 'Name, Aussehen, Sicherheit, E-Mail.'],
                    ['route' => 'admin.status.index', 'match' => 'admin.status.*', 'label' => 'Systemstatus', 'hint' => 'Automatische Prüfungen des Systems.'],
                    ['route' => 'admin.updates.index', 'match' => 'admin.updates.*', 'label' => 'Updates', 'hint' => 'Neue Versionen und wie man sie einspielt.'],
                    ['route' => 'admin.mail-queue.index', 'match' => 'admin.mail-queue.*', 'label' => 'E-Mail-Warteschlange', 'hint' => 'Gesendete, wartende und fehlgeschlagene Mails.'],
                    ['route' => 'admin.backups.index', 'match' => 'admin.backups.*', 'label' => 'Datensicherung', 'hint' => 'Sicherung erstellen und wiederherstellen.'],
                ],
            ],
        ];
    }

    /**
     * Bereich und Seite, in der der Aufruf gerade liegt.
     *
     * @return array{key: string|null, section: array<string, mixed>|null, item: array<string, string>|null}
     */
    public static function current(?Request $request = null): array
    {
        $request ??= request();

        foreach (self::sections() as $key => $section) {
            foreach ($section['items'] as $item) {
                if ($request->routeIs($item['match'])) {
                    return ['key' => $key, 'section' => $section, 'item' => $item];
                }
            }
        }

        return ['key' => null, 'section' => null, 'item' => null];
    }
}
