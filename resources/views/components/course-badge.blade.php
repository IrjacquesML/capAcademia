@props(['course', 'size' => 'h-12 w-12 text-base'])

@php
    // Couleur stable par cours, initiales du titre.
    $palettes = [
        'from-indigo-600 to-indigo-800',
        'from-sky-500 to-indigo-700',
        'from-emerald-500 to-teal-700',
        'from-gold-400 to-gold-600',
        'from-rose-500 to-pink-700',
        'from-violet-500 to-indigo-700',
    ];
    $palette = $palettes[$course->id % count($palettes)];
    $words = collect(preg_split('/[\s\-—:’\']+/u', (string) $course->title))
        ->filter(fn ($w) => mb_strlen($w) > 3)
        ->values();
    $initials = mb_strtoupper(
        $words->count() >= 2
            ? mb_substr($words[0], 0, 1).mb_substr($words[1], 0, 1)
            : mb_substr((string) $course->title, 0, 2)
    );
@endphp

<span aria-hidden="true" {{ $attributes->class("$size inline-flex shrink-0 items-center justify-center rounded-xl bg-gradient-to-br $palette font-extrabold text-white shadow-sm") }}>
    {{ $initials }}
</span>
