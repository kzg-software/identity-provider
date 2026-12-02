<?php

namespace App\Http\Controllers\Admin;

use App\Directory\DirectoryTestService;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Directory;
use App\Models\OauthClient;
use App\Models\SamlServiceProvider;
use App\Models\User;
use App\Models\UserSession;
use App\Services\ExpiryWarningService;
use App\Services\UpdateChecker;
use App\Support\MailSettings;
use Illuminate\View\View;
use Throwable;

class DashboardController extends Controller
{
    public function index(): View
    {
        $kpis = [
            'users_active' => User::where('is_active', true)->count(),
            'sessions_active' => UserSession::active()->count(),
            'failed_logins_24h' => AuditLog::where('event', 'login.failed')->where('created_at', '>=', now()->subDay())->count(),
            'applications' => Application::where('is_active', true)->count(),
        ];

        $stats = [
            'users_total' => User::count(),
            'users_local' => User::where('auth_source', 'local')->count(),
            'users_ad' => User::where('auth_source', 'active_directory')->count(),
            'oauth_clients' => OauthClient::count(),
            'saml_providers' => SamlServiceProvider::count(),
            'directories_connected' => Directory::where('is_active', true)->count(),
        ];

        $recentLogins = AuditLog::whereIn('event', ['login.success', 'login.windows_sso', 'login.failed'])
            ->latest('created_at')
            ->limit(8)
            ->get();

        // Update-Prüfung im Hintergrund auffrischen, wenn das letzte Ergebnis
        // veraltet ist (läuft nach dem Ausliefern der Antwort, kein Queue-Worker
        // nötig). Der Scheduler-Job "updates:check" bleibt der Regelfall.
        if (UpdateChecker::enabled() && UpdateChecker::isStale()) {
            dispatch(fn () => UpdateChecker::refresh())->afterResponse();
        }

        $warnings = ExpiryWarningService::warnings();

        foreach (Directory::where('is_active', true)->get() as $directory) {
            $result = $this->testDirectory($directory);

            if (! $result['ok']) {
                $warnings[] = [
                    'label' => "AD/LDAP nicht erreichbar: {$directory->name}",
                    'detail' => $result['message'],
                    'level' => 'fail',
                    'url' => route('admin.directories.show', $directory),
                ];
            }
        }

        // Erste Schritte: nur, was für ein frisch eingerichtetes System noch fehlt.
        $setup = [];

        if (Application::count() === 0) {
            $setup[] = [
                'label' => 'Erste Anwendung anlegen',
                'detail' => 'Ohne Anwendung gibt es nichts, wofür sich Benutzer anmelden können.',
                'url' => route('admin.applications.create'),
            ];
        }

        if (! MailSettings::configured()) {
            $setup[] = [
                'label' => 'E-Mail-Versand einrichten',
                'detail' => 'Nötig für „Passwort vergessen“ und Benachrichtigungen.',
                'url' => route('admin.settings.edit'),
            ];
        }

        if ($stats['directories_connected'] === 0) {
            $setup[] = [
                'label' => 'Verzeichnis anbinden (optional)',
                'detail' => 'Mit Active Directory oder LDAP melden sich Benutzer mit ihrem bestehenden Konto an.',
                'url' => route('admin.directories.create'),
            ];
        }

        return view('admin.dashboard', compact('kpis', 'stats', 'recentLogins', 'warnings', 'setup'));
    }

    /**
     * @return array{ok: bool, message: string}
     */
    private function testDirectory(Directory $directory): array
    {
        try {
            return (new DirectoryTestService)->testConnection($directory);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }
}
