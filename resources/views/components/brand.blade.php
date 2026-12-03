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
    // Identité définie par le super administrateur (Paramètres).
    $settings = app(\App\Support\PlatformSettings::class);
    $platformName = $settings->name();
    $tagline = $settings->string('platform_tagline');
    // « CapAcademia » garde sa mise en forme bicolore ; un autre nom s'affiche tel quel.
    $split = str_starts_with($platformName, 'Cap') && mb_strlen($platformName) > 3;
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class('inline-flex shrink-0 items-center gap-2') }}>
@else
    <div {{ $attributes->class('inline-flex items-center gap-2') }}>
@endif
        <img src="{{ $settings->logoUrl() }}"
             alt="{{ $settings->string('institution_name') ?: $platformName }}"
             class="{{ $imgClass }} rounded-lg object-contain">
        <span class="flex flex-col leading-none">
            <span class="{{ $nameClass }}">
                @if ($split)
                    Cap<span class="{{ $light ? 'text-gold-300' : 'text-gold-500' }}">{{ mb_substr($platformName, 3) }}</span>
                @else
                    {{ $platformName }}
                @endif
                {{ $slot }}
            </span>
            @if ($tagline !== '')
                <span class="mt-1 hidden text-[10px] font-semibold uppercase tracking-[0.18em] {{ $compact ? '' : 'sm:block' }} {{ $subClass }}">{{ $tagline }}</span>
            @endif
        </span>
@if ($href)
    </a>
@else
    </div>
@endif
