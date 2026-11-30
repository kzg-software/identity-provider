@php
    $d = $directory ?? null;
    $editing = $d !== null;

    // Abschnitte im Bereich "Weitere Einstellungen" sind offen, wenn dort schon etwas steht oder ein Fehler vorliegt.
    $has = fn (array $names) => collect($names)->contains(fn ($n) => filled(old($n, $d?->{$n})) || $errors->has($n));
    $openScope = $has(['user_dn', 'group_dn']);
    $openAccess = $has(['login_group_filter']) || ($d && $d->stalePolicy() !== 'keep');
    $openWindows = $has(['realm', 'netbios_domain', 'upn_suffix', 'kerberos_realm']);
    $openSync = $has(['domain_controller']) || ($d && $d->delta_sync_enabled) || ($d && (int) $d->priority !== 0);
@endphp

<div class="space-y-6"
     x-data="{
        type: @js(old('type', $d?->type ?? 'active_directory')),
        domain: @js(old('domain', $d?->domain)),
        port: @js((string) old('ldap_port', $d?->ldap_port ?? 389)),
        ldaps: @js((bool) old('use_ldaps', $d?->use_ldaps ?? false)),
        baseDn: @js(old('base_dn', $d?->base_dn)),
        realm: @js(old('realm', $d?->realm)),
        netbios: @js(old('netbios_domain', $d?->netbios_domain)),
        kerberos: @js(old('kerberos_realm', $d?->kerberos_realm)),
        derived: { baseDn: '', realm: '', netbios: '', kerberos: '' },
        testing: false,
        result: null,

        // Aus dem Domainnamen die Angaben vorschlagen, die man sonst abtippen müsste.
        // Felder, die jemand selbst ausgefüllt hat, bleiben unangetastet.
        suggest() {
            const d = (this.domain || '').trim().toLowerCase();
            if (! d.includes('.')) return;
            const parts = d.split('.').filter(Boolean);
            const next = {
                baseDn: parts.map(p => 'DC=' + p).join(','),
                realm: d.toUpperCase(),
                netbios: parts[0].toUpperCase(),
                kerberos: d.toUpperCase(),
            };
            for (const k of Object.keys(next)) {
                if (! this[k] || this[k] === this.derived[k]) this[k] = next[k];
            }
            this.derived = next;
        },
        toggleLdaps() {
            if (this.ldaps && this.port === '389') this.port = '636';
            if (! this.ldaps && this.port === '636') this.port = '389';
        },
        async check() {
            this.testing = true;
            this.result = null;
            try {
                const body = new FormData(this.$el.closest('form'));
                @if ($editing) body.set('directory_id', @js($d->id)); @endif
                const r = await fetch(@js(route('admin.directories.test-draft')), { method: 'POST', body, headers: { 'Accept': 'application/json' } });
                this.result = r.ok ? await r.json() : { ok: false, message: 'Die Prüfung konnte nicht ausgeführt werden (Fehler ' + r.status + '). Bitte die Angaben kontrollieren.' };
            } catch (e) {
                this.result = { ok: false, message: 'Die Prüfung ist nicht erreichbar. Bitte Seite neu laden.' };
            } finally {
                this.testing = false;
            }
        },
     }">

    {{-- 1. Grundlagen --}}
    <x-card title="1. Grundlagen" description="Wie das Verzeichnis heißt und welche Art es ist.">
        <div class="space-y-5">
            <div>
                <x-input-label>Name <span class="ml-1 text-xs font-normal text-gray-400">Pflicht</span></x-input-label>
                <x-input type="text" name="name" value="{{ old('name', $d?->name) }}" required placeholder="z. B. Firmen-AD" />
                <p class="mt-1 text-xs text-gray-500">Nur für dich zur Unterscheidung in der Verwaltung, ohne technische Bedeutung.</p>
            </div>

            <div>
                <x-input-label>Art des Verzeichnisses <span class="ml-1 text-xs font-normal text-gray-400">Pflicht</span></x-input-label>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="flex cursor-pointer items-start gap-3 rounded-lg border p-3 text-sm transition"
                           :class="type === 'active_directory' ? 'border-gray-900 bg-gray-50' : 'border-gray-200 hover:border-gray-300'">
                        <input type="radio" name="type" value="active_directory" x-model="type" class="mt-0.5">
                        <span><span class="block font-medium text-gray-900">Active Directory</span><span class="block text-xs text-gray-500">Windows-Domäne. Der übliche Fall.</span></span>
                    </label>
                    <label class="flex cursor-pointer items-start gap-3 rounded-lg border p-3 text-sm transition"
                           :class="type === 'ldap' ? 'border-gray-900 bg-gray-50' : 'border-gray-200 hover:border-gray-300'">
                        <input type="radio" name="type" value="ldap" x-model="type" class="mt-0.5">
                        <span><span class="block font-medium text-gray-900">LDAP</span><span class="block text-xs text-gray-500">Anderes Verzeichnis, zum Beispiel OpenLDAP.</span></span>
                    </label>
                </div>
                @error('type')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>

            <div>
                <x-input-label>Domain <span class="ml-1 text-xs font-normal text-gray-400">empfohlen</span></x-input-label>
                <x-input type="text" name="domain" x-model="domain" @input="suggest()" placeholder="firma.local" />
                <p class="mt-1 text-xs text-gray-500">
                    Der DNS-Name deiner Domain. Das System ordnet Anmeldungen damit diesem Verzeichnis zu.
                    Du musst unten nicht alles abtippen: <strong class="font-medium text-gray-700">Aus der Domain schlagen wir Base DN, Realm und NetBIOS-Namen vor.</strong>
                </p>
            </div>
        </div>
    </x-card>

    {{-- 2. Verbindung --}}
    <x-card title="2. Verbindung" description="Wohin sich das System verbindet und womit es sich anmeldet. Diese Angaben sind nötig.">
        <div class="space-y-5">
            <div class="grid gap-4 sm:grid-cols-6">
                <div class="sm:col-span-3">
                    <x-input-label>Server <span class="ml-1 text-xs font-normal text-gray-400">Pflicht</span></x-input-label>
                    <x-input type="text" name="ldap_server" value="{{ old('ldap_server', $d?->ldap_server) }}" placeholder="dc01.firma.local" />
                    <p class="mt-1 text-xs text-gray-500">Name oder IP-Adresse des Domain Controllers. Mehrere durch Komma trennen.</p>
                </div>
                <div class="sm:col-span-2">
                    <x-input-label>Port</x-input-label>
                    <x-input type="number" name="ldap_port" x-model="port" />
                    <p class="mt-1 text-xs text-gray-500">389 normal, 636 mit LDAPS.</p>
                </div>
                <label class="flex items-center gap-2 text-sm text-gray-700 sm:col-span-1 sm:pt-6">
                    <x-checkbox name="use_ldaps" value="1" x-model="ldaps" @change="toggleLdaps()" />
                    <span>LDAPS <span class="block text-xs text-gray-500">verschlüsselt</span></span>
                </label>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <x-input-label>Dienstkonto <span class="ml-1 text-xs font-normal text-gray-400">Pflicht</span></x-input-label>
                    <x-input type="text" name="bind_user" value="{{ old('bind_user', $d?->bind_user) }}" placeholder="svc-ldap@firma.local" autocomplete="off" />
                    <p class="mt-1 text-xs text-gray-500">Das Konto, mit dem das System im Verzeichnis nachschlägt. Leserechte genügen.</p>
                </div>
                <div>
                    <x-input-label>Passwort des Dienstkontos <span class="ml-1 text-xs font-normal text-gray-400">{{ $editing ? 'leer = unverändert' : 'Pflicht' }}</span></x-input-label>
                    <x-input type="password" name="bind_password" autocomplete="new-password" placeholder="{{ $editing ? '••••••• (gespeichert)' : '' }}" />
                    <p class="mt-1 text-xs text-gray-500">Wird verschlüsselt gespeichert.</p>
                </div>
            </div>

            <div>
                <x-input-label>Base DN <span class="ml-1 text-xs font-normal text-gray-400">Pflicht</span></x-input-label>
                <x-input type="text" name="base_dn" x-model="baseDn" placeholder="DC=firma,DC=local" class="font-mono text-xs" />
                <p class="mt-1 text-xs text-gray-500">Wo im Verzeichnisbaum gesucht wird. Meist die Domain in dieser Schreibweise, sie wird oben aus der Domain vorgeschlagen.</p>
            </div>

            {{-- Verbindung prüfen, bevor man speichert --}}
            <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                <div class="flex flex-wrap items-center gap-3">
                    <x-button type="button" variant="secondary" size="sm" @click="check()" x-bind:disabled="testing">
                        <span x-show="! testing">Verbindung prüfen</span>
                        <span x-show="testing" x-cloak>Prüfe …</span>
                    </x-button>
                    <p class="text-xs text-gray-500">Probiert die Angaben oben aus, ohne etwas zu speichern.</p>
                </div>
                <div x-show="result" x-cloak class="mt-3 rounded-md border px-3 py-2 text-sm"
                     :class="result && result.ok ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-red-200 bg-red-50 text-red-800'" role="status">
                    <span class="font-medium" x-text="result && result.ok ? 'Das hat geklappt. ' : 'Das hat nicht geklappt. '"></span>
                    <span x-text="result ? result.message : ''"></span>
                </div>
            </div>
        </div>
    </x-card>

    {{-- 3. Weitere Einstellungen, alles freiwillig --}}
    <x-card title="3. Weitere Einstellungen" description="Alles hier ist freiwillig. Die Voreinstellungen passen für die meisten.">
        <div class="-my-2 divide-y divide-gray-200">
            <details class="group py-4" @if ($openScope) open @endif>
                <summary class="flex cursor-pointer list-none items-start justify-between gap-4">
                    <span>
                        <span class="block text-sm font-medium text-gray-900">Suchbereich eingrenzen</span>
                        <span class="block text-xs text-gray-500">Nur nötig, wenn nicht das ganze Verzeichnis durchsucht werden soll.</span>
                    </span>
                    <svg class="mt-0.5 h-4 w-4 shrink-0 text-gray-400 transition group-open:rotate-180" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.168l3.71-3.938a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd" /></svg>
                </summary>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <x-input-label>Ordner mit Benutzern</x-input-label>
                        <x-input type="text" name="user_dn" value="{{ old('user_dn', $d?->user_dn) }}" placeholder="OU=Benutzer,DC=firma,DC=local" class="font-mono text-xs" />
                        <p class="mt-1 text-xs text-gray-500">Leer: gesamte Base DN.</p>
                    </div>
                    <div>
                        <x-input-label>Ordner mit Gruppen</x-input-label>
                        <x-input type="text" name="group_dn" value="{{ old('group_dn', $d?->group_dn) }}" placeholder="OU=Gruppen,DC=firma,DC=local" class="font-mono text-xs" />
                        <p class="mt-1 text-xs text-gray-500">Für Gruppenliste und Rollen-Zuordnung. Leer: gesamte Base DN.</p>
                    </div>
                </div>
            </details>

            <details class="group py-4" @if ($openAccess) open @endif>
                <summary class="flex cursor-pointer list-none items-start justify-between gap-4">
                    <span>
                        <span class="block text-sm font-medium text-gray-900">Wer darf sich anmelden?</span>
                        <span class="block text-xs text-gray-500">Standard: alle Benutzer im Suchbereich.</span>
                    </span>
                    <svg class="mt-0.5 h-4 w-4 shrink-0 text-gray-400 transition group-open:rotate-180" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.168l3.71-3.938a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd" /></svg>
                </summary>
                <div class="mt-4 space-y-4">
                    <div>
                        <x-input-label>Nur Mitglieder dieser Gruppen</x-input-label>
                        <x-textarea name="login_group_filter" rows="2" class="font-mono text-xs"
                                    placeholder="CN=IDP-Login,OU=Gruppen,DC=firma,DC=local">{{ old('login_group_filter', $d?->login_group_filter) }}</x-textarea>
                        <p class="mt-1 text-xs text-gray-500">Eine Gruppe pro Zeile (voller DN oder nur der Name). Verschachtelte Gruppen zählen mit. Leer: alle.</p>
                    </div>
                    <div>
                        <x-input-label>Konten, die im Verzeichnis nicht mehr auftauchen</x-input-label>
                        @php $cur = old('stale_user_handling', $d?->stale_user_handling ?? 'keep'); @endphp
                        <x-select name="stale_user_handling" class="sm:!w-80">
                            <option value="keep" @selected($cur === 'keep')>Behalten, nichts tun</option>
                            <option value="disable" @selected($cur === 'disable')>Sperren</option>
                            <option value="delete" @selected($cur === 'delete')>Löschen</option>
                        </x-select>
                        <p class="mt-1 text-xs text-gray-500">Gilt, wenn jemand im Verzeichnis gelöscht oder verschoben wurde. Findet die Suche gar nichts, wird nichts angetastet.</p>
                    </div>
                </div>
            </details>

            <details class="group py-4" x-show="type === 'active_directory'" @if ($openWindows) open @endif>
                <summary class="flex cursor-pointer list-none items-start justify-between gap-4">
                    <span>
                        <span class="block text-sm font-medium text-gray-900">Windows-Anmeldung ohne Passwort</span>
                        <span class="block text-xs text-gray-500">Nur nötig, wenn Mitarbeiter am Firmen-PC automatisch angemeldet werden sollen.</span>
                    </span>
                    <svg class="mt-0.5 h-4 w-4 shrink-0 text-gray-400 transition group-open:rotate-180" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.168l3.71-3.938a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd" /></svg>
                </summary>
                <div class="mt-4 space-y-4">
                    <p class="text-xs text-gray-500">Die Einrichtung selbst steht unter <a href="{{ route('admin.kerberos.index') }}" class="text-laravel-700 underline">Windows-Anmeldung</a>. Hier stehen nur die Namen, die dafür zur Domain passen müssen.</p>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <x-input-label>Kerberos-Realm</x-input-label>
                            <x-input type="text" name="kerberos_realm" x-model="kerberos" placeholder="FIRMA.LOCAL" class="font-mono text-xs" />
                            <p class="mt-1 text-xs text-gray-500">Die Domain in Großbuchstaben. Ordnet Windows-Tickets diesem Verzeichnis zu.</p>
                        </div>
                        <div>
                            <x-input-label>Realm</x-input-label>
                            <x-input type="text" name="realm" x-model="realm" placeholder="FIRMA.LOCAL" class="font-mono text-xs" />
                            <p class="mt-1 text-xs text-gray-500">Meist dasselbe wie der Kerberos-Realm.</p>
                        </div>
                        <div>
                            <x-input-label>NetBIOS-Name</x-input-label>
                            <x-input type="text" name="netbios_domain" x-model="netbios" placeholder="FIRMA" class="font-mono text-xs" />
                            <p class="mt-1 text-xs text-gray-500">Der Teil vor dem Backslash bei <code class="rounded bg-gray-100 px-1">FIRMA\anna</code>.</p>
                        </div>
                        <div>
                            <x-input-label>UPN-Suffix</x-input-label>
                            <x-input type="text" name="upn_suffix" value="{{ old('upn_suffix', $d?->upn_suffix) }}" placeholder="firma.de" />
                            <p class="mt-1 text-xs text-gray-500">Nur, wenn E-Mail-artige Anmeldenamen (<code class="rounded bg-gray-100 px-1">anna@firma.de</code>) von der Domain abweichen.</p>
                        </div>
                    </div>
                </div>
            </details>

            <details class="group py-4" @if ($openSync) open @endif>
                <summary class="flex cursor-pointer list-none items-start justify-between gap-4">
                    <span>
                        <span class="block text-sm font-medium text-gray-900">Abgleich und Reihenfolge</span>
                        <span class="block text-xs text-gray-500">Für große Verzeichnisse oder mehrere Domain Controller.</span>
                    </span>
                    <svg class="mt-0.5 h-4 w-4 shrink-0 text-gray-400 transition group-open:rotate-180" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.168l3.71-3.938a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd" /></svg>
                </summary>
                <div class="mt-4 space-y-4">
                    <label class="flex items-start gap-2 text-sm text-gray-700" x-show="type === 'active_directory'">
                        <x-checkbox name="delta_sync_enabled" value="1" :checked="old('delta_sync_enabled', $d?->delta_sync_enabled)" class="mt-0.5" />
                        <span>
                            Zwischendurch nur Änderungen abgleichen
                            <span class="block text-xs text-gray-500">Alle zehn Minuten werden nur die seit dem letzten Lauf geänderten Objekte geholt. Das entlastet große Verzeichnisse. Täglich läuft weiterhin ein voller Abgleich.</span>
                        </span>
                    </label>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <x-input-label>Fester Domain Controller</x-input-label>
                            <x-input type="text" name="domain_controller" value="{{ old('domain_controller', $d?->domain_controller) }}" placeholder="dc01.firma.local" />
                            <p class="mt-1 text-xs text-gray-500">Empfohlen für den Änderungs-Abgleich, weil jeder Controller seine eigene Zählung führt.</p>
                        </div>
                        <div>
                            <x-input-label>Priorität</x-input-label>
                            <x-input type="number" name="priority" value="{{ old('priority', $d?->priority ?? 0) }}" class="sm:!w-32" />
                            <p class="mt-1 text-xs text-gray-500">Bei mehreren Verzeichnissen: die höhere Zahl steht zuerst.</p>
                        </div>
                    </div>
                </div>
            </details>
        </div>
    </x-card>
</div>
