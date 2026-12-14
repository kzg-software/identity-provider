@props(['application'])

{{--
    Kachel einer Anwendung im Portal. Der ganze Bereich ist anklickbar (der
    Link spannt sich über die Kachel), der Stern oben rechts heftet die
    Anwendung an. Braucht die Alpine-Funktionen isPinned() und toggle() der
    Seite "Meine Anwendungen".
--}}
@php
    $inMaintenance = $application->isUnderMaintenanceFor(auth()->user());
    $logoUrl = $application->logo_path
        ? \Illuminate\Support\Facades\Storage::disk('public')->url($application->logo_path)
        : null;
    $href = (! $inMaintenance && $application->launch_url) ? $application->launch_url : null;
    $initial = mb_strtoupper(mb_substr($application->name, 0, 1));
@endphp

<div @class([
        'group relative flex h-full flex-col rounded-lg border border-gray-200 bg-white p-4 transition',
        'hover:border-gray-300 hover:bg-gray-50' => $href,
        'opacity-75' => $inMaintenance,
    ])>
    <div class="flex items-start gap-3 pr-7">
        @if ($logoUrl)
            <img src="{{ $logoUrl }}" alt="" class="h-10 w-10 shrink-0 rounded-md bg-gray-50 object-contain ring-1 ring-gray-200">
        @else
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md bg-gray-100 text-base font-semibold text-gray-500" aria-hidden="true">{{ $initial }}</span>
        @endif
        <div class="min-w-0 flex-1">
            @if ($href)
                <a href="{{ $href }}" target="_blank" rel="noopener" class="block truncate text-sm font-semibold text-gray-900 after:absolute after:inset-0 after:content-['']">{{ $application->name }}</a>
            @else
                <h3 class="truncate text-sm font-semibold text-gray-900">{{ $application->name }}</h3>
            @endif
            @if ($inMaintenance)
                <x-badge color="amber" class="mt-1">In Wartung</x-badge>
            @endif
        </div>
    </div>

    @if ($application->description)
        <p class="mt-2 line-clamp-2 text-sm text-gray-500">{{ $application->description }}</p>
    @endif

    <div class="flex-grow"></div>

    @if ($inMaintenance)
        <p class="mt-3 text-xs text-amber-700">{{ \App\Support\MaintenanceGate::applicationMessage($application) }}</p>
    @elseif (! $application->launch_url)
        <x-badge class="mt-3 self-start">Keine Start-URL hinterlegt</x-badge>
    @endif

    <button type="button" @click.prevent.stop="toggle({{ $application->id }})"
            class="absolute right-2 top-2 z-10 rounded-md p-1.5 transition"
            :class="isPinned({{ $application->id }}) ? 'text-amber-500' : 'text-gray-300 hover:text-amber-500'"
            :title="isPinned({{ $application->id }}) ? 'Nicht mehr anheften' : 'Oben anheften'"
            :aria-pressed="isPinned({{ $application->id }}) ? 'true' : 'false'"
            aria-label="{{ $application->name }} anheften">
        <svg class="h-4 w-4" viewBox="0 0 20 20" :fill="isPinned({{ $application->id }}) ? 'currentColor' : 'none'" stroke="currentColor" stroke-width="1.5"><path stroke-linejoin="round" d="M10 2.5l2.4 4.9 5.4.8-3.9 3.8.9 5.4L10 14.9l-4.8 2.5.9-5.4L2.2 8.2l5.4-.8L10 2.5Z"/></svg>
    </button>
</div>
