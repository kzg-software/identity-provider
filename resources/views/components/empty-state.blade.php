@props([
    'icon' => 'info',
    'title' => null,
    'cell' => false,
    'colspan' => 1,
])

{{--
    Einheitlicher Leerzustand ("noch nichts da").
    - Standalone:        <x-empty-state icon="building" title="Noch keine Anwendung">Text …</x-empty-state>
    - In einer Tabelle:  <x-empty-state cell :colspan="6" title="…">Text …</x-empty-state>
    - Slot "action":     optionaler CTA-Button darunter
--}}

@php $hasAction = isset($action) && trim($action) !== ''; @endphp

@if ($cell)
<tr>
    <td colspan="{{ $colspan }}" class="px-4 py-10 text-center">
        @if ($title)<p class="font-medium text-gray-900">{{ $title }}</p>@endif
        @if (trim($slot) !== '')<p class="mx-auto mt-1 max-w-md text-sm text-gray-500">{{ $slot }}</p>@endif
        @if ($hasAction)<div class="mt-4 flex justify-center">{{ $action }}</div>@endif
    </td>
</tr>
@else
<div {{ $attributes->merge(['class' => 'px-4 py-10 text-center']) }}>
    @if ($title)<p class="font-medium text-gray-900">{{ $title }}</p>@endif
    @if (trim($slot) !== '')<p class="mx-auto mt-1 max-w-md text-sm text-gray-500">{{ $slot }}</p>@endif
    @if ($hasAction)<div class="mt-4 flex justify-center">{{ $action }}</div>@endif
</div>
@endif
