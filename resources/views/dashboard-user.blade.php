@extends('layouts.portal')

@section('admin-content')
@php
    $hour = (int) now()->format('G');
    $greeting = match (true) {
        $hour < 11 => 'Guten Morgen',
        $hour < 18 => 'Guten Tag',
        default => 'Guten Abend',
    };

    // Suchtext je Anwendung, damit die Suche ohne Neuladen filtern kann.
    $haystack = fn (\App\Models\Application $a) => mb_strtolower(trim($a->name.' '.$a->description.' '.$a->category));
    $showSearch = $applications->count() >= 6;
@endphp

<div class="mb-6">
    <h1 class="text-xl font-semibold text-gray-900">Meine Anwendungen</h1>
    <p class="mt-1 text-sm text-gray-500">
        {{ $greeting }}, {{ auth()->user()->display_name ?: auth()->user()->name }}.
        @if ($applications->isEmpty())
            Hier erscheinen die Anwendungen, die dir freigegeben wurden.
        @else
            Ein Klick öffnet die Anwendung. Mit dem Stern heftest du die wichtigsten oben an.
        @endif
    </p>
</div>

@if ($applications->isEmpty())
    <x-empty-state icon="grid" title="Noch keine Anwendung freigegeben">
        Wende dich an deine Administration, falls du Zugriff auf eine bestimmte Anwendung benötigst.
    </x-empty-state>
@else
    <div x-data="{
            q: '',
            ids: @js($applications->pluck('id')->map(fn ($id) => (string) $id)->values()),
            texts: @js($applications->map(fn ($a) => $haystack($a))->values()),
            pinned: (() => { try { return JSON.parse(localStorage.getItem('portal_pinned') || '[]').map(String); } catch (e) { return []; } })(),
            isPinned(id) { return this.pinned.includes(String(id)); },
            toggle(id) {
                id = String(id);
                this.pinned = this.isPinned(id) ? this.pinned.filter(x => x !== id) : [...this.pinned, id];
                try { localStorage.setItem('portal_pinned', JSON.stringify(this.pinned)); } catch (e) {}
            },
            match(text) { const q = this.q.trim().toLowerCase(); return q === '' || text.includes(q); },
            any(list) { return list.some(t => this.match(t)); },
            get pinnedCount() { return this.ids.filter((id, i) => this.isPinned(id) && this.match(this.texts[i])).length; },
            get found() { return this.texts.some(t => this.match(t)); },
         }">

        @if ($showSearch)
            <div class="relative mb-8 max-w-md">
                <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" /></svg>
                <x-input type="search" x-model="q" placeholder="Anwendung suchen" class="!pl-9" aria-label="Anwendung suchen" />
            </div>
        @endif

        <div class="space-y-8">
            {{-- Angeheftet (Auswahl pro Browser) --}}
            <section x-show="pinnedCount > 0" x-cloak style="display:none">
                <h2 class="mb-3 text-sm font-semibold text-gray-900">Angeheftet</h2>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                    @foreach ($applications as $application)
                        <div x-show="isPinned({{ $application->id }}) && match(texts[{{ $loop->index }}])" x-cloak style="display:none">
                            <x-application-tile :application="$application" />
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- Bereiche entstehen aus dem "Bereich"-Feld der Anwendung (Administration) --}}
            @foreach ($categorizedApplications as $category => $apps)
                <section x-show="any(@js($apps->map(fn ($a) => $haystack($a))->values()))">
                    <h2 class="mb-3 flex items-center gap-2 text-sm font-semibold text-gray-900">
                        {{ $category }}
                        <span class="text-xs font-normal text-gray-400">{{ $apps->count() }}</span>
                    </h2>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                        @foreach ($apps as $application)
                            <div x-show="match(@js($haystack($application)))">
                                <x-application-tile :application="$application" />
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach

            @if ($uncategorizedApplications->isNotEmpty())
                <section x-show="any(@js($uncategorizedApplications->map(fn ($a) => $haystack($a))->values()))">
                    @if ($categorizedApplications->isNotEmpty())
                        <h2 class="mb-3 flex items-center gap-2 text-sm font-semibold text-gray-900">
                            Weitere Anwendungen
                            <span class="text-xs font-normal text-gray-400">{{ $uncategorizedApplications->count() }}</span>
                        </h2>
                    @endif
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                        @foreach ($uncategorizedApplications as $application)
                            <div x-show="match(@js($haystack($application)))">
                                <x-application-tile :application="$application" />
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            <p x-show="! found" x-cloak style="display:none" class="py-8 text-center text-sm text-gray-500">
                Keine Anwendung gefunden für „<span x-text="q"></span>“.
            </p>
        </div>
    </div>
@endif
@endsection
