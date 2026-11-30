<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Directory;
use App\Models\Provider;
use App\Models\User;
use App\Support\AdminNavigation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Suche der Verwaltung (Strg+K): Seiten und Einstellungen, Benutzer,
 * Anwendungen, Provider und Verzeichnisse. Liefert JSON für die Suchleiste.
 */
class SearchController extends Controller
{
    private const LIMIT = 6;

    /**
     * Einstellungen und Funktionen, die keine eigene Seite haben, aber oft
     * gesucht werden: Suchwort, Anzeigename, Ziel.
     *
     * @return list<array{label: string, hint: string, route: string, params?: array<string, string>, keywords: string}>
     */
    private function extraPages(): array
    {
        return [
            ['label' => 'Passwort-Richtlinie', 'hint' => 'Einstellungen, Sicherheit', 'route' => 'admin.settings.edit', 'keywords' => 'passwort länge komplexität regeln'],
            ['label' => 'Anmelde-Sperre', 'hint' => 'Einstellungen, Sicherheit', 'route' => 'admin.settings.edit', 'keywords' => 'sperre versuche lockout'],
            ['label' => 'Zwei-Faktor und Passkeys', 'hint' => 'Einstellungen, Sicherheit', 'route' => 'admin.settings.edit', 'keywords' => '2fa totp passkey webauthn vertraute geräte'],
            ['label' => 'E-Mail-Versand (SMTP)', 'hint' => 'Einstellungen, E-Mail', 'route' => 'admin.settings.edit', 'keywords' => 'smtp mail testnachricht absender'],
            ['label' => 'Logo, Farbe und Anmeldeseite', 'hint' => 'Einstellungen, Aussehen', 'route' => 'admin.settings.edit', 'keywords' => 'banner favicon akzentfarbe hintergrund css design'],
            ['label' => 'Wartungsmodus', 'hint' => 'Einstellungen, Wartung', 'route' => 'admin.settings.edit', 'keywords' => 'sperren wartung'],
            ['label' => 'Syslog und Aufbewahrung', 'hint' => 'Einstellungen, Audit-Log', 'route' => 'admin.settings.edit', 'keywords' => 'siem weiterleitung aufbewahrung löschen'],
            ['label' => 'Keytab hochladen', 'hint' => 'Windows-Anmeldung', 'route' => 'admin.kerberos.index', 'keywords' => 'kerberos spnego ntlm sso windows'],
            ['label' => 'Windows-Anmeldung nach Netzen einschränken', 'hint' => 'Windows-Anmeldung', 'route' => 'admin.kerberos.index', 'keywords' => 'ip netz bereiche cidr'],
            ['label' => 'Benutzer anlegen', 'hint' => 'Benutzer', 'route' => 'admin.users.create', 'keywords' => 'neu konto lokal'],
            ['label' => 'Benutzer importieren oder exportieren', 'hint' => 'Benutzer', 'route' => 'admin.users.index', 'keywords' => 'csv import export'],
            ['label' => 'Anwendung anlegen', 'hint' => 'Anwendungen', 'route' => 'admin.applications.create', 'keywords' => 'neu app oidc saml anbinden'],
            ['label' => 'Provider anlegen', 'hint' => 'Anwendungen', 'route' => 'admin.providers.create', 'keywords' => 'neu oauth openid saml'],
            ['label' => 'Verzeichnis anlegen', 'hint' => 'Anmeldung', 'route' => 'admin.directories.create', 'keywords' => 'neu active directory ad ldap'],
            ['label' => 'Sicherung erstellen', 'hint' => 'Datensicherung', 'route' => 'admin.backups.index', 'keywords' => 'backup wiederherstellen restore'],
        ];
    }

    public function __invoke(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $q = mb_substr($q, 0, 100);

        // Platzhalterzeichen zählen nicht als Suchwort: "%" soll nicht alles finden.
        $term = str_replace(['%', '_', '\\'], '', $q);
        $lookup = trim($term) !== '';

        return response()->json([
            'query' => $q,
            'pages' => $this->pages($q),
            'users' => $lookup ? $this->users($term) : [],
            'applications' => $lookup ? $this->applications($term) : [],
            'providers' => $lookup ? $this->providers($term) : [],
            'directories' => $lookup ? $this->directories($term) : [],
        ]);
    }

    /** @return list<array{title: string, hint: string, url: string}> */
    private function pages(string $q): array
    {
        $entries = [];

        foreach (AdminNavigation::sections() as $section) {
            foreach ($section['items'] as $item) {
                $entries[] = [
                    'title' => $item['label'],
                    'hint' => $section['label'] === $item['label'] ? $item['hint'] : $section['label'],
                    'url' => route($item['route']),
                    'haystack' => $item['label'].' '.$item['hint'].' '.$section['label'],
                ];
            }
        }

        foreach ($this->extraPages() as $extra) {
            $entries[] = [
                'title' => $extra['label'],
                'hint' => $extra['hint'],
                'url' => route($extra['route']),
                'haystack' => $extra['label'].' '.$extra['hint'].' '.$extra['keywords'],
            ];
        }

        if ($q !== '') {
            $entries = array_values(array_filter(
                $entries,
                fn (array $e) => collect(preg_split('/\s+/', $q))->every(fn ($word) => mb_stripos($e['haystack'], $word) !== false)
            ));
        }

        return array_map(
            fn (array $e) => ['title' => $e['title'], 'hint' => $e['hint'], 'url' => $e['url']],
            array_slice($entries, 0, 8)
        );
    }

    /** @return list<array{title: string, hint: string, url: string}> */
    private function users(string $q): array
    {
        $like = $this->like($q);

        return User::query()
            ->where(fn ($w) => $w
                ->where('name', 'like', $like)
                ->orWhere('username', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('display_name', 'like', $like))
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (User $u) => [
                'title' => $u->name ?: $u->username,
                'hint' => trim($u->username.' · '.$u->authSourceLabel().($u->is_active ? '' : ' · gesperrt')),
                'url' => route('admin.users.show', $u),
            ])->all();
    }

    /** @return list<array{title: string, hint: string, url: string}> */
    private function applications(string $q): array
    {
        return Application::query()
            ->where('name', 'like', $this->like($q))
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Application $a) => [
                'title' => $a->name,
                'hint' => $a->is_active ? 'Anwendung' : 'Anwendung · inaktiv',
                'url' => route('admin.applications.show', $a),
            ])->all();
    }

    /** @return list<array{title: string, hint: string, url: string}> */
    private function providers(string $q): array
    {
        return Provider::query()
            ->where('name', 'like', $this->like($q))
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Provider $p) => [
                'title' => $p->name,
                'hint' => 'Provider · '.$p->typeLabel(),
                'url' => route('admin.providers.show', $p),
            ])->all();
    }

    /** @return list<array{title: string, hint: string, url: string}> */
    private function directories(string $q): array
    {
        return Directory::query()
            ->where('name', 'like', $this->like($q))
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Directory $d) => [
                'title' => $d->name,
                'hint' => 'Verzeichnis',
                'url' => route('admin.directories.show', $d),
            ])->all();
    }

    /** LIKE-Muster um ein Suchwort, aus dem Platzhalterzeichen schon entfernt sind. */
    private function like(string $q): string
    {
        return '%'.$q.'%';
    }
}
