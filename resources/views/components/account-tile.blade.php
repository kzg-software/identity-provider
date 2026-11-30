@props(['href', 'title', 'icon'])

<a href="{{ $href }}"
   class="group flex h-full flex-col rounded-lg border border-gray-200 bg-white p-5 transition hover:border-gray-300 hover:bg-gray-50">
    <div class="flex items-center justify-between gap-3">
        <h2 class="flex items-center gap-2 text-sm font-semibold text-gray-900">
            <x-icon :name="$icon" class="h-4 w-4 text-gray-400" />
            {{ $title }}
        </h2>
        <svg class="h-4 w-4 shrink-0 text-gray-300 transition group-hover:text-gray-500" viewBox="0 0 20 20" fill="currentColor">
            <path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 0 1 .02-1.06L11.168 10 7.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Z" clip-rule="evenodd" />
        </svg>
    </div>
    <p class="mt-2 text-sm text-gray-500">{{ $slot }}</p>
</a>
