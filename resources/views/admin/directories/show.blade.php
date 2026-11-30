@extends('layouts.admin')

@section('admin-content')
@php
    $health = \App\Directory\DirectoryHealth::for($directory);
    $typeLabel = ['active_directory' => 'Active Directory', 'ldap' => 'LDAP'][$directory->type] ?? $directory->type;
    $synced = $directory->last_sync_at !== null;
    $connected = $synced && ! $directory->last_sync_error;

    $steps = [
        ['done' => $connected, 'required' => true, 'title' => 'Verbindung steht', 'text' => $connected ? 'Der letzte Abgleich hat geklappt.' : ($synced ? 'Der letzte Abgleich ist fehlgeschlagen, Details stehen oben.' : 'Noch nicht ausprobiert. „Verbindung testen“ oder „Jetzt abgleichen“ zeigt es.')],
        ['done' => $synced && $userCount > 0, 'required' => true, 'title' => 'Benutzer und Gruppen sind da', 'text' => ($synced && $userCount > 0) ? "{$userCount} Benutzer und {$groupTotal} Gruppen sind übernommen." : 'Nach dem ersten erfolgreichen Abgleich erscheinen sie hier und unter Benutzer.'],
        ['done' => $mappingCount > 0, 'required' => false, 'title' => 'Rollen aus Gruppen', 'text' => $mappingCount > 0 ? "{$mappingCount} Zuordnung".($mappingCount === 1 ? '' : 'en').' vorhanden.' : 'Optional. Zum Beispiel: Wer in der Gruppe „IT“ ist, wird Administrator.', 'url' => route('admin.group-role-mappings.index'), 'action' => 'Rollen zuordnen'],
        ['done' => $kerberosReady, 'required' => false, 'title' => 'Anmeldung ohne Passwort am Firmen-PC', 'text' => $kerberosReady ? 'Windows-Anmeldung ist eingerichtet.' : 'Optional. Mitarbeiter melden sich am Domänen-PC automatisch an.', 'url' => route('admin.kerberos.index'), 'action' => 'Einrichten'],
    ];
@endphp

<x-page-header :title="$directory->name" :back="route('admin.directories.index')" back-label="Alle Verzeichnisse">
    <x-slot:actions>
        <x-button tag="a" href="{{ route('admin.directories.edit', $directory) }}" variant="secondary" size="sm">
            <x-icon name="pencil" class="h-4 w-4" />Bearbeiten
        </x-button>
        @if ($directory->is_active)
            <form method="POST" action="{{ route('admin.directories.deactivate', $directory) }}">
                @csrf
                <x-button type="submit" variant="secondary" size="sm">Deaktivieren</x-button>
            </form>
        @else
            <form method="POST" action="{{ route('admin.directories.activate', $directory) }}">
                @csrf
                <x-button type="submit" size="sm">Aktivieren</x-button>
            </form>
        @endif
    </x-slot:actions>
</x-page-header>

<div class="-mt-3 mb-6 flex flex-wrap items-center gap-2">
    <x-badge>{{ $typeLabel }}</x-badge>
    @if ($directory->is_active)<x-badge color="green">aktiv</x-badge>@else<x-badge>inaktiv</x-badge>@endif
    @if ($directory->domain)<span class="text-sm text-gray-500">{{ $directory->domain }}</span>@endif
</div>

@if (session('ldap_error'))
    <x-alert type="danger">{{ session('ldap_error') }}</x-alert>
@endif

{{-- Zustand und die wichtigsten Aktionen --}}
<div @class([
        'mb-6 rounded-lg border p-5',
        'border-emerald-200 bg-emerald-50' => $health['color'] === 'green',
        'border-amber-200 bg-amber-50' => $health['color'] === 'amber',
        'border-red-200 bg-red-50' => $health['color'] === 'red',
        'border-gray-200 bg-white' => $health['color'] === 'gray',
    ])>
    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <h2 @class([
                'text-base font-semibold',
                'text-emerald-800' => $health['color'] === 'green',
                'text-amber-800' => $health['color'] === 'amber',
                'text-red-800' => $health['color'] === 'red',
                'text-gray-900' => $health['color'] === 'gray',
            ])>{{ $health['title'] }}</h2>
            <p class="mt-1 text-sm text-gray-700">{{ $health['reason'] }}</p>
        </div>
        <div class="flex shrink-0 flex-wrap items-center gap-2">
            <form method="POST" action="{{ route('admin.directories.test-connection', $directory) }}">
                @csrf
                <x-button type="submit" variant="secondary" size="sm">Verbindung testen</x-button>
            </form>
            <form method="POST" action="{{ route('admin.directories.sync', $directory) }}">
                @csrf
                <x-button type="submit" size="sm"><x-icon name="arrow-path" class="h-4 w-4" />Jetzt abgleichen</x-button>
            </form>
        </div>
    </div>
</div>

<div class="mb-6 grid gap-6 lg:grid-cols-3">
    {{-- Einrichtung: was ist nötig, was ist freiwillig --}}
    <x-card title="Einrichtung" description="Was nötig ist und was freiwillig." class="lg:col-span-2">
        <ul class="-my-3 divide-y divide-gray-100">
            @foreach ($steps as $step)
                <li class="flex items-start gap-3 py-3">
                    @if ($step['done'])
                        <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-700" aria-label="erledigt">
                            <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0L3.3 9.7a1 1 0 1 1 1.4-1.4l3.8 3.8 6.8-6.8a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                        </span>
                    @else
                        <span class="mt-0.5 h-5 w-5 shrink-0 rounded-full border-2 {{ $step['required'] ? 'border-amber-400' : 'border-gray-300' }}" aria-label="offen"></span>
                    @endif
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-medium text-gray-900">
                            {{ $step['title'] }}
                            @unless ($step['required'])<span class="ml-1 text-xs font-normal text-gray-400">optional</span>@endunless
                        </p>
                        <p class="text-sm text-gray-500">{{ $step['text'] }}</p>
                    </div>
                    @if (! $step['done'] && ! empty($step['url']))
                        <x-button tag="a" href="{{ $step['url'] }}" variant="secondary" size="sm" class="shrink-0">{{ $step['action'] }}</x-button>
                    @endif
                </li>
            @endforeach
        </ul>
    </x-card>

    {{-- Zahlen --}}
    <x-card title="Im Überblick">
        <dl class="space-y-4 text-sm">
            <div class="flex items-baseline justify-between gap-3">
                <dt class="text-gray-500">Benutzer</dt>
                <dd><a href="{{ route('admin.users.index', ['directory' => $directory->id]) }}" class="text-lg font-semibold text-gray-900 hover:underline">{{ $userCount }}</a></dd>
            </div>
            <div class="flex items-baseline justify-between gap-3">
                <dt class="text-gray-500">Gruppen</dt>
                <dd class="text-lg font-semibold text-gray-900">{{ $groupTotal }}</dd>
            </div>
            <div class="flex items-baseline justify-between gap-3">
                <dt class="text-gray-500">Letzter Abgleich</dt>
                <dd class="text-right text-gray-900" @if ($synced) title="{{ $directory->last_sync_at->format('d.m.Y H:i') }}" @endif>
                    {{ $synced ? $directory->last_sync_at->diffForHumans() : 'noch nie' }}
                    @if ($synced && $directory->last_sync_duration_seconds !== null)
                        <span class="block text-xs text-gray-500">Dauer {{ $directory->last_sync_duration_seconds }} s</span>
                    @endif
                </dd>
            </div>
        </dl>
    </x-card>
</div>

<div class="mb-6 grid gap-6 lg:grid-cols-2">
    <x-card title="Verbindung">
        <x-slot:actions>
            <a href="{{ route('admin.directories.edit', $directory) }}" class="text-sm text-laravel-700 hover:underline">Ändern</a>
        </x-slot:actions>
        <x-dl :rows="array_filter([
            'Server' => ($directory->ldap_server ?: $directory->domain_controller).':'.($directory->ldap_port ?: 389).($directory->use_ldaps ? ' (LDAPS)' : ''),
            'Base DN' => $directory->base_dn,
            'Dienstkonto' => $directory->bind_user,
            'Ordner mit Benutzern' => $directory->user_dn,
            'Ordner mit Gruppen' => $directory->group_dn,
            'Kerberos-Realm' => $directory->kerberos_realm,
            'NetBIOS-Name' => $directory->netbios_domain,
        ], fn ($v) => filled($v) && $v !== ':389')" />
    </x-card>

    <x-card title="Abgleich" description="Der volle Abgleich läuft täglich, die Gruppen zusätzlich alle 15 Minuten.">
        @php
            $syncRows = [
                'Art' => $directory->deltaSyncEnabled() ? 'Änderungen alle 10 Minuten, täglich voll' : 'Täglich voll',
                'Fehlende Konten' => ['keep' => 'behalten', 'disable' => 'sperren', 'delete' => 'löschen'][$directory->stalePolicy()],
            ];
            if ($directory->deltaSyncEnabled() && $directory->last_full_sync_at) {
                $syncRows['Letzter voller Abgleich'] = $directory->last_full_sync_at->diffForHumans();
            }
            if ($directory->hasLoginGroupFilter()) {
                $syncRows['Nur Gruppen'] = implode(', ', array_map(
                    fn ($g) => \Illuminate\Support\Str::afterLast(\Illuminate\Support\Str::before($g, ','), '='),
                    $directory->loginGroupFilters()
                ));
            }
            if ($directory->last_sync_removed_count) {
                $syncRows['Zuletzt entfernt'] = $directory->last_sync_removed_count;
            }
        @endphp
        <x-dl :rows="$syncRows" />
        <form method="POST" action="{{ route('admin.directories.sync', $directory) }}" class="mt-4 border-t border-gray-100 pt-4">
            @csrf
            <input type="hidden" name="full" value="1">
            <x-button type="submit" variant="secondary" size="sm">Alles neu abgleichen</x-button>
            <p class="mt-2 text-xs text-gray-500">Liest das ganze Verzeichnis neu ein und räumt Konten auf, die es nicht mehr gibt. Dauert bei großen Verzeichnissen länger.</p>
        </form>
    </x-card>
</div>

{{-- Werkzeuge zum Ausprobieren --}}
<details class="group mb-6 rounded-lg border border-gray-200 bg-white" @if (session('ldap_search_result')) open @endif>
    <summary class="flex cursor-pointer list-none items-center justify-between gap-4 px-5 py-4">
        <span>
            <span class="block text-sm font-semibold text-gray-900">Werkzeuge zum Ausprobieren</span>
            <span class="block text-sm text-gray-500">Benutzer oder Gruppe suchen und eine Anmeldung testen, wenn etwas nicht wie erwartet klappt.</span>
        </span>
        <svg class="h-4 w-4 shrink-0 text-gray-400 transition group-open:rotate-180" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.168l3.71-3.938a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd" /></svg>
    </summary>

    <div class="grid gap-6 border-t border-gray-200 p-5 lg:grid-cols-2">
        <div class="space-y-5">
            <div>
                <x-input-label value="Benutzer suchen" />
                <form method="POST" action="{{ route('admin.directories.search-user', $directory) }}" class="flex gap-2">
                    @csrf
                    <x-input type="text" name="term" placeholder="Anmeldename, Name oder E-Mail" required minlength="2" />
                    <x-button type="submit" variant="secondary" size="sm" class="shrink-0">Suchen</x-button>
                </form>
            </div>
            <div>
                <x-input-label value="Gruppe suchen" />
                <form method="POST" action="{{ route('admin.directories.search-group', $directory) }}" class="flex gap-2">
                    @csrf
                    <x-input type="text" name="term" placeholder="Gruppenname" required minlength="2" />
                    <x-button type="submit" variant="secondary" size="sm" class="shrink-0">Suchen</x-button>
                </form>
            </div>
            <div>
                <x-input-label value="Anmeldung eines Benutzers testen" />
                <form method="POST" action="{{ route('admin.directories.test-authenticate', $directory) }}" class="space-y-2">
                    @csrf
                    <x-input type="text" name="username" placeholder="Benutzername" required autocomplete="off" />
                    <x-input type="password" name="password" placeholder="Passwort" required autocomplete="new-password" />
                    <x-button type="submit" variant="secondary" size="sm">Anmeldung testen</x-button>
                    <p class="text-xs text-gray-500">Das Passwort wird nur zum Prüfen verwendet und nicht gespeichert.</p>
                </form>
            </div>
        </div>

        <div class="space-y-5">
            <div>
                <x-input-label value="Eigene LDAP-Abfrage (für Fortgeschrittene)" />
                <form method="POST" action="{{ route('admin.directories.raw-query', $directory) }}" class="space-y-2">
                    @csrf
                    <x-textarea name="filter" rows="3" required class="font-mono text-xs"
                                placeholder="(&(objectClass=user)(memberOf=CN=IDP-Login,OU=Gruppen,DC=firma,DC=local))">{{ old('filter') }}</x-textarea>
                    <p class="text-xs text-gray-500">
                        Nur der Filter, ohne Suchpfad. Gesucht wird ab
                        <code class="rounded bg-gray-100 px-1">{{ $directory->searchBaseDn() ?? 'der Domain' }}</code>.
                    </p>
                    <x-button type="submit" variant="secondary" size="sm">Abfragen</x-button>
                </form>
            </div>

            @if (session('ldap_search_result'))
                @php $r = session('ldap_search_result'); @endphp
                <div>
                    <p class="mb-1 text-sm font-medium text-gray-700">Ergebnis</p>
                    @if (! $r['ok'])
                        <x-alert type="danger" class="mb-0">{{ $r['message'] }}</x-alert>
                    @elseif (empty($r['results']))
                        <p class="text-sm text-gray-500">Keine Treffer.</p>
                    @else
                        <pre class="max-h-96 overflow-auto rounded bg-gray-100 p-3 text-xs">{{ json_encode($r['results'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                    @endif
                </div>
            @endif
        </div>
    </div>
</details>

{{-- Gruppen --}}
<x-card :padding="false" class="mb-6">
    <div class="flex flex-col gap-3 border-b border-gray-200 px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h3 class="text-sm font-semibold text-gray-900">Gruppen</h3>
            <p class="text-sm text-gray-500">
                @if ($groupSearch !== '')
                    {{ $groups->count() }} Treffer für „{{ $groupSearch }}“ von {{ $groupTotal }} Gruppen.
                @else
                    {{ $groupTotal }} {{ $groupTotal === 1 ? 'Gruppe' : 'Gruppen' }}{{ $groupTotal > $groups->count() ? ', die ersten '.$groups->count().' werden angezeigt. Mit der Suche findest du die übrigen.' : '' }}
                @endif
            </p>
        </div>
        @if ($groupTotal > 0)
            <form method="GET" action="{{ route('admin.directories.show', $directory) }}" class="flex gap-2">
                <x-input type="search" name="g" value="{{ $groupSearch }}" placeholder="Gruppe suchen" class="sm:!w-56" />
                <x-button type="submit" variant="secondary" size="sm">Suchen</x-button>
                @if ($groupSearch !== '')
                    <x-button tag="a" href="{{ route('admin.directories.show', $directory) }}" variant="secondary" size="sm">Alle</x-button>
                @endif
            </form>
        @endif
    </div>
    <x-table :heads="['Name', 'Mitglieder', '']" class="!rounded-none !border-0">
        <tbody class="divide-y divide-gray-100">
            @forelse ($groups as $group)
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-2.5">
                        <span class="font-medium text-gray-900">{{ $group->name }}</span>
                        <span class="block truncate text-xs text-gray-400" title="{{ $group->distinguished_name }}">{{ $group->distinguished_name }}</span>
                    </td>
                    <td class="px-4 py-2.5 text-gray-600">{{ $group->directory_users_count }}</td>
                    <td class="px-4 py-2.5 text-right">
                        <a href="{{ route('admin.group-role-mappings.index', ['group' => $group->name, 'directory' => $directory->id]) }}" class="text-sm text-laravel-700 hover:underline">Rolle zuordnen</a>
                    </td>
                </tr>
            @empty
                <x-empty-state cell :colspan="3" icon="users" title="{{ $groupSearch !== '' ? 'Keine Gruppe gefunden' : 'Noch keine Gruppen' }}">
                    {{ $groupSearch !== '' ? 'Prüfe die Schreibweise oder suche nur nach einem Teil des Namens.' : 'Nach dem ersten Abgleich erscheinen die Gruppen hier.' }}
                </x-empty-state>
            @endforelse
        </tbody>
    </x-table>
</x-card>

<x-danger-zone title="Verzeichnis löschen">
    <p class="w-full text-sm text-gray-600">Löscht die Verbindung samt Gruppen. Die Benutzerkonten bleiben bestehen, verlieren aber die Verbindung zum Verzeichnis und können sich dann nicht mehr mit dem Verzeichnis-Passwort anmelden.</p>
    <x-confirm-form :action="route('admin.directories.destroy', $directory)" :message="'Verzeichnis '.$directory->name.' wirklich löschen?'" label="Verzeichnis löschen" size="sm" />
</x-danger-zone>
@endsection
