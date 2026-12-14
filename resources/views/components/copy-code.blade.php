@props(['code'])

{{-- Codeblock mit „Kopieren“-Knopf (für Befehle, die man in eine Konsole einfügt) --}}
<div x-data="{ copied: false }" class="relative">
    <pre {{ $attributes->merge(['class' => 'overflow-x-auto whitespace-pre-wrap break-all rounded bg-gray-100 p-3 pr-24 text-xs']) }}>{{ $code }}</pre>
    <button type="button"
            class="absolute right-2 top-2 rounded border border-gray-300 bg-white px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50"
            @click="navigator.clipboard.writeText(@js($code)).then(() => { copied = true; setTimeout(() => copied = false, 1500) })">
        <span x-text="copied ? 'Kopiert' : 'Kopieren'">Kopieren</span>
    </button>
</div>
