@extends('layouts.admin')

@section('admin-content')
@php
    $selectableIds = $users->getCollection()
        ->pluck('id')
        ->reject(fn ($id) => $id === auth()->id())
        ->map(fn ($id) => (string) $id)
        ->values();

    $hasFilters = collect($filters)->filter(fn ($v) => filled($v))->isNotEmpty();
    $narrowed = collect($filters)->except('q')->filter(fn ($v) => filled($v))->count();

    // Adresse der Liste mit geänderten Filtern oder Sortierung; die Seitenzahl fällt dabei weg.
    $to = fn (array $over = []) => route('admin.users.index', array_filter(
        array_merge($filters, ['sort' => $sort === 'name' && $dir === 'asc' ? null : $sort, 'dir' => $dir === 'asc' ? null : $dir], $over),
        fn ($v) => $v !== null && $v !== ''
    ));

    $sortLink = function (string $column) use ($sort, $dir, $to) {
        $next = $sort === $column && $dir === 'asc' ? 'desc' : 'asc';

        return $to(['sort' => $column, 'dir' => $next === 'asc' ? null : $next]);
    };

    $sourceLabels = ['local' => 'Lokal', 'active_directory' => 'Active Directory', 'ldap' => 'LDAP'];
@endphp

<x-page-header
    title="Benutzer"
    description="Alle Konten in diesem System: lokal angelegte und die aus verbundenen Verzeichnissen synchronisierten.">
    <x-slot:actions>
        <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
            <x-button type="button" variant="secondary" size="sm" @click="open = ! open">
                Mehr
                <svg class="h-4 w-4 text-gray-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.168l3.71-3.938a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd" /></svg>
            </x-button>
            <div x-show="open" x-cloak x-transition style="display:none"
                 class="absolute right-0 z-20 mt-2 w-64 rounded-md border border-gray-200 bg-white py-1 shadow-lg">
                <a href="{{ route('admin.users.export', $hasFilters ? $filters : []) }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                    <span class="font-medium">Liste exportieren</span>
                    <span class="block text-xs text-gray-500">{{ $hasFilters ? 'Nur die gefilterten Benutzer, als CSV' : 'Alle Benutzer als CSV' }}</span>
                </a>
                <a href="{{ route('admin.users.import') }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                    <span class="font-medium">Benutzer importieren</span>
                    <span class="block text-xs text-gray-500">Lokale Konten aus einer CSV-Datei anlegen</span>
                </a>
            </div>
        </div>
        <x-button tag="a" href="{{ route('admin.users.create') }}" size="sm">
            <x-icon name="plus" class="h-4 w-4" />Benutzer anlegen
        </x-button>
    </x-slot:actions>
</x-page-header>

<div x-data="{
        selected: [],
        confirmDelete: false,
        pick(id) { this.selected = [String(id)]; },
        act(action, id) {
            this.pick(id);
            this.$nextTick(() => { this.$refs.bulkAction.value = action; this.$refs.bulkForm.submit(); });
        },
        askDelete(id) { this.pick(id); this.confirmDelete = true; },
     }">

    {{-- Status: schnelle Auswahl mit Zahlen --}}
    <div class="mb-3 flex flex-wrap items-center gap-1 text-sm">
        @foreach ([
            [null, 'Alle', $counts['all']],
            ['active', 'Aktiv', $counts['active']],
            ['locked', 'Gesperrt', $counts['locked']],
        ] as [$value, $label, $count])
            @php $on = ($filters['status'] ?? null) === $value; @endphp
            <a href="{{ $to(['status' => $value]) }}"
               @class([
                   'rounded-md px-3 py-1.5 font-medium transition',
                   'bg-gray-900 text-white' => $on,
                   'text-gray-600 hover:bg-gray-200 hover:text-gray-900' => ! $on,
               ])>
                {{ $label }} <span @class(['ml-0.5 text-xs', 'text-gray-300' => $on, 'text-gray-400' => ! $on])>{{ $count }}</span>
            </a>
        @endforeach
    </div>

    {{-- Suche und Filter --}}
    <form method="GET" action="{{ route('admin.users.index') }}" x-ref="filterForm" class="mb-4 flex flex-wrap items-center gap-2">
        @if ($sort !== 'name' || $dir !== 'asc')
            <input type="hidden" name="sort" value="{{ $sort }}">
            <input type="hidden" name="dir" value="{{ $dir }}">
        @endif
        @if (! empty($filters['status']))
            <input type="hidden" name="status" value="{{ $filters['status'] }}">
        @endif

        <div class="relative min-w-[16rem] flex-1">
            <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" /></svg>
            <x-input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Name, Benutzername oder E-Mail suchen" class="!pl-9" />
        </div>

        <x-select name="source" class="!w-auto" @change="$refs.filterForm.submit()" aria-label="Quelle">
            <option value="">Alle Quellen</option>
            @foreach ($sources as $source)
                <option value="{{ $source }}" @selected(($filters['source'] ?? '') === $source)>{{ $sourceLabels[$source] ?? $source }}</option>
            @endforeach
        </x-select>
        @if ($directories->count() > 0)
            <x-select name="directory" class="!w-auto" @change="$refs.filterForm.submit()" aria-label="Verzeichnis">
                <option value="">Alle Verzeichnisse</option>
                @foreach ($directories as $directory)
                    <option value="{{ $directory->id }}" @selected((string) ($filters['directory'] ?? '') === (string) $directory->id)>{{ $directory->name }}</option>
                @endforeach
            </x-select>
        @endif
        <x-select name="role" class="!w-auto" @change="$refs.filterForm.submit()" aria-label="Rolle">
            <option value="">Alle Rollen</option>
            <option value="admin" @selected(($filters['role'] ?? '') === 'admin')>Nur Administratoren</option>
        </x-select>
        <x-select name="mfa" class="!w-auto" @change="$refs.filterForm.submit()" aria-label="Zwei-Faktor">
            <option value="">Zwei-Faktor egal</option>
            <option value="with" @selected(($filters['mfa'] ?? '') === 'with')>Mit Zwei-Faktor</option>
            <option value="without" @selected(($filters['mfa'] ?? '') === 'without')>Ohne Zwei-Faktor</option>
        </x-select>

        <x-button type="submit" variant="secondary">Suchen</x-button>
        @if ($hasFilters)
            <a href="{{ route('admin.users.index') }}" class="text-sm text-gray-500 underline hover:text-gray-800">Zurücksetzen</a>
        @endif
    </form>

    <p class="mb-2 text-sm text-gray-500">
        @if ($users->total() === 0)
            Keine Treffer.
        @else
            {{ $users->total() }} Benutzer {{ $hasFilters ? "gefunden" : "" }}
            @if ($users->lastPage() > 1) (Seite {{ $users->currentPage() }} von {{ $users->lastPage() }}) @endif
        @endif
    </p>

    {{-- Massenaktionen --}}
    <div x-show="selected.length > 0" x-cloak
         class="mb-3 flex flex-wrap items-center gap-3 rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm">
        <span class="font-medium text-gray-900"><span x-text="selected.length"></span> ausgewählt</span>

        <form method="POST" action="{{ route('admin.users.bulk') }}" x-ref="bulkForm" class="flex flex-wrap items-center gap-2">
            @csrf
            <template x-for="id in selected" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
            <input type="hidden" name="action" x-ref="bulkAction">
            <x-button type="button" size="sm" variant="secondary" @click="$refs.bulkAction.value = 'lock'; $refs.bulkForm.submit()">Sperren</x-button>
            <x-button type="button" size="sm" variant="secondary" @click="$refs.bulkAction.value = 'unlock'; $refs.bulkForm.submit()">Entsperren</x-button>
            <x-button type="button" size="sm" variant="danger" @click="confirmDelete = true">Löschen</x-button>
        </form>

        <button type="button" class="text-sm text-gray-500 underline hover:text-gray-800" @click="selected = []">Auswahl aufheben</button>
    </div>

    <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50">
                <tr>
                    <th class="w-0 px-4 py-2.5">
                        @if ($selectableIds->isNotEmpty())
                            <input type="checkbox" class="rounded border-gray-300" aria-label="Alle auf dieser Seite auswählen"
                                   @change="selected = $event.target.checked ? {{ \Illuminate\Support\Js::from($selectableIds) }} : []"
                                   :checked="selected.length === {{ $selectableIds->count() }}">
                        @endif
                    </th>
                    @foreach ([['name', 'Benutzer', ''], ['username', 'Benutzername', 'hidden lg:table-cell'], ['auth_source', 'Quelle', 'hidden md:table-cell']] as [$col, $label, $cls])
                        <th class="px-4 py-2.5 text-left text-xs font-medium text-gray-500 {{ $cls }}">
                            <a href="{{ $sortLink($col) }}" class="inline-flex items-center gap-1 hover:text-gray-900">
                                {{ $label }}
                                @if ($sort === $col)<span aria-hidden="true">{{ $dir === 'asc' ? '↑' : '↓' }}</span>@endif
                            </a>
                        </th>
                    @endforeach
                    <th class="hidden px-4 py-2.5 text-left text-xs font-medium text-gray-500 md:table-cell">Zwei-Faktor</th>
                    <th class="px-4 py-2.5 text-left text-xs font-medium text-gray-500">
                        <a href="{{ $sortLink('last_login_at') }}" class="inline-flex items-center gap-1 hover:text-gray-900">
                            Letzte Anmeldung
                            @if ($sort === 'last_login_at')<span aria-hidden="true">{{ $dir === 'asc' ? '↑' : '↓' }}</span>@endif
                        </a>
                    </th>
                    <th class="w-0 px-4 py-2.5"><span class="sr-only">Aktionen</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($users as $user)
                    @php
                        $label = $user->name ?: $user->username;
                        $mfa = $user->twoFactor?->hasTotp() || $user->has_passkey;
                        $self = $user->id === auth()->id();
                    @endphp
                    <tr class="hover:bg-gray-50" :class="selected.includes('{{ $user->id }}') && 'bg-gray-50'">
                        <td class="px-4 py-3">
                            @if (! $self)
                                <input type="checkbox" class="rounded border-gray-300" x-model="selected" value="{{ $user->id }}" aria-label="{{ $label }} auswählen">
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <a href="{{ route('admin.users.show', $user) }}" class="flex items-center gap-3">
                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gray-200 text-xs font-semibold text-gray-600" aria-hidden="true">{{ mb_strtoupper(mb_substr($label, 0, 1)) }}</span>
                                <span class="min-w-0">
                                    <span class="flex items-center gap-2">
                                        <span class="truncate font-medium text-gray-900 hover:underline">{{ $label }}</span>
                                        @if ($user->is_admin)<x-badge color="laravel">Admin</x-badge>@endif
                                        @unless ($user->is_active)<x-badge color="red">gesperrt</x-badge>@endunless
                                    </span>
                                    <span class="block truncate text-xs text-gray-500">{{ $user->email }}</span>
                                </span>
                            </a>
                        </td>
                        <td class="hidden px-4 py-3 text-gray-600 lg:table-cell">{{ $user->username }}</td>
                        <td class="hidden px-4 py-3 text-gray-600 md:table-cell">{{ $sourceLabels[$user->auth_source] ?? $user->auth_source }}</td>
                        <td class="hidden px-4 py-3 md:table-cell">
                            @if ($mfa)
                                <span class="text-gray-700">Ja</span>
                            @else
                                <span @class(['text-gray-400' => ! $user->is_admin, 'font-medium text-amber-700' => $user->is_admin]) title="{{ $user->is_admin ? 'Administrator ohne zweiten Faktor' : '' }}">Nein</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-gray-500" @if ($user->last_login_at) title="{{ $user->last_login_at->format('d.m.Y H:i') }}" @endif>
                            {{ $user->last_login_at?->diffForHumans() ?? 'noch nie' }}
                        </td>
                        <td class="px-4 py-3 text-right"
                            x-data="{
                                open: false, x: 0, y: 0,
                                toggle() {
                                    if (this.open) { this.open = false; return; }
                                    const r = this.$refs.btn.getBoundingClientRect();
                                    this.x = Math.max(8, r.right - 208);
                                    this.y = r.bottom + 4;
                                    this.open = true;
                                },
                            }"
                            @keydown.escape.window="open = false" @scroll.window="open = false">
                            <button type="button" x-ref="btn" @click="toggle()" class="rounded-md p-1.5 text-gray-400 hover:bg-gray-100 hover:text-gray-700" aria-label="Aktionen für {{ $label }}">
                                <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor"><path d="M10 6a1.5 1.5 0 1 1 0-3 1.5 1.5 0 0 1 0 3Zm0 5.5a1.5 1.5 0 1 1 0-3 1.5 1.5 0 0 1 0 3Zm0 5.5a1.5 1.5 0 1 1 0-3 1.5 1.5 0 0 1 0 3Z"/></svg>
                            </button>
                            <template x-teleport="body">
                                <div x-show="open" x-cloak x-transition.opacity @click.outside="open = false"
                                     :style="`left: ${x}px; top: ${y}px`"
                                     class="fixed z-50 w-52 rounded-md border border-gray-200 bg-white py-1 text-left text-sm shadow-lg">
                                    <a href="{{ route('admin.users.show', $user) }}" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">Öffnen</a>
                                    @if (! $self)
                                        @if (! $user->is_admin && $user->is_active)
                                            <form method="POST" action="{{ route('admin.users.impersonate', $user) }}">
                                                @csrf
                                                <button type="submit" class="block w-full px-4 py-2 text-left text-gray-700 hover:bg-gray-100">Anmelden als {{ \Illuminate\Support\Str::limit($label, 18) }}</button>
                                            </form>
                                        @endif
                                        <button type="button" class="block w-full px-4 py-2 text-left text-gray-700 hover:bg-gray-100"
                                                @click="open = false; act('{{ $user->is_active ? 'lock' : 'unlock' }}', {{ $user->id }})">{{ $user->is_active ? 'Sperren' : 'Entsperren' }}</button>
                                        <div class="my-1 border-t border-gray-100"></div>
                                        <button type="button" class="block w-full px-4 py-2 text-left text-red-700 hover:bg-gray-100"
                                                @click="open = false; askDelete({{ $user->id }})">Löschen</button>
                                    @endif
                                </div>
                            </template>
                        </td>
                    </tr>
                @empty
                    <x-empty-state cell :colspan="7" icon="users" title="Keine Benutzer gefunden">
                        @if ($hasFilters)
                            Für diese Suche und Filter gibt es keinen Treffer.
                            <x-slot:action>
                                <x-button tag="a" href="{{ route('admin.users.index') }}" variant="secondary" size="sm">Filter zurücksetzen</x-button>
                            </x-slot:action>
                        @else
                            Sobald sich jemand anmeldet oder ein Verzeichnis synchronisiert wird, tauchen die Konten hier auf.
                        @endif
                    </x-empty-state>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $users->links() }}</div>

    {{-- Bestätigung Löschen (Auswahl oder einzelner Benutzer) --}}
    <div x-show="confirmDelete" x-cloak style="display:none" class="fixed inset-0 z-50 flex items-center justify-center p-4" @keydown.escape.window="confirmDelete = false">
        <div class="fixed inset-0 bg-gray-900/50" @click="confirmDelete = false"></div>
        <div class="relative w-full max-w-sm rounded-lg bg-white p-6 text-left shadow-xl">
            <h3 class="mb-2 text-base font-semibold text-gray-900">Benutzer löschen</h3>
            <p class="mb-6 text-sm text-gray-600"><span x-text="selected.length"></span> <span x-text="selected.length === 1 ? 'Benutzer wird' : 'Benutzer werden'"></span> endgültig entfernt. Das eigene Konto und der letzte lokale Administrator werden übersprungen.</p>
            <div class="flex justify-end gap-3">
                <x-button type="button" variant="secondary" size="sm" @click="confirmDelete = false">Abbrechen</x-button>
                <x-button type="button" variant="danger" size="sm" @click="$refs.bulkAction.value = 'delete'; $refs.bulkForm.submit()">Endgültig löschen</x-button>
            </div>
        </div>
    </div>
</div>
@endsection
