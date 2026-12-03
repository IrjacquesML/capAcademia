@props(['class' => ''])

{{--
    Menu principal de l'administration (écran large). Une entrée par rubrique ;
    les pages d'une même rubrique sont des onglets dans la page (<x-admin-subnav>).
    « Mouvements » est accessible par la cloche de notifications de l'en-tête.
--}}
@php
    $idle = 'inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-3 py-1.5 text-[13px] font-medium text-slate-600 hover:bg-indigo-50 hover:text-indigo-800';
    $active = 'inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-3 py-1.5 text-[13px] font-semibold bg-indigo-700 text-white shadow-sm';
    $pendingClassChanges = \App\Models\ClassChangeRequest::pendingCountFor(auth()->user());
    $pendingPayments = auth()->user()->isSuperAdmin() ? \App\Models\MaintenancePayment::query()->pending()->count() : 0;
@endphp

<nav {{ $attributes->merge(['class' => $class, 'aria-label' => 'Menu administration']) }}>
    <a href="{{ route('admin.dashboard') }}"
       class="{{ request()->routeIs('admin.dashboard') ? $active : $idle }}">
        Tableau de bord
    </a>
    <a href="{{ route('admin.courses.index') }}"
       class="{{ request()->routeIs('admin.courses.*', 'admin.chapters.*', 'admin.quizzes.*') ? $active : $idle }}">
        Cours
    </a>
    <a href="{{ route('admin.users.index') }}"
       class="{{ request()->routeIs('admin.users.*', 'admin.class-changes.*') ? $active : $idle }}">
        Utilisateurs
        @if ($pendingClassChanges > 0)
            <span class="inline-flex min-w-5 items-center justify-center rounded-full bg-amber-500 px-1.5 text-[11px] font-bold text-white"
                  aria-label="{{ $pendingClassChanges }} changement(s) de classe en attente">{{ $pendingClassChanges }}</span>
        @endif
    </a>
    @if (auth()->user()->isSuperAdmin())
        <a href="{{ route('admin.faculties.index') }}"
           class="{{ request()->routeIs('admin.faculties.*', 'admin.options.*', 'admin.promotions.*') ? $active : $idle }}">
            Structure académique
        </a>
        <a href="{{ route('admin.payments.index') }}"
           class="{{ request()->routeIs('admin.payments.*') ? $active : $idle }}">
            Paiements
            @if ($pendingPayments > 0)
                <span class="inline-flex min-w-5 items-center justify-center rounded-full bg-amber-500 px-1.5 text-[11px] font-bold text-white"
                      aria-label="{{ $pendingPayments }} paiement(s) à vérifier">{{ $pendingPayments }}</span>
            @endif
        </a>
        <a href="{{ route('admin.settings.edit') }}"
           class="{{ request()->routeIs('admin.settings.*') ? $active : $idle }}">
            Paramètres
        </a>
    @endif
    <span class="mx-1 h-5 w-px bg-slate-200" aria-hidden="true"></span>
    <a href="{{ route('dashboard') }}" class="{{ $idle }}">
        Espace étudiant
    </a>
</nav>
