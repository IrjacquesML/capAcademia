@props(['user', 'size' => 'h-10 w-10 text-sm'])

@php
    $initials = collect(preg_split('/\s+/', trim((string) $user->name)))
        ->reject(fn ($part) => in_array(mb_strtolower(rtrim($part, '.')), ['prof', 'dr', 'm', 'mme'], true))
        ->take(2)
        ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
        ->implode('');
    $photo = $user->profilePhotoUrl();
@endphp

@if ($photo)
    <img src="{{ $photo }}" alt="" {{ $attributes->class("$size shrink-0 rounded-full object-cover ring-2 ring-white shadow-sm") }}>
@else
    <span aria-hidden="true" {{ $attributes->class("$size inline-flex shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-indigo-600 to-indigo-800 font-bold text-white ring-2 ring-white shadow-sm") }}>
        {{ $initials ?: '?' }}
    </span>
@endif
