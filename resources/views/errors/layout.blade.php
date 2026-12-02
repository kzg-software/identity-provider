{{--
    Gemeinsames Gerüst aller Fehlerseiten (404, 403, 500 …) im Aussehen der Anmeldeseite:
    Marke oben, Karte in der Mitte, Farbschema-Umschalter darunter.

    Erwartet:  $code   Statuscode, groß angezeigt
               $title  Überschrift
               $text   erklärender Satz (optional)
               $hint   zusätzlicher Hinweis, z. B. die Meldung der Anwendung (optional)
               $icon   Name des Symbols: search | lock | clock | bolt | wrench (optional)

    Die Seite muss auch dann erscheinen, wenn Datenbank oder Sitzung gerade nicht
    funktionieren – daher keine Abfragen und keine Abhängigkeit von Anmeldung oder Flash-Meldungen.
--}}
@extends('layouts.app')

@section('body-class', 'idp-error-page')

@section('content')
@php
    $icons = [
        'search' => 'm21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z',
        'lock' => 'M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z',
        'clock' => 'M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
        'bolt' => 'm3.75 13.5 10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75Z',
        'wrench' => 'M11.42 15.17 17.25 21A2.652 2.652 0 0 0 21 17.25l-5.877-5.877M11.42 15.17l2.496-3.03c.317-.384.74-.626 1.208-.766M11.42 15.17l-4.655 5.653a2.548 2.548 0 1 1-3.586-3.586l6.837-5.63m5.108-.233c.55-.164 1.163-.188 1.743-.14a4.5 4.5 0 0 0 4.486-6.336l-3.276 3.277a3.004 3.004 0 0 1-2.25-2.25l3.276-3.276a4.5 4.5 0 0 0-6.336 4.486c.091 1.076-.071 2.264-.904 2.95l-.102.085m-1.745 1.437L5.909 7.5H4.5L2.25 3.75l1.5-1.5L7.5 4.5v1.409l4.26 4.26m-1.745 1.437 1.745-1.437m6.615 8.206L15.75 15.75M4.867 19.125h.008v.008h-.008v-.008Z',
    ];
    $iconPath = $icons[$icon ?? 'search'] ?? $icons['search'];
@endphp

<div class="idp-login idp-login--centered min-h-screen flex flex-col bg-gray-100">
    <div class="flex-1 w-full flex flex-col items-center justify-center px-4 py-10">
        <div class="idp-login-brand mb-6 flex flex-col items-center">
            <x-brand-mark context="login" />
            @if (! empty($loginTitle))
                <span class="text-xl font-semibold text-gray-800">{{ $loginTitle }}</span>
            @endif
        </div>

        <div class="idp-login-card w-full sm:max-w-md px-6 py-10 bg-white shadow-sm sm:rounded-lg border border-gray-200 text-center">
            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-laravel-50 text-laravel-600">
                <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $iconPath }}"/></svg>
            </div>

            <p class="mt-5 text-5xl font-bold tracking-tight text-laravel-600">{{ $code }}</p>
            <h1 class="mt-2 text-xl font-semibold text-gray-900">{{ $title }}</h1>

            @if (! empty($text))
                <p class="mt-3 text-sm text-gray-600">{{ $text }}</p>
            @endif

            @if (! empty($hint))
                <p class="mt-4 rounded-md border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-700">{{ $hint }}</p>
            @endif

            <div class="mt-8 flex flex-col-reverse items-stretch justify-center gap-3 sm:flex-row sm:items-center">
                <button type="button" onclick="if (history.length > 1) { history.back(); } else { location.href = '{{ url('/') }}'; }"
                        class="inline-flex items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                    Zurück
                </button>
                <a href="{{ url('/') }}"
                   class="inline-flex items-center justify-center rounded-md bg-laravel-600 px-4 py-2 text-sm font-medium text-white hover:bg-laravel-700">
                    Zur Startseite
                </a>
            </div>
        </div>

        <div class="mt-6">
            <x-theme-toggle />
        </div>
    </div>

    <footer class="shrink-0 w-full px-4 pb-5 text-center text-xs text-gray-400">
        {{ $systemName }}
    </footer>
</div>
@endsection
