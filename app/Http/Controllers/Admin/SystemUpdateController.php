<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Services\UpdateChecker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SystemUpdateController extends Controller
{
    public function index(): View
    {
        // Veraltetes Ergebnis im Hintergrund auffrischen – blockiert den
        // Seitenaufruf nicht (läuft nach dem Ausliefern der Antwort und
        // funktioniert damit auch ohne laufenden Queue-Worker).
        if (UpdateChecker::isStale()) {
            dispatch(fn () => UpdateChecker::refresh())->afterResponse();
        }

        $status = UpdateChecker::status();

        $changelogHtml = null;
        if (! empty($status['release']['body'])) {
            $changelogHtml = Str::markdown($status['release']['body'], [
                'html_input' => 'strip',
                'allow_unsafe_links' => false,
            ]);
        }

        // Ein einziger Zustand steuert die Darstellung der Seite.
        $state = match (true) {
            (bool) $status['error'] => 'error',
            ! $status['current_is_release'] => 'dev',
            $status['update_available'] => 'update',
            $status['latest'] !== null => 'current',
            default => 'unchecked',
        };

        $lastRun = SystemSetting::get('auto_backup_last_run');

        return view('admin.updates.index', [
            'lastBackup' => $lastRun ? Carbon::parse($lastRun) : null,
            'autoBackup' => SystemSetting::get('auto_backup_enabled') === '1',
            'status' => $status,
            'state' => $state,
            'changelogHtml' => $changelogHtml,
            'repositoryUrl' => UpdateChecker::repositoryUrl(),
            'currentReleaseUrl' => UpdateChecker::releaseUrl($status['current']),
            'latestReleaseUrl' => $status['release']['url'] ?? UpdateChecker::releaseUrl($status['latest']),
        ]);
    }

    public function check(): RedirectResponse
    {
        $status = UpdateChecker::refresh();

        if ($status['error']) {
            return back()->with('error', 'Prüfung fehlgeschlagen: '.$status['error']);
        }

        if (! $status['current_is_release']) {
            return back()->with('status', $status['latest']
                ? 'Prüfung abgeschlossen. Neueste veröffentlichte Version: '.$status['latest'].' (installiert: Entwicklungsversion).'
                : 'Prüfung abgeschlossen.');
        }

        return back()->with('status', $status['update_available']
            ? 'Neue Version verfügbar: '.$status['latest'].' (installiert: '.$status['current'].').'
            : 'Das System ist auf dem neuesten Stand ('.$status['current'].').');
    }
}
