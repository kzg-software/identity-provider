{{--
    Hinweisfenster für Administratoren: nach einem Update „Was ist neu“, sonst
    der Hinweis auf eine verfügbare neue Version. Erscheint pro Administrator
    und Version einmal. Der Inhalt wird beim Öffnen nachgeladen.
--}}
@php $notice = \App\Support\WhatsNew::noticeFor(auth()->user()); @endphp

@if ($notice)
    @once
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
            html.dark .changelog-body { color: #cfd4dd; }
            html.dark .changelog-body h1, html.dark .changelog-body h2, html.dark .changelog-body h3 { color: #e7e9ee; }
            html.dark .changelog-body a { color: #93c5fd; }
            html.dark .changelog-body code { background: #2f3540; color: #e7e9ee; }
            html.dark .changelog-body pre { background: #0d0f13; border-color: #333a45; color: #e7e9ee; }
        </style>
    @endonce

    <div x-data="{
            open: true,
            loading: true,
            failed: false,
            data: null,
            async init() {
                try {
                    const r = await fetch(@js(route('admin.whats-new.show')), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    const j = await r.json();
                    if (j.ok) this.data = j; else this.open = false;
                } catch (e) {
                    this.failed = true;
                } finally {
                    this.loading = false;
                }
            },
            async close(thenGo = null) {
                this.open = false;
                try {
                    await fetch(@js(route('admin.whats-new.dismiss')), {
                        method: 'POST', credentials: 'same-origin',
                        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                        body: JSON.stringify({ kind: @js($notice['kind']) }),
                    });
                } catch (e) {}
                if (thenGo) window.location = thenGo;
            },
         }"
         x-show="open" x-cloak style="display:none"
         class="fixed inset-0 z-[60] flex items-center justify-center p-4"
         role="dialog" aria-modal="true" aria-labelledby="whats-new-title"
         @keydown.escape.window="close()">
        <div class="fixed inset-0 bg-gray-900/50" @click="close()"></div>

        <div class="relative flex max-h-[85vh] w-full max-w-2xl flex-col rounded-lg bg-white shadow-xl">
            <div class="flex items-start gap-3 border-b border-gray-200 px-6 py-4">
                <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-laravel-50 text-laravel-700">
                    <x-icon name="sparkles" class="h-5 w-5" />
                </span>
                <div class="min-w-0 flex-1">
                    <h2 id="whats-new-title" class="text-base font-semibold text-gray-900" x-text="data ? data.title : '{{ $notice['kind'] === 'installed' ? 'Neu in '.$notice['version'] : 'Neue Version '.$notice['version'] }}'"></h2>
                    <p class="text-sm text-gray-500">
                        <span x-text="data ? data.lead : 'Einen Moment …'"></span>
                        <span x-show="data && data.published_at" x-cloak> Veröffentlicht am <span x-text="data ? data.published_at : ''"></span>.</span>
                    </p>
                </div>
            </div>

            <div class="min-h-[8rem] flex-1 overflow-y-auto px-6 py-4">
                <p x-show="loading" class="text-sm text-gray-500">Lade die Änderungen …</p>
                <template x-if="data && data.html">
                    <div class="changelog-body text-sm leading-relaxed" x-html="data.html"></div>
                </template>
                <p x-show="! loading && ! failed && data && ! data.html" x-cloak class="text-sm text-gray-500">
                    Zu dieser Version sind keine Release-Notes hinterlegt.
                    <a :href="data ? data.url : '#'" target="_blank" rel="noopener noreferrer" class="text-laravel-600 underline">Auf GitHub ansehen</a>
                </p>
                <p x-show="failed" x-cloak class="text-sm text-gray-500">Die Änderungen konnten nicht geladen werden. Du findest sie unter „System, Updates“.</p>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-3 border-t border-gray-200 px-6 py-3">
                <a x-show="data && data.url" x-cloak :href="data ? data.url : '#'" target="_blank" rel="noopener noreferrer" class="mr-auto text-sm text-gray-500 hover:text-gray-700">Auf GitHub ansehen</a>
                @if ($notice['kind'] === 'available')
                    <x-button type="button" variant="secondary" @click="close()">Später</x-button>
                    <x-button type="button" @click="close(@js(route('admin.updates.index')))">Zur Update-Anleitung</x-button>
                @else
                    <x-button type="button" @click="close()">Verstanden</x-button>
                @endif
            </div>
        </div>
    </div>
@endif
