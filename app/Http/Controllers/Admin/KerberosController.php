<?php

namespace App\Http\Controllers\Admin;

use App\Auth\Kerberos\KerberosCrypto;
use App\Auth\Kerberos\KerberosException;
use App\Auth\Kerberos\KerberosOutcome;
use App\Auth\Kerberos\KerberosService;
use App\Auth\WindowsSsoLogin;
use App\Directory\DirectoryResolver;
use App\Directory\GroupMembershipFilter;
use App\Http\Controllers\Auth\KerberosController as KerberosLoginController;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Directory;
use App\Models\SystemSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Administration der Kerberos-Anmeldung: Keytab hochladen, Zustand prüfen,
 * die eigene Anmeldung testen und den veralteten NTLM-Endpunkt abschalten.
 */
class KerberosController extends Controller
{
    public function __construct(private readonly KerberosService $kerberos) {}

    public function index(): View
    {
        $loaded = $this->kerberos->load();
        $keytab = $loaded['keytab'];

        $directories = Directory::query()->where('is_active', true)->orderByDesc('priority')->get();

        // Pro Realm im Keytab: Gibt es ein Verzeichnis, das ihn bedient?
        $realms = [];
        if ($keytab) {
            foreach ($keytab->summary() as $row) {
                $realms[$row['realm']] = DirectoryResolver::resolveByKerberosRealm($row['realm']);
            }
        }

        return view('admin.kerberos.index', [
            'source' => $loaded['source'],
            'path' => $loaded['path'],
            'error' => $loaded['error'],
            'summary' => $keytab?->summary() ?? [],
            'onlyLegacyKeys' => $keytab?->onlyLegacyKeys() ?? false,
            'configured' => $this->kerberos->isConfigured(),
            'realms' => $realms,
            'directories' => $directories,
            'ssoEnabled' => SystemSetting::windowsSsoEnabled(),
            'ntlmEnabled' => SystemSetting::ntlmLegacyEnabled(),
            'host' => request()->getHost(),
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $request->validate(['keytab' => 'required|file|max:256'], [
            'keytab.required' => 'Bitte eine Keytab-Datei auswählen.',
            'keytab.file' => 'Bitte eine Keytab-Datei auswählen.',
            'keytab.max' => 'Die Keytab-Datei ist ungewöhnlich groß (mehr als 256 KB). Ist das wirklich ein Keytab?',
        ]);

        if ((string) config('kerberos.keytab_path') !== '') {
            return back()->with('error', 'Das Keytab kommt aus der Umgebungsvariable KERBEROS_KEYTAB. Ein Upload hätte keine Wirkung. Datei dort austauschen oder die Variable entfernen.');
        }

        try {
            $keytab = $this->kerberos->storeUploaded((string) file_get_contents($request->file('keytab')->getRealPath()));
        } catch (KerberosException $e) {
            return back()->with('error', $e->getMessage());
        }

        AuditLog::record('kerberos.keytab_uploaded', $request->user(), ['principals' => $keytab->principals()]);

        return back()->with('status', 'Keytab gespeichert. Unten kannst du die Anmeldung gleich testen.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->kerberos->removeUploaded();

        AuditLog::record('kerberos.keytab_removed', $request->user());

        return back()->with('status', 'Das Keytab wurde entfernt. Die Kerberos-Anmeldung ist damit aus.');
    }

    public function updateLegacy(Request $request): RedirectResponse
    {
        $enabled = $request->boolean('ntlm_legacy_enabled');

        SystemSetting::set('ntlm_legacy_enabled', $enabled ? '1' : '0');

        AuditLog::record('kerberos.ntlm_legacy_changed', $request->user(), ['enabled' => $enabled]);

        return back()->with('status', $enabled
            ? 'Der veraltete NTLM-Endpunkt ist wieder aktiv.'
            : 'Der veraltete NTLM-Endpunkt ist abgeschaltet.');
    }

    /**
     * Diagnose: Wen erkennt der Server, wenn dieser Browser sich per Kerberos
     * ausweist? Meldet niemanden an. Nur für Administratoren, deshalb sind
     * hier auch die genauen Fehlergründe zu sehen.
     */
    public function probe(Request $request, WindowsSsoLogin $login): Response
    {
        if (! $this->kerberos->isConfigured()) {
            return response()->json(['ok' => false, 'message' => $this->kerberos->load()['error'] ?? 'Es ist kein Keytab eingerichtet.']);
        }

        $token = KerberosLoginController::tokenFrom((string) $request->header('Authorization', ''));

        if ($token === null) {
            if ($request->header('Authorization')) {
                return response()->json(['ok' => false, 'message' => 'Der Browser hat ein anderes Verfahren als Negotiate geschickt.']);
            }

            return response('', 401, ['WWW-Authenticate' => 'Negotiate']);
        }

        try {
            $outcome = $this->kerberos->authenticate($token);
        } catch (KerberosException $e) {
            return response()->json(['ok' => false, 'reason' => $e->reason, 'message' => $e->getMessage()]);
        }

        if (! $outcome->isAuthenticated()) {
            return response('', 401, ['WWW-Authenticate' => 'Negotiate '.base64_encode((string) $outcome->responseToken)]);
        }

        return $this->describe($outcome, $login);
    }

    private function describe(KerberosOutcome $outcome, WindowsSsoLogin $login): JsonResponse
    {
        $identity = $outcome->identity;

        $result = [
            'ok' => true,
            'principal' => $identity->principal(),
            'service' => $identity->service,
            'encryption' => KerberosCrypto::name($identity->ticketEtype),
            'directory' => null,
            'user' => null,
            'message' => null,
        ];

        $directory = DirectoryResolver::resolveByKerberosRealm($identity->realm);

        if (! $directory) {
            $result['message'] = "Kerberos funktioniert, aber kein aktives Verzeichnis gehört zum Realm {$identity->realm}. Trage am Verzeichnis im Feld „Kerberos Realm“ {$identity->realm} ein.";

            return response()->json($result);
        }

        $result['directory'] = $directory->name;

        try {
            $username = explode('@', $identity->username(), 2)[0];
            [$ldapUser, $connection] = $login->findLdapUser($directory, $username, $username.'@'.strtolower($identity->realm));

            if (! $ldapUser) {
                $result['message'] = "Kerberos funktioniert, aber im Verzeichnis „{$directory->name}“ gibt es keinen Benutzer „{$username}“.";
            } elseif (! GroupMembershipFilter::allows($directory, $connection, $ldapUser)) {
                $result['user'] = (string) ($ldapUser->getFirstAttribute('displayname') ?? $username);
                $result['message'] = 'Kerberos funktioniert, aber der Benutzer ist von der Anmeldung ausgeschlossen (Gruppenfilter des Verzeichnisses).';
            } else {
                $result['user'] = (string) ($ldapUser->getFirstAttribute('displayname') ?? $username);
            }
        } catch (Throwable $e) {
            $result['message'] = 'Kerberos funktioniert, aber das Verzeichnis ist nicht erreichbar: '.$e->getMessage();
        }

        return response()->json($result);
    }
}
