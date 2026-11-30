@extends('layouts.admin')

@section('admin-content')
<x-page-header
    title="Verzeichnis anlegen"
    :back="route('admin.directories.index')" back-label="Alle Verzeichnisse"
    description="In drei Schritten: Grundlagen, Verbindung, und wenn nötig weitere Einstellungen. Wirklich nötig sind nur die Angaben mit „Pflicht“." />

<form method="POST" action="{{ route('admin.directories.store') }}" class="max-w-4xl">
    @csrf
    @include('admin.directories._form')

    <div class="sticky bottom-0 z-10 mt-6 -mx-4 border-t border-gray-200 bg-gray-100 px-4 py-3 sm:mx-0 sm:rounded-lg sm:border sm:bg-white">
        <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
            <x-button type="submit">Verzeichnis speichern</x-button>
            <label class="flex items-center gap-2 text-sm text-gray-700">
                <x-checkbox name="is_active" value="1" :checked="old('is_active', true)" />
                Gleich aktivieren
            </label>
            <label class="flex items-center gap-2 text-sm text-gray-700">
                <x-checkbox name="sync_now" value="1" :checked="old('sync_now', true)" />
                Danach sofort Benutzer und Gruppen abgleichen
            </label>
            <a href="{{ route('admin.directories.index') }}" class="ml-auto text-sm text-gray-500 underline hover:text-gray-800">Abbrechen</a>
        </div>
    </div>
</form>
@endsection
