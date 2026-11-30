@extends('layouts.admin')

@section('admin-content')
<x-page-header
    title="Kerberos-Anmeldung"
    description="Windows-Benutzer melden sich im Firmennetz ohne Passwort an. Das System prüft das Kerberos-Ticket des Browsers selbst, ein Webserver-Modul (IIS, Apache) ist nicht nötig." />

@if (! $ssoEnabled)
    <x-alert type="warning">
        Die automatische Windows-Anmeldung ist in den
        <a href="{{ route('admin.settings.edit') }}" class="font-medium underline">Systemeinstellungen</a> ausgeschaltet.
        Kerberos wird so lange nicht benutzt.
    </x-alert>
@endif

@if ($error && $source)
    <x-alert type="danger">{{ $error }}</x-alert>
@elseif ($configured)
    <x-alert type="success">Kerberos ist eingerichtet. Mit dem Test unten siehst du, ob dein Browser sich damit ausweisen kann.</x-alert>
@else
    <x-alert type="info">Kerberos ist noch nicht eingerichtet. Lade unten ein Keytab hoch. Die Anleitung steht in <code>docs/KERBEROS.md</code>.</x-alert>
@endif

<div class="space-y-6">

    {{-- Keytab --}}
    <x-card title="Keytab" icon="key"
            description="Die Datei mit dem Schlüssel des Dienstkontos. Damit entschlüsselt das System die Tickets der Browser. Sie wird verschlüsselt gespeichert und nie wieder angezeigt.">
        @if ($summary !== [])
            <x-table :heads="['Dienst (SPN) und Realm', 'Verschlüsselung', 'Version', 'Verzeichnis']">
                <tbody class="divide-y divide-gray-100">
                    @foreach ($summary as $row)
                        <tr>
                            <td class="px-4 py-2"><code class="rounded bg-gray-100 px-1 py-0.5 text-xs">{{ $row['principal'] }}</code></td>
                            <td class="px-4 py-2 text-xs text-gray-600">{{ implode(', ', $row['etypes']) }}</td>
                            <td class="px-4 py-2 text-xs text-gray-600">{{ implode(', ', $row['kvnos']) }}</td>
                            <td class="px-4 py-2 text-sm">
                                @if ($realms[$row['realm']] ?? null)
                                    <x-badge color="green">{{ $realms[$row['realm']]->name }}</x-badge>
                                @else
                                    <x-badge color="amber">keins zugeordnet</x-badge>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-table>

            @if ($onlyLegacyKeys)
                <x-alert type="warning" class="mt-4">
                    Das Keytab enthält nur den veralteten Schlüsseltyp RC4. Das funktioniert, ist aber unsicher
                    und wird von neueren Windows-Versionen eingeschränkt. Erzeuge das Keytab mit
                    <code>/crypto AES256-SHA1</code> neu.
                </x-alert>
            @endif

            @if (collect($realms)->contains(null))
                <x-alert type="warning" class="mt-4">
                    Zu einem Realm gehört kein aktives Verzeichnis. Trage am Verzeichnis im Feld
                    <strong>Kerberos Realm</strong> den Realm aus der Tabelle ein (in Großbuchstaben, z. B. <code>FIRMA.LOCAL</code>).
                    Ohne Zuordnung wird niemand angemeldet.
                </x-alert>
            @endif
        @endif

        @if ($source === 'file')
            <p class="text-sm text-gray-600">
                Das Keytab kommt aus der Datei <code class="rounded bg-gray-100 px-1 py-0.5 text-xs">{{ $path }}</code>
                (Umgebungsvariable <code>KERBEROS_KEYTAB</code>). Zum Austauschen die Datei ersetzen.
            </p>
        @else
            <form method="POST" action="{{ route('admin.kerberos.upload') }}" enctype="multipart/form-data" class="mt-2 flex flex-wrap items-end gap-3">
                @csrf
                <div class="min-w-0 flex-1">
                    <x-input-label value="{{ $source === 'upload' ? 'Neues Keytab hochladen (ersetzt das bisherige)' : 'Keytab-Datei' }}" />
                    <input type="file" name="keytab" required
                           class="block w-full text-sm text-gray-600 file:mr-4 file:rounded-md file:border-0 file:bg-laravel-50 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-laravel-700 hover:file:bg-laravel-100">
                    @error('keytab') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <x-button type="submit">Hochladen</x-button>
            </form>

            @if ($source === 'upload')
                <div class="mt-4">
                    <x-confirm-form :action="route('admin.kerberos.destroy')" method="DELETE"
                                    title="Keytab entfernen"
                                    message="Die Kerberos-Anmeldung ist danach aus. Benutzer melden sich wieder mit Passwort an."
                                    label="Keytab entfernen" />
                </div>
            @endif
        @endif
    </x-card>

    {{-- Test --}}
    <x-card title="Anmeldung testen" icon="check"
            description="Dein Browser schickt sein Ticket, das System sagt, wen es erkennt. Du wirst dabei nicht neu angemeldet.">
        <div x-data="kerberosProbe()">
            <x-button type="button" x-bind:disabled="running" @click="run()">
                <span x-text="running ? 'Teste …' : 'Jetzt testen'"></span>
            </x-button>

            <div x-show="result" x-cloak class="mt-4 rounded-md border px-4 py-3 text-sm"
                 :class="result && result.ok && !result.message ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : (result && result.ok ? 'border-amber-200 bg-amber-50 text-amber-800' : 'border-red-200 bg-red-50 text-red-800')">
                <template x-if="result && result.ok">
                    <div class="space-y-1">
                        <p class="font-medium" x-text="result.message ? 'Ticket gültig, aber noch nicht alles passt' : 'Das hat geklappt'"></p>
                        <p>Erkannter Benutzer: <code x-text="result.principal"></code></p>
                        <p>Dienst im Ticket: <code x-text="result.service"></code> (<span x-text="result.encryption"></span>)</p>
                        <p x-show="result.directory">Verzeichnis: <span x-text="result.directory"></span></p>
                        <p x-show="result.user">Benutzer im Verzeichnis: <span x-text="result.user"></span></p>
                        <p x-show="result.message" x-text="result.message"></p>
                    </div>
                </template>
                <template x-if="result && !result.ok">
                    <div class="space-y-1">
                        <p class="font-medium">Das hat nicht geklappt</p>
                        <p x-text="result.message"></p>
                    </div>
                </template>
            </div>
        </div>
    </x-card>

    {{-- Was eintragen --}}
    <x-card title="Das brauchst du" icon="info"
            description="Kurzfassung der Einrichtung. Die vollständige Anleitung mit allen Befehlen steht in docs/KERBEROS.md.">
        <x-dl :rows="[
            'Dienstkonto in Active Directory' => 'Ein eigenes Konto, z. B. svc-auth, mit aktiviertem AES256 (Kontooption „Dieses Konto unterstützt Kerberos-AES-256-Bit-Verschlüsselung“)',
            'SPN (am Dienstkonto)' => 'HTTP/'.$host,
            'Keytab erzeugen (auf einem Domain Controller)' => 'ktpass /princ HTTP/'.$host.'@REALM /mapuser DOMAIN\\svc-auth /crypto AES256-SHA1 /ptype KRB5_NT_PRINCIPAL /pass * /out auth.keytab',
            'Kerberos Realm am Verzeichnis' => 'Der Domainname in Großbuchstaben, z. B. FIRMA.LOCAL',
            'Adresse im Browser' => 'https://'.$host.' (genau dieser Name, keine IP-Adresse)',
            'Browser' => 'Seite zur lokalen Intranetzone hinzufügen oder per Richtlinie „AuthServerAllowlist“ freigeben',
        ]" />
        @if ($directories->isNotEmpty())
            <p class="mt-3 text-xs text-gray-500">
                Aktive Verzeichnisse und ihr Realm:
                @foreach ($directories as $directory)
                    <a href="{{ route('admin.directories.edit', $directory) }}" class="underline">{{ $directory->name }}</a>
                    ({{ $directory->kerberos_realm ?: ($directory->realm ?: ($directory->domain ?: 'kein Realm')) }}){{ ! $loop->last ? ',' : '' }}
                @endforeach
            </p>
        @endif
    </x-card>

    {{-- Veraltet --}}
    <x-card title="Veraltet: NTLM-Endpunkt" icon="shield-check"
            description="Das alte Verfahren (/auth/negotiate) prüft den gemeldeten Windows-Namen nicht gegen den Domain Controller. Es wird in einer späteren Version abgeschaltet.">
        <form method="POST" action="{{ route('admin.kerberos.legacy') }}" class="space-y-3">
            @csrf
            @method('PUT')
            <label class="flex cursor-pointer items-start gap-3">
                <input type="hidden" name="ntlm_legacy_enabled" value="0">
                <x-checkbox name="ntlm_legacy_enabled" value="1" class="mt-0.5" :checked="$ntlmEnabled" />
                <span>
                    <span class="text-sm font-medium text-gray-900">Alten NTLM-Endpunkt weiter erlauben</span>
                    <span class="mt-1 block text-xs leading-relaxed text-gray-500">
                        Ein Angreifer im Netz kann sich mit diesem Verfahren als beliebiger Benutzer ausgeben.
                        Schalte es ab, sobald Kerberos läuft. Danach erscheint bei Problemen einfach die normale Anmeldeseite.
                        Anmeldungen darüber stehen im Audit-Log mit der Methode <code>windows_sso_ntlm</code>.
                    </span>
                </span>
            </label>
            <x-button type="submit" variant="secondary" size="sm">Speichern</x-button>
        </form>
    </x-card>
</div>

<script>
    function kerberosProbe() {
        return {
            running: false,
            result: null,
            run() {
                this.running = true;
                this.result = null;
                fetch(@json(route('admin.kerberos.probe')), {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                }).then((res) => {
                    if (res.status === 401) {
                        return { ok: false, message: 'Der Browser hat kein Kerberos-Ticket geschickt. Der Server ist für den Test nicht in der Intranetzone oder per Richtlinie freigegeben, der Name stimmt nicht mit dem SPN überein, oder dieser PC ist nicht in der Domäne angemeldet.' };
                    }
                    return res.json();
                }).then((data) => {
                    this.result = data;
                }).catch(() => {
                    this.result = { ok: false, message: 'Der Test konnte nicht ausgeführt werden.' };
                }).finally(() => {
                    this.running = false;
                });
            },
        };
    }
</script>
@endsection
