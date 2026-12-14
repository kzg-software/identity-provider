@props(['title' => 'Gefahrenzone', 'description' => null])

{{--
    Einheitlicher Bereich für unumkehrbare Aktionen (löschen, Secret neu erzeugen …)
    am Ende einer Detailseite.
--}}
<div {{ $attributes->merge(['class' => 'rounded-lg border border-red-200 bg-white p-5']) }}>
    <h3 class="text-sm font-semibold text-red-700">{{ $title }}</h3>
    @if ($description)
        <p class="mt-1 text-sm leading-relaxed text-gray-600">{{ $description }}</p>
    @endif
    <div class="mt-4 flex flex-wrap items-center gap-3">
        {{ $slot }}
    </div>
</div>
