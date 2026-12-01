<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\SystemMail;
use App\Models\AuditLog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\AccentPalette;
use App\Support\CustomCss;
use App\Support\Locales;
use App\Support\LoginBackgrounds;
use App\Support\MailErrorHints;
use App\Support\MailSettings;
use App\Support\Secret;
use App\Support\SvgSanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class SettingController extends Controller
{
    private const KEYS = [
        'system_name', 'base_url', 'timezone', 'locale', 'session_lifetime',
        'maintenance_mode', 'maintenance_message', 'maintenance_allow',
        'accent_color', 'brand_icon_mode', 'brand_icon_shape',
        'login_title_mode', 'login_title_text', 'login_layout',
        'login_background_mode', 'login_background_interval', 'login_background_overlay',
        'custom_css', 'custom_css_scope',
        'logo_height_header', 'logo_height_login',
        'header_title_mode', 'header_title_text',
        'audit_log_retention_days',
        'audit_forward_enabled', 'audit_forward_host', 'audit_forward_port', 'audit_forward_protocol',
        'password_min_length', 'password_require_mixed_case', 'password_require_number',
        'password_require_symbol', 'password_check_pwned',
        'login_max_attempts', 'login_lockout_minutes',
        'passkey_passwordless_local_enabled', 'passkey_passwordless_ad_enabled',
        'trusted_device_enabled', 'trusted_device_days', 'new_device_email_enabled',
        'mail_enabled', 'mail_host', 'mail_port', 'mail_encryption',
        'mail_username', 'mail_from_address', 'mail_from_name', 'mail_verify_peer',
    ];

    /** Was beim Sichern und Übertragen mitgenommen wird: nichts, was zu diesem Server oder Zugang gehört. */
    private const EXPORT_KEYS = [
        'system_name', 'timezone', 'locale', 'session_lifetime',
        'accent_color', 'brand_icon_mode', 'brand_icon_shape',
        'login_title_mode', 'login_title_text', 'login_layout',
        'login_background_mode', 'login_background_interval', 'login_background_overlay',
        'custom_css', 'custom_css_scope', 'logo_height_header', 'logo_height_login',
        'header_title_mode', 'header_title_text',
        'password_min_length', 'password_require_mixed_case', 'password_require_number',
        'password_require_symbol', 'password_check_pwned',
        'login_max_attempts', 'login_lockout_minutes',
        'passkey_passwordless_local_enabled', 'passkey_passwordless_ad_enabled',
        'trusted_device_enabled', 'trusted_device_days', 'new_device_email_enabled',
        'audit_log_retention_days',
    ];

    /** Klartext-Namen für die Liste „Zuletzt geändert“. */
    private const LABELS = [
        'system_name' => 'Systemname', 'base_url' => 'Basis-URL', 'timezone' => 'Zeitzone', 'locale' => 'Sprache',
        'session_lifetime' => 'Automatische Abmeldung',
        'maintenance_mode' => 'Wartungsmodus', 'maintenance_message' => 'Wartungsmeldung', 'maintenance_allow' => 'Wartungs-Ausnahmen',
        'accent_color' => 'Akzentfarbe', 'brand_icon_mode' => 'Symbol', 'brand_icon_shape' => 'Symbol-Form',
        'login_title_mode' => 'Titel der Anmeldeseite', 'login_title_text' => 'Titel der Anmeldeseite', 'login_layout' => 'Layout der Anmeldeseite',
        'login_background_mode' => 'Hintergrund-Wechsel', 'login_background_interval' => 'Wechselzeit', 'login_background_overlay' => 'Abdunklung',
        'custom_css' => 'Eigenes CSS', 'custom_css_scope' => 'Gültigkeit des CSS',
        'logo_height_header' => 'Banner-Höhe', 'logo_height_login' => 'Banner-Höhe (Anmeldeseite)',
        'header_title_mode' => 'Titel im Kopfbereich', 'header_title_text' => 'Titel im Kopfbereich',
        'audit_log_retention_days' => 'Aufbewahrung des Audit-Logs',
        'audit_forward_enabled' => 'Syslog-Weiterleitung', 'audit_forward_host' => 'Syslog-Empfänger',
        'audit_forward_port' => 'Syslog-Port', 'audit_forward_protocol' => 'Syslog-Protokoll',
        'password_min_length' => 'Passwort-Mindestlänge', 'password_require_mixed_case' => 'Groß-/Kleinschreibung bei Passwörtern',
        'password_require_number' => 'Ziffer im Passwort', 'password_require_symbol' => 'Sonderzeichen im Passwort',
        'password_check_pwned' => 'Prüfung auf geleakte Passwörter',
        'login_max_attempts' => 'Fehlversuche bis zur Sperre', 'login_lockout_minutes' => 'Sperrdauer',
        'passkey_passwordless_local_enabled' => 'Passkey-Anmeldung (lokal)', 'passkey_passwordless_ad_enabled' => 'Passkey-Anmeldung (AD)',
        'trusted_device_enabled' => 'Vertraute Geräte', 'trusted_device_days' => 'Gültigkeit vertrauter Geräte',
        'new_device_email_enabled' => 'Mail bei neuem Gerät',
        'mail_enabled' => 'E-Mail-Versand', 'mail_host' => 'Mailserver', 'mail_port' => 'Mail-Port', 'mail_encryption' => 'Mail-Verschlüsselung',
        'mail_username' => 'Mail-Benutzername', 'mail_password' => 'Mail-Passwort', 'mail_from_address' => 'Absenderadresse',
        'mail_from_name' => 'Absendername', 'mail_verify_peer' => 'Zertifikatsprüfung (Mail)',
    ];

    public function edit(): View
    {
        $settings = collect(self::KEYS)->mapWithKeys(fn ($key) => [$key => SystemSetting::get($key)]);
        $logoPath = SystemSetting::get('logo_path');
        $faviconPath = SystemSetting::get('favicon_path');
        $loginBackgroundPaths = LoginBackgrounds::paths();
        $loginBackgroundPath = $loginBackgroundPaths[0] ?? null;
        $hasMailPassword = filled(SystemSetting::get('mail_password'));
        $mailConfigured = MailSettings::configured();

        $checks = $this->securityChecks($settings->all(), $mailConfigured);
        $recent = $this->recentChanges();

        return view('admin.settings.edit', compact(
            'settings', 'logoPath', 'faviconPath', 'loginBackgroundPath', 'loginBackgroundPaths', 'hasMailPassword', 'mailConfigured',
            'checks', 'recent'
        ));
    }

    /**
     * Einstellungen als Datei zum Sichern oder Übertragen auf ein anderes System.
     * Ohne Zugangsdaten, Bilder, Basis-URL und Wartungsmodus.
     */
    public function export(): Response
    {
        $settings = [];
        foreach (self::EXPORT_KEYS as $key) {
            $settings[$key] = (string) SystemSetting::get($key);
        }

        $name = 'einstellungen-'.now()->format('Y-m-d').'.json';

        return response(json_encode([
            'format' => 'auth-settings',
            'version' => 1,
            'exported_at' => now()->toIso8601String(),
            'settings' => $settings,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ]);
    }

    /**
     * Der Sicherheits-Check auf der Überblicksseite. Jeder Punkt hat einen
     * Zustand: ok, hint (Empfehlung) oder warn (sollte man sich ansehen).
     *
     * @param  array<string, mixed>  $s
     * @return list<array{status: string, title: string, text: string, section: string, action: string, url?: string}>
     */
    private function securityChecks(array $s, bool $mailConfigured): array
    {
        $checks = [];
        $add = function (string $status, string $title, string $text, string $section = 'security', string $action = 'Ansehen', ?string $url = null) use (&$checks) {
            $checks[] = array_filter(compact('status', 'title', 'text', 'section', 'action', 'url'), fn ($v) => $v !== null);
        };

        // Adresse
        $base = (string) ($s['base_url'] ?? '');
        if (! str_starts_with($base, 'https://')) {
            $add('warn', 'Verschlüsselte Verbindung (HTTPS)', 'Die Basis-URL beginnt nicht mit https://. Kennwörter würden unverschlüsselt durchs Netz gehen.', 'general', 'Adresse ändern');
        } else {
            $add('ok', 'Verschlüsselte Verbindung (HTTPS)', 'Die Basis-URL nutzt HTTPS.', 'general');
        }

        $baseHost = parse_url($base, PHP_URL_HOST);
        if ($baseHost && strcasecmp($baseHost, request()->getHost()) !== 0) {
            $add('warn', 'Adresse stimmt', 'Du bist über '.request()->getHost().' hier, eingetragen ist '.$baseHost.'. Anwendungen bekommen die eingetragene Adresse. Stimmt sie nicht, schlägt die Anmeldung dort fehl.', 'general', 'Adresse prüfen');
        }

        // Administratoren ohne zweiten Faktor
        $withoutSecondFactor = User::query()->where('is_admin', true)->where('is_active', true)
            ->with('twoFactor')->get()->reject(fn (User $u) => $u->hasTwoFactorEnabled())->count();
        if ($withoutSecondFactor > 0) {
            $add('warn', 'Administratoren mit Zwei-Faktor', $withoutSecondFactor.' '.($withoutSecondFactor === 1 ? 'Administrator hat' : 'Administratoren haben').' keinen zweiten Faktor eingerichtet. Konten mit vollem Zugriff sollten ihn haben.', 'security', 'Benutzer ansehen', route('admin.users.index', ['role' => 'admin', 'mfa' => 'without']));
        } else {
            $add('ok', 'Administratoren mit Zwei-Faktor', 'Alle aktiven Administratoren haben einen zweiten Faktor.', 'security');
        }

        // Passwörter
        $min = (int) ($s['password_min_length'] ?: 10);
        $min >= 12
            ? $add('ok', 'Passwort-Mindestlänge', 'Mindestens '.$min.' Zeichen.')
            : $add('hint', 'Passwort-Mindestlänge', 'Aktuell '.$min.' Zeichen. Empfohlen sind mindestens 12.', 'security', 'Anpassen');

        ($s['password_check_pwned'] ?? '0') === '1'
            ? $add('ok', 'Geleakte Passwörter', 'Passwörter aus bekannten Datenlecks werden abgelehnt.')
            : $add('hint', 'Geleakte Passwörter', 'Neue Passwörter werden nicht gegen bekannte Datenlecks geprüft.', 'security', 'Einschalten');

        // Sperre
        $attempts = (int) ($s['login_max_attempts'] ?: 5);
        $attempts <= 10
            ? $add('ok', 'Schutz vor Durchprobieren', 'Nach '.$attempts.' Fehlversuchen wird gesperrt.')
            : $add('hint', 'Schutz vor Durchprobieren', 'Erst nach '.$attempts.' Fehlversuchen wird gesperrt. Das ist großzügig.', 'security', 'Anpassen');

        if (($s['passkey_passwordless_ad_enabled'] ?? '0') === '1') {
            $add('warn', 'Passkeys für Verzeichnis-Konten', 'Active-Directory-Konten können sich allein mit einem Passkey anmelden und umgehen damit ihr Windows-Passwort.', 'security', 'Ansehen');
        }

        // Betrieb
        $mailConfigured
            ? $add('ok', 'E-Mail-Versand', 'Der Versand ist eingerichtet. „Passwort vergessen“ und Geräte-Meldungen funktionieren.', 'email')
            : $add('hint', 'E-Mail-Versand', 'Nicht eingerichtet. Ohne E-Mail funktioniert „Passwort vergessen“ nicht, und es gibt keine Warnung bei neuen Geräten.', 'email', 'Einrichten');

        $retention = (int) ($s['audit_log_retention_days'] ?: 0);
        $forward = ($s['audit_forward_enabled'] ?? '0') === '1';
        if ($retention === 0 && ! $forward) {
            $add('hint', 'Audit-Log', 'Einträge werden unbegrenzt gespeichert und nirgends sonst gesichert. Lege eine Aufbewahrungsfrist fest oder leite sie an ein SIEM weiter.', 'audit', 'Einstellen');
        } else {
            $add('ok', 'Audit-Log', $forward ? 'Wird zusätzlich an einen Syslog-Empfänger weitergeleitet.' : 'Wird '.$retention.' Tage aufbewahrt.', 'audit');
        }

        if (($s['maintenance_mode'] ?? '0') === '1') {
            $add('warn', 'Wartungsmodus', 'Der Wartungsmodus ist eingeschaltet. Normale Benutzer sehen nur die Wartungsseite.', 'maintenance', 'Ausschalten');
        }

        return $checks;
    }

    /**
     * Die letzten Änderungen an den Einstellungen aus dem Audit-Log, in einem Satz je Eintrag.
     *
     * @return Collection<int, array{user: string, what: string, at: Carbon}>
     */
    private function recentChanges(): Collection
    {
        return AuditLog::query()->with('user')->where('event', 'admin.settings_updated')->latest('id')->limit(6)->get()
            ->map(function (AuditLog $log) {
                $meta = $log->metadata ?? [];
                $images = ['logo' => 'Banner', 'favicon' => 'Favicon', 'login_background' => 'Anmelde-Hintergrund'];

                $what = 'hat Einstellungen gespeichert';
                if (isset($meta['changed']) && is_array($meta['changed'])) {
                    $labels = collect($meta['changed'])->map(fn ($k) => self::LABELS[$k] ?? $k)->values();
                    $what = $labels->isEmpty()
                        ? 'hat gespeichert, ohne etwas zu ändern'
                        : 'änderte '.$labels->take(3)->implode(', ').($labels->count() > 3 ? ' und '.($labels->count() - 3).' weitere' : '');
                } else {
                    foreach ($images as $key => $label) {
                        if (isset($meta[$key])) {
                            $what = 'änderte '.$label;
                        }
                    }
                }

                return ['user' => $log->user?->name ?? 'System', 'what' => $what, 'at' => $log->created_at];
            });
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'system_name' => 'required|string|max:255',
            'base_url' => 'required|url',
            'timezone' => 'required|timezone',
            'locale' => ['required', 'string', Rule::in(array_keys(Locales::available()))],
            'session_lifetime' => 'required|integer|min:5',
            'maintenance_message' => 'nullable|string|max:2000',
            'maintenance_allow' => 'nullable|string|max:4000',
            'accent_color' => ['nullable', 'string', 'regex:/^#?[0-9a-fA-F]{6}$/'],
            'brand_icon_mode' => 'nullable|in:default,initial,hidden',
            'brand_icon_shape' => 'nullable|in:rounded,circle,square',
            'login_title_mode' => 'nullable|in:default,hidden,custom',
            'login_title_text' => 'nullable|string|max:255',
            'login_layout' => 'nullable|in:centered,split',
            'login_background_mode' => ['nullable', Rule::in(LoginBackgrounds::MODES)],
            'login_background_interval' => 'nullable|integer|min:3|max:600',
            'login_background_overlay' => 'nullable|integer|min:0|max:90',
            'custom_css' => ['nullable', 'string', 'max:'.CustomCss::MAX_LENGTH, function (string $attribute, mixed $value, \Closure $fail) {
                if ($problem = CustomCss::problem((string) $value)) {
                    $fail($problem);
                }
            }],
            'custom_css_scope' => ['nullable', Rule::in(CustomCss::SCOPES)],
            'logo_height_header' => 'nullable|integer|min:16|max:96',
            'logo_height_login' => 'nullable|integer|min:24|max:240',
            'header_title_mode' => 'nullable|in:default,hidden,custom',
            'header_title_text' => 'nullable|string|max:255',
            'audit_log_retention_days' => 'nullable|integer|min:0|max:36500',
            'audit_forward_host' => 'nullable|string|max:255',
            'audit_forward_port' => 'nullable|integer|min:1|max:65535',
            'audit_forward_protocol' => 'nullable|in:udp,tcp',
            'password_min_length' => 'nullable|integer|min:6|max:128',
            'login_max_attempts' => 'nullable|integer|min:3|max:100',
            'login_lockout_minutes' => 'nullable|integer|min:1|max:1440',
            'trusted_device_days' => 'nullable|integer|min:1|max:365',
            'mail_host' => 'nullable|string|max:255',
            'mail_port' => 'nullable|integer|min:1|max:65535',
            'mail_encryption' => 'nullable|in:starttls,ssl,none',
            'mail_username' => 'nullable|string|max:255',
            'mail_password' => 'nullable|string|max:255',
            'mail_from_address' => 'nullable|email|max:255',
            'mail_from_name' => 'nullable|string|max:255',
            'mail_verify_peer' => 'nullable|in:0,1',
        ], [
            'accent_color.regex' => 'Die Akzentfarbe muss ein Hex-Farbwert sein, z. B. #2563EB.',
            'logo_height_header.*' => 'Die Banner-Höhe im Kopfbereich muss eine Zahl zwischen 16 und 96 sein.',
            'logo_height_login.*' => 'Die Banner-Höhe auf der Anmeldeseite muss eine Zahl zwischen 24 und 240 sein.',
            'login_background_interval.*' => 'Die Wechselzeit muss zwischen 3 und 600 Sekunden liegen.',
            'login_background_overlay.*' => 'Die Abdunklung muss zwischen 0 und 90 Prozent liegen.',
            'custom_css.max' => 'Das eigene CSS darf höchstens '.number_format(CustomCss::MAX_LENGTH, 0, ',', '.').' Zeichen lang sein.',
        ]);

        $data['maintenance_mode'] = $request->boolean('maintenance_mode') ? '1' : '0';
        $data['audit_forward_enabled'] = $request->boolean('audit_forward_enabled') ? '1' : '0';
        $data['audit_log_retention_days'] = (string) (int) ($data['audit_log_retention_days'] ?? 0);
        $data['audit_forward_port'] = (string) (int) ($data['audit_forward_port'] ?? 514);
        $data['audit_forward_protocol'] = $data['audit_forward_protocol'] ?? 'udp';

        $data['password_min_length'] = (string) (((int) ($data['password_min_length'] ?? 0)) ?: 10);
        $data['login_max_attempts'] = (string) (((int) ($data['login_max_attempts'] ?? 0)) ?: 5);
        $data['login_lockout_minutes'] = (string) (((int) ($data['login_lockout_minutes'] ?? 0)) ?: 1);
        $data['trusted_device_days'] = (string) (((int) ($data['trusted_device_days'] ?? 0)) ?: 120);

        foreach ([
            'password_require_mixed_case', 'password_require_number', 'password_require_symbol', 'password_check_pwned',
            'passkey_passwordless_local_enabled', 'passkey_passwordless_ad_enabled',
            'trusted_device_enabled', 'new_device_email_enabled',
        ] as $flag) {
            $data[$flag] = $request->boolean($flag) ? '1' : '0';
        }
        $data['mail_enabled'] = $request->boolean('mail_enabled') ? '1' : '0';
        // Ohne Angabe bleibt die Prüfung des Serverzertifikats an.
        $data['mail_verify_peer'] = ($data['mail_verify_peer'] ?? '1') === '0' ? '0' : '1';
        $data['mail_encryption'] = $data['mail_encryption'] ?? 'starttls';
        $data['mail_port'] = (string) (((int) ($data['mail_port'] ?? 0)) ?: ($data['mail_encryption'] === 'ssl' ? 465 : 587));

        // Passwort nur überschreiben, wenn ein neuer Wert eingegeben wurde.
        if (filled($request->input('mail_password'))) {
            SystemSetting::set('mail_password', Secret::encrypt($request->string('mail_password')));
        }
        unset($data['mail_password']);

        $data['accent_color'] = AccentPalette::normalize($data['accent_color'] ?? null) ?? '';
        $data['login_title_mode'] = $data['login_title_mode'] ?? 'default';
        $data['login_layout'] = $data['login_layout'] ?? 'centered';
        $data['login_background_mode'] = $data['login_background_mode'] ?? 'fixed';
        $data['login_background_interval'] = (string) (((int) ($data['login_background_interval'] ?? 0)) ?: LoginBackgrounds::DEFAULT_INTERVAL);
        $data['login_background_overlay'] = (string) (int) ($data['login_background_overlay'] ?? LoginBackgrounds::DEFAULT_OVERLAY);
        $data['custom_css'] = trim(str_replace("\r\n", "\n", (string) ($data['custom_css'] ?? '')));
        $data['custom_css_scope'] = $data['custom_css_scope'] ?? 'login';
        $data['header_title_mode'] = $data['header_title_mode'] ?? 'default';
        $data['brand_icon_mode'] = $data['brand_icon_mode'] ?? 'default';
        $data['brand_icon_shape'] = $data['brand_icon_shape'] ?? 'rounded';

        // Was ist wirklich anders als vorher? Das steht später in „Zuletzt geändert“.
        $changed = collect($data)
            ->filter(fn ($value, $key) => (string) SystemSetting::get($key) !== (string) ($value ?? ''))
            ->keys();
        if (filled($request->input('mail_password'))) {
            $changed->push('mail_password');
        }

        foreach ($data as $key => $value) {
            SystemSetting::set($key, (string) ($value ?? ''));
        }

        // Das CSS selbst nicht ins Protokoll schreiben (kann lang sein), nur ob es sich geändert hat.
        $audit = $data;
        $audit['custom_css'] = $data['custom_css'] === '' ? '' : '('.mb_strlen($data['custom_css']).' Zeichen)';
        $audit['changed'] = $changed->values()->all();
        AuditLog::record('admin.settings_updated', $request->user(), $audit);

        return back()->with('status', 'Einstellungen wurden gespeichert.');
    }

    /**
     * Schickt eine Testnachricht. Kommen die SMTP-Felder des Formulars mit,
     * werden genau diese Werte probiert, ohne dass vorher gespeichert sein
     * muss. Mit "Accept: application/json" kommt das Ergebnis als JSON zurück.
     */
    public function sendTestMail(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'test_email' => 'required|email',
            'mail_host' => 'nullable|string|max:255',
            'mail_port' => 'nullable|integer|min:1|max:65535',
            'mail_encryption' => 'nullable|in:starttls,ssl,none',
            'mail_username' => 'nullable|string|max:255',
            'mail_password' => 'nullable|string|max:255',
            'mail_from_address' => 'nullable|email|max:255',
            'mail_from_name' => 'nullable|string|max:255',
            'mail_verify_peer' => 'nullable|in:0,1',
        ], [
            'test_email.required' => 'Bitte eine Empfängeradresse für die Testnachricht angeben.',
            'test_email.email' => 'Die Empfängeradresse ist keine gültige E-Mail-Adresse.',
        ]);

        $draft = $request->filled('mail_host');
        $json = $request->expectsJson();

        $fail = function (string $message, ?string $hint = null) use ($json) {
            return $json
                ? response()->json(['ok' => false, 'message' => $message, 'hint' => $hint])
                : back()->with('error', $message.($hint ? ' '.$hint : ''));
        };

        if ($draft) {
            MailSettings::applyDraft($data);
        } elseif (! MailSettings::configured()) {
            return $fail('Bitte zuerst den SMTP-Zugang eintragen, „E-Mail-Versand aktiv“ setzen und speichern.');
        }

        try {
            $system = SystemSetting::get('system_name') ?: config('app.name');

            // sendNow: der Admin soll sofort sehen, ob der Versand klappt.
            Mail::to($data['test_email'])->sendNow(new SystemMail(
                subjectLine: "Testnachricht von {$system}",
                heading: 'Der E-Mail-Versand funktioniert',
                body: [
                    "Diese Nachricht wurde über die SMTP-Einstellungen von {$system} verschickt.",
                    'Wenn du sie erhalten hast, ist alles richtig eingerichtet.',
                ],
            ));
        } catch (\Throwable $e) {
            return $fail('Versand fehlgeschlagen: '.$e->getMessage(), MailErrorHints::explain($e->getMessage()));
        }

        AuditLog::record('admin.mail_test_sent', $request->user(), ['to' => $data['test_email']]);

        $message = 'Testnachricht an '.$data['test_email'].' gesendet.';

        return $json
            ? response()->json(['ok' => true, 'message' => $message])
            : back()->with('status', $message);
    }

    public function uploadLogo(Request $request): RedirectResponse
    {
        $this->guardAgainstOversizedUpload($request, 'logo');

        $request->validate(['logo' => 'required|image:allow_svg|mimes:png,jpg,jpeg,gif,webp,svg|max:5120'], [
            'logo.required' => 'Bitte eine Bilddatei für das Banner auswählen.',
            'logo.image' => 'Die Datei muss ein Bild sein (PNG, JPG, GIF, WebP oder SVG).',
            'logo.mimes' => 'Erlaubt sind PNG, JPG, GIF, WebP oder SVG.',
            'logo.max' => 'Das Banner darf höchstens 5 MB groß sein.',
        ]);

        $this->replaceBrandingFile('logo_path', $request->file('logo'), 'logo');

        AuditLog::record('admin.settings_updated', $request->user(), ['logo' => 'uploaded']);

        return back()->with('status', 'Banner wurde aktualisiert.');
    }

    public function deleteLogo(Request $request): RedirectResponse
    {
        $this->deleteBrandingFile('logo_path');

        AuditLog::record('admin.settings_updated', $request->user(), ['logo' => 'removed']);

        return back()->with('status', 'Banner wurde entfernt.');
    }

    public function uploadFavicon(Request $request): RedirectResponse
    {
        $this->guardAgainstOversizedUpload($request, 'favicon');

        $request->validate(['favicon' => 'required|file|mimes:png,jpg,jpeg,gif,webp,ico,bmp,svg|max:2048'], [
            'favicon.required' => 'Bitte eine Bilddatei für das Favicon auswählen.',
            'favicon.mimes' => 'Erlaubt sind PNG, JPG, GIF, WebP, BMP, ICO oder SVG.',
            'favicon.max' => 'Das Favicon darf höchstens 2 MB groß sein.',
        ]);

        $this->replaceBrandingFile('favicon_path', $request->file('favicon'), 'favicon');

        AuditLog::record('admin.settings_updated', $request->user(), ['favicon' => 'uploaded']);

        return back()->with('status', 'Favicon wurde aktualisiert.');
    }

    public function deleteFavicon(Request $request): RedirectResponse
    {
        $this->deleteBrandingFile('favicon_path');

        AuditLog::record('admin.settings_updated', $request->user(), ['favicon' => 'removed']);

        return back()->with('status', 'Favicon wurde entfernt.');
    }

    /** Lädt ein oder mehrere Hintergrundbilder hoch und hängt sie an die Liste an. */
    public function uploadLoginBackground(Request $request): RedirectResponse
    {
        $this->guardAgainstOversizedUpload($request, 'login_background');

        $files = array_values(array_filter(Arr::wrap($request->file('login_background'))));

        if ($files === []) {
            throw ValidationException::withMessages(['login_background' => 'Bitte eine Bilddatei für den Login-Hintergrund auswählen.']);
        }

        $free = LoginBackgrounds::MAX_IMAGES - count(LoginBackgrounds::paths());
        if (count($files) > $free) {
            throw ValidationException::withMessages(['login_background' => $free > 0
                ? 'Es sind höchstens '.LoginBackgrounds::MAX_IMAGES." Hintergrundbilder möglich. Es können noch {$free} hinzugefügt werden."
                : 'Es sind bereits '.LoginBackgrounds::MAX_IMAGES.' Hintergrundbilder hinterlegt. Bitte zuerst eines entfernen.']);
        }

        foreach ($files as $file) {
            Validator::make(['login_background' => $file], [
                'login_background' => 'required|image:allow_svg|mimes:png,jpg,jpeg,gif,webp,svg|max:8192',
            ], [
                'login_background.image' => 'Die Datei „'.$file->getClientOriginalName().'" muss ein Bild sein (PNG, JPG, GIF, WebP oder SVG).',
                'login_background.mimes' => 'Die Datei „'.$file->getClientOriginalName().'" hat kein erlaubtes Format (PNG, JPG, GIF, WebP oder SVG).',
                'login_background.max' => 'Die Datei „'.$file->getClientOriginalName().'" ist größer als 8 MB.',
            ])->validate();
        }

        foreach ($files as $file) {
            LoginBackgrounds::add(SvgSanitizer::storeImage($file, 'branding', 'login_background'));
        }

        AuditLog::record('admin.settings_updated', $request->user(), ['login_background' => 'uploaded', 'count' => count($files)]);

        return back()->with('status', count($files) === 1
            ? 'Hintergrundbild wurde hinzugefügt.'
            : count($files).' Hintergrundbilder wurden hinzugefügt.');
    }

    /** Entfernt alle Hintergrundbilder. */
    public function deleteLoginBackground(Request $request): RedirectResponse
    {
        LoginBackgrounds::removeAll();

        AuditLog::record('admin.settings_updated', $request->user(), ['login_background' => 'removed']);

        return back()->with('status', 'Alle Hintergrundbilder wurden entfernt.');
    }

    public function destroyLoginBackgroundImage(Request $request, string $file): RedirectResponse
    {
        abort_unless(LoginBackgrounds::remove($file), 404);

        AuditLog::record('admin.settings_updated', $request->user(), ['login_background' => 'image_removed']);

        return back()->with('status', 'Hintergrundbild wurde entfernt.');
    }

    public function promoteLoginBackgroundImage(Request $request, string $file): RedirectResponse
    {
        abort_unless(LoginBackgrounds::promote($file), 404);

        AuditLog::record('admin.settings_updated', $request->user(), ['login_background' => 'image_promoted']);

        return back()->with('status', 'Das Bild steht jetzt an erster Stelle.');
    }

    /**
     * PHP verwirft Uploads, die post_max_size/upload_max_filesize überschreiten,
     * bereits bevor Laravel sie sieht - $_FILES ist dann leer oder enthält nur
     * einen Fehlercode. Ohne diesen Check landet man bei der generischen (und
     * bislang englischen) "The :attribute field is required"-Meldung, die für
     * den Nutzer nicht erklärt, dass die Datei schlicht zu groß war.
     */
    private function guardAgainstOversizedUpload(Request $request, string $field): void
    {
        $uploaded = $request->file($field);

        foreach (array_filter(Arr::wrap($uploaded)) as $file) {
            $this->guardUploadedFile($file, $field);
        }

        if (! $uploaded && $request->server('CONTENT_LENGTH') > $this->postMaxSizeInBytes()) {
            throw ValidationException::withMessages([
                $field => 'Die Datei ist zu groß für diesen Server. Bitte eine kleinere Bilddatei verwenden.',
            ]);
        }
    }

    private function guardUploadedFile(UploadedFile $file, string $field): void
    {
        if (! $file->isValid()) {
            $reason = match ($file->getError()) {
                UPLOAD_ERR_INI_SIZE => 'Die Datei überschreitet das Server-Limit (upload_max_filesize).',
                UPLOAD_ERR_FORM_SIZE => 'Die Datei ist größer als im Formular erlaubt.',
                UPLOAD_ERR_PARTIAL => 'Der Upload wurde unterbrochen und ist unvollständig.',
                UPLOAD_ERR_NO_FILE => 'Es wurde keine Datei übertragen.',
                UPLOAD_ERR_NO_TMP_DIR => 'Auf dem Server fehlt ein temporäres Upload-Verzeichnis (upload_tmp_dir).',
                UPLOAD_ERR_CANT_WRITE => 'Der Server konnte die hochgeladene Datei nicht speichern (Schreibrechte im Temp-Verzeichnis).',
                UPLOAD_ERR_EXTENSION => 'Eine PHP-Erweiterung hat den Upload abgebrochen.',
                default => 'Der Upload ist fehlgeschlagen ('.$file->getErrorMessage().').',
            };

            throw ValidationException::withMessages([$field => $reason]);
        }
    }

    private function postMaxSizeInBytes(): int
    {
        return $this->phpIniSizeToBytes(ini_get('post_max_size') ?: '8M');
    }

    private function phpIniSizeToBytes(string $value): int
    {
        $value = trim($value);
        $unit = strtoupper(substr($value, -1));
        $number = (int) $value;

        return match ($unit) {
            'G' => $number * 1024 * 1024 * 1024,
            'M' => $number * 1024 * 1024,
            'K' => $number * 1024,
            default => (int) $value,
        };
    }

    private function replaceBrandingFile(string $settingKey, UploadedFile $file, string $field): void
    {
        $path = SvgSanitizer::storeImage($file, 'branding', $field);

        $existing = SystemSetting::get($settingKey);
        if ($existing) {
            Storage::disk('public')->delete($existing);
        }

        SystemSetting::set($settingKey, $path);
    }

    private function deleteBrandingFile(string $settingKey): void
    {
        $existing = SystemSetting::get($settingKey);
        if ($existing) {
            Storage::disk('public')->delete($existing);
        }

        SystemSetting::set($settingKey, '');
    }
}
