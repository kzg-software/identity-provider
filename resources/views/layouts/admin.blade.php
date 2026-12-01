@extends('layouts.app')

@section('body-class', 'idp-admin-page')

@push('custom-css')
    <x-custom-css area="admin" />
@endpush

@section('content')
@php
    $navSections = \App\Support\AdminNavigation::sections();
    $navCurrent = \App\Support\AdminNavigation::current();
    $currentSection = $navCurrent['section'];
    // Reiter nur auf den Hauptseiten eines Bereichs. Auf Detail- und
    // Formularseiten (anzeigen, anlegen, bearbeiten) führt "Zurück" zur Liste.
    $onMainPage = request()->routeIs('*.index', 'admin.settings.edit');
    $subPages = $currentSection && $onMainPage && count($currentSection['items']) > 1 ? $currentSection['items'] : [];
@endphp
<div x-data="{ mobileOpen: false }" class="min-h-screen bg-gray-100 lg:flex">
    {{-- Mobile: Abdunklung hinter dem Menü --}}
    <div x-show="mobileOpen" x-transition.opacity style="display:none" class="fixed inset-0 z-40 bg-gray-900/40 lg:hidden" @click="mobileOpen = false"></div>

    {{-- Seitenleiste: nur die Bereiche. Unterseiten stehen als Reiter im Inhalt. --}}
    <aside
        :class="mobileOpen ? 'translate-x-0' : '-translate-x-full'"
        class="fixed inset-y-0 left-0 z-50 flex w-60 shrink-0 flex-col border-r border-gray-200 bg-white transition-transform duration-200 ease-out lg:sticky lg:top-0 lg:h-screen lg:translate-x-0"
    >
        <div class="flex h-14 shrink-0 items-center justify-between border-b border-gray-200 px-4">
            <a href="{{ route('admin.dashboard') }}" class="flex min-w-0 items-center gap-2.5 font-semibold text-gray-900">
                <x-brand-mark context="header" />
                @if (! empty($headerTitle))
                    <span class="truncate text-sm">{{ $headerTitle }}</span>
                @endif
            </a>
            <button type="button" @click="mobileOpen = false" class="-mr-1 p-1 text-gray-400 hover:text-gray-700 lg:hidden" aria-label="Menü schließen">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
            </button>
        </div>

        <nav class="flex-1 space-y-0.5 overflow-y-auto px-3 py-4" aria-label="Administration" @click="mobileOpen = false">
            <p class="px-3 pb-2 text-xs font-medium text-gray-400">Administration</p>
            @foreach ($navSections as $key => $section)
                @php $active = $navCurrent['key'] === $key; @endphp
                <a href="{{ route($section['items'][0]['route']) }}"
                   @if ($active) aria-current="page" @endif
                   @class([
                       'group flex items-center gap-3 rounded-md px-3 py-2 text-sm transition',
                       'bg-gray-100 font-semibold text-gray-900' => $active,
                       'font-medium text-gray-600 hover:bg-gray-100 hover:text-gray-900' => ! $active,
                   ])>
                    <x-icon :name="$section['icon']" :class="'h-5 w-5 '.($active ? 'text-laravel-600' : 'text-gray-400 group-hover:text-gray-500')" />
                    <span class="truncate">{{ $section['label'] }}</span>
                </a>
            @endforeach
        </nav>

        <div class="shrink-0 border-t border-gray-200 p-3">
            <a href="{{ route('dashboard') }}" class="flex items-center gap-3 rounded-md px-3 py-2 text-sm font-medium text-gray-600 hover:bg-gray-100 hover:text-gray-900">
                <x-icon name="arrow-right" class="h-5 w-5 rotate-180 text-gray-400" />
                Zurück zum Portal
            </a>
        </div>
    </aside>

    {{-- Inhalt --}}
    <div class="flex min-h-screen min-w-0 flex-1 flex-col">
        <header class="sticky top-0 z-30 border-b border-gray-200 bg-white">
            <div class="flex h-14 items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                <div class="flex min-w-0 items-center gap-3">
                    <button type="button" @click="mobileOpen = true" class="-ml-2 p-2 text-gray-500 hover:text-gray-700 lg:hidden" aria-label="Menü öffnen">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" /></svg>
                    </button>
                    <p class="truncate text-sm text-gray-500">
                        Administration
                        @if ($currentSection && $navCurrent['key'] !== 'dashboard')
                            <span class="mx-1 text-gray-300">/</span>
                            <span class="font-medium text-gray-900">{{ $currentSection['label'] }}</span>
                        @endif
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <button type="button" @click="$dispatch('open-admin-search')"
                            class="flex h-9 items-center gap-2 rounded-md border border-gray-200 bg-white px-3 text-sm text-gray-500 hover:border-gray-300 hover:text-gray-700"
                            aria-label="Suchen" title="Suchen (Strg+K)">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" /></svg>
                        <span class="hidden sm:inline">Suchen</span>
                        <kbd class="hidden rounded border border-gray-200 px-1.5 text-xs text-gray-400 md:inline">Strg K</kbd>
                    </button>

                    <x-notification-bell />

                    <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                        <button type="button" @click="open = !open" class="flex items-center gap-2 rounded-md p-1 text-sm font-medium text-gray-600 hover:bg-gray-100 hover:text-gray-900" aria-label="Konto-Menü">
                            <span class="flex h-8 w-8 items-center justify-center rounded-full bg-gray-200 text-xs font-semibold text-gray-600">
                                {{ strtoupper(substr(auth()->user()->display_name ?? auth()->user()->username ?? '?', 0, 1)) }}
                            </span>
                            <svg class="hidden h-4 w-4 sm:block" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" /></svg>
                        </button>
                        <div x-show="open" x-transition style="display:none" class="absolute right-0 z-50 mt-2 w-64 rounded-md border border-gray-200 bg-white py-1 shadow-lg">
                            <div class="border-b border-gray-100 px-4 py-2 text-xs text-gray-400">
                                Angemeldet als <span class="font-medium text-gray-600">{{ auth()->user()->display_name ?? auth()->user()->username }}</span>
                            </div>
                            <a href="{{ route('profile.index') }}" class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                <x-icon name="user" class="h-4 w-4 text-gray-400" />Mein Konto
                            </a>
                            <div class="border-t border-gray-100"></div>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-gray-700 hover:bg-gray-100"><x-icon name="logout" class="h-4 w-4 text-gray-400" />Abmelden</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        @if (session()->has('impersonate.admin_id'))
            <div class="bg-amber-500 text-white">
                <div class="flex items-center justify-between gap-4 px-4 py-2 text-sm sm:px-6 lg:px-8">
                    <span class="flex items-center gap-2"><x-icon name="login" class="h-4 w-4" /> Du bist gerade als <strong>{{ auth()->user()->display_name ?? auth()->user()->name }}</strong> angemeldet.</span>
                    <form method="POST" action="{{ route('impersonate.stop') }}">
                        @csrf
                        <button type="submit" class="font-medium underline hover:text-amber-100">Zurück zum Admin-Konto</button>
                    </form>
                </div>
            </div>
        @endif

        <main class="mx-auto w-full max-w-7xl flex-1 px-4 py-6 sm:px-6 lg:px-8">
            {{-- Unterseiten des Bereichs --}}
            @if ($subPages !== [])
                <nav class="mb-6 border-b border-gray-200" aria-label="{{ $currentSection['label'] }}">
                    <div class="-mb-px flex gap-x-6 overflow-x-auto">
                        @foreach ($subPages as $page)
                            @php $isHere = $navCurrent['item'] && $navCurrent['item']['route'] === $page['route']; @endphp
                            <a href="{{ route($page['route']) }}" title="{{ $page['hint'] }}"
                               @if ($isHere) aria-current="page" @endif
                               @class([
                                   'whitespace-nowrap border-b-2 px-0.5 pb-3 pt-1 text-sm font-medium transition',
                                   'border-laravel-600 text-laravel-700' => $isHere,
                                   'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-800' => ! $isHere,
                               ])>{{ $page['label'] }}</a>
                        @endforeach
                    </div>
                </nav>
            @endif

            <x-flash />

            @yield('admin-content')
        </main>

        <x-app-footer />
    </div>

    <x-admin-search />
    <x-whats-new />
</div>
@endsection
