<div {{ $attributes->class('flex flex-col items-center justify-center rounded-2xl border-2 border-dashed border-slate-200 bg-white/60 px-6 py-10 text-center') }}>
    <span class="mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-400">
        <x-icon name="book" class="h-6 w-6" />
    </span>
    <p class="max-w-sm text-sm text-slate-500">{{ $slot }}</p>
</div>
