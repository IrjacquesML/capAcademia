@props(['title', 'subtitle' => null, 'back' => null, 'backLabel' => null])

<div class="mb-6 sm:mb-8">
    @if ($back)
        <a href="{{ $back }}" class="inline-flex items-center gap-1 text-sm font-semibold text-indigo-700 hover:underline">← {{ $backLabel }}</a>
    @endif
    <div class="mt-2 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div class="min-w-0">
            <h1 class="text-2xl font-extrabold sm:text-3xl">{{ $title }}</h1>
            @if ($subtitle)
                <p class="mt-1 text-sm text-slate-500 sm:text-base">{{ $subtitle }}</p>
            @endif
        </div>
        @isset($actions)
            <div class="flex flex-wrap gap-2">{{ $actions }}</div>
        @endisset
    </div>
</div>
