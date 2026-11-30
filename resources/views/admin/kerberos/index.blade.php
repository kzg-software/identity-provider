@extends('layouts.admin')

@php
    $allRealmsMatched = $configured && ! collect($realms)->contains(null);
    $tested = $setup['probeOkAt'] !== null;
    $host = $setup['host'];

    // Der Einrichtungsassistent. Die Befehle sind mit den Werten dieses Systems vorbelegt.
    $steps = [
        [
            'title' => 'Dienstkonto anlegen',
            'text' => 'Ein eigenes Konto nur für dieses System, ohne besondere Rechte. Auf einem Domain Controller in PowerShell. Das Kennwort sollte lang und zufällig sein (mindestens 25 Zeichen), du brauchst es in Schritt 3.',
            'code' => 'New-ADUser -Name "svc-auth" -SamAccountName "svc-auth" -UserPrincipalName "svc-auth@'.$setup['domain'].'" -AccountPassword (Read-Host -AsSecureString "Kennwort für svc-auth") -Enabled $true -PasswordNeverExpires $true -CannotChangePassword $true -KerberosEncryptionType AES128,AES256',
            'note' => 'Lehnt Windows das Kennwort ab, legt es das Konto trotzdem an (deaktiviert, ohne Kennwort). Dann nicht neu anlegen, sondern fertigstellen: Set-ADAccountPassword -Identity svc-auth -Reset und Set-ADUser svc-auth -Enabled $true.',
            'done' => $configured,
        ],
        [
            'title' => 'SPN registrieren',
            'text' => 'Der SPN sagt dem Domain Controller, welches Konto diesen Server betreibt. Er muss genau dem Namen entsprechen, den Benutzer im Browser aufrufen, und darf nur an einem Konto hängen.',
            'code' => 'setspn -S HTTP/'.$host.' '.$setup['netbios'].'\\svc-auth'."\n".'setspn -Q HTTP/'.$host,
            'note' => 'Meldet setspn „Doppelter SPN“, hängt er schon an einem anderen Konto. Dort entfernen (setspn -D) oder dieses Konto weiterverwenden.',
            'done' => $configured,
        ],
        [
            'title' => 'Keytab erzeugen',
            'text' => 'Die Datei mit dem Schlüssel des Dienstkontos. In PowerShell auf dem Domain Controller, beide Zeilen einzeln ausführen. Bei „Type the password“ dasselbe Kennwort wie in Schritt 1 eingeben.',
            'code' => 'mkdir C:\\temp -ErrorAction SilentlyContinue'."\n".'ktpass /princ svc-auth@'.$setup['realm'].' /mapuser '.$setup['netbios'].'\\svc-auth /crypto AES256-SHA1 /ptype KRB5_NT_PRINCIPAL /pass * /out C:\\temp\\auth.keytab',
            'note' => 'ktpass gibt den Schlüssel im Klartext in der Konsole aus. Diese Ausgabe nicht weitergeben. Die Datei ist so geheim wie ein Kennwort und gehört nach dem Hochladen gelöscht.',
            'done' => $configured,
        ],
        [
            'title' => 'Keytab hochladen',
            'text' => 'Weiter unten bei „Keytab“ die Datei auswählen und hochladen. Sie wird verschlüsselt gespeichert.',
            'link' => ['#keytab', 'Zum Keytab'],
            'done' => $configured,
        ],
        [
            'title' => 'Kerberos Realm am Verzeichnis eintragen',
            'text' => 'Jede Anmeldung wird über den Realm im Ticket einem Verzeichnis zugeordnet. Trage am Verzeichnis im Feld „Kerberos Realm“ ein: '.$setup['realm'].' (Großbuchstaben).',
            'link' => [route('admin.directories.index'), 'Zu den Verzeichnissen'],
            'done' => $allRealmsMatched,
        ],
        [
            'title' => 'Browser vorbereiten',
            'text' => 'Der Server muss bei den Clients zur Zone „Lokales Intranet“ gehören (Gruppenrichtlinie „Liste der Site-zu-Zonen-Zuweisungen“, Wert https://'.$host.', Zone 1). Auf einem Client prüfen, ob Windows ein Ticket ausstellt:',
            'code' => 'klist purge'."\n".'klist get HTTP/'.$host,
            'note' => 'Kommt bei klist ein Fehler, liegt es am SPN oder am DNS-Namen (muss ein A-Eintrag sein, kein CNAME). Den Server immer mit genau diesem Namen aufrufen, nicht per IP.',
            'done' => $tested,
        ],
        [
            'title' => 'Testen',
            'text' => 'Weiter unten auf „Jetzt testen“ klicken. Das System zeigt, wen es erkennt. Danach auf der Anmeldeseite prüfen, ob die automatische Anmeldung klappt.',
            'link' => ['#test', 'Zum Test'],
            'done' => $tested,
        ],
    ];
    $stepsDone = collect($steps)->where('done', true)->count();
@endphp

@section('admin-content')
<x-page-header
    title="Windows-Anmeldung"
    description="Windows-Benutzer melden sich im Firmennetz ohne Passwort an. Hier siehst du alle Verfahren, richtest Kerberos ein und testest es." />

@if ($error && $source)
    <x-alert type="danger">{{ $error }}</x-alert>
@endif

<div class="space-y-6">

    {{-- Verfahren im Überblick --}}
    <x-card title="Verfahren im Überblick" icon="shield-check"
            description="Es gibt zwei Wege, Windows-Benutzer anzumelden. Der alte NTLM-Weg läuft noch mit und wird entfernt.">
        <x-table :heads="['Verfahren', 'Zustand', 'Was es macht']">
            <tbody class="divide-y divide-gray-100">
                <tr>
                    <td class="px-4 py-3 align-top">
                        <div class="font-medium text-gray-900">1. Kerberos</div>
                        <x-badge color="green" class="mt-1">empfohlen</x-badge>
                    </td>
                    <td class="px-4 py-3 align-top">
                        @if ($error && $source)
                            <x-badge color="red">Fehler</x-badge>
                        @elseif ($configured)
                            <x-badge color="green">eingerichtet</x-badge>
                        @else
                            <x-badge>nicht eingerichtet</x-badge>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-sm text-gray-600">
                        Das System prüft das Ticket des Browsers selbst. Braucht ein Dienstkonto, einen SPN und ein Keytab,
                        aber kein Webserver-Modul. Anleitung unten und in <code>docs/KERBEROS.md</code>.
                    </td>
                </tr>
                <tr>
                    <td class="px-4 py-3 align-top">
                        <div class="font-medium text-gray-900">2. Webserver</div>
                        <span class="text-xs text-gray-500">IIS oder Apache</span>
                    </td>
                    <td class="px-4 py-3 align-top">
                        @if ($webserverUser)
                            <x-badge color="green">erkannt</x-badge>
                        @else
                            <x-badge>nicht erkannt</x-badge>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-sm text-gray-600">
                        Der Webserver prüft das Ticket und meldet den Benutzer als <code>REMOTE_USER</code>. Wird automatisch
                        genutzt, wenn er einen Benutzer liefert, und hat dann Vorrang. Nötig nur, wenn du Kerberos nicht
                        direkt im System laufen lassen willst (<code>docs/KERBEROS.md</code>, Abschnitt „Alternative: Webserver“).
                        @if ($webserverUser)
                            Für diese Seite meldet der Webserver: <code>{{ $webserverUser }}</code>.
                        @endif
                    </td>
                </tr>
                <tr>
                    <td class="px-4 py-3 align-top">
                        <div class="font-medium text-gray-900">NTLM</div>
                        <x-badge color="amber" class="mt-1">veraltet</x-badge>
                    </td>
                    <td class="px-4 py-3 align-top">
                        @if ($ntlmEnabled)
                            <x-badge color="amber">an</x-badge>
                        @else
                            <x-badge color="green">aus</x-badge>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-sm text-gray-600">
                        Der alte Endpunkt <code>/auth/negotiate</code> prüft den gemeldeten Namen nicht gegen den Domain Controller.
                        Ein Angreifer im Netz kann sich damit als beliebiger Benutzer ausgeben. Schalte ihn ab, sobald Kerberos läuft.
                        Er wird in einer späteren Version entfernt.
                    </td>
                </tr>
            </tbody>
        </x-table>

        <form method="POST" action="{{ route('admin.kerberos.settings') }}" class="mt-5 space-y-4 border-t border-gray-100 pt-5">
            @csrf
            @method('PUT')

            <label class="flex cursor-pointer items-start gap-3">
                <input type="hidden" name="windows_sso_enabled" value="0">
                <x-checkbox name="windows_sso_enabled" value="1" class="mt-0.5" :checked="$ssoEnabled" />
                <span>
                    <span class="text-sm font-medium text-gray-900">Automatische Windows-Anmeldung aktiv</span>
                    <span class="mt-1 block text-xs leading-relaxed text-gray-500">
                        Gesamtschalter für alle Verfahren. Ist er aus, erscheint für alle die normale Anmeldeseite
                        und es gibt auch keinen Windows-Button.
                    </span>
                </span>
            </label>

            <label class="flex cursor-pointer items-start gap-3">
                <input type="hidden" name="windows_login_button_enabled" value="0">
                <x-checkbox name="windows_login_button_enabled" value="1" class="mt-0.5" :checked="$buttonEnabled" />
                <span>
                    <span class="text-sm font-medium text-gray-900">Button „Mit Windows anmelden“ auf der Anmeldeseite</span>
                    <span class="mt-1 block text-xs leading-relaxed text-gray-500">
                        Erscheint, wenn die automatische Anmeldung nicht klappt oder man sich gerade abgemeldet hat.
                        Ein Klick versucht die Windows-Anmeldung erneut. Nur sichtbar, wenn die Windows-Anmeldung aktiv ist
                        und ein Verfahren bereitsteht.
                    </span>
                </span>
            </label>

            <label class="flex cursor-pointer items-start gap-3">
                <input type="hidden" name="ntlm_legacy_enabled" value="0">
                <x-checkbox name="ntlm_legacy_enabled" value="1" class="mt-0.5" :checked="$ntlmEnabled" />
                <span>
                    <span class="text-sm font-medium text-gray-900">Alten NTLM-Endpunkt weiter erlauben <x-badge color="amber">veraltet</x-badge></span>
                    <span class="mt-1 block text-xs leading-relaxed text-gray-500">
                        Anmeldungen darüber stehen im Audit-Log mit der Methode <code>windows_sso_ntlm</code>.
                    </span>
                </span>
            </label>

            <div>
                <x-input-label>Windows-Anmeldung nur aus diesen Netzen anbieten
                    <x-field-info example="10.0.0.0/8, 192.168.1.0/24">
                        IP-Adressen oder Netze in CIDR-Schreibweise (IPv4 und IPv6), eins pro Zeile oder durch Komma getrennt.
                        Leer lassen, dann wird die Windows-Anmeldung überall angeboten. Von anderen Adressen aus gibt es keinen
                        stillen Versuch und keinen Windows-Button, dort melden sich Benutzer gleich mit Passwort oder Passkey an.
                        Das gilt für alle Verfahren. Hinter einem Reverse Proxy muss TRUSTED_PROXIES gesetzt sein, sonst sieht das
                        System nur die Adresse des Proxys.
                    </x-field-info>
                </x-input-label>
                <x-textarea name="windows_sso_networks" rows="3" placeholder="10.0.0.0/8&#10;192.168.1.0/24">{{ old('windows_sso_networks', $networks) }}</x-textarea>
                <p class="mt-1 text-xs text-gray-500">
                    Deine Adresse laut System: <code>{{ $clientIp }}</code>
                    @if ($networks === '')
                        (keine Einschränkung).
                    @elseif ($clientInNetwork)
                        <x-badge color="green">liegt in den eingetragenen Netzen</x-badge>
                    @else
                        <x-badge color="amber">liegt außerhalb</x-badge> Von hier würde die Windows-Anmeldung nicht angeboten.
                    @endif
                </p>
            </div>

            <x-button type="submit" size="sm">Speichern</x-button>
        </form>
    </x-card>

    {{-- Einrichtungsassistent --}}
    @if ($introHidden)
        <div class="flex items-center justify-between rounded-md border border-gray-200 bg-white px-4 py-3 text-sm text-gray-600">
            <span>Die Einrichtungsanleitung ist ausgeblendet.</span>
            <form method="POST" action="{{ route('admin.kerberos.intro') }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="hidden" value="0">
                <x-button type="submit" variant="secondary" size="sm">Einrichtungsanleitung anzeigen</x-button>
            </form>
        </div>
    @else
        <x-card title="Kerberos einrichten" icon="info"
                description="In {{ count($steps) }} Schritten zur Anmeldung ohne Passwort. Die Befehle sind mit den Werten dieses Systems vorbelegt. Erledigte Schritte erkennt das System selbst ({{ $stepsDone }} von {{ count($steps) }})."
                id="einrichtung">
            <ol class="space-y-5">
                @foreach ($steps as $i => $step)
                    <li class="flex gap-3">
                        <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold
                                     {{ $step['done'] ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-600' }}">
                            @if ($step['done'])
                                <x-icon name="check" class="h-3.5 w-3.5" />
                            @else
                                {{ $i + 1 }}
                            @endif
                        </span>
                        <div class="min-w-0 flex-1 space-y-2">
                            <h4 class="text-sm font-semibold text-gray-900">{{ $step['title'] }}</h4>
                            <p class="text-sm text-gray-600">{{ $step['text'] }}</p>
                            @isset($step['code'])
                                <x-copy-code :code="$step['code']" />
                            @endisset
                            @isset($step['note'])
                                <p class="text-xs text-gray-500">{{ $step['note'] }}</p>
                            @endisset
                            @isset($step['link'])
                                <a href="{{ $step['link'][0] }}" class="text-sm font-medium text-laravel-600 underline">{{ $step['link'][1] }}</a>
                            @endisset
                        </div>
                    </li>
                @endforeach
            </ol>

            <div class="mt-6 flex items-center justify-between border-t border-gray-100 pt-4 text-xs text-gray-500">
                <span>Mehr dazu, auch Fehlersuche: <code>docs/KERBEROS.md</code></span>
                <form method="POST" action="{{ route('admin.kerberos.intro') }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="hidden" value="1">
                    <x-button type="submit" variant="secondary" size="sm">Ausblenden</x-button>
                </form>
            </div>
        </x-card>
    @endif

    {{-- Keytab --}}
    <x-card title="Keytab" icon="key" id="keytab"
            description="Die Datei mit dem Schlüssel des Dienstkontos. Damit entschlüsselt das System die Tickets der Browser. Sie wird verschlüsselt gespeichert und nie wieder angezeigt.">
        @if ($summary !== [])
            <x-table :heads="['Konto oder Dienst und Realm', 'Verschlüsselung', 'Version', 'Verzeichnis']">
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
    <x-card title="Anmeldung testen" icon="check" id="test"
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

            @if ($okAt = $setup['probeOkAt'])
                <p class="mt-3 text-xs text-gray-500">Letzter erfolgreicher Test: {{ $okAt->timezone(config('app.timezone'))->format('d.m.Y H:i') }}</p>
            @endif
        </div>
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
