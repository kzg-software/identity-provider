@props(['color' => 'gray'])

@php
$colors = [
    'gray' => 'bg-gray-100 text-gray-700',
    'green' => 'bg-emerald-50 text-emerald-700',
    'red' => 'bg-red-50 text-red-700',
    'amber' => 'bg-amber-50 text-amber-700',
    'blue' => 'bg-blue-50 text-blue-700',
    'laravel' => 'bg-laravel-50 text-laravel-700',
];
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center rounded px-2 py-0.5 text-xs font-medium '.($colors[$color] ?? $colors['gray'])]) }}>
    {{ $slot }}
</span>
