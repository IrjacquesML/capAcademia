@props(['class' => ''])

@php
    $idle = 'rounded-full px-3.5 py-2 text-sm font-medium text-slate-600 hover:bg-indigo-50 hover:text-indigo-800';
    $active = 'rounded-full px-3.5 py-2 text-sm font-semibold bg-indigo-700 text-white shadow-sm';
@endphp

<nav {{ $attributes->merge(['class' => $class, 'aria-label' => 'Menu étudiant']) }}>
    <a href="{{ route('dashboard') }}"
       class="{{ request()->routeIs('dashboard') ? $active : $idle }}">
        Accueil
    </a>
    <a href="{{ route('courses.index') }}"
       class="{{ request()->routeIs('courses.*', 'chapters.*', 'quizzes.*') ? $active : $idle }}">
        Mes cours
    </a>
    <a href="{{ route('progress') }}"
       class="{{ request()->routeIs('progress') ? $active : $idle }}">
        Ma progression
    </a>
    @if (app(\App\Services\MaintenanceFeeService::class)->appliesTo(auth()->user()))
        <a href="{{ route('payments.show') }}"
           class="{{ request()->routeIs('payments.*') ? $active : $idle }}">
            Frais
        </a>
    @endif
    @if (auth()->user()?->isStudent())
        <a href="{{ route('certificates.index') }}"
           class="{{ request()->routeIs('certificates.*') ? $active : $idle }}">
            Mes brevets
        </a>
    @endif
    <a href="{{ route('profile') }}"
       class="{{ request()->routeIs('profile') ? $active : $idle }}">
        Mon profil
    </a>
    @if (auth()->user()?->isPrivileged())
        <a href="{{ route('admin.dashboard') }}"
           class="{{ request()->routeIs('admin.*') ? $active : $idle }}">
            Administration
        </a>
    @endif
</nav>
