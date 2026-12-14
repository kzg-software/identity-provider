<?php

use App\Models\SsoSession;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('directory:sync-groups')->everyFifteenMinutes()->withoutOverlapping();

// Inkrementelle Synchronisierung fuer Verzeichnisse mit aktivierter
// Delta-Synchronisierung: holt nur seit dem letzten Lauf geaenderte Objekte.
Schedule::command('directory:sync-delta')->everyTenMinutes()->withoutOverlapping();

// Volle Synchronisierung: gleicht alles ab und raeumt verwaiste Konten auf
// (das kann eine Delta-Abfrage nicht). --full auch fuer Delta-Verzeichnisse.
Schedule::command('directory:sync-users --full')->daily()->withoutOverlapping();

// Gleicht Benutzer und Gruppen per SCIM mit den Zielanwendungen ab. Aenderungen
// an Benutzern und Zugriffsregeln loesen zusaetzlich einen zeitnahen Lauf aus.
Schedule::command('scim:sync')->everyTenMinutes()->withoutOverlapping();

// Entfernt Anwendungs-Sitzungen fuer Single Logout, deren Portal-Sitzung laengst abgelaufen ist.
Schedule::call(fn () => SsoSession::query()->where('updated_at', '<', now()->subDays(2))->delete())
    ->daily()
    ->name('sso-sessions-prune');

// Räumt den Audit-Log gemäß der in den Systemeinstellungen gesetzten
// Aufbewahrungsfrist auf (ohne Frist passiert nichts).
Schedule::command('audit-log:prune')->dailyAt('03:20')->withoutOverlapping();

// Automatische Sicherung. Der Befehl entscheidet anhand der
// Systemeinstellungen (aktiv, Häufigkeit, Uhrzeit, letzter Lauf) selbst,
// ob gerade eine Sicherung fällig ist.
Schedule::command('backup:run')->everyThirtyMinutes()->withoutOverlapping()->onOneServer()->runInBackground();

// Prüft das GitHub-Repository auf neue Releases (Ergebnis wird in der
// Administration unter "Aktualisierungen" angezeigt).
Schedule::command('updates:check --force')->everyTwoHours()->withoutOverlapping();

// Erneuert OIDC-Schlüssel und SAML-Zertifikate 30 Tage vor dem Ende (schaltbar in der Verwaltung, standardmäßig an).
Schedule::command('keys:rotate-due')->dailyAt('02:40')->withoutOverlapping();

// Gleicht die Administrator-Benachrichtigungen (Glocke) mit dem Systemzustand ab.
Schedule::command('notifications:sync')->everyFifteenMinutes()->withoutOverlapping();

// Arbeitet die E-Mail-Warteschlange ab. Alle 30 Sekunden ein kurzer Lauf, der
// leert und sich dann beendet. So gehen E-Mails (Passwort zuruecksetzen,
// Benachrichtigungen) fast sofort raus, ohne dauerhaften Worker-Prozess.
Schedule::command('queue:work --queue=mail,default --stop-when-empty --max-time=25 --tries=3 --sleep=1')
    ->everyThirtySeconds()
    ->withoutOverlapping()
    ->runInBackground();

// Beweist auf der Systemstatus-Seite, dass der Laravel-Scheduler tatsächlich läuft.
Schedule::call(fn () => Cache::put('schedule.heartbeat', now()->toDateTimeString(), 600))
    ->everyMinute()
    ->name('schedule-heartbeat')
    ->withoutOverlapping();
