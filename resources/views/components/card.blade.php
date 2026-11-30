@props(['title' => null, 'description' => null, 'icon' => null, 'padding' => true])

<div {{ $attributes->merge(['class' => 'rounded-lg border border-gray-200 bg-white']) }}>
    @if ($title)
        <div class="border-b border-gray-200 px-5 py-3.5">
            <div class="flex items-start gap-3">
                <div class="min-w-0 flex-1">
                    <h3 class="flex items-center gap-2 text-sm font-semibold text-gray-900">
                        @if ($icon)
                            <x-icon :name="$icon" class="h-4 w-4 text-gray-400" />
                        @endif
                        {{ $title }}
                    </h3>
                    @if ($description)
                        <p class="mt-1 text-sm leading-relaxed text-gray-500">{{ $description }}</p>
                    @endif
                </div>
                @isset($actions)
                    <div class="flex shrink-0 items-center gap-2">{{ $actions }}</div>
                @endisset
            </div>
        </div>
    @endif
    <div class="{{ $padding ? 'p-5' : '' }}">
        {{ $slot }}
    </div>
</div>
