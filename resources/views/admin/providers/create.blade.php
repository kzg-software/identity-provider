@extends('layouts.admin')

@section('admin-content')
<x-page-header
    title="Provider anlegen"
    :back="route('admin.providers.index')" back-label="Alle Provider"
    description="Die technische Anbindung für die Anmeldung. Danach kannst du sie einer oder mehreren Anwendungen zuordnen." />

@if (! $type)
    <x-card title="Was verlangt die Anwendung?" description="Schau in der Anleitung der Anwendung nach, welche Angaben sie für Single Sign-On braucht.">
        <div class="grid gap-3 sm:grid-cols-2">
            <a href="{{ route('admin.providers.create', ['type' => 'oidc'] + ($application ? ['application' => $application->id] : [])) }}"
               class="block rounded-lg border border-gray-200 p-5 transition hover:border-laravel-500 hover:bg-laravel-50">
                <span class="block text-sm font-semibold text-gray-900">OpenID Connect (OAuth 2.0)</span>
                <span class="mt-1 block text-sm text-gray-600">Die Anwendung fragt nach <strong class="font-medium">Client-ID</strong>, <strong class="font-medium">Client Secret</strong> und einer <strong class="font-medium">Redirect-URL</strong>.</span>
                <span class="mt-2 block text-xs text-gray-500">Die übliche Wahl für moderne Web- und Mobile-Anwendungen.</span>
            </a>
            <a href="{{ route('admin.providers.create', ['type' => 'saml'] + ($application ? ['application' => $application->id] : [])) }}"
               class="block rounded-lg border border-gray-200 p-5 transition hover:border-laravel-500 hover:bg-laravel-50">
                <span class="block text-sm font-semibold text-gray-900">SAML 2.0</span>
                <span class="mt-1 block text-sm text-gray-600">Die Anwendung fragt nach <strong class="font-medium">Entity-ID</strong>, <strong class="font-medium">ACS-URL</strong> oder nach IdP-Metadaten.</span>
                <span class="mt-2 block text-xs text-gray-500">Üblich bei klassischer Unternehmenssoftware.</span>
            </a>
        </div>
        <p class="mt-4 text-xs text-gray-500">Sind beide möglich, nimm OpenID Connect. Es ist einfacher einzurichten.</p>
    </x-card>
@else
    <form method="POST" action="{{ route('admin.providers.store') }}" class="space-y-6">
        @csrf
        <input type="hidden" name="type" value="{{ $type }}">
        @if ($application)<input type="hidden" name="application" value="{{ $application->id }}">@endif

        @if ($application)
            <x-alert type="info">Wird nach dem Anlegen automatisch mit der Anwendung <strong>{{ $application->name }}</strong> verknüpft.</x-alert>
        @endif

        <x-card :title="$type === 'oidc' ? 'OpenID Connect (OAuth 2.0)' : 'SAML 2.0'" class="max-w-3xl">
            <div class="space-y-5">
                <div>
                    <x-input-label>Name <span class="ml-1 text-xs font-normal text-gray-400">Pflicht</span></x-input-label>
                    <x-input type="text" name="name" value="{{ old('name', $application?->name) }}" required autofocus />
                    <p class="mt-1 text-xs text-gray-500">Nur für die Verwaltung, zum Beispiel der Name der Anwendung.</p>
                </div>

                @if ($type === 'oidc')
                    @include('admin.providers._oidc-fields')
                @else
                    @include('admin.providers._saml-fields')
                @endif
            </div>
        </x-card>

        <p class="max-w-3xl text-xs text-gray-500">
            @if ($type === 'oidc')
                Nach dem Anlegen siehst du <strong>einmalig</strong> das Client Secret. Kopiere es sofort in die Anwendung.
            @else
                Nach dem Anlegen findest du die Metadaten-Adresse und die Anmelde-Adresse, die du in der Anwendung einträgst.
            @endif
        </p>

        <div class="flex gap-3">
            <x-button type="submit">Provider anlegen</x-button>
            <x-button tag="a" href="{{ route('admin.providers.index') }}" variant="link">Abbrechen</x-button>
        </div>
    </form>
@endif
@endsection
