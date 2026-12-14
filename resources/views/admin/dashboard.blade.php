@extends('layouts.admin')

@section('admin-content')
@php
    $update = \App\Services\UpdateChecker::status();
    $failed = $kpis['failed_logins_24h'];
@endphp

<x-page-header
    title="Übersicht"
    description="Was gerade im System los ist und was als Nächstes zu tun ist." />

{{-- Neue Version (pro Browser ausblendbar, erscheint bei einer neueren Version wieder) --}}
@if ($update['update_available'])
    <div class="mb-6"
         x-data="{
            key: 'dashboard_update_dismissed',
            tag: @js($update['latest']),
            dismissed: false,
            init() { try { this.dismissed = localStorage.getItem(this.key) === this.tag; } catch (e) {} },
            dismiss() { this.dismissed = true; try { localStorage.setItem(this.key, this.tag); } catch (e) {} },
         }"
         x-show="! dismissed" x-cloak>
        <div class="flex items-center gap-3 rounded-lg border border-laravel-300 bg-laravel-50 px-4 py-3 text-sm">
            <p class="min-w-0 flex-1 text-gray-700">
                <span class="font-medium text-gray-900">Neue Version {{ $update['latest'] }} verfügbar.</span>
                Installiert ist {{ $update['current'] }}.
                <a href="{{ route('admin.updates.index') }}" class="font-medium text-laravel-700 underline">Änderungen ansehen und aktualisieren</a>
            </p>
            <button type="button" @click="dismiss()" title="Hinweis ausblenden" class="shrink-0 p-1 text-gray-400 hover:text-gray-700">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z"/></svg>
            </button>
        </div>
    </div>
@endif

{{-- Handlungsbedarf (pro Browser ausblendbar; neue Warnungen erscheinen wieder) --}}
@if (count($warnings) > 0)
    <section class="mb-6"
         x-data="{
            store: 'dashboard_warnings_hidden',
            hidden: (() => { try { return JSON.parse(localStorage.getItem('dashboard_warnings_hidden') || '[]'); } catch (e) { return []; } })(),
            keys: @js(collect($warnings)->map(fn ($w) => md5($w['label']))->values()),
            persist() { try { localStorage.setItem(this.store, JSON.stringify(this.hidden)); } catch (e) {} },
            dismiss(k) { if (! this.hidden.includes(k)) this.hidden.push(k); this.persist(); },
            reset() { this.hidden = []; this.persist(); },
            get visibleCount() { return this.keys.filter(k => ! this.hidden.includes(k)).length; },
            get hiddenCount() { return this.keys.filter(k => this.hidden.includes(k)).length; },
         }">
        <div class="mb-2 flex items-center justify-between gap-4">
            <h2 class="text-sm font-semibold text-gray-900" x-show="visibleCount > 0" x-cloak>Handlungsbedarf</h2>
            <button type="button" x-show="hiddenCount > 0" x-cloak @click="reset()" class="text-xs text-gray-500 hover:text-gray-800">
                <span x-text="hiddenCount"></span> ausgeblendet, wieder einblenden
            </button>
        </div>
        <ul class="divide-y divide-gray-200 overflow-hidden rounded-lg border border-gray-200 bg-white" x-show="visibleCount > 0" x-cloak>
            @foreach ($warnings as $warning)
                @php
                    $isFail = ($warning['level'] ?? 'warn') === 'fail';
                    $wkey = md5($warning['label']);
                @endphp
                <li x-show="! hidden.includes('{{ $wkey }}')" x-cloak class="flex items-center gap-3 px-4 py-3 text-sm">
                    <span class="h-2 w-2 shrink-0 rounded-full {{ $isFail ? 'bg-red-500' : 'bg-amber-500' }}" aria-hidden="true"></span>
                    <div class="min-w-0 flex-1">
                        <span class="font-medium text-gray-900">{{ $warning['label'] }}</span>
                        <span class="text-gray-500">{{ $warning['detail'] }}</span>
                    </div>
                    <a href="{{ $warning['url'] }}" class="shrink-0 font-medium text-laravel-700 hover:underline">Ansehen</a>
                    <button type="button" @click="dismiss('{{ $wkey }}')" title="Ausblenden" class="shrink-0 p-1 text-gray-400 hover:text-gray-700">
                        <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z"/></svg>
                    </button>
                </li>
            @endforeach
        </ul>
    </section>
@endif

{{-- Kennzahlen --}}
<dl class="mb-6 grid grid-cols-2 divide-gray-200 overflow-hidden rounded-lg border border-gray-200 bg-white lg:grid-cols-4 lg:divide-x">
    <div class="p-5">
        <dt class="text-sm text-gray-500">Aktive Benutzer</dt>
        <dd class="mt-1 text-2xl font-semibold text-gray-900">{{ $kpis['users_active'] }}</dd>
        <p class="mt-1 text-xs text-gray-500">Benutzer insgesamt: {{ $stats['users_total'] }}, davon {{ $stats['users_ad'] }} aus Verzeichnissen</p>
    </div>
    <div class="border-l border-gray-200 p-5 lg:border-l-0">
        <dt class="text-sm text-gray-500">Gerade angemeldet</dt>
        <dd class="mt-1 text-2xl font-semibold text-gray-900">{{ $kpis['sessions_active'] }}</dd>
        <p class="mt-1 text-xs text-gray-500">aktive Sitzungen</p>
    </div>
    <div class="border-t border-gray-200 p-5 lg:border-t-0">
        <dt class="text-sm text-gray-500">Anwendungen</dt>
        <dd class="mt-1 text-2xl font-semibold text-gray-900">{{ $kpis['applications'] }}</dd>
        <p class="mt-1 text-xs text-gray-500">{{ $stats['oauth_clients'] }} OpenID Connect, {{ $stats['saml_providers'] }} SAML</p>
    </div>
    <div class="border-l border-t border-gray-200 p-5 lg:border-l-0 lg:border-t-0">
        <dt class="text-sm text-gray-500">Fehlgeschlagene Anmeldungen</dt>
        <dd class="mt-1 text-2xl font-semibold {{ $failed > 0 ? 'text-amber-600' : 'text-gray-900' }}">{{ $failed }}</dd>
        <p class="mt-1 text-xs text-gray-500">in den letzten 24 Stunden</p>
    </div>
</dl>

<div class="grid gap-6 lg:grid-cols-3">
    <div class="space-y-6 lg:col-span-2">
        {{-- Erste Schritte (pro Browser ausblendbar) --}}
        @if (count($setup) > 0)
            <section x-data="{
                        hidden: (() => { try { return localStorage.getItem('dashboard_setup_hidden') === '1'; } catch (e) { return false; } })(),
                        set(v) { this.hidden = v; try { localStorage.setItem('dashboard_setup_hidden', v ? '1' : '0'); } catch (e) {} },
                     }">
                <div x-show="! hidden" x-cloak>
                    <div class="mb-2 flex items-center justify-between gap-4">
                        <h2 class="text-sm font-semibold text-gray-900">Erste Schritte</h2>
                        <button type="button" @click="set(true)" class="text-xs text-gray-500 hover:text-gray-800">Ausblenden</button>
                    </div>
                    <ul class="divide-y divide-gray-200 overflow-hidden rounded-lg border border-gray-200 bg-white">
                        @foreach ($setup as $step)
                            <li>
                                <a href="{{ $step['url'] }}" class="flex items-center gap-3 px-4 py-3 text-sm hover:bg-gray-50">
                                    <span class="h-4 w-4 shrink-0 rounded-full border-2 border-gray-300" aria-hidden="true"></span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block font-medium text-gray-900">{{ $step['label'] }}</span>
                                        <span class="block text-gray-500">{{ $step['detail'] }}</span>
                                    </span>
                                    <x-icon name="arrow-right" class="h-4 w-4 text-gray-400" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
                <button type="button" x-show="hidden" x-cloak @click="set(false)" class="text-xs text-gray-500 hover:text-gray-800">
                    Erste Schritte wieder einblenden ({{ count($setup) }})
                </button>
            </section>
        @endif
        {{-- Letzte Anmeldungen --}}
        <section>
            <div class="mb-2 flex items-center justify-between gap-4">
                <h2 class="text-sm font-semibold text-gray-900">Letzte Anmeldungen</h2>
                <a href="{{ route('admin.audit-log.index') }}" class="text-sm text-laravel-700 hover:underline">Alle im Audit-Log</a>
            </div>
            <x-table :heads="['Wann', 'Benutzer', 'Ergebnis', 'IP-Adresse']">
                <tbody class="divide-y divide-gray-100">
                    @forelse ($recentLogins as $log)
                        <tr>
                            <td class="whitespace-nowrap px-4 py-2.5 text-gray-500">{{ $log->created_at?->format('d.m.Y H:i') }}</td>
                            <td class="px-4 py-2.5 text-gray-900">{{ $log->user?->name ?? ($log->metadata['username'] ?? '–') }}</td>
                            <td class="px-4 py-2.5">
                                @if ($log->event === 'login.failed')
                                    <x-badge color="red">Fehlgeschlagen</x-badge>
                                @else
                                    <x-badge color="green">Erfolgreich</x-badge>
                                    @if ($log->event === 'login.windows_sso')
                                        <span class="ml-1 text-xs text-gray-500">über Windows</span>
                                    @endif
                                @endif
                            </td>
                            <td class="px-4 py-2.5 text-gray-500">{{ $log->ip_address ?: '–' }}</td>
                        </tr>
                    @empty
                        <x-empty-state cell :colspan="4" title="Noch keine Anmeldungen">Sobald sich jemand anmeldet, steht es hier.</x-empty-state>
                    @endforelse
                </tbody>
            </x-table>
        </section>
    </div>

    {{-- Häufige Aufgaben --}}
    <aside>
        <h2 class="mb-2 text-sm font-semibold text-gray-900">Häufige Aufgaben</h2>
        <ul class="divide-y divide-gray-200 overflow-hidden rounded-lg border border-gray-200 bg-white text-sm">
            @foreach ([
                ['admin.users.create', 'Benutzer anlegen', 'Ein lokales Konto mit Passwort.'],
                ['admin.applications.create', 'Anwendung anlegen', 'Ein Programm per OpenID Connect oder SAML anbinden.'],
                ['admin.backups.index', 'Datensicherung erstellen', 'Alle Einstellungen und Daten als Datei sichern.'],
                ['admin.status.index', 'Systemzustand prüfen', 'Automatische Prüfungen auf einen Blick.'],
            ] as [$route, $label, $hint])
                <li>
                    <a href="{{ route($route) }}" class="block px-4 py-3 hover:bg-gray-50">
                        <span class="block font-medium text-gray-900">{{ $label }}</span>
                        <span class="block text-gray-500">{{ $hint }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </aside>
</div>
@endsection
