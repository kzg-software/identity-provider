@extends('layouts.admin')

@php
    $openCreate = old('_form') === 'create';
    $restoreFailed = $errors->has('backup') || $errors->has('file') || $errors->has('confirm') || old('_form') === 'restore';

    $abTarget = old('target', $auto['auto_backup_target'] ?: 'local');
    $abEnabled = old('enabled', $auto['auto_backup_enabled'] ?? '0') === '1';
    $lastRun = $auto['auto_backup_last_run'] ?? null;
    $lastError = $auto['auto_backup_last_error'] ?? null;
    $lastFile = $auto['auto_backup_last_file'] ?? null;
    $enabledSaved = ($auto['auto_backup_enabled'] ?? '0') === '1';
    $frequency = ($auto['auto_backup_frequency'] ?: 'daily') === 'weekly' ? 'wöchentlich (montags)' : 'täglich';
    $keep = (int) ($auto['auto_backup_keep'] ?: 14);

    if ($lastError) {
        [$tone, $icon, $headline, $sub] = ['red', 'warning', 'Die letzte Sicherung ist fehlgeschlagen', $lastError];
    } elseif (! $enabledSaved) {
        [$tone, $icon, $headline, $sub] = ['amber', 'warning', 'Keine automatische Sicherung', 'Richte sie ein, dann sichert sich das System von selbst. Ohne Sicherung ist bei einem Defekt alles weg.'];
    } elseif (! $lastRun) {
        [$tone, $icon, $headline, $sub] = ['amber', 'info', 'Noch keine Sicherung gelaufen', 'Die automatische Sicherung ist eingeschaltet und läuft '.$frequency.' um '.($auto['auto_backup_time'] ?: '03:00').' Uhr.'];
    } else {
        [$tone, $icon, $headline, $sub] = ['green', 'check', 'Die Sicherung läuft', 'Letzte Sicherung '.\Illuminate\Support\Carbon::parse($lastRun)->diffForHumans().($lastFile ? ' ('.$lastFile.')' : '').'.'];
    }
    $toneClasses = ['green' => 'bg-emerald-100 text-emerald-700', 'amber' => 'bg-amber-100 text-amber-700', 'red' => 'bg-red-100 text-red-700'][$tone];
@endphp

@section('admin-content')
<x-page-header
    title="Datensicherung"
    description="Das ganze System als eine verschlüsselte Datei sichern und bei Bedarf daraus wiederherstellen." />

<div class="space-y-6"
     x-data="{ create: {{ $openCreate ? 'true' : 'false' }}, count: null }"
     @backups-counted.window="count = $event.detail">

    {{-- Zustand --}}
    <div class="rounded-lg border border-gray-200 bg-white p-5">
        <div class="flex flex-wrap items-center gap-4">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full {{ $toneClasses }}">
                <x-icon :name="$icon" class="h-5 w-5" />
            </span>
            <div class="min-w-0 flex-1">
                <h2 class="text-base font-semibold text-gray-900">{{ $headline }}</h2>
                <p class="break-words text-sm text-gray-500">{{ $sub }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <x-confirm-form :action="route('admin.backups.auto.run')" method="POST" icon="download" variant="secondary" size="sm"
                                title="Jetzt sichern"
                                message="Es wird sofort eine Sicherung erstellt und an das gespeicherte Ziel hochgeladen. Das kann je nach Datenmenge etwas dauern."
                                label="Jetzt sichern" />
                <x-button type="button" size="sm" variant="secondary" @click="create = true">Als Datei herunterladen</x-button>
            </div>
        </div>

        <dl class="mt-5 grid gap-4 border-t border-gray-100 pt-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div class="lg:col-span-2">
                <dt class="text-xs text-gray-500">Ziel</dt>
                <dd class="mt-1 break-all text-gray-900">{{ $targetLabel }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500">Rhythmus</dt>
                <dd class="mt-1 text-gray-900">{{ $enabledSaved ? $frequency.', '.($auto['auto_backup_time'] ?: '03:00').' Uhr' : 'aus' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500">Sicherungen am Ziel</dt>
                <dd class="mt-1 text-gray-900" x-text="count === null ? '…' : count"></dd>
            </div>
        </dl>
    </div>

    {{-- Wiederherstellen --}}
    <x-card title="Wiederherstellen" icon="arrow-path"
            description="Spielt eine Sicherung ein und ersetzt dabei alle aktuellen Daten. Danach musst du dich neu anmelden.">
        <div x-data="backupRestore({
                 availableUrl: @js(route('admin.backups.available')),
                 inspectUrl: @js(route('admin.backups.inspect')),
                 deleteUrl: @js(route('admin.backups.target.destroy')),
                 source: @js(old('source', 'target')),
                 file: @js(old('file', '')),
                 failed: @js($restoreFailed),
             })" x-init="init()">

            <form method="POST" action="{{ route('admin.backups.restore') }}" enctype="multipart/form-data" x-ref="form"
                  class="space-y-6" @submit="busy = true">
                @csrf
                <input type="hidden" name="_form" value="restore">
                <input type="hidden" name="source" :value="source">
                <input type="hidden" name="file" :value="source === 'target' ? file : ''">

                @if ($errors->has('backup') || $errors->has('file') || $errors->has('confirm') || $errors->has('current_password'))
                    <x-alert type="danger">{{ $errors->first('backup') ?: ($errors->first('file') ?: ($errors->first('current_password') ?: $errors->first('confirm'))) }}</x-alert>
                @endif

                {{-- Schritt 1: Welche Sicherung? --}}
                <section class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h4 class="text-sm font-semibold text-gray-900">1. Welche Sicherung?</h4>
                        <div class="inline-flex rounded-md border border-gray-200 p-0.5 text-sm">
                            <button type="button" @click="setSource('target')" class="rounded px-3 py-1 font-medium"
                                    :class="source === 'target' ? 'bg-gray-100 text-gray-900' : 'text-gray-500 hover:text-gray-700'">Vom Ziel</button>
                            <button type="button" @click="setSource('upload')" class="rounded px-3 py-1 font-medium"
                                    :class="source === 'upload' ? 'bg-gray-100 text-gray-900' : 'text-gray-500 hover:text-gray-700'">Datei hochladen</button>
                        </div>
                    </div>

                    {{-- Vom Ziel --}}
                    <div x-show="source === 'target'">
                        <p x-show="loading" class="text-sm text-gray-500">Suche am Ziel …</p>
                        <p x-show="! loading && listError" x-cloak class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800" x-text="listError"></p>
                        <div x-show="! loading && ! listError && files.length === 0" x-cloak class="rounded-md border border-dashed border-gray-300 px-4 py-6 text-center text-sm text-gray-500">
                            Am Ziel liegt noch keine Sicherung.
                            <button type="button" class="font-medium text-laravel-600 hover:text-laravel-700" @click="setSource('upload')">Datei hochladen</button>
                        </div>
                        <ul x-show="files.length" x-cloak class="max-h-72 divide-y divide-gray-100 overflow-y-auto rounded-md border border-gray-200">
                            <template x-for="(f, i) in files" :key="f.name">
                                <li class="flex items-center" :class="file === f.name ? 'bg-gray-50 ring-1 ring-inset ring-laravel-500' : ''">
                                    <button type="button" @click="choose(f.name)" class="flex min-w-0 flex-1 flex-wrap items-center gap-x-4 gap-y-1 px-4 py-2.5 text-left hover:bg-gray-50">
                                        <span class="flex h-4 w-4 shrink-0 items-center justify-center rounded-full border"
                                              :class="file === f.name ? 'border-laravel-600 bg-laravel-600' : 'border-gray-300'">
                                            <span class="h-1.5 w-1.5 rounded-full bg-white" x-show="file === f.name"></span>
                                        </span>
                                        <span class="min-w-0 flex-1">
                                            <span class="block break-all text-sm font-medium text-gray-900" x-text="f.name"></span>
                                            <span class="block text-xs text-gray-500">
                                                <span x-text="fmtDate(f.modified)"></span>
                                                <span x-show="f.size"> · <span x-text="fmtSize(f.size)"></span></span>
                                            </span>
                                        </span>
                                        <span x-show="i === 0" class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-700">Neueste</span>
                                    </button>
                                    <button type="button" @click="askDelete(f.name)" title="Diese Sicherung am Ziel löschen" aria-label="Löschen"
                                            class="mr-2 shrink-0 rounded-md p-2 text-gray-400 hover:bg-red-100 hover:text-red-600">
                                        <x-icon name="trash" class="h-4 w-4" />
                                    </button>
                                </li>
                            </template>
                        </ul>

                        {{-- Löschen bestätigen --}}
                        <div x-show="deleting" x-cloak class="mt-3 space-y-3 rounded-md border border-red-200 bg-red-50 px-4 py-3">
                            <p class="text-sm text-red-800">
                                <strong class="font-medium" x-text="deleting"></strong> wird am Ziel endgültig gelöscht.
                                <span x-show="files.length === 1" class="font-medium">Das ist die einzige Sicherung.</span>
                            </p>
                            <div class="flex flex-wrap items-end gap-3">
                                <div class="min-w-[14rem]">
                                    <label class="mb-1 block text-xs font-medium text-red-800">{{ $withPassword ? 'Dein Kontopasswort' : 'Zur Bestätigung „'.$confirmWord.'“ eintippen' }}</label>
                                    <input type="{{ $withPassword ? 'password' : 'text' }}" x-model="delPassword" autocomplete="{{ $withPassword ? 'current-password' : 'off' }}" @keydown.enter.prevent="confirmDelete()"
                                           class="block w-full rounded-md border border-red-300 px-3 py-2 text-sm text-gray-900 shadow-sm focus:border-red-500 focus:ring-red-500">
                                </div>
                                <x-button type="button" variant="danger" size="sm" @click="confirmDelete()" x-bind:disabled="delBusy || delPassword === ''">
                                    <span x-show="! delBusy">Endgültig löschen</span>
                                    <span x-show="delBusy" x-cloak>Löscht …</span>
                                </x-button>
                                <button type="button" @click="deleting = ''" class="text-sm text-gray-600 hover:text-gray-900">Abbrechen</button>
                            </div>
                            <p x-show="delError" x-cloak class="text-sm font-medium text-red-700" x-text="delError"></p>
                        </div>
                    </div>

                    {{-- Hochladen --}}
                    <div x-show="source === 'upload'" x-cloak>
                        <input type="file" name="backup" accept=".authbak" :disabled="source !== 'upload'" @change="picked($event)"
                               class="block w-full text-sm text-gray-600 file:mr-4 file:rounded-md file:border-0 file:bg-laravel-50 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-laravel-700 hover:file:bg-laravel-100">
                        <p class="mt-1 text-xs text-gray-500">Eine Datei mit der Endung .authbak. Maximale Größe auf diesem Server: {{ \App\Support\UploadLimits::humanMax() }}.</p>
                    </div>
                </section>

                {{-- Schritt 2: Passwort und prüfen --}}
                <section class="space-y-3" x-show="selected" x-cloak>
                    <h4 class="text-sm font-semibold text-gray-900">2. Passwort der Sicherung</h4>
                    <div class="flex flex-wrap items-end gap-3">
                        <div class="min-w-[16rem] flex-1">
                            <x-input-label value="Passwort, das beim Sichern vergeben wurde" />
                            <x-input type="password" name="password" x-model="password" autocomplete="off" @input="manifest = null; inspectError = ''" />
                        </div>
                        <x-button type="button" variant="secondary" @click="inspect()" x-bind:disabled="inspecting || password === ''">
                            <span x-show="! inspecting">Sicherung prüfen</span>
                            <span x-show="inspecting" x-cloak>Prüfe …</span>
                        </x-button>
                    </div>
                    <p class="text-xs text-gray-500">Beim Prüfen wird nichts verändert. Du siehst danach, was in der Sicherung steckt.</p>

                    <p x-show="inspectError" x-cloak class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800" x-text="inspectError"></p>

                    <div x-show="manifest" x-cloak class="rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                        <p class="font-medium">Die Sicherung ist in Ordnung.</p>
                        <dl class="mt-2 grid gap-x-6 gap-y-1 sm:grid-cols-2">
                            <div><dt class="inline text-emerald-700">Erstellt:</dt> <dd class="inline" x-text="manifest ? fmtDate(manifest.created_at) : ''"></dd></div>
                            <div><dt class="inline text-emerald-700">Version:</dt> <dd class="inline" x-text="manifest && manifest.app_version ? manifest.app_version : 'unbekannt'"></dd></div>
                            <div><dt class="inline text-emerald-700">System:</dt> <dd class="inline" x-text="manifest && manifest.system_name ? manifest.system_name : 'unbekannt'"></dd></div>
                            <div><dt class="inline text-emerald-700">Datenbank:</dt> <dd class="inline"><span x-text="manifest ? manifest.database : ''"></span><span x-show="manifest && manifest.tables"> mit <span x-text="manifest ? manifest.tables : ''"></span> Tabellen</span></dd></div>
                        </dl>
                        <p x-show="manifest && manifest.note" class="mt-2 font-medium text-amber-800" x-text="manifest ? manifest.note : ''"></p>
                    </div>
                </section>

                {{-- Schritt 3: Einspielen --}}
                <section class="space-y-3" x-show="manifest" x-cloak>
                    <h4 class="text-sm font-semibold text-gray-900">3. Einspielen</h4>
                    <div class="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                        Alle aktuellen Daten dieses Systems werden durch den Stand der Sicherung ersetzt. Das lässt sich nicht rückgängig machen.
                        Vorher legt das System eine Rücksicherung des jetzigen Stands unter <code>storage/framework/backups/</code> ab.
                    </div>
                    <div class="max-w-sm">
                        <x-input-label :value="$withPassword ? 'Dein Kontopasswort zur Bestätigung' : 'Zur Bestätigung „'.$confirmWord.'“ eintippen'" />
                        <x-input type="{{ $withPassword ? 'password' : 'text' }}" name="current_password" required autocomplete="{{ $withPassword ? 'current-password' : 'off' }}" placeholder="{{ $withPassword ? '' : $confirmWord }}" />
                        @unless ($withPassword)
                            <p class="mt-1 text-xs text-gray-500">Dein Konto kommt aus dem Verzeichnis und hat hier kein eigenes Passwort.</p>
                        @endunless
                    </div>
                    <label class="flex items-start gap-2 text-sm text-gray-700">
                        <x-checkbox name="confirm" value="1" class="mt-0.5" />
                        <span>Ich habe verstanden, dass die aktuellen Daten überschrieben werden.</span>
                    </label>
                    <x-button type="submit" variant="danger" x-bind:disabled="busy">
                        <span x-show="! busy">Jetzt wiederherstellen</span>
                        <span x-show="busy" x-cloak>Wird eingespielt, bitte nicht schließen …</span>
                    </x-button>
                </section>
            </form>
        </div>
    </x-card>

    {{-- Automatische Sicherung --}}
    <details class="rounded-lg border border-gray-200 bg-white" {{ (! $enabledSaved || $lastError || $errors->hasAny(['frequency', 'time', 'keep', 'target', 'archive_password']) || old('_form') === 'auto') ? 'open' : '' }}>
        <summary class="flex cursor-pointer select-none flex-wrap items-center gap-3 px-5 py-4">
            <span class="min-w-0 flex-1">
                <span class="block text-sm font-semibold text-gray-900">Automatische Sicherung einstellen</span>
                <span class="block text-sm text-gray-500">Wann, wohin und wie lange aufbewahrt wird.</span>
            </span>
            <x-badge :color="$enabledSaved ? 'green' : 'gray'">{{ $enabledSaved ? 'an' : 'aus' }}</x-badge>
        </summary>

        <div class="border-t border-gray-200 p-5">
            <form method="POST" action="{{ route('admin.backups.auto.update') }}" class="space-y-6"
                  x-data="{ target: '{{ $abTarget }}' }">
                @csrf
                @method('PUT')
                <input type="hidden" name="_form" value="auto">

                <label class="flex cursor-pointer items-start gap-3">
                    <input type="hidden" name="enabled" value="0">
                    <x-checkbox name="enabled" value="1" class="mt-0.5" :checked="$abEnabled" />
                    <span>
                        <span class="text-sm font-medium text-gray-900">Automatische Sicherung einschalten</span>
                        <span class="block text-xs text-gray-500">Das System sichert sich dann zur eingestellten Zeit selbst und lädt die Datei an das Ziel.</span>
                    </span>
                </label>

                <section class="space-y-4 border-t border-gray-100 pt-5">
                    <h4 class="text-sm font-semibold text-gray-900">Wann und wie lange</h4>
                    <div class="grid gap-4 sm:grid-cols-4">
                        <div>
                            <x-input-label value="Häufigkeit" />
                            <x-select name="frequency">
                                <option value="daily" @selected(old('frequency', $auto['auto_backup_frequency'] ?: 'daily') === 'daily')>Täglich</option>
                                <option value="weekly" @selected(old('frequency', $auto['auto_backup_frequency']) === 'weekly')>Wöchentlich (montags)</option>
                            </x-select>
                        </div>
                        <div>
                            <x-input-label value="Uhrzeit" />
                            <x-input type="time" name="time" value="{{ old('time', $auto['auto_backup_time'] ?: '03:00') }}" />
                        </div>
                        <div>
                            <x-input-label value="Letzte behalten" />
                            <div class="flex items-center gap-2">
                                <x-input type="number" name="keep" min="0" max="365" class="!w-24"
                                         value="{{ old('keep', $auto['auto_backup_keep'] ?: '14') }}" />
                                <span class="text-sm text-gray-500">Stück</span>
                            </div>
                        </div>
                        <div>
                            <x-input-label value="Nicht älter als" />
                            <div class="flex items-center gap-2">
                                <x-input type="number" name="retention_days" min="0" max="3650" class="!w-24"
                                         value="{{ old('retention_days', $auto['auto_backup_retention_days'] ?: '0') }}" />
                                <span class="text-sm text-gray-500">Tage</span>
                            </div>
                        </div>
                    </div>
                    <p class="text-xs text-gray-500">Danach wird Älteres gelöscht. 0 heißt „nicht begrenzen“. Die jüngste Sicherung bleibt immer erhalten.</p>
                </section>

                <section class="space-y-4 border-t border-gray-100 pt-5">
                    <h4 class="text-sm font-semibold text-gray-900">Verschlüsselung</h4>
                    <div class="max-w-md">
                        <x-input-label>Passwort für die Sicherungsdateien <span class="ml-1 text-xs font-normal text-gray-400">Pflicht</span></x-input-label>
                        <x-input type="password" name="archive_password" autocomplete="new-password"
                                 placeholder="{{ $hasArchivePassword ? '•••••••• (gespeichert)' : 'mindestens 10 Zeichen' }}" />
                        <p class="mt-1 text-xs text-gray-500">Ohne dieses Passwort lässt sich keine Sicherung wiederherstellen. Notiere es getrennt von den Dateien.</p>
                    </div>
                </section>

                <section class="space-y-4 border-t border-gray-100 pt-5">
                    <h4 class="text-sm font-semibold text-gray-900">Ziel</h4>
                    <div class="grid gap-2 sm:grid-cols-4">
                        @foreach (['local' => 'Lokaler Ordner', 's3' => 'S3-Speicher', 'ftp' => 'FTP', 'sftp' => 'SFTP'] as $value => $label)
                            <label class="cursor-pointer rounded-md border px-3 py-2 text-sm font-medium transition"
                                   :class="target === '{{ $value }}' ? 'border-laravel-500 bg-laravel-50 text-gray-900 ring-1 ring-laravel-500' : 'border-gray-200 text-gray-600 hover:border-gray-300'">
                                <input type="radio" name="target" value="{{ $value }}" x-model="target" class="sr-only">
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>

                    <div>
                        <x-input-label>
                            <span x-show="target === 'local'">Ordner</span>
                            <span x-show="target === 's3'" x-cloak>Ordner im Bucket (optional)</span>
                            <span x-show="target === 'ftp' || target === 'sftp'" x-cloak>Ordner auf dem Server</span>
                        </x-input-label>
                        <x-input type="text" name="dir" value="{{ old('dir', $auto['auto_backup_dir']) }}"
                                 placeholder="z. B. /var/backups/idp oder backups" />
                        <p class="mt-1 text-xs text-gray-500" x-show="target === 'local'">Leer heißt <code class="rounded bg-gray-100 px-1">storage/backups</code>. Ein Pfad innerhalb von <code class="rounded bg-gray-100 px-1">storage/app/</code> wird abgelehnt, weil dieser Bereich selbst gesichert wird.</p>
                    </div>

                    <div x-show="target === 'ftp' || target === 'sftp'" x-cloak class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <x-input-label value="Server" />
                            <x-input type="text" name="host" value="{{ old('host', $auto['auto_backup_host']) }}" placeholder="backup.firma.local" />
                        </div>
                        <div>
                            <x-input-label value="Port" />
                            <x-input type="number" name="port" class="!w-28" value="{{ old('port', $auto['auto_backup_port']) }}" placeholder="21 / 22" />
                        </div>
                        <div>
                            <x-input-label value="Benutzername" />
                            <x-input type="text" name="username" value="{{ old('username', $auto['auto_backup_username']) }}" autocomplete="off" />
                        </div>
                        <div>
                            <x-input-label value="Passwort" />
                            <x-input type="password" name="remote_password" autocomplete="new-password"
                                     placeholder="{{ $hasRemotePassword ? '•••••••• (gespeichert)' : '' }}" />
                        </div>
                        <label class="flex items-center gap-2.5 text-sm text-gray-700" x-show="target === 'ftp'">
                            <input type="hidden" name="ftp_ssl" value="0">
                            <x-checkbox name="ftp_ssl" value="1" :checked="old('ftp_ssl', $auto['auto_backup_ftp_ssl']) === '1'" />
                            Verschlüsselt übertragen (FTPS)
                        </label>
                    </div>

                    <div x-show="target === 's3'" x-cloak class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <x-input-label value="Bucket" />
                            <x-input type="text" name="s3_bucket" value="{{ old('s3_bucket', $auto['auto_backup_s3_bucket']) }}" />
                        </div>
                        <div>
                            <x-input-label value="Region" />
                            <x-input type="text" name="s3_region" value="{{ old('s3_region', $auto['auto_backup_s3_region'] ?: 'us-east-1') }}" />
                        </div>
                        <div>
                            <x-input-label value="Access Key" />
                            <x-input type="text" name="s3_key" value="{{ old('s3_key', $auto['auto_backup_s3_key']) }}" autocomplete="off" />
                        </div>
                        <div>
                            <x-input-label value="Secret Key" />
                            <x-input type="password" name="s3_secret" autocomplete="new-password"
                                     placeholder="{{ $hasS3Secret ? '•••••••• (gespeichert)' : '' }}" />
                        </div>
                        <div class="sm:col-span-2">
                            <x-input-label value="Adresse des Speichers (nur bei S3-kompatiblen Anbietern)" />
                            <x-input type="text" name="s3_endpoint" value="{{ old('s3_endpoint', $auto['auto_backup_s3_endpoint']) }}" placeholder="https://s3.eu-central-1.wasabisys.com" />
                        </div>
                        <label class="flex items-center gap-2.5 text-sm text-gray-700 sm:col-span-2">
                            <input type="hidden" name="s3_path_style" value="0">
                            <x-checkbox name="s3_path_style" value="1" :checked="old('s3_path_style', $auto['auto_backup_s3_path_style']) === '1'" />
                            Path-Style-Adressen verwenden (MinIO, Ceph, ältere Systeme)
                        </label>
                    </div>
                </section>

                <div class="flex flex-wrap items-center gap-3 border-t border-gray-100 pt-5">
                    <x-button type="submit">Speichern</x-button>
                    <span class="text-xs text-gray-500">„Verbindung testen“ und „Jetzt sichern“ nutzen den gespeicherten Stand.</span>
                </div>
            </form>

            <form method="POST" action="{{ route('admin.backups.auto.test') }}" class="mt-3">
                @csrf
                <x-button type="submit" variant="secondary" size="sm">Verbindung zum Ziel testen</x-button>
            </form>
        </div>
    </details>

    <details class="rounded-lg border border-gray-200 bg-white px-5 py-3 text-sm text-gray-600">
        <summary class="cursor-pointer select-none font-medium text-gray-700">Gut zu wissen</summary>
        <ul class="mt-3 list-disc space-y-1 pl-5">
            <li>Eine Sicherung enthält die Datenbank, die Konfiguration (.env) und alle hochgeladenen Dateien wie Logo und Hintergründe. Die Datei ist mit einem Passwort verschlüsselt.</li>
            <li>Bewahre das Passwort getrennt von der Datei auf. Ohne Passwort ist die Sicherung nicht lesbar und nicht wiederherstellbar.</li>
            <li>Mit der Konfiguration kommt auch der Anwendungsschlüssel zurück. Dadurch lassen sich verschlüsselte Werte wie AD-Bind-Passwörter wieder lesen.</li>
            <li>Beim Hochladen gilt das Limit dieses Servers ({{ \App\Support\UploadLimits::humanMax() }}). Größere Dateien nimm lieber direkt vom Ziel, dort gibt es kein Limit.</li>
            <li>SQLite wird als Dateikopie gesichert, MySQL und MariaDB als Tabellenexport. Zwischen Datenbanktypen lässt sich nicht wechseln.</li>
        </ul>
    </details>

    {{-- Modal: als Datei herunterladen --}}
    <div x-show="create" x-cloak style="display:none" class="fixed inset-0 z-50 flex items-center justify-center p-4" @keydown.escape.window="create = false">
        <div class="fixed inset-0 bg-gray-900/50" @click="create = false"></div>
        <div class="relative w-full max-w-md rounded-lg bg-white p-6 text-left shadow-xl">
            <h3 class="mb-1 text-base font-semibold text-gray-900">Sicherung herunterladen</h3>
            <p class="mb-4 text-sm text-gray-600">Vergib ein Passwort für die Datei. Du brauchst es zum Wiederherstellen, und es lässt sich nicht zurücksetzen.</p>

            <form method="POST" action="{{ route('admin.backups.download') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="_form" value="create">

                <div>
                    <x-input-label value="Passwort für die Sicherungsdatei" />
                    <x-input type="password" name="password" required autocomplete="new-password" />
                    @error('password')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <x-input-label value="Passwort wiederholen" />
                    <x-input type="password" name="password_confirmation" required autocomplete="new-password" />
                </div>
                <div>
                    <x-input-label :value="$withPassword ? 'Dein Kontopasswort zur Bestätigung' : 'Zur Bestätigung „'.$confirmWord.'“ eintippen'" />
                    <x-input type="{{ $withPassword ? 'password' : 'text' }}" name="current_password" required autocomplete="{{ $withPassword ? 'current-password' : 'off' }}" placeholder="{{ $withPassword ? '' : $confirmWord }}" />
                    @error('current_password')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>

                <div class="flex justify-end gap-3 pt-2">
                    <x-button type="button" variant="secondary" @click="create = false">Abbrechen</x-button>
                    <x-button type="submit">Herunterladen</x-button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function backupRestore(cfg) {
        return {
            source: cfg.source === 'upload' ? 'upload' : 'target',
            file: cfg.file || '',
            files: [],
            loading: true,
            listError: '',
            hasUpload: false,
            password: '',
            manifest: null,
            inspectError: '',
            inspecting: false,
            busy: false,

            get selected() { return this.source === 'target' ? this.file !== '' : this.hasUpload; },

            async init() {
                try {
                    const r = await fetch(cfg.availableUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    const j = await r.json();
                    if (j.ok) {
                        this.files = j.files;
                        window.dispatchEvent(new CustomEvent('backups-counted', { detail: j.files.length }));
                        // Liegt nichts am Ziel, bleibt nur der Upload.
                        if (j.files.length === 0 && ! cfg.failed) this.source = 'upload';
                    } else {
                        this.listError = j.message || 'Das Ziel konnte nicht gelesen werden.';
                        window.dispatchEvent(new CustomEvent('backups-counted', { detail: '–' }));
                    }
                } catch (e) {
                    this.listError = 'Das Ziel konnte nicht gelesen werden.';
                } finally {
                    this.loading = false;
                }
            },

            deleting: '',
            delPassword: '',
            delError: '',
            delBusy: false,

            askDelete(name) { this.deleting = name; this.delPassword = ''; this.delError = ''; },

            async confirmDelete() {
                this.delBusy = true;
                this.delError = '';
                try {
                    const r = await fetch(cfg.deleteUrl, {
                        method: 'DELETE', credentials: 'same-origin',
                        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': this.$refs.form.querySelector('[name=_token]').value },
                        body: JSON.stringify({ file: this.deleting, current_password: this.delPassword }),
                    });
                    if (r.status === 429) { this.delError = 'Zu viele Versuche. Bitte eine Minute warten.'; return; }
                    const j = await r.json();
                    if (! j.ok) { this.delError = j.message || 'Das Löschen hat nicht geklappt.'; return; }
                    this.files = this.files.filter(f => f.name !== this.deleting);
                    if (this.file === this.deleting) { this.file = ''; this.reset(); }
                    this.deleting = '';
                    window.dispatchEvent(new CustomEvent('backups-counted', { detail: this.files.length }));
                } catch (e) {
                    this.delError = 'Das Löschen konnte nicht ausgeführt werden.';
                } finally {
                    this.delBusy = false;
                }
            },

            setSource(s) { this.source = s; this.reset(); },
            reset() { this.manifest = null; this.inspectError = ''; this.password = ''; },
            choose(name) { this.file = name; this.reset(); },
            picked(e) { this.hasUpload = !! e.target.files.length; this.reset(); },

            async inspect() {
                this.inspecting = true;
                this.inspectError = '';
                this.manifest = null;
                try {
                    const body = new FormData();
                    body.set('_token', this.$refs.form.querySelector('[name=_token]').value);
                    body.set('source', this.source);
                    body.set('password', this.password);
                    if (this.source === 'target') {
                        body.set('file', this.file);
                    } else {
                        const upload = this.$refs.form.querySelector('input[type=file]').files[0];
                        if (upload) body.set('backup', upload);
                    }
                    const r = await fetch(cfg.inspectUrl, { method: 'POST', body, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    if (r.status === 429) { this.inspectError = 'Zu viele Versuche. Bitte eine Minute warten.'; return; }
                    if (r.status === 413) { this.inspectError = 'Die Datei ist größer als das Upload-Limit dieses Servers. Nimm sie lieber direkt vom Ziel.'; return; }
                    const j = await r.json();
                    if (r.status === 422) { this.inspectError = Object.values(j.errors || {}).flat().join(' ') || 'Bitte die Angaben prüfen.'; return; }
                    if (j.ok) this.manifest = j; else this.inspectError = j.message;
                } catch (e) {
                    this.inspectError = 'Die Prüfung konnte nicht ausgeführt werden.';
                } finally {
                    this.inspecting = false;
                }
            },

            fmtDate(iso) {
                if (! iso) return 'unbekannt';
                const d = new Date(iso);
                return isNaN(d) ? 'unbekannt' : d.toLocaleString('de-DE', { dateStyle: 'medium', timeStyle: 'short' });
            },
            fmtSize(b) {
                if (! b) return '';
                if (b < 1024 * 1024) return Math.round(b / 1024) + ' KB';
                if (b < 1024 * 1024 * 1024) return (b / 1024 / 1024).toFixed(1).replace('.', ',') + ' MB';
                return (b / 1024 / 1024 / 1024).toFixed(2).replace('.', ',') + ' GB';
            },
        };
    }
</script>
@endsection
