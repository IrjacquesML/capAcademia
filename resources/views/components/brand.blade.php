@props([
    'href' => null,
    'size' => 'sm',
    'light' => false,
    'compact' => false,
])

@php
    $imgClass = $size === 'lg' ? 'h-16 w-auto sm:h-20' : 'h-10 w-auto';
    $nameClass = $light
        ? 'text-lg font-extrabold tracking-tight text-white'
        : 'text-[17px] font-extrabold tracking-tight text-indigo-800';
    $subClass = $light ? 'text-indigo-200' : 'text-slate-400';
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class('inline-flex shrink-0 items-center gap-2') }}>
@else
    <div {{ $attributes->class('inline-flex items-center gap-2') }}>
@endif
        <img src="{{ asset('images/logo-hec-kin.jpg') }}"
             alt="HEC-KIN"
             class="{{ $imgClass }} rounded-lg object-contain">
        <span class="flex flex-col leading-none">
            <span class="{{ $nameClass }}">
                Cap<span class="{{ $light ? 'text-gold-300' : 'text-gold-500' }}">Academia</span>
                {{ $slot }}
            </span>
            <span class="mt-1 hidden text-[10px] font-semibold uppercase tracking-[0.18em] {{ $compact ? '' : 'sm:block' }} {{ $subClass }}">HEC-KIN · Campus numérique</span>
        </span>
@if ($href)
    </a>
@else
    </div>
@endif
