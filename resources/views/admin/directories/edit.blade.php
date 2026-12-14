@extends('layouts.admin')

@section('admin-content')
<x-page-header
    :title="'Verzeichnis bearbeiten: '.$directory->name"
    :back="route('admin.directories.show', $directory)" back-label="Zurück zur Übersicht"
    description="Änderungen gelten ab der nächsten Anmeldung und dem nächsten Abgleich. Mit „Verbindung prüfen“ kannst du die Angaben vorher ausprobieren." />

<form method="POST" action="{{ route('admin.directories.update', $directory) }}" class="max-w-4xl">
    @csrf
    @method('PUT')
    @include('admin.directories._form')

    <div class="sticky bottom-0 z-10 mt-6 -mx-4 border-t border-gray-200 bg-gray-100 px-4 py-3 sm:mx-0 sm:rounded-lg sm:border sm:bg-white">
        <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
            <x-button type="submit">Änderungen speichern</x-button>
            <label class="flex items-center gap-2 text-sm text-gray-700">
                <x-checkbox name="is_active" value="1" :checked="old('is_active', $directory->is_active)" />
                Verzeichnis aktiv
            </label>
            <a href="{{ route('admin.directories.show', $directory) }}" class="ml-auto text-sm text-gray-500 underline hover:text-gray-800">Abbrechen</a>
        </div>
    </div>
</form>
@endsection
