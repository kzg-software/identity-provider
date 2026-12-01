@extends('layouts.admin')

@php
    $active = $keys->first(fn ($e) => $e['model']->is_active);
    $older = $keys->reject(fn ($e) => $e['model']->is_active);
    $daysLeft = fn ($date) => (int) now()->startOfDay()->diffInDays($date->copy()->startOfDay(), false);
@endphp

@section('admin-content')
<x-page-header
    title="OIDC-Schlüssel"
    description="Mit diesem Schlüssel unterschreibt das System die Tokens, die Anwendungen bei OpenID Connect bekommen. Anwendungen prüfen die Unterschrift über die öffentliche Adresse unten.">
    <x-slot:actions>
        <x-confirm-form :action="route('admin.oidc-keys.rotate')" method="POST"
                        variant="secondary" icon="arrow-path" size="sm"
                        title="Neuen Schlüssel erzeugen"
                        message="Ein neuer Schlüssel wird erzeugt und sofort zum Unterschreiben benutzt. Der bisherige bleibt, damit schon ausgestellte Tokens bis zu ihrem Ablauf prüfbar sind. Anwendungen holen sich den neuen Schlüssel selbst."
                        label="Neuen Schlüssel erzeugen" />
    </x-slot:actions>
</x-page-header>

<div class="space-y-6">
    {{-- Aktueller Schlüssel --}}
    @if ($active)
        @php $left = $daysLeft($active['expires_at']); @endphp
        <div class="rounded-lg border border-gray-200 bg-white p-5">
            <div class="flex flex-wrap items-center gap-4">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full {{ $left < 0 ? 'bg-red-100 text-red-700' : ($active['expiring_soon'] ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700') }}">
                    <x-icon :name="$active['expiring_soon'] ? 'warning' : 'check'" class="h-5 w-5" />
                </span>
                <div class="min-w-0 flex-1">
                    <h2 class="text-base font-semibold text-gray-900">
                        @if ($left < 0)
                            Der Schlüssel ist älter als ein Jahr
                        @elseif ($active['expiring_soon'])
                            Zeit für einen neuen Schlüssel
                        @else
                            Alles in Ordnung
                        @endif
                    </h2>
                    <p class="text-sm text-gray-500">
                        Unterschrieben wird mit <code class="rounded bg-gray-100 px-1 text-xs">{{ $active['model']->kid }}</code>.
                        @if ($left < 0)
                            Empfohlen wird ein Wechsel nach einem Jahr. Erzeuge einen neuen Schlüssel.
                        @elseif ($active['expiring_soon'])
                            Ein Wechsel ist in {{ $left }} {{ $left === 1 ? 'Tag' : 'Tagen' }} fällig ({{ $active['expires_at']->format('d.m.Y') }}).
                        @else
                            Nächster Wechsel empfohlen bis {{ $active['expires_at']->format('d.m.Y') }} (in {{ $left }} Tagen).
                        @endif
                    </p>
                </div>
            </div>

            <dl class="mt-5 grid gap-4 border-t border-gray-100 pt-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <dt class="text-xs text-gray-500">Verfahren</dt>
                    <dd class="mt-1 text-gray-900">{{ $active['model']->algorithm.($active['bits'] ? ', '.$active['bits'].' Bit' : '') }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500">Erzeugt am</dt>
                    <dd class="mt-1 text-gray-900">{{ $active['model']->created_at->format('d.m.Y H:i') }}</dd>
                </div>
                <div class="sm:col-span-2">
                    <dt class="text-xs text-gray-500">Fingerabdruck</dt>
                    <dd class="mt-1"><code class="break-all rounded bg-gray-100 px-1 py-0.5 text-xs">{{ $active['fingerprint'] }}</code></dd>
                </div>
            </dl>
        </div>
    @else
        <x-card>
            <x-empty-state icon="key" title="Noch kein Schlüssel">
                Beim ersten OpenID-Connect-Login wird automatisch einer erzeugt. Du kannst auch jetzt schon einen erzeugen.
            </x-empty-state>
        </x-card>
    @endif

    {{-- Adresse für Anwendungen --}}
    <x-card title="Öffentliche Adresse (JWKS)" description="Diese Adresse tragen Anwendungen ein, wenn sie nach dem Schlüssel fragen. Sie enthält nur den öffentlichen Teil.">
        <x-copy-code :code="url('/.well-known/jwks.json')" />
    </x-card>

    {{-- Frühere Schlüssel --}}
    @if ($older->isNotEmpty())
        <x-card title="Frühere Schlüssel" description="Unterschreiben nichts mehr, bleiben aber veröffentlicht, damit ältere Tokens gültig bleiben.">
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach ($older as $entry)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2 first:pt-0 last:pb-0">
                        <span><code class="rounded bg-gray-100 px-1 text-xs">{{ $entry['model']->kid }}</code>
                            <span class="ml-2 text-gray-500">erzeugt {{ $entry['model']->created_at->format('d.m.Y') }}</span></span>
                        <span class="text-xs text-gray-500">{{ $entry['model']->algorithm.($entry['bits'] ? ', '.$entry['bits'].' Bit' : '') }}</span>
                    </li>
                @endforeach
            </ul>
        </x-card>
    @endif

    <details class="rounded-lg border border-gray-200 bg-white px-5 py-3 text-sm text-gray-600">
        <summary class="cursor-pointer select-none font-medium text-gray-700">Wann sollte ich den Schlüssel wechseln?</summary>
        <ul class="mt-3 list-disc space-y-1 pl-5">
            <li>Regelmäßig, etwa einmal im Jahr. Die Anzeige oben erinnert dich rechtzeitig.</li>
            <li>Sofort, wenn der Verdacht besteht, dass der private Schlüssel in falsche Hände geraten ist.</li>
            <li>Der Wechsel ist unkritisch: Angemeldete Benutzer bleiben angemeldet, und Anwendungen laden den neuen Schlüssel selbst.</li>
        </ul>
    </details>
</div>
@endsection
