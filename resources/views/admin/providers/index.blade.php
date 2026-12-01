@extends('layouts.admin')

@section('admin-content')
<x-page-header
    title="Provider"
    description="Ein Provider ist die technische Anbindung einer Anwendung an die Anmeldung, per OpenID Connect oder SAML. Meist legst du ihn gleich beim Anlegen der Anwendung mit an. Hier siehst du alle auf einen Blick.">
    <x-slot:actions>
        <x-button tag="a" href="{{ route('admin.providers.create') }}" size="sm">
            <x-icon name="plus" class="h-4 w-4" />Provider anlegen
        </x-button>
    </x-slot:actions>
</x-page-header>

<x-table :heads="['Provider', 'Wird verwendet von', 'Zustand', '']">
    <tbody class="divide-y divide-gray-100">
        @forelse ($providers as $provider)
            <tr class="hover:bg-gray-50">
                <td class="px-4 py-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('admin.providers.show', $provider) }}" class="font-medium text-gray-900 hover:text-laravel-700">{{ $provider->name }}</a>
                        <x-provider-badge :provider="$provider" />
                    </div>
                    <code class="mt-1 block max-w-xs truncate text-xs text-gray-500" title="{{ $provider->isOidc() ? 'Client-ID' : 'Entity-ID' }}">{{ $provider->isOidc() ? $provider->oauthClient?->client_id : $provider->samlServiceProvider?->entity_id }}</code>
                </td>
                <td class="px-4 py-3 text-sm text-gray-600">
                    @forelse ($provider->applications as $app)
                        <a href="{{ route('admin.applications.show', $app) }}" class="text-laravel-600 hover:text-laravel-700">{{ $app->name }}</a>{{ $loop->last ? '' : ', ' }}
                    @empty
                        <span class="text-gray-400">noch keiner Anwendung zugeordnet</span>
                    @endforelse
                </td>
                <td class="px-4 py-3">
                    <div class="flex flex-wrap gap-1">
                        <x-badge :color="$provider->is_active ? 'green' : 'gray'">{{ $provider->is_active ? 'aktiv' : 'aus' }}</x-badge>
                        @unless ($provider->isConfigured())
                            <x-badge color="amber">unvollständig</x-badge>
                        @endunless
                    </div>
                </td>
                <td class="px-4 py-3 text-right">
                    <x-button tag="a" href="{{ route('admin.providers.show', $provider) }}" variant="secondary" size="sm">Öffnen</x-button>
                </td>
            </tr>
        @empty
            <x-empty-state cell :colspan="4" icon="key" title="Noch kein Provider angelegt">
                Ohne Provider ist eine Anwendung nur eine Kachel im Portal. Für die Anmeldung per OpenID Connect oder SAML brauchst du einen.
                <x-slot:action>
                    <x-button tag="a" href="{{ route('admin.providers.create') }}" size="sm">
                        <x-icon name="plus" class="h-4 w-4" />Provider anlegen
                    </x-button>
                </x-slot:action>
            </x-empty-state>
        @endforelse
    </tbody>
</x-table>
@endsection
