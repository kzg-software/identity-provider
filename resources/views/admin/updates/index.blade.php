@extends('layouts.admin')

@push('styles')
<style>
    .changelog-body { color: #374151; }
    .changelog-body > :first-child { margin-top: 0; }
    .changelog-body h1, .changelog-body h2, .changelog-body h3 { font-weight: 600; color: #111827; margin: 1.25rem 0 .5rem; }
    .changelog-body h1 { font-size: 1rem; }
    .changelog-body h2, .changelog-body h3 { font-size: .875rem; }
    .changelog-body p { margin: .5rem 0; }
    .changelog-body ul, .changelog-body ol { margin: .5rem 0; padding-left: 1.25rem; }
    .changelog-body ul { list-style: disc; }
    .changelog-body ol { list-style: decimal; }
    .changelog-body li { margin: .125rem 0; }
    .changelog-body a { color: #2563eb; text-decoration: underline; }
    .changelog-body code { background: #f3f4f6; border-radius: .25rem; padding: .0625rem .25rem; font-size: .8125rem; }
    .changelog-body pre { background: #f3f4f6; border: 1px solid #e5e7eb; border-radius: .375rem; padding: .75rem; margin: .5rem 0; overflow-x: auto; }
    .changelog-body pre code { background: transparent; padding: 0; }
    .changelog-body hr { border: 0; border-top: 1px solid #e5e7eb; margin: 1rem 0; }

    html.dark .changelog-body { color: #cfd4dd; }
    html.dark .changelog-body h1, html.dark .changelog-body h2, html.dark .changelog-body h3 { color: #e7e9ee; }
    html.dark .changelog-body a { color: #93c5fd; }
    html.dark .changelog-body code { background: #2f3540; color: #e7e9ee; }
    html.dark .changelog-body pre { background: #0d0f13; border-color: #333a45; color: #e7e9ee; }
    html.dark .changelog-body hr { border-top-color: #333a45; }
</style>
@endpush

@php
    // Ein Zustand steuert Überschrift, Farbe und was zuerst zu sehen ist.
    [$tone, $icon, $headline, $sub] = match ($state) {
        'update' => ['amber', 'arrow-path', 'Version '.$status['latest'].' ist verfügbar', 'Du hast '.$status['current'].'. Unten steht, was neu ist und wie du aktualisierst.'],
        'current' => ['green', 'check', 'Du hast die neueste Version', 'Nichts zu tun. Das System prüft von selbst, ob es etwas Neues gibt.'],
        'dev' => ['gray', 'info', 'Entwicklungsversion', 'Ein automatischer Vergleich ist damit nicht möglich. Die neueste veröffentlichte Version steht unten als Referenz.'],
        'error' => ['red', 'warning', 'Die Prüfung ist fehlgeschlagen', (string) $status['error']],
        default => ['gray', 'arrow-path', 'Noch nicht geprüft', 'Klick auf „Jetzt prüfen“ oder warte auf die automatische Prüfung.'],
    };
    $toneClasses = ['green' => 'bg-emerald-100 text-emerald-700', 'amber' => 'bg-amber-100 text-amber-700', 'red' => 'bg-red-100 text-red-700', 'gray' => 'bg-gray-100 text-gray-500'][$tone];
    $isUpdate = $state === 'update';
    $backupAgeDays = $lastBackup ? (int) $lastBackup->diffInDays(now()) : null;
@endphp

@section('admin-content')
<x-page-header
    title="Updates"
    description="Zeigt, ob eine neuere Version veröffentlicht wurde, was sich ändert und wie du sie einspielst.">
    <x-slot:actions>
        <form method="POST" action="{{ route('admin.updates.check') }}">
            @csrf
            <x-button type="submit" variant="secondary" size="sm">
                <x-icon name="arrow-path" class="h-4 w-4" />Jetzt prüfen
            </x-button>
        </form>
    </x-slot:actions>
</x-page-header>

<div class="space-y-6">
    {{-- Zustand --}}
    <div class="rounded-lg border border-gray-200 bg-white p-5">
        <div class="flex flex-wrap items-center gap-4">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full {{ $toneClasses }}">
                <x-icon :name="$icon" class="h-5 w-5" />
            </span>
            <div class="min-w-0 flex-1">
                <h2 class="text-base font-semibold text-gray-900">{{ $headline }}</h2>
                <p class="text-sm text-gray-500">{{ $sub }}</p>
            </div>
            @if ($isUpdate)
                <x-button tag="a" href="#anleitung" size="sm">Jetzt aktualisieren</x-button>
            @endif
        </div>

        <dl class="mt-5 grid gap-4 border-t border-gray-100 pt-4 text-sm sm:grid-cols-3">
            <div>
                <dt class="text-xs text-gray-500">Installiert</dt>
                <dd class="mt-1 font-mono text-gray-900">
                    @if ($status['current_is_release'])
                        <a href="{{ $currentReleaseUrl }}" target="_blank" rel="noopener noreferrer" class="hover:text-laravel-700">{{ $status['current'] }}</a>
                    @else
                        {{ $status['current'] }}
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500">Neueste</dt>
                <dd class="mt-1 font-mono text-gray-900">
                    @if ($status['latest'])
                        <a href="{{ $latestReleaseUrl }}" target="_blank" rel="noopener noreferrer" class="hover:text-laravel-700">{{ $status['latest'] }}</a>
                        @if (! empty($status['release']['published_at']))
                            <span class="ml-1 font-sans text-xs text-gray-500">vom {{ \Illuminate\Support\Carbon::parse($status['release']['published_at'])->format('d.m.Y') }}</span>
                        @endif
                    @else
                        <span class="font-sans text-gray-400">unbekannt</span>
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500">Zuletzt geprüft</dt>
                <dd class="mt-1 text-gray-900">
                    {{ $status['checked_at'] ? \Illuminate\Support\Carbon::parse($status['checked_at'])->diffForHumans() : 'noch nie' }}
                    <a href="{{ $repositoryUrl }}/releases" target="_blank" rel="noopener noreferrer" class="ml-2 text-xs text-laravel-600 hover:text-laravel-700">Alle Releases</a>
                </dd>
            </div>
        </dl>
    </div>

    {{-- So aktualisierst du --}}
    <x-card id="anleitung" title="So aktualisierst du" description="Drei Schritte. Die Sicherung vorher kostet eine Minute und erspart im Zweifel viel Ärger.">
        <ol class="space-y-6">
            <li class="flex gap-3">
                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-gray-100 text-xs font-semibold text-gray-600">1</span>
                <div class="min-w-0 flex-1">
                    <h4 class="text-sm font-semibold text-gray-900">Sicherung erstellen</h4>
                    <p class="mt-1 text-sm text-gray-600">
                        @if ($lastBackup)
                            Letzte automatische Sicherung: {{ $lastBackup->timezone(config('app.timezone'))->format('d.m.Y H:i') }}
                            ({{ $backupAgeDays === 0 ? 'heute' : 'vor '.$backupAgeDays.' '.($backupAgeDays === 1 ? 'Tag' : 'Tagen') }}).
                            @if ($backupAgeDays > 1)Für ein Update lohnt sich eine frische.@endif
                        @elseif ($autoBackup)
                            Die automatische Sicherung ist eingeschaltet, hat aber noch nicht gelaufen.
                        @else
                            Es gibt noch keine automatische Sicherung.
                        @endif
                    </p>
                    <a href="{{ route('admin.backups.index') }}" class="mt-1 inline-block text-sm font-medium text-laravel-600 hover:text-laravel-700">Zur Datensicherung</a>
                </div>
            </li>

            <li class="flex gap-3">
                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-gray-100 text-xs font-semibold text-gray-600">2</span>
                <div class="min-w-0 flex-1" x-data="{ tab: 'docker' }">
                    <h4 class="text-sm font-semibold text-gray-900">Neue Version einspielen</h4>
                    <p class="mt-1 text-sm text-gray-600">Wähle den Weg, über den dieses System betrieben wird.</p>

                    <div class="mt-3 inline-flex rounded-md border border-gray-200 p-0.5 text-sm">
                        <button type="button" @click="tab = 'docker'" class="rounded px-3 py-1 font-medium"
                                :class="tab === 'docker' ? 'bg-gray-100 text-gray-900' : 'text-gray-500 hover:text-gray-700'">Docker</button>
                        <button type="button" @click="tab = 'git'" class="rounded px-3 py-1 font-medium"
                                :class="tab === 'git' ? 'bg-gray-100 text-gray-900' : 'text-gray-500 hover:text-gray-700'">Git-Deployment</button>
                    </div>

                    <div x-show="tab === 'docker'" class="mt-3 space-y-2">
                        <p class="text-sm text-gray-600">Bei <code>APP_IMAGE</code> in der <code>.env</code> die neue Version eintragen (oder bei <code>:latest</code> bleiben), dann:</p>
                        <x-copy-code :code="'docker compose pull'.\"\n\".'docker compose up -d'" />
                        <p class="text-xs text-gray-500">Migrationen laufen beim Start automatisch (<code>AUTO_MIGRATE=true</code>). Sonst von Hand: <code>docker compose exec app php artisan migrate --force</code></p>
                    </div>

                    <div x-show="tab === 'git'" x-cloak class="mt-3 space-y-2">
                        <p class="text-sm text-gray-600">Auf dem Server:</p>
                        <x-copy-code :code="'sudo GIT_REF='.($status['latest'] ?: 'vX.Y.Z').' bash deploy/update.sh'" />
                        <p class="text-xs text-gray-500">Das Skript baut die neue Version neben der alten auf und schaltet erst nach erfolgreichem Health-Check um. Schlägt etwas fehl, bleibt die alte Version aktiv.</p>
                    </div>
                </div>
            </li>

            <li class="flex gap-3">
                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-gray-100 text-xs font-semibold text-gray-600">3</span>
                <div class="min-w-0 flex-1">
                    <h4 class="text-sm font-semibold text-gray-900">Prüfen</h4>
                    <p class="mt-1 text-sm text-gray-600">
                        Seite neu laden und hier auf „Jetzt prüfen“ klicken. Unter <a href="{{ route('admin.status.index') }}" class="text-laravel-600 hover:text-laravel-700">Systemstatus</a> sollte alles grün sein.
                        Vollständige Anleitung: <a href="{{ $repositoryUrl }}/blob/main/docs/DEPLOYMENT.md" target="_blank" rel="noopener noreferrer" class="text-laravel-600 hover:text-laravel-700">docs/DEPLOYMENT.md</a>
                    </p>
                </div>
            </li>
        </ol>
    </x-card>

    {{-- Changelog --}}
    @if ($status['latest'])
        <details class="rounded-lg border border-gray-200 bg-white" {{ $isUpdate ? 'open' : '' }}>
            <summary class="flex cursor-pointer select-none flex-wrap items-baseline gap-x-3 px-5 py-3.5">
                <span class="text-sm font-semibold text-gray-900">{{ $isUpdate ? 'Was ist neu in '.$status['latest'] : 'Was in '.$status['latest'].' neu war' }}</span>
                @if (! empty($status['release']['published_at']))
                    <span class="text-xs text-gray-500">veröffentlicht am {{ \Illuminate\Support\Carbon::parse($status['release']['published_at'])->isoFormat('LL') }}</span>
                @endif
            </summary>
            <div class="border-t border-gray-200 px-5 py-4">
                @if ($changelogHtml)
                    <div class="changelog-body text-sm leading-relaxed">
                        {!! $changelogHtml !!}
                    </div>
                @else
                    <p class="text-sm text-gray-500">
                        Für {{ $status['latest'] }} sind keine Release-Notes hinterlegt.
                        <a href="{{ $latestReleaseUrl }}" target="_blank" rel="noopener noreferrer" class="text-laravel-600 underline">Auf GitHub ansehen</a>.
                    </p>
                @endif
            </div>
        </details>
    @endif
</div>
@endsection
