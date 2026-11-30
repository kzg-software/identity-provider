<?php

namespace App\Http\Controllers\Admin;

use App\Auth\Kerberos\KerberosCrypto;
use App\Auth\Kerberos\KerberosException;
use App\Auth\Kerberos\KerberosOutcome;
use App\Auth\Kerberos\KerberosService;
use App\Auth\WindowsSso;
use App\Auth\WindowsSsoLogin;
use App\Directory\DirectoryResolver;
use App\Directory\GroupMembershipFilter;
use App\Http\Controllers\Auth\KerberosController as KerberosLoginController;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Directory;
use App\Models\SystemSetting;
use App\Support\AccessRestrictions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Administration der Windows-Anmeldung mit Schwerpunkt Kerberos: Verfahren im
 * Überblick, Einrichtungsassistent, Keytab hochladen, die eigene Anmeldung
 * testen und den veralteten NTLM-Endpunkt abschalten.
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

        // Werte für den Einrichtungsassistenten, möglichst aus dem System
        // vorbelegt, damit man die Befehle direkt kopieren kann.
        $firstDirectory = $directories->first();
        $realm = $keytab?->summary()[0]['realm']
            ?? strtoupper((string) ($firstDirectory?->kerberos_realm ?: ($firstDirectory?->realm ?: $firstDirectory?->domain)))
            ?: 'FIRMA.LOCAL';
        $netbios = (string) ($firstDirectory?->netbios_domain ?: strtok($realm, '.'));
        $probeOkAt = SystemSetting::get('kerberos_probe_ok_at');

        return view('admin.kerberos.index', [
            'setup' => [
                'host' => request()->getHost(),
                'realm' => $realm,
                'domain' => strtolower($realm),
                'netbios' => $netbios,
                'probeOkAt' => $probeOkAt ? Carbon::parse($probeOkAt) : null,
            ],
            'networks' => SystemSetting::windowsSsoNetworks(),
            'clientIp' => request()->ip(),
            'clientInNetwork' => WindowsSso::networkAllows(request()->ip()),
            'introHidden' => SystemSetting::bool('kerberos_intro_hidden', false),
            'buttonEnabled' => SystemSetting::windowsLoginButtonEnabled(),
            'webserverUser' => request()->server('REMOTE_USER') ?? request()->server('AUTH_USER') ?? request()->server('REDIRECT_REMOTE_USER') ?? request()->server('PHP_AUTH_USER'),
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

    /** Die drei Schalter der Windows-Anmeldung in einem Formular. */
    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate(['windows_sso_networks' => 'nullable|string|max:4000']);

        $entries = AccessRestrictions::parseIpRanges($data['windows_sso_networks'] ?? '');
        $invalid = array_filter($entries, fn (string $entry) => ! AccessRestrictions::isValidIpRange($entry));

        if ($invalid !== []) {
            throw ValidationException::withMessages([
                'windows_sso_networks' => 'Ungültiger Eintrag: '.implode(', ', $invalid).'. Erlaubt sind IP-Adressen und Netze wie 10.0.0.0/8 oder 192.168.1.0/24 (IPv4 und IPv6).',
            ]);
        }

        $networks = implode("\n", $entries);
        SystemSetting::set('windows_sso_networks', $networks);

        $settings = [
            'windows_sso_enabled' => $request->boolean('windows_sso_enabled'),
            'windows_login_button_enabled' => $request->boolean('windows_login_button_enabled'),
            'ntlm_legacy_enabled' => $request->boolean('ntlm_legacy_enabled'),
        ];

        foreach ($settings as $key => $value) {
            SystemSetting::set($key, $value ? '1' : '0');
        }

        AuditLog::record('kerberos.settings_changed', $request->user(), $settings + ['networks' => $entries]);

        return back()->with('status', 'Die Einstellungen der Windows-Anmeldung sind gespeichert.');
    }

    /** Einrichtungsassistent aus- oder wieder einblenden. */
    public function updateIntro(Request $request): RedirectResponse
    {
        SystemSetting::set('kerberos_intro_hidden', $request->boolean('hidden') ? '1' : '0');

        return back();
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

        // Ein vollständig erfolgreicher Test hakt im Assistenten den letzten Schritt ab.
        if ($result['ok'] && $result['message'] === null) {
            SystemSetting::set('kerberos_probe_ok_at', now()->toIso8601String());
        }

        return response()->json($result);
    }
}
