@php
    $p = $panel;
    $toneClasses = ['green' => 'bg-emerald-100 text-emerald-700', 'amber' => 'bg-amber-100 text-amber-700', 'red' => 'bg-red-100 text-red-700', 'gray' => 'bg-gray-100 text-gray-500'][$p['tone']];
    $active = $p['active'];
    $auto = $p['auto'];
@endphp

<section id="{{ $p['id'] }}" class="rounded-lg border border-gray-200 bg-white">
    {{-- Kopf --}}
    <div class="flex flex-wrap items-center gap-3 border-b border-gray-200 px-5 py-4">
        <h2 class="min-w-0 flex-1 text-base font-semibold text-gray-900">{{ $p['title'] }}</h2>
        <x-confirm-form :action="$p['rotate']" method="POST" variant="secondary" icon="arrow-path" size="sm"
                        :title="$p['rotate_title']" :message="$p['rotate_message']" :label="$p['rotate_title']" />
    </div>

    <div class="space-y-5 p-5">
        {{-- Zustand --}}
        <div class="flex items-center gap-4">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full {{ $toneClasses }}">
                <x-icon :name="in_array($p['tone'], ['amber', 'red']) ? 'warning' : ($p['tone'] === 'green' ? 'check' : 'key')" class="h-5 w-5" />
            </span>
            <div class="min-w-0">
                <h3 class="text-sm font-semibold text-gray-900">{{ $p['headline'] }}</h3>
                <p class="text-sm text-gray-500">{{ $p['sub'] }}</p>
            </div>
        </div>

        @if ($active)
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-xs text-gray-500">Unterschrieben wird mit</dt>
                    <dd class="mt-0.5 break-all text-gray-900">{{ $active['name'] }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500">Verfahren</dt>
                    <dd class="mt-0.5 text-gray-900">{{ $active['algorithm'] }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500">{{ $p['since_label'] }}</dt>
                    <dd class="mt-0.5 text-gray-900">{{ $active['created']?->format('d.m.Y H:i') ?? '–' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500">Fingerabdruck</dt>
                    <dd class="mt-0.5"><code class="break-all rounded bg-gray-100 px-1 py-0.5 text-[11px]">{{ $active['fingerprint'] }}</code></dd>
                </div>
            </dl>
        @endif

        {{-- Automatische Erneuerung --}}
        <div class="rounded-md border border-gray-200 px-4 py-3">
            <form method="POST" action="{{ $auto['route'] }}" x-data>
                @csrf
                @method('PUT')
                <label class="flex cursor-pointer items-start gap-3">
                    <input type="hidden" name="auto_rotate" value="0">
                    <x-checkbox name="auto_rotate" value="1" class="mt-0.5" :checked="$auto['enabled']" @change="$el.form.submit()" />
                    <span>
                        <span class="text-sm font-medium text-gray-900">{{ $p['subject'] }} automatisch erneuern</span>
                        <span class="block text-xs text-gray-500">{{ $auto['text'] }}</span>
                    </span>
                </label>
            </form>

            <div class="mt-2 space-y-1 text-sm">
                @if ($auto['enabled'])
                    @if ($auto['next'])
                        <p class="text-gray-600">
                            @if ($auto['next']->isPast())
                                Der Wechsel ist fällig und wird in der kommenden Nacht ausgeführt.
                            @else
                                Nächster automatischer Wechsel: <strong class="font-medium text-gray-900">{{ $auto['next']->format('d.m.Y') }}</strong>
                                (in {{ (int) now()->startOfDay()->diffInDays($auto['next']->copy()->startOfDay()) }} Tagen).
                            @endif
                        </p>
                    @endif
                @else
                    <p class="text-amber-700">Aus. Du musst rechtzeitig selbst wechseln, sonst läuft es ab.</p>
                @endif
                @if ($auto['last'])
                    <p class="text-gray-500">Zuletzt automatisch erneuert am {{ $auto['last']->timezone(config('app.timezone'))->format('d.m.Y H:i') }}.</p>
                @endif
                @if ($auto['error'])
                    <p class="font-medium text-red-700">Die letzte automatische Erneuerung ist fehlgeschlagen: {{ $auto['error'] }}</p>
                @endif
            </div>
        </div>

        {{-- Adresse für Anwendungen --}}
        <div>
            <h4 class="text-sm font-semibold text-gray-900">{{ $p['address_label'] }}</h4>
            <p class="mb-2 mt-0.5 text-xs text-gray-500">{{ $p['address_hint'] }}</p>
            <x-copy-code :code="$p['address']" />
        </div>

        {{-- Frühere --}}
        @if ($p['older']->isNotEmpty())
            <details class="text-sm">
                <summary class="cursor-pointer select-none font-medium text-gray-700">Frühere ({{ $p['older']->count() }})</summary>
                <p class="mt-2 text-xs text-gray-500">{{ $p['older_note'] }}</p>
                <ul class="mt-2 divide-y divide-gray-100">
                    @foreach ($p['older'] as $entry)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2 first:pt-0 last:pb-0">
                            <span class="min-w-0 break-all text-gray-900">{{ $entry['name'] }}</span>
                            <span class="shrink-0 text-xs text-gray-500">{{ $entry['created']?->format('d.m.Y') ?? '–' }}</span>
                        </li>
                    @endforeach
                </ul>
            </details>
        @endif
    </div>
</section>
