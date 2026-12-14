@extends('layouts.admin')

@php
    $groupCatalog = $groups->map(fn ($g) => ['name' => $g->name, 'directory' => $g->directory?->name, 'members' => $g->directory_users_count])->values();
    $totalViaMapping = collect($roleStats)->sum('via_mapping');
    $prefillGroup = old('group', request('group', ''));
    $prefillDirectory = old('directory_id', request('directory'));
@endphp

@section('admin-content')
<x-page-header
    title="Rollen-Zuordnung"
    description="Wer in einer Gruppe des Verzeichnisses ist, bekommt automatisch eine Rolle. Zum Beispiel: Gruppe „IT“ ergibt die Rolle „admin“." />

{{-- Neue Zuordnung: ein Satz zum Ausfüllen --}}
<x-card class="mb-6">
    <form method="POST" action="{{ route('admin.group-role-mappings.store') }}"
          x-data="{
              group: @js($prefillGroup),
              role: @js(old('role', request('role', ''))),
              catalog: @js($groupCatalog),
              get match() { const g = this.group.trim().toLowerCase(); return g ? this.catalog.find(c => c.name.toLowerCase() === g) : null; },
          }">
        @csrf

        <div class="flex flex-wrap items-end gap-x-3 gap-y-4">
            <div class="min-w-[14rem] flex-1">
                <x-input-label>Wer in der Gruppe</x-input-label>
                <x-input type="text" name="group" list="known-ad-groups" required x-model="group" autocomplete="off" placeholder="Gruppenname" />
                <datalist id="known-ad-groups">
                    @foreach ($groups as $group)
                        <option value="{{ $group->name }}">{{ $group->directory?->name }}</option>
                    @endforeach
                </datalist>
            </div>

            <div class="min-w-[12rem] flex-1">
                <x-input-label>bekommt die Rolle</x-input-label>
                <x-input type="text" name="role" required x-model="role" autocomplete="off" placeholder="z. B. admin" />
            </div>

            @if ($directories->count() > 1)
                <div class="min-w-[10rem]">
                    <x-input-label>im Verzeichnis</x-input-label>
                    <x-select name="directory_id">
                        <option value="">egal</option>
                        @foreach ($directories as $directory)
                            <option value="{{ $directory->id }}" @selected((string) $prefillDirectory === (string) $directory->id)>{{ $directory->name }}</option>
                        @endforeach
                    </x-select>
                </div>
            @endif

            <x-button type="submit"><x-icon name="plus" class="h-4 w-4" />Hinzufügen</x-button>
        </div>

        <div class="mt-3 flex flex-wrap items-center gap-2 text-xs text-gray-500">
            <span>Rollen:</span>
            @foreach ($knownRoles as $knownRole)
                <button type="button" @click="role = @js($knownRole)"
                        :class="role === @js($knownRole) ? 'border-gray-900 bg-gray-900 text-white' : 'border-gray-200 bg-white text-gray-600 hover:border-gray-300'"
                        class="rounded-full border px-2.5 py-0.5 font-medium transition">{{ $knownRole }}</button>
            @endforeach
            <span class="ml-1"><code>admin</code> macht zum Administrator.</span>
        </div>

        <p class="mt-3 text-xs" x-show="group.trim() !== ''" x-cloak>
            <template x-if="match">
                <span class="text-emerald-700">Bekannte Gruppe mit <span x-text="match.members"></span> Mitgliedern.</span>
            </template>
            <template x-if="! match">
                <span class="text-amber-700">Diese Gruppe wurde noch nicht abgeglichen. Die Zuordnung greift, sobald jemand in einer Gruppe mit diesem Namen auftaucht.</span>
            </template>
        </p>

        @foreach (['group', 'role', 'directory_id', 'claims'] as $field)
            @error($field)<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
        @endforeach
    </form>
</x-card>

{{-- Zuordnungen --}}
@if ($roleStats === [])
    <x-card class="mb-6">
        <x-empty-state icon="signpost" title="Noch keine Zuordnung">
            Ohne Zuordnung bekommt niemand aus dem Verzeichnis automatisch eine Rolle. Lege oben die erste an, zum Beispiel für die Gruppe deiner IT-Abteilung die Rolle <code>admin</code>.
        </x-empty-state>
    </x-card>
@else
    <div class="mb-6 space-y-4">
        @foreach ($roleStats as $role => $stat)
            <section class="overflow-hidden rounded-lg border border-gray-200 bg-white">
                <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-gray-200 bg-gray-50 px-4 py-2.5">
                    <h2 class="flex items-center gap-2 text-sm font-semibold text-gray-900">
                        {{ $role }}
                        @if ($role === 'admin')<x-badge color="amber">Administrator</x-badge>@endif
                    </h2>
                    <p class="text-xs text-gray-500">
                        {{ $stat['via_mapping'] }} Benutzer über Gruppen
                        {{ $stat['sample'] ? '(z. B. '.implode(', ', $stat['sample']).')' : '' }}
                        {{ $stat['manual'] > 0 ? ', '.$stat['manual'].' manuell vergeben' : '' }}
                    </p>
                </div>

                <ul class="divide-y divide-gray-100">
                    @foreach ($stat['mappings'] as $mapping)
                        <li class="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-2.5 text-sm">
                            <span class="min-w-0 flex-1">
                                <span class="font-medium text-gray-900">{{ $mapping->groupLabel() }}</span>
                                @unless ($mapping->directory_group_id)
                                    <span class="text-xs text-gray-400">(nach Name)</span>
                                @endunless
                                <span class="ml-2 text-xs text-gray-500">{{ $mapping->directoryLabel() }}</span>
                            </span>
                            @if ($mapping->directory_group_id)
                                <span class="text-xs text-gray-500">
                                    <x-badge color="green">Gruppe verknüpft</x-badge>
                                    {{ $groups->firstWhere('id', $mapping->directory_group_id)?->directory_users_count ?? 0 }} Mitglieder
                                </span>
                            @else
                                <x-badge color="amber">Noch nicht gefunden</x-badge>
                            @endif
                            <x-confirm-form :action="route('admin.group-role-mappings.destroy', $mapping)"
                                            message="Zuordnung „{{ $mapping->groupLabel() }} → {{ $role }}“ löschen? Betroffene Benutzer verlieren die Rolle beim nächsten Abgleich."
                                            label="Löschen" size="sm" icon-only />
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>
@endif

@unless (isset($roleStats['admin']))
    <x-alert type="info">
        Es gibt keine Zuordnung für die Rolle <code>admin</code>. Verzeichnis-Konten können so nicht über eine Gruppe zum Administrator werden. Lokale Administratoren sind nicht betroffen.
    </x-alert>
@endunless

<details class="rounded-lg border border-gray-200 bg-white">
    <summary class="cursor-pointer px-5 py-3.5 text-sm font-semibold text-gray-900">So funktioniert die Rollen-Zuordnung</summary>
    <ul class="list-disc space-y-1.5 border-t border-gray-200 px-9 py-4 text-sm text-gray-600">
        <li>Beim Abgleich mit dem Verzeichnis liest das System die Gruppen jedes Benutzers, verschachtelte Gruppen eingeschlossen.</li>
        <li>Wer in einer zugeordneten Gruppe ist, bekommt die Rolle. Wer die Gruppe verlässt, verliert sie beim nächsten Abgleich.</li>
        <li>Neue und gelöschte Zuordnungen gelten erst ab dem nächsten Abgleich (<a href="{{ route('admin.directories.index') }}" class="text-laravel-700 underline">Verzeichnisse, Jetzt abgleichen</a>).</li>
        <li>Rollen, die du bei einem <a href="{{ route('admin.users.index') }}" class="text-laravel-700 underline">Benutzer</a> von Hand vergeben hast, bleiben unberührt.</li>
    </ul>
</details>
@endsection
