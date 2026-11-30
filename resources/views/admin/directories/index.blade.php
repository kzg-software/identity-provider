@extends('layouts.admin')

@section('admin-content')
<x-page-header
    title="Verzeichnisse"
    description="Ein Verzeichnis ist die Benutzerdatenbank deiner Firma, meist Active Directory. Von dort holt das System Benutzer und Gruppen, und Mitarbeiter melden sich mit ihrem gewohnten Passwort an.">
    <x-slot:actions>
        <x-button tag="a" href="{{ route('admin.directories.create') }}" size="sm">
            <x-icon name="plus" class="h-4 w-4" />Verzeichnis anlegen
        </x-button>
    </x-slot:actions>
</x-page-header>

@if ($directories->isEmpty())
    <x-card>
        <div class="max-w-2xl">
            <h2 class="text-base font-semibold text-gray-900">Noch kein Verzeichnis verbunden</h2>
            <p class="mt-1 text-sm text-gray-600">
                Ohne Verzeichnis funktionieren nur lokale Konten, die du von Hand anlegst. Ein Verzeichnis ist freiwillig,
                spart aber viel Arbeit: Konten, Gruppen und Passwörter bleiben dort, wo sie schon gepflegt werden.
            </p>

            <h3 class="mt-5 text-sm font-semibold text-gray-900">Das brauchst du</h3>
            <ul class="mt-2 space-y-2 text-sm text-gray-600">
                <li><span class="font-medium text-gray-900">Die Adresse eines Domain Controllers</span>, zum Beispiel <code class="rounded bg-gray-100 px-1">dc01.firma.local</code>. Der Server muss von hier aus erreichbar sein (Port 389 oder 636).</li>
                <li><span class="font-medium text-gray-900">Ein Dienstkonto mit Leserechten</span> und sein Passwort. Ein normales Benutzerkonto genügt, ein Domänen-Administrator ist nicht nötig.</li>
                <li><span class="font-medium text-gray-900">Den Namen deiner Domain</span>, zum Beispiel <code class="rounded bg-gray-100 px-1">firma.local</code>. Daraus schlägt das Formular den Rest vor.</li>
            </ul>

            <div class="mt-6">
                <x-button tag="a" href="{{ route('admin.directories.create') }}">
                    <x-icon name="plus" class="h-4 w-4" />Verzeichnis anlegen
                </x-button>
            </div>
        </div>
    </x-card>
@else
    <ul class="divide-y divide-gray-200 overflow-hidden rounded-lg border border-gray-200 bg-white">
        @foreach ($directories as $directory)
            @php $health = \App\Directory\DirectoryHealth::for($directory); @endphp
            <li class="flex flex-col gap-4 p-5 sm:flex-row sm:items-start sm:justify-between">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span @class([
                            'h-2.5 w-2.5 shrink-0 rounded-full',
                            'bg-emerald-500' => $health['color'] === 'green',
                            'bg-amber-500' => $health['color'] === 'amber',
                            'bg-red-500' => $health['color'] === 'red',
                            'bg-gray-400' => $health['color'] === 'gray',
                        ]) aria-hidden="true"></span>
                        <a href="{{ route('admin.directories.show', $directory) }}" class="text-base font-semibold text-gray-900 hover:underline">{{ $directory->name }}</a>
                        <x-badge>{{ ['active_directory' => 'Active Directory', 'ldap' => 'LDAP'][$directory->type] ?? $directory->type }}</x-badge>
                        @unless ($directory->is_active)<x-badge>inaktiv</x-badge>@endunless
                    </div>

                    <p @class([
                        'mt-1.5 text-sm',
                        'text-red-700' => $health['color'] === 'red',
                        'text-amber-700' => $health['color'] === 'amber',
                        'text-gray-600' => ! in_array($health['color'], ['red', 'amber'], true),
                    ])><span class="font-medium">{{ $health['title'] }}.</span> {{ $health['reason'] }}</p>

                    <p class="mt-2 text-xs text-gray-500">
                        {{ $directory->domain ?: $directory->ldap_server ?: 'keine Adresse hinterlegt' }}
                        <span class="mx-1 text-gray-300">·</span>
                        <a href="{{ route('admin.users.index', ['directory' => $directory->id]) }}" class="hover:underline">{{ $directory->users_count }} Benutzer</a>
                        <span class="mx-1 text-gray-300">·</span>
                        {{ $directory->directory_groups_count }} {{ $directory->directory_groups_count === 1 ? 'Gruppe' : 'Gruppen' }}
                    </p>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    @if ($directory->is_active)
                        <form method="POST" action="{{ route('admin.directories.sync', $directory) }}">
                            @csrf
                            <x-button type="submit" variant="secondary" size="sm"><x-icon name="arrow-path" class="h-4 w-4" />Jetzt abgleichen</x-button>
                        </form>
                    @endif
                    <x-button tag="a" href="{{ route('admin.directories.show', $directory) }}" variant="secondary" size="sm">Öffnen</x-button>
                </div>
            </li>
        @endforeach
    </ul>
@endif
@endsection
