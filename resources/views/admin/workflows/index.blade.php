@extends('layouts.admin')

@php
    /** Die Schritte eines Ablaufs als eine Zeile aus kleinen Marken. */
    $steps = fn (int $id) => $outlines[$id] ?? [];
@endphp

@section('admin-content')
<x-page-header
    title="Workflows"
    description="Zusätzliche Schritte bei der Anmeldung, beim Öffnen einer Anwendung und nach bestimmten Ereignissen. Die Standardabläufe sind vorbelegt, du musst nichts ändern." />

<div class="space-y-6">
    {{-- Standard-Abläufe --}}
    <x-card title="Standard" description="Gelten für alle Anwendungen, solange eine Anwendung keinen eigenen Ablauf hat.">
        <ul class="divide-y divide-gray-100">
            @foreach ($globals as $workflow)
                <li class="flex flex-wrap items-start gap-x-4 gap-y-2 py-4 first:pt-0 last:pb-0">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ route('admin.workflows.edit', $workflow) }}" class="text-sm font-semibold text-gray-900 hover:text-laravel-700">{{ $workflow->name }}</a>
                            <x-badge color="green">immer aktiv</x-badge>
                        </div>
                        <p class="mt-0.5 text-sm text-gray-500">
                            {{ $workflow->phase === 'login' ? 'Läuft bei der Anmeldung, bevor man drin ist.' : 'Läuft, wenn ein angemeldetes Konto eine Anwendung öffnet.' }}
                        </p>
                        @if ($steps($workflow->id) !== [])
                            <p class="mt-2 flex flex-wrap items-center gap-1.5 text-xs text-gray-600">
                                <span class="text-gray-400">Schritte:</span>
                                @foreach ($steps($workflow->id) as $label)
                                    <span class="rounded bg-gray-100 px-1.5 py-0.5">{{ $label }}</span>
                                @endforeach
                            </p>
                        @else
                            <p class="mt-2 text-xs text-gray-400">Keine zusätzlichen Schritte, nur die normale Anmeldung.</p>
                        @endif
                    </div>
                    <div class="flex shrink-0 items-center gap-3">
                        <span class="hidden text-xs text-gray-400 sm:inline">Version {{ $workflow->version }}, geändert {{ $workflow->updated_at?->format('d.m.Y') }}</span>
                        <x-button tag="a" href="{{ route('admin.workflows.edit', $workflow) }}" variant="secondary" size="sm">
                            <x-icon name="pencil" class="h-4 w-4" />Bearbeiten
                        </x-button>
                    </div>
                </li>
            @endforeach
        </ul>
    </x-card>

    {{-- Eigene Abläufe je Anwendung --}}
    <x-card title="Eigener Ablauf für eine Anwendung" description="Ersetzt für diese eine Anwendung den Standard. Anlegen in der Anwendung, Reiter „Workflow“.">
        @if ($overrides->isEmpty())
            <p class="text-sm text-gray-500">Keine Anwendung hat einen eigenen Ablauf. Das ist der Normalfall.</p>
        @else
            <ul class="divide-y divide-gray-100">
                @foreach ($overrides as $workflow)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2.5 first:pt-0 last:pb-0">
                        <div class="min-w-0">
                            <a href="{{ route('admin.workflows.edit', $workflow) }}" class="text-sm font-medium text-gray-900 hover:text-laravel-700">{{ $workflow->application?->name ?? $workflow->name }}</a>
                            <p class="text-xs text-gray-500">
                                {{ ($workflow->phase === 'login' ? 'Bei der Anmeldung' : 'Beim Öffnen').($steps($workflow->id) !== [] ? ': '.implode(' → ', $steps($workflow->id)) : '') }}
                            </p>
                        </div>
                        <x-badge :color="$workflow->is_active ? 'green' : 'gray'">{{ $workflow->is_active ? 'aktiv' : 'inaktiv' }}</x-badge>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>

    {{-- Ereignisse --}}
    <x-card title="Auf Ereignisse reagieren" description="Laufen im Hintergrund, zum Beispiel bei „Anmeldung fehlgeschlagen“ oder „neues Gerät“: Administratoren benachrichtigen, ein Konto sperren oder einen Webhook aufrufen.">
        <x-slot:actions>
            <form method="POST" action="{{ route('admin.workflows.events.store') }}">
                @csrf
                <x-button type="submit" size="sm"><x-icon name="plus" class="h-4 w-4" />Neu</x-button>
            </form>
        </x-slot:actions>

        @if ($events->isEmpty())
            <p class="text-sm text-gray-500">Noch nichts eingerichtet. Mit „Neu“ legst du einen Ablauf an, zum Beispiel: Bei „neues Gerät“ eine Mail an die Administratoren.</p>
        @else
            <ul class="divide-y divide-gray-100">
                @foreach ($events as $workflow)
                    @php
                        $trigger = collect($workflow->graph['nodes'] ?? [])->firstWhere('type', 'trigger');
                        $when = collect($trigger['config']['events'] ?? [])->map(fn ($e) => \App\Workflow\EventTriggers::label($e))->implode(', ');
                        $line = ($when !== '' ? 'Bei '.$when : 'Noch kein Auslöser gewählt').($steps($workflow->id) !== [] ? ': '.implode(' → ', $steps($workflow->id)) : '');
                    @endphp
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2.5 first:pt-0 last:pb-0">
                        <div class="min-w-0">
                            <a href="{{ route('admin.workflows.edit', $workflow) }}" class="text-sm font-medium text-gray-900 hover:text-laravel-700">{{ $workflow->name }}</a>
                            <p class="text-xs text-gray-500">{{ $line }}</p>
                        </div>
                        <x-badge :color="$workflow->is_active ? 'green' : 'gray'">{{ $workflow->is_active ? 'aktiv' : 'inaktiv' }}</x-badge>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>
</div>
@endsection
