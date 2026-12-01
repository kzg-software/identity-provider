@extends('layouts.admin')

@php
    $allRealmsMatched = $configured && ! collect($realms)->contains(null);
    $tested = $setup['probeOkAt'] !== null;
    $host = $setup['host'];
    $hasError = $error && $source;

    // Der Einrichtungsassistent. Die Befehle sind mit den Werten dieses Systems vorbelegt.
    $steps = [
        [
            'short' => 'Dienstkonto',
            'title' => 'Dienstkonto anlegen',
            'text' => 'Ein eigenes Konto nur für dieses System, ohne besondere Rechte. In PowerShell auf einem Domain Controller. Das Kennwort sollte lang und zufällig sein (mindestens 25 Zeichen). Du brauchst es in Schritt 3 noch einmal.',
            'code' => 'New-ADUser -Name "svc-auth" -SamAccountName "svc-auth" -UserPrincipalName "svc-auth@'.$setup['domain'].'" -AccountPassword (Read-Host -AsSecureString "Kennwort für svc-auth") -Enabled $true -PasswordNeverExpires $true -CannotChangePassword $true -KerberosEncryptionType AES128,AES256',
            'note' => 'Lehnt Windows das Kennwort ab, legt es das Konto trotzdem an (deaktiviert, ohne Kennwort). Dann nicht neu anlegen, sondern fertigstellen: Set-ADAccountPassword -Identity svc-auth -Reset und Set-ADUser svc-auth -Enabled $true.',
            'done' => $configured,
        ],
        [
            'short' => 'SPN',
            'title' => 'SPN registrieren',
            'text' => 'Der SPN sagt dem Domain Controller, welches Konto diesen Server betreibt. Er muss genau dem Namen entsprechen, den Benutzer im Browser aufrufen, und darf nur an einem Konto hängen.',
            'code' => 'setspn -S HTTP/'.$host.' '.$setup['netbios'].'\\svc-auth'."\n".'setspn -Q HTTP/'.$host,
            'note' => 'Meldet setspn „Doppelter SPN“, hängt er schon an einem anderen Konto. Dort entfernen (setspn -D) oder dieses Konto weiterverwenden.',
            'done' => $configured,
        ],
        [
            'short' => 'Keytab erzeugen',
            'title' => 'Keytab erzeugen',
            'text' => 'Die Datei mit dem Schlüssel des Dienstkontos. Beide Zeilen einzeln auf dem Domain Controller ausführen. Bei „Type the password“ dasselbe Kennwort wie in Schritt 1 eingeben.',
            'code' => 'mkdir C:\\temp -ErrorAction SilentlyContinue'."\n".'ktpass /princ svc-auth@'.$setup['realm'].' /mapuser '.$setup['netbios'].'\\svc-auth /crypto AES256-SHA1 /ptype KRB5_NT_PRINCIPAL /pass * /out C:\\temp\\auth.keytab',
            'note' => 'Die Datei ist so geheim wie ein Kennwort. Nach dem Hochladen löschen, und die Ausgabe von ktpass nicht weitergeben.',
            'done' => $configured,
        ],
        [
            'type' => 'keytab',
            'short' => 'Hochladen',
            'title' => 'Keytab hochladen',
            'text' => 'Die Datei wird verschlüsselt gespeichert und nie wieder angezeigt.',
            'done' => $configured,
        ],
        [
            'type' => 'realm',
            'short' => 'Verzeichnis',
            'title' => 'Realm dem Verzeichnis zuordnen',
            'text' => 'Jede Anmeldung wird über den Realm im Ticket einem Verzeichnis zugeordnet. Trage am Verzeichnis im Feld „Kerberos Realm“ ein: '.$setup['realm'].' (Großbuchstaben).',
            'done' => $allRealmsMatched,
        ],
        [
            'short' => 'Browser',
            'title' => 'Browser vorbereiten',
            'text' => 'Der Server muss bei den Clients zur Zone „Lokales Intranet“ gehören (Gruppenrichtlinie „Liste der Site-zu-Zonen-Zuweisungen“, Wert https://'.$host.', Zone 1). Auf einem Client prüfen, ob Windows ein Ticket ausstellt:',
            'code' => 'klist purge'."\n".'klist get HTTP/'.$host,
            'note' => 'Kommt bei klist ein Fehler, liegt es am SPN oder am DNS-Namen (muss ein A-Eintrag sein, kein CNAME). Den Server immer mit genau diesem Namen aufrufen, nicht per IP.',
            'done' => $tested,
        ],
        [
            'type' => 'test',
            'short' => 'Test',
            'title' => 'Anmeldung testen',
            'text' => 'Dein Browser schickt sein Ticket, das System sagt, wen es erkennt. Du wirst dabei nicht neu angemeldet.',
            'done' => $tested,
        ],
    ];
    $total = count($steps);
    $stepsDone = collect($steps)->where('done', true)->count();
    $allDone = $stepsDone === $total;
    $firstOpen = collect($steps)->search(fn ($s) => ! $s['done']);
    $firstOpen = $firstOpen === false ? 0 : $firstOpen;

    // Eine Zeile Zustand oben
    if ($hasError) {
        [$tone, $headline, $sub] = ['red', 'Das Keytab lässt sich nicht lesen', 'Siehe Meldung oben. Schritt „Hochladen“ ersetzt es.'];
    } elseif (! $configured) {
        [$tone, $headline, $sub] = ['gray', 'Noch nicht eingerichtet', $stepsDone.' von '.$total.' Schritten erledigt. Die Anleitung unten führt dich durch.'];
    } elseif (! $allRealmsMatched) {
        [$tone, $headline, $sub] = ['amber', 'Fast fertig', 'Das Keytab ist da, aber ein Realm gehört noch zu keinem Verzeichnis.'];
    } elseif (! $tested) {
        [$tone, $headline, $sub] = ['amber', 'Eingerichtet, noch nicht getestet', 'Teste die Anmeldung einmal, bevor sich Benutzer darauf verlassen.'];
    } elseif (! $ssoEnabled) {
        [$tone, $headline, $sub] = ['amber', 'Eingerichtet, aber ausgeschaltet', 'Der Schalter „Automatische Windows-Anmeldung“ unten ist aus.'];
    } else {
        [$tone, $headline, $sub] = ['green', 'Windows-Anmeldung läuft', 'Benutzer im Firmennetz melden sich ohne Passwort an.'];
    }
    $toneClasses = [
        'green' => 'bg-emerald-100 text-emerald-700',
        'amber' => 'bg-amber-100 text-amber-700',
        'red' => 'bg-red-100 text-red-700',
        'gray' => 'bg-gray-100 text-gray-500',
    ][$tone];
    $toneIcon = ['green' => 'check', 'amber' => 'warning', 'red' => 'warning', 'gray' => 'shield-check'][$tone];
@endphp

@section('admin-content')
<x-page-header
    title="Windows-Anmeldung"
    description="Benutzer am Firmen-PC melden sich ohne Passwort an. Das System erkennt sie am Kerberos-Ticket des Browsers." />

@if ($hasError)
    <x-alert type="danger">{{ $error }}</x-alert>
@endif

<div class="space-y-6"
     x-data="{ open: {{ $allDone ? 'false' : 'true' }}, step: {{ $firstOpen }}, total: {{ $total }},
               goto(i) { this.open = true; this.step = i; this.$nextTick(() => document.getElementById('einrichtung').scrollIntoView({ behavior: 'smooth', block: 'start' })); } }">

    {{-- Zustand --}}
    <div class="rounded-lg border border-gray-200 bg-white p-5">
        <div class="flex flex-wrap items-center gap-4">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full {{ $toneClasses }}">
                <x-icon :name="$toneIcon" class="h-5 w-5" />
            </span>
            <div class="min-w-0 flex-1">
                <h2 class="text-base font-semibold text-gray-900">{{ $headline }}</h2>
                <p class="text-sm text-gray-500">{{ $sub }}</p>
            </div>
            @if ($configured && $allRealmsMatched)
                <x-button type="button" variant="secondary" size="sm" @click="goto({{ $total - 1 }})">Jetzt testen</x-button>
            @else
                <x-button type="button" size="sm" @click="goto({{ $firstOpen }})">{{ $stepsDone > 0 ? 'Einrichtung fortsetzen' : 'Einrichtung starten' }}</x-button>
            @endif
        </div>

        <dl class="mt-5 grid gap-4 border-t border-gray-100 pt-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <dt class="text-xs text-gray-500">Kerberos <x-badge color="green" class="ml-1">empfohlen</x-badge></dt>
                <dd class="mt-1">
                    @if ($hasError)
                        <x-badge color="red">Fehler</x-badge>
                    @elseif ($configured)
                        <x-badge color="green">eingerichtet</x-badge>
                    @else
                        <x-badge>nicht eingerichtet</x-badge>
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500">Webserver (IIS oder Apache)</dt>
                <dd class="mt-1">
                    @if ($webserverUser)
                        <x-badge color="green">erkannt</x-badge>
                        <span class="mt-1 block text-xs text-gray-500">Für diese Seite meldet der Webserver: <code>{{ $webserverUser }}</code></span>
                    @else
                        <x-badge>nicht erkannt</x-badge>
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500">NTLM <x-badge color="amber" class="ml-1">veraltet</x-badge></dt>
                <dd class="mt-1">
                    @if ($ntlmEnabled)
                        <x-badge color="amber">an</x-badge>
                    @else
                        <x-badge color="green">aus</x-badge>
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500">Letzter erfolgreicher Test</dt>
                <dd class="mt-1 text-gray-900">
                    @if ($okAt = $setup['probeOkAt'])
                        {{ $okAt->timezone(config('app.timezone'))->format('d.m.Y H:i') }}
                    @else
                        <span class="text-gray-500">noch nie</span>
                    @endif
                </dd>
            </div>
        </dl>
    </div>

    {{-- Einrichtung als Schritt-für-Schritt --}}
    <x-card id="einrichtung" :padding="false">
        <div class="flex flex-wrap items-center gap-3 px-5 py-4">
            <div class="min-w-0 flex-1">
                <h3 class="text-sm font-semibold text-gray-900">Kerberos einrichten</h3>
                <p class="mt-0.5 text-sm text-gray-500">
                    @if ($allDone)
                        Alle {{ $total }} Schritte sind erledigt. Zum Ändern einen Schritt öffnen, zum Beispiel für ein neues Keytab.
                    @else
                        {{ $stepsDone }} von {{ $total }} Schritten erledigt. Das System erkennt Erledigtes selbst.
                    @endif
                </p>
            </div>
            <button type="button" @click="open = ! open" class="rounded-md border border-gray-200 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">
                <span x-text="open ? 'Zuklappen' : 'Anzeigen und ändern'"></span>
            </button>
        </div>

        <div x-show="open" x-cloak class="border-t border-gray-200">
            {{-- Schrittleiste --}}
            <ol class="flex flex-wrap gap-x-1 gap-y-2 border-b border-gray-100 px-5 py-4">
                @foreach ($steps as $i => $s)
                    <li>
                        <button type="button" @click="step = {{ $i }}"
                                class="flex items-center gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-gray-50"
                                :class="step === {{ $i }} ? 'bg-gray-100 font-semibold text-gray-900' : 'text-gray-600'">
                            <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px] font-semibold {{ $s['done'] ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-200 text-gray-600' }}">
                                @if ($s['done'])
                                    <x-icon name="check" class="h-3 w-3" />
                                @else
                                    {{ $i + 1 }}
                                @endif
                            </span>
                            <span>{{ $s['short'] }}</span>
                        </button>
                    </li>
                @endforeach
            </ol>

            {{-- Aktueller Schritt --}}
            <div class="px-5 py-5">
                @foreach ($steps as $i => $s)
                    <section x-show="step === {{ $i }}" x-cloak class="space-y-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <h4 class="text-sm font-semibold text-gray-900">Schritt {{ $i + 1 }}: {{ $s['title'] }}</h4>
                            @if ($s['done'])
                                <x-badge color="green">erledigt</x-badge>
                            @endif
                        </div>
                        <p class="max-w-3xl text-sm text-gray-600">{{ $s['text'] }}</p>

                        @isset($s['code'])
                            <x-copy-code :code="$s['code']" />
                        @endisset

                        @isset($s['note'])
                            <details class="text-xs text-gray-500">
                                <summary class="cursor-pointer select-none font-medium text-gray-600">Wenn etwas nicht klappt</summary>
                                <p class="mt-1 max-w-3xl leading-relaxed">{{ $s['note'] }}</p>
                            </details>
                        @endisset

                        @if (($s['type'] ?? null) === 'keytab')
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
                                    <x-alert type="warning">
                                        Das Keytab enthält nur den veralteten Schlüsseltyp RC4. Das funktioniert, ist aber unsicher.
                                        Erzeuge es mit <code>/crypto AES256-SHA1</code> neu.
                                    </x-alert>
                                @endif
                            @endif

                            @if ($source === 'file')
                                <p class="text-sm text-gray-600">
                                    Das Keytab kommt aus der Datei <code class="rounded bg-gray-100 px-1 py-0.5 text-xs">{{ $path }}</code>
                                    (Umgebungsvariable <code>KERBEROS_KEYTAB</code>). Zum Austauschen die Datei ersetzen.
                                </p>
                            @else
                                <form method="POST" action="{{ route('admin.kerberos.upload') }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3">
                                    @csrf
                                    <div class="min-w-0 flex-1">
                                        <x-input-label value="{{ $source === 'upload' ? 'Neues Keytab (ersetzt das bisherige)' : 'Keytab-Datei' }}" />
                                        <input type="file" name="keytab" required
                                               class="block w-full text-sm text-gray-600 file:mr-4 file:rounded-md file:border-0 file:bg-laravel-50 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-laravel-700 hover:file:bg-laravel-100">
                                        @error('keytab') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                                    </div>
                                    <x-button type="submit">Hochladen</x-button>
                                </form>

                                @if ($source === 'upload')
                                    <x-confirm-form :action="route('admin.kerberos.destroy')" method="DELETE"
                                                    title="Keytab entfernen"
                                                    message="Die Kerberos-Anmeldung ist danach aus. Benutzer melden sich wieder mit Passwort an."
                                                    label="Keytab entfernen" />
                                @endif
                            @endif
                        @elseif (($s['type'] ?? null) === 'realm')
                            @if ($summary === [])
                                <p class="text-sm text-gray-500">Zuerst das Keytab hochladen (Schritt 4). Danach siehst du hier, welcher Realm schon zu einem Verzeichnis gehört.</p>
                            @else
                                <ul class="divide-y divide-gray-100 rounded-md border border-gray-200 text-sm">
                                    @foreach (collect($summary)->pluck('realm')->unique() as $realmName)
                                        <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5">
                                            <code class="text-xs">{{ $realmName }}</code>
                                            @if ($realms[$realmName] ?? null)
                                                <span class="text-gray-600">gehört zu <strong class="font-medium text-gray-900">{{ $realms[$realmName]->name }}</strong> <x-badge color="green">passt</x-badge></span>
                                            @else
                                                <span class="text-gray-600">kein Verzeichnis <x-badge color="amber">fehlt</x-badge></span>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                            <a href="{{ route('admin.directories.index') }}" class="inline-block text-sm font-medium text-laravel-600 underline">Zu den Verzeichnissen</a>
                        @elseif (($s['type'] ?? null) === 'test')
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
                        @endif
                    </section>
                @endforeach
            </div>

            <div class="flex items-center justify-between border-t border-gray-100 px-5 py-3">
                <button type="button" @click="step = Math.max(0, step - 1)" x-show="step > 0" class="text-sm font-medium text-gray-600 hover:text-gray-900">← Zurück</button>
                <span x-show="step === 0"></span>
                <button type="button" @click="step = Math.min(total - 1, step + 1)" x-show="step < total - 1" class="rounded-md border border-gray-200 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">Weiter →</button>
                <span x-show="step === total - 1" class="text-xs text-gray-500">Mehr, auch Fehlersuche: <code>docs/KERBEROS.md</code></span>
            </div>
        </div>
    </x-card>

    {{-- Einstellungen --}}
    <x-card title="Einstellungen" icon="cog"
            description="Gelten für alle Verfahren. Änderungen wirken sofort nach dem Speichern.">
        <form method="POST" action="{{ route('admin.kerberos.settings') }}" class="space-y-5">
            @csrf
            @method('PUT')

            <label class="flex cursor-pointer items-start gap-3">
                <input type="hidden" name="windows_sso_enabled" value="0">
                <x-checkbox name="windows_sso_enabled" value="1" class="mt-0.5" :checked="$ssoEnabled" />
                <span>
                    <span class="text-sm font-medium text-gray-900">Automatische Windows-Anmeldung aktiv</span>
                    <span class="block text-xs text-gray-500">Gesamtschalter. Aus heißt: für alle die normale Anmeldeseite, ohne Windows-Button.</span>
                </span>
            </label>

            <label class="flex cursor-pointer items-start gap-3">
                <input type="hidden" name="windows_login_button_enabled" value="0">
                <x-checkbox name="windows_login_button_enabled" value="1" class="mt-0.5" :checked="$buttonEnabled" />
                <span>
                    <span class="text-sm font-medium text-gray-900">Button „Mit Windows anmelden“ auf der Anmeldeseite</span>
                    <span class="block text-xs text-gray-500">Für den Fall, dass die automatische Anmeldung nicht klappt oder man sich gerade abgemeldet hat.</span>
                </span>
            </label>

            <div>
                <x-input-label>Nur aus diesen Netzen anbieten <span class="ml-1 text-xs font-normal text-gray-400">leer = überall</span>
                    <x-field-info example="10.0.0.0/8, 192.168.1.0/24">
                        IP-Adressen oder Netze in CIDR-Schreibweise (IPv4 und IPv6), eins pro Zeile oder durch Komma getrennt.
                        Von anderen Adressen aus gibt es keinen stillen Versuch und keinen Windows-Button, dort melden sich Benutzer
                        gleich mit Passwort oder Passkey an. Das gilt für alle Verfahren. Hinter einem Reverse Proxy muss
                        TRUSTED_PROXIES gesetzt sein, sonst sieht das System nur die Adresse des Proxys.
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

            <details class="rounded-md border border-gray-200 px-4 py-3" {{ $ntlmEnabled ? 'open' : '' }}>
                <summary class="cursor-pointer select-none text-sm font-medium text-gray-700">Älteres Verfahren: NTLM <x-badge color="amber" class="ml-1">veraltet</x-badge></summary>
                <label class="mt-3 flex cursor-pointer items-start gap-3">
                    <input type="hidden" name="ntlm_legacy_enabled" value="0">
                    <x-checkbox name="ntlm_legacy_enabled" value="1" class="mt-0.5" :checked="$ntlmEnabled" />
                    <span>
                        <span class="text-sm font-medium text-gray-900">Alten NTLM-Endpunkt weiter erlauben</span>
                        <span class="block text-xs text-gray-500">
                            <code>/auth/negotiate</code> prüft den gemeldeten Namen nicht gegen den Domain Controller, ein Angreifer im Netz
                            kann sich damit als beliebiger Benutzer ausgeben. Ausschalten, sobald Kerberos läuft. Anmeldungen darüber stehen
                            im Audit-Log als <code>windows_sso_ntlm</code>.
                        </span>
                    </span>
                </label>
            </details>

            <x-button type="submit" size="sm">Speichern</x-button>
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
