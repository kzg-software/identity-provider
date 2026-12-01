@extends('layouts.admin')

@php
    $active = $certificates->first(fn ($e) => $e['model']->is_active);
    $older = $certificates->reject(fn ($e) => $e['model']->is_active);
    $daysLeft = fn ($date) => $date ? (int) now()->startOfDay()->diffInDays($date->copy()->startOfDay(), false) : null;
@endphp

@section('admin-content')
<x-page-header
    title="SAML-Zertifikate"
    description="Mit diesem Zertifikat unterschreibt das System die SAML-Antworten an Anwendungen. Anwendungen bekommen den öffentlichen Teil über die Metadaten-Adresse unten.">
    <x-slot:actions>
        <x-confirm-form :action="route('admin.saml-certificates.rotate')" method="POST"
                        variant="secondary" icon="arrow-path" size="sm"
                        title="Neues Zertifikat erzeugen"
                        message="Ein neues Zertifikat wird erzeugt und sofort zum Unterschreiben benutzt. Das bisherige bleibt in den Metadaten, damit ältere Signaturen prüfbar sind. Anwendungen, die das Zertifikat fest eingetragen haben, müssen es danach austauschen."
                        label="Neues Zertifikat erzeugen" />
    </x-slot:actions>
</x-page-header>

<div class="space-y-6">
    {{-- Aktuelles Zertifikat --}}
    @if ($active)
        @php $left = $daysLeft($active['model']->expires_at); @endphp
        <div class="rounded-lg border border-gray-200 bg-white p-5">
            <div class="flex flex-wrap items-center gap-4">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full {{ $left !== null && $left < 0 ? 'bg-red-100 text-red-700' : ($active['expiring_soon'] ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700') }}">
                    <x-icon :name="$active['expiring_soon'] ? 'warning' : 'check'" class="h-5 w-5" />
                </span>
                <div class="min-w-0 flex-1">
                    <h2 class="text-base font-semibold text-gray-900">
                        @if ($left !== null && $left < 0)
                            Das Zertifikat ist abgelaufen
                        @elseif ($active['expiring_soon'])
                            Zeit für ein neues Zertifikat
                        @else
                            Alles in Ordnung
                        @endif
                    </h2>
                    <p class="text-sm text-gray-500">
                        Unterschrieben wird mit „{{ $active['model']->name }}“.
                        @if ($left === null)
                            Es ist kein Ablaufdatum hinterlegt.
                        @elseif ($left < 0)
                            Es ist seit {{ abs($left) }} {{ abs($left) === 1 ? 'Tag' : 'Tagen' }} abgelaufen. Erzeuge ein neues.
                        @elseif ($active['expiring_soon'])
                            Es läuft in {{ $left }} {{ $left === 1 ? 'Tag' : 'Tagen' }} ab ({{ $active['model']->expires_at->format('d.m.Y') }}).
                        @else
                            Gültig bis {{ $active['model']->expires_at->format('d.m.Y') }} (noch {{ $left }} Tage).
                        @endif
                    </p>
                </div>
            </div>

            <dl class="mt-5 grid gap-4 border-t border-gray-100 pt-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <dt class="text-xs text-gray-500">Verfahren</dt>
                    <dd class="mt-1 text-gray-900">{{ $active['model']->algorithm }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500">Ausgestellt am</dt>
                    <dd class="mt-1 text-gray-900">{{ $active['model']->issued_at?->format('d.m.Y H:i') ?? '–' }}</dd>
                </div>
                <div class="sm:col-span-2">
                    <dt class="text-xs text-gray-500">Fingerabdruck</dt>
                    <dd class="mt-1"><code class="break-all rounded bg-gray-100 px-1 py-0.5 text-xs">{{ $active['model']->fingerprint }}</code></dd>
                </div>
            </dl>
        </div>
    @else
        <x-card>
            <x-empty-state icon="lock-closed" title="Noch kein Zertifikat">
                Beim ersten SAML-Login wird automatisch eines erzeugt. Du kannst auch jetzt schon eines erzeugen.
            </x-empty-state>
        </x-card>
    @endif

    {{-- Adresse für Anwendungen --}}
    <x-card title="Metadaten-Adresse" description="Diese Adresse gibst du der Anwendung, wenn sie nach den IdP-Metadaten fragt. Sie enthält Zertifikat, Anmelde- und Abmelde-Adresse.">
        <x-copy-code :code="url('/saml/metadata')" />
    </x-card>

    {{-- Frühere Zertifikate --}}
    @if ($older->isNotEmpty())
        <x-card title="Frühere Zertifikate" description="Unterschreiben nichts mehr, bleiben aber veröffentlicht, damit ältere Signaturen prüfbar sind.">
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach ($older as $entry)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2 first:pt-0 last:pb-0">
                        <span>{{ $entry['model']->name }}
                            <span class="ml-2 text-gray-500">ausgestellt {{ $entry['model']->issued_at?->format('d.m.Y') ?? '–' }}</span></span>
                        <span class="text-xs text-gray-500">
                            {{ $entry['model']->expires_at ? 'läuft ab '.$entry['model']->expires_at->format('d.m.Y') : '' }}
                        </span>
                    </li>
                @endforeach
            </ul>
        </x-card>
    @endif

    <details class="rounded-lg border border-gray-200 bg-white px-5 py-3 text-sm text-gray-600">
        <summary class="cursor-pointer select-none font-medium text-gray-700">Was passiert bei einem Wechsel?</summary>
        <ul class="mt-3 list-disc space-y-1 pl-5">
            <li>Das neue Zertifikat unterschreibt ab sofort. Das alte bleibt in den Metadaten.</li>
            <li>Anwendungen, die die Metadaten-Adresse regelmäßig abrufen, übernehmen das neue Zertifikat selbst.</li>
            <li>Bei Anwendungen, in die das Zertifikat von Hand eingetragen wurde, muss es dort ausgetauscht werden. Am besten vor dem Ablauf wechseln.</li>
        </ul>
    </details>
</div>
@endsection
