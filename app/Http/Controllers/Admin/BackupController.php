<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Backup\AutoBackupRunner;
use App\Services\Backup\BackupDestination;
use App\Services\Backup\BackupException;
use App\Services\Backup\BackupService;
use App\Services\Backup\RestoreService;
use App\Support\Secret;
use App\Support\UploadLimits;
use App\Support\Version;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class BackupController extends Controller
{
    /** Einstellungs-Schlüssel der automatischen Sicherung (Präfix auto_backup_). */
    private const AUTO_KEYS = [
        'enabled', 'frequency', 'time', 'keep', 'retention_days', 'target', 'dir',
        'host', 'port', 'username',
        'ftp_ssl', 's3_key', 's3_region', 's3_bucket', 's3_endpoint', 's3_path_style',
        'last_run', 'last_error', 'last_file',
    ];

    public function index(AutoBackupRunner $runner, BackupDestination $destination): View
    {
        $auto = collect(self::AUTO_KEYS)->mapWithKeys(
            fn ($k) => ['auto_backup_'.$k => SystemSetting::get('auto_backup_'.$k)]
        );

        return view('admin.backups.index', [
            'auto' => $auto,
            'targetLabel' => $this->targetLabel($destination),
            'withPassword' => self::confirmsWithPassword(auth()->user()),
            'confirmWord' => self::CONFIRM_WORD,
            'hasRemotePassword' => filled(SystemSetting::get('auto_backup_remote_password')),
            'hasS3Secret' => filled(SystemSetting::get('auto_backup_s3_secret')),
            'hasArchivePassword' => filled(SystemSetting::get('auto_backup_archive_password')),
        ]);
    }

    /**
     * Erstellt eine Sicherung und bietet sie zum Download an. Die Datei wird
     * mit dem eingegebenen Passwort verschlüsselt; zusätzlich muss der
     * Administrator sein eigenes Kontopasswort bestätigen.
     */
    public function download(Request $request): Response
    {
        $this->confirmAccountPassword($request);

        $request->validate([
            'password' => ['required', 'string', 'min:10', 'confirmed'],
        ], [
            'password.required' => 'Bitte ein Passwort für die Sicherungsdatei vergeben.',
            'password.min' => 'Das Passwort für die Sicherungsdatei muss mindestens 10 Zeichen lang sein.',
            'password.confirmed' => 'Die Wiederholung des Sicherungs-Passworts stimmt nicht überein.',
        ]);

        @set_time_limit(0);

        $service = app(BackupService::class);

        try {
            $built = $service->create($request->string('password')->value());
        } catch (BackupException $e) {
            throw ValidationException::withMessages(['password' => $e->getMessage()]);
        }

        $flat = storage_path('framework/backups/dl-'.Str::random(32).'.authbak');
        File::ensureDirectoryExists(dirname($flat));
        File::move($built, $flat);
        File::deleteDirectory(dirname($built));

        AuditLog::record('admin.backup_created', $request->user(), [
            'file' => $service->fileName(),
        ]);

        return response()->download($flat, $service->fileName(), [
            'Content-Type' => 'application/octet-stream',
        ])->deleteFileAfterSend();
    }

    /**
     * Spielt eine hochgeladene Sicherung ein. Danach ist die aktuelle
     * Sitzung ungültig (die Datenbank wurde ersetzt), deshalb wird der
     * Administrator abgemeldet und zur Anmeldung geschickt.
     */
    public function restore(Request $request, BackupDestination $destination): RedirectResponse
    {
        $fromTarget = $request->input('source') === 'target';

        if (! $fromTarget) {
            UploadLimits::guard($request, 'backup');
        }
        $this->confirmAccountPassword($request);

        $request->validate([
            'backup' => $fromTarget ? ['nullable'] : ['required', 'file', 'max:1048576'],
            'file' => $fromTarget ? ['required', 'string'] : ['nullable'],
            'password' => ['required', 'string'],
            'confirm' => ['accepted'],
        ], [
            'backup.required' => 'Bitte die Sicherungsdatei auswählen.',
            'backup.max' => 'Die Sicherungsdatei ist größer als 1 GB und kann so nicht hochgeladen werden.',
            'file.required' => 'Bitte eine Sicherung aus der Liste auswählen.',
            'password.required' => 'Bitte das Passwort der Sicherungsdatei eingeben.',
            'confirm.accepted' => 'Bitte bestätigen, dass die aktuellen Daten überschrieben werden dürfen.',
        ]);

        @set_time_limit(0);

        $temp = null;

        try {
            if ($fromTarget) {
                $temp = $this->fetchFromTarget($destination, (string) $request->input('file'));
                $archive = $temp;
            } else {
                $archive = $request->file('backup')->getRealPath();
            }

            $manifest = app(RestoreService::class)->restore($archive, $request->string('password')->value());
        } catch (BackupException $e) {
            throw ValidationException::withMessages([$fromTarget ? 'file' : 'backup' => $e->getMessage()]);
        } finally {
            if ($temp !== null) {
                File::delete($temp);
            }
        }

        AuditLog::record('admin.backup_restored', $request->user(), [
            'created_at' => $manifest['created_at'] ?? null,
            'app_version' => $manifest['app_version'] ?? null,
            'source' => $fromTarget ? 'target' : 'upload',
            'file' => $fromTarget ? basename((string) $request->input('file')) : null,
        ]);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status',
            'Die Sicherung wurde eingespielt. Bitte melden Sie sich neu an.');
    }

    /**
     * Die Sicherungen am eingestellten Ziel, für die Auswahl beim Wiederherstellen.
     * Kommt als JSON und wird erst beim Öffnen der Seite nachgeladen, weil ein
     * entferntes Ziel (FTP, S3) langsam oder gar nicht antworten kann.
     */
    public function available(BackupDestination $destination): JsonResponse
    {
        $problem = $this->destinationProblem($destination);
        $label = $this->targetLabel($destination);

        if ($problem !== null) {
            return response()->json(['ok' => false, 'target' => $label, 'message' => $problem]);
        }

        if ($destination->target() === 'local' && ! is_dir($destination->localRoot())) {
            return response()->json(['ok' => true, 'target' => $label, 'files' => []]);
        }

        try {
            $files = collect($destination->existingBackups())->map(fn (array $f) => [
                'name' => $f['name'],
                'size' => $f['size'],
                'modified' => $f['last_modified'] ? Carbon::createFromTimestamp($f['last_modified'])->toIso8601String() : null,
            ])->values();
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'target' => $label, 'message' => 'Das Ziel ist nicht erreichbar: '.$e->getMessage()]);
        }

        return response()->json(['ok' => true, 'target' => $label, 'files' => $files]);
    }

    /**
     * Prüft eine Sicherung (vom Ziel oder hochgeladen) mit ihrem Passwort und
     * sagt, was darin steckt, ohne etwas am System zu ändern.
     */
    public function inspect(Request $request, BackupDestination $destination): JsonResponse
    {
        $fromTarget = $request->input('source') === 'target';

        $request->validate([
            'password' => ['required', 'string'],
            'backup' => $fromTarget ? ['nullable'] : ['required', 'file'],
            'file' => $fromTarget ? ['required', 'string'] : ['nullable'],
        ]);

        @set_time_limit(0);
        $temp = null;

        try {
            if ($fromTarget) {
                $temp = $this->fetchFromTarget($destination, (string) $request->input('file'));
                $archive = $temp;
            } else {
                $archive = $request->file('backup')->getRealPath();
            }

            $manifest = app(RestoreService::class)->inspect($archive, $request->string('password')->value());
        } catch (BackupException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()]);
        } finally {
            if ($temp !== null) {
                File::delete($temp);
            }
        }

        $current = Version::current();
        $theirs = (string) ($manifest['app_version'] ?? '');
        $note = null;

        if ($theirs !== '' && preg_match('/^v?\d/', $theirs) && preg_match('/^v?\d/', $current)
            && version_compare(ltrim($theirs, 'v'), ltrim($current, 'v'), '>')) {
            $note = 'Die Sicherung stammt aus einer neueren Version ('.$theirs.') als die installierte ('.$current.'). Aktualisiere zuerst das System, sonst kann es nach dem Einspielen Probleme geben.';
        }

        return response()->json([
            'ok' => true,
            'created_at' => $manifest['created_at'] ?? null,
            'app_version' => $theirs ?: null,
            'system_name' => $manifest['system_name'] ?? null,
            'database' => ($manifest['database']['driver'] ?? null),
            'tables' => $manifest['database']['tables'] ?? null,
            'files' => (bool) (($manifest['contents']['storage_public'] ?? 0) || ($manifest['contents']['storage_private'] ?? 0)),
            'note' => $note,
        ]);
    }

    /**
     * Löscht eine Sicherung am Ziel. Nur Dateien, die das Ziel selbst als
     * Sicherung auflistet, und nur mit dem Kontopasswort.
     */
    public function destroyFromTarget(Request $request, BackupDestination $destination): JsonResponse
    {
        $request->validate(['file' => ['required', 'string'], 'current_password' => ['required', 'string']]);

        $user = $request->user();
        if (! $this->identityConfirmed($user, (string) $request->input('current_password'))) {
            return response()->json(['ok' => false, 'message' => self::confirmsWithPassword($user)
                ? 'Das Kontopasswort ist nicht korrekt.'
                : 'Bitte genau „'.self::CONFIRM_WORD.'“ eintippen.']);
        }

        try {
            $entry = collect($destination->existingBackups())->firstWhere('name', basename((string) $request->input('file')));

            if (! $entry) {
                return response()->json(['ok' => false, 'message' => 'Diese Sicherung liegt nicht mehr am Ziel.']);
            }

            $destination->disk()->delete($entry['path']);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => 'Löschen am Ziel fehlgeschlagen: '.$e->getMessage()]);
        }

        AuditLog::record('admin.backup_deleted', $user, ['file' => $entry['name']]);

        return response()->json(['ok' => true]);
    }

    /** Wurde das Ziel überhaupt eingerichtet? Sonst die Meldung, was fehlt. */
    private function destinationProblem(BackupDestination $destination): ?string
    {
        return match ($destination->target()) {
            's3' => blank(SystemSetting::get('auto_backup_s3_bucket')) ? 'Beim S3-Ziel ist noch kein Bucket eingetragen.' : null,
            'ftp', 'sftp' => blank(SystemSetting::get('auto_backup_host')) ? 'Beim FTP-/SFTP-Ziel ist noch kein Server eingetragen.' : null,
            default => null,
        };
    }

    private function targetLabel(BackupDestination $destination): string
    {
        return match ($destination->target()) {
            's3' => 'S3-Bucket '.SystemSetting::get('auto_backup_s3_bucket'),
            'ftp' => 'FTP-Server '.SystemSetting::get('auto_backup_host'),
            'sftp' => 'SFTP-Server '.SystemSetting::get('auto_backup_host'),
            default => 'Lokales Verzeichnis '.$destination->localRoot(),
        };
    }

    /**
     * Holt eine Sicherung vom Ziel in eine Arbeitsdatei. Es zählen nur Dateien,
     * die das Ziel wirklich auflistet, ein freier Pfad aus dem Formular nützt nichts.
     */
    private function fetchFromTarget(BackupDestination $destination, string $name): string
    {
        $entry = collect($destination->existingBackups())->firstWhere('name', basename($name));

        if (! $entry) {
            throw new BackupException('Diese Sicherung liegt nicht mehr am Ziel.');
        }

        $temp = storage_path('framework/backups/ziel-'.Str::random(24).'.authbak');
        File::ensureDirectoryExists(dirname($temp));

        $in = $destination->disk()->readStream($entry['path']);
        $out = fopen($temp, 'wb');

        if (! is_resource($in) || ! is_resource($out)) {
            throw new BackupException('Die Sicherung konnte nicht vom Ziel gelesen werden.');
        }

        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);

        return $temp;
    }

    /**
     * Speichert die Einstellungen der automatischen Sicherung.
     */
    public function updateAuto(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'frequency' => 'required|in:daily,weekly',
            'time' => 'required|date_format:H:i',
            'keep' => 'required|integer|min:0|max:365',
            'retention_days' => 'nullable|integer|min:0|max:3650',
            'target' => 'required|in:'.implode(',', BackupDestination::TARGETS),
            'dir' => 'nullable|string|max:255',
            'archive_password' => 'nullable|string|min:10',
            'host' => 'nullable|string|max:255',
            'port' => 'nullable|integer|min:1|max:65535',
            'username' => 'nullable|string|max:255',
            'remote_password' => 'nullable|string|max:255',
            's3_key' => 'nullable|string|max:255',
            's3_secret' => 'nullable|string|max:255',
            's3_region' => 'nullable|string|max:64',
            's3_bucket' => 'nullable|string|max:255',
            's3_endpoint' => 'nullable|string|max:255',
        ]);

        $set = fn (string $key, $value) => SystemSetting::set('auto_backup_'.$key, (string) $value);

        $set('enabled', $request->boolean('enabled') ? '1' : '0');
        $set('frequency', $data['frequency']);
        $set('time', $data['time']);
        $set('keep', (int) $data['keep']);
        $set('retention_days', (int) ($data['retention_days'] ?? 0));
        $set('target', $data['target']);
        $set('dir', trim($data['dir'] ?? ''));
        $set('ftp_ssl', $request->boolean('ftp_ssl') ? '1' : '0');
        $set('s3_path_style', $request->boolean('s3_path_style') ? '1' : '0');

        foreach (['host', 'port', 'username', 's3_key', 's3_region', 's3_bucket', 's3_endpoint'] as $plain) {
            $set($plain, $data[$plain] ?? '');
        }

        // Geheimnisse: nur überschreiben, wenn ein neuer Wert eingegeben wurde.
        foreach (['archive_password' => 'archive_password', 'remote_password' => 'remote_password', 's3_secret' => 's3_secret'] as $field => $key) {
            if (filled($data[$field] ?? null)) {
                $set($key, Secret::encrypt($data[$field]));
            }
        }

        AuditLog::record('admin.auto_backup_configured', $request->user(), [
            'enabled' => $request->boolean('enabled'),
            'target' => $data['target'],
            'frequency' => $data['frequency'],
        ]);

        return back()->with('status', 'Einstellungen der automatischen Sicherung wurden gespeichert.');
    }

    /**
     * Startet sofort eine automatische Sicherung (auch wenn sie deaktiviert ist).
     */
    public function runAuto(Request $request, AutoBackupRunner $runner): RedirectResponse
    {
        @set_time_limit(0);

        $result = $runner->run();

        return $result['ok']
            ? back()->with('status', 'Sicherung erstellt und hochgeladen: '.$result['file'])
            : back()->with('error', 'Sicherung fehlgeschlagen: '.$result['message']);
    }

    /**
     * Prüft, ob das konfigurierte Ziel erreichbar und beschreibbar ist.
     */
    public function testDestination(Request $request, BackupDestination $destination): RedirectResponse
    {
        try {
            $disk = $destination->disk();
            $probe = $destination->path('.verbindungstest-'.Str::random(8));
            $disk->put($probe, 'ok');
            $disk->delete($probe);
        } catch (\Throwable $e) {
            return back()->with('error', 'Verbindung zum Ziel fehlgeschlagen: '.$e->getMessage());
        }

        return back()->with('status', 'Verbindung zum Ziel erfolgreich – schreiben und löschen funktioniert.');
    }

    /** Das Wort, das Konten ohne lokales Passwort (etwa aus dem Active Directory) zur Bestätigung eintippen. */
    public const CONFIRM_WORD = 'BESTÄTIGEN';

    /**
     * Hat dieses Konto ein lokales Passwort, mit dem es sich bestätigen kann?
     * Verzeichnis-Konten melden sich beim Domain Controller an und haben hier keines.
     */
    public static function confirmsWithPassword(?User $user): bool
    {
        return $user !== null && $user->auth_source === 'local' && filled($user->password);
    }

    /** Stimmt die Bestätigung: das Kontopasswort, oder bei Verzeichnis-Konten das eingetippte Wort? */
    private function identityConfirmed(User $user, string $input): bool
    {
        if (self::confirmsWithPassword($user)) {
            return Hash::check($input, $user->password);
        }

        $typed = mb_strtoupper(trim($input));

        return in_array($typed, [self::CONFIRM_WORD, 'BESTAETIGEN'], true);
    }

    private function confirmAccountPassword(Request $request): void
    {
        $withPassword = self::confirmsWithPassword($request->user());

        $request->validate([
            'current_password' => ['required', 'string'],
        ], [
            'current_password.required' => $withPassword
                ? 'Bitte zur Bestätigung das eigene Kontopasswort eingeben.'
                : 'Bitte zur Bestätigung „'.self::CONFIRM_WORD.'“ eintippen.',
        ]);

        if (! $this->identityConfirmed($request->user(), (string) $request->input('current_password'))) {
            throw ValidationException::withMessages([
                'current_password' => $withPassword
                    ? 'Das eingegebene Kontopasswort ist nicht korrekt.'
                    : 'Bitte genau „'.self::CONFIRM_WORD.'“ eintippen.',
            ]);
        }
    }
}
