{{--
    Suche der Verwaltung. Öffnet sich mit Strg+K (am Mac Cmd+K) oder über den
    Knopf in der Kopfleiste ($dispatch('open-admin-search')). Sucht Seiten,
    Einstellungen, Benutzer, Anwendungen, Provider und Verzeichnisse.
--}}
<div x-data="{
        open: false,
        q: '',
        loading: false,
        failed: false,
        groups: [],
        active: 0,
        seq: 0,
        timer: null,
        labels: { pages: 'Seiten und Einstellungen', users: 'Benutzer', applications: 'Anwendungen', providers: 'Provider', directories: 'Verzeichnisse' },
        get items() { return this.groups.flatMap(g => g.items); },
        show() {
            this.open = true;
            this.$nextTick(() => this.$refs.input.focus());
            if (this.groups.length === 0) this.search();
        },
        hide() { this.open = false; },
        queue() { clearTimeout(this.timer); this.timer = setTimeout(() => this.search(), 150); },
        async search() {
            const mine = ++this.seq;
            this.loading = true;
            try {
                const r = await fetch(@js(route('admin.search')) + '?q=' + encodeURIComponent(this.q), { headers: { 'Accept': 'application/json' } });
                if (! r.ok) throw new Error('search failed');
                const data = await r.json();
                if (mine !== this.seq) return;
                this.groups = Object.keys(this.labels)
                    .filter(k => (data[k] || []).length > 0)
                    .map(k => ({ key: k, label: this.q === '' && k === 'pages' ? 'Springe zu' : this.labels[k], items: data[k] }));
                this.active = 0;
                this.failed = false;
            } catch (e) {
                if (mine === this.seq) { this.groups = []; this.failed = true; }
            } finally {
                if (mine === this.seq) this.loading = false;
            }
        },
        move(step) {
            const n = this.items.length;
            if (n === 0) return;
            this.active = (this.active + step + n) % n;
            this.$nextTick(() => this.$refs.list.querySelector('[data-active=true]')?.scrollIntoView({ block: 'nearest' }));
        },
        go() {
            const item = this.items[this.active];
            if (item) window.location.href = item.url;
        },
        indexOf(item) { return this.items.indexOf(item); },
     }"
     @open-admin-search.window="show()"
     @keydown.window="if (($event.ctrlKey || $event.metaKey) && $event.key.toLowerCase() === 'k') { $event.preventDefault(); open ? hide() : show(); }"
     @keydown.escape.window="hide()">
    <div x-show="open" x-cloak style="display:none" class="fixed inset-0 z-[60] flex items-start justify-center px-4 pt-[12vh]" role="dialog" aria-modal="true" aria-label="Suche">
        <div class="fixed inset-0 bg-gray-900/40" @click="hide()"></div>

        <div class="relative w-full max-w-xl overflow-hidden rounded-lg border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center gap-3 border-b border-gray-200 px-4">
                <svg class="h-5 w-5 shrink-0 text-gray-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" /></svg>
                <input x-ref="input" x-model="q" type="text" autocomplete="off" spellcheck="false"
                       placeholder="Benutzer, Anwendung oder Einstellung suchen"
                       class="h-12 w-full border-0 bg-transparent px-0 text-sm text-gray-900 placeholder-gray-400 outline-none focus:border-0 focus:outline-none focus:ring-0"
                       @input="queue()"
                       @keydown.arrow-down.prevent="move(1)"
                       @keydown.arrow-up.prevent="move(-1)"
                       @keydown.enter.prevent="go()">
                <kbd class="hidden shrink-0 rounded border border-gray-200 px-1.5 py-0.5 text-xs text-gray-400 sm:block">Esc</kbd>
            </div>

            <div x-ref="list" class="max-h-[22rem] overflow-y-auto py-2" aria-live="polite">
                <template x-for="group in groups" :key="group.key">
                    <div class="pb-1">
                        <p class="px-4 pb-1 pt-2 text-xs font-medium text-gray-400" x-text="group.label"></p>
                        <template x-for="item in group.items" :key="item.url + item.title">
                            <a :href="item.url" :data-active="indexOf(item) === active"
                               @mouseenter="active = indexOf(item)"
                               class="flex items-baseline justify-between gap-4 px-4 py-2 text-sm"
                               :class="indexOf(item) === active ? 'bg-gray-100 text-gray-900' : 'text-gray-700'">
                                <span class="truncate font-medium" x-text="item.title"></span>
                                <span class="shrink-0 truncate text-xs text-gray-500" x-text="item.hint"></span>
                            </a>
                        </template>
                    </div>
                </template>

                <p x-show="! loading && ! failed && groups.length === 0" x-cloak class="px-4 py-8 text-center text-sm text-gray-500">
                    Nichts gefunden für „<span x-text="q"></span>“.
                </p>
                <p x-show="failed" x-cloak class="px-4 py-8 text-center text-sm text-red-600">Die Suche ist gerade nicht erreichbar. Bitte neu laden.</p>
            </div>

            <div class="flex items-center gap-4 border-t border-gray-200 bg-gray-50 px-4 py-2 text-xs text-gray-500">
                <span><kbd class="rounded border border-gray-200 bg-white px-1">↑</kbd> <kbd class="rounded border border-gray-200 bg-white px-1">↓</kbd> wählen</span>
                <span><kbd class="rounded border border-gray-200 bg-white px-1">Enter</kbd> öffnen</span>
                <span x-show="loading" x-cloak class="ml-auto">Suche läuft …</span>
            </div>
        </div>
    </div>
</div>
