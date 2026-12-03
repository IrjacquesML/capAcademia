{{-- Barre de navigation du bas (mobile / tablette) : mêmes rubriques que le menu principal. --}}
@php
    $item = 'relative flex min-h-[3.25rem] flex-col items-center justify-center gap-0.5 px-1 py-1 text-[11px] font-medium';
    $idle = $item.' text-slate-500';
    $active = $item.' text-indigo-700';
    $super = auth()->user()->isSuperAdmin();
    $moreOpen = request()->routeIs('admin.faculties.*', 'admin.options.*', 'admin.promotions.*', 'admin.notifications.*', 'admin.payments.*', 'admin.settings.*');
    $pendingPayments = $super ? \App\Models\MaintenancePayment::query()->pending()->count() : 0;
    $pendingClassChanges = \App\Models\ClassChangeRequest::pendingCountFor(auth()->user());
    $menuLink = 'block rounded-lg px-3 py-3 text-sm';
@endphp

<nav class="tabbar z-40 border-t border-slate-200 bg-white/95 backdrop-blur xl:hidden"
     style="padding-bottom: env(safe-area-inset-bottom, 0px)"
     aria-label="Navigation administration">
    <div class="mx-auto grid max-w-6xl grid-cols-4">
        <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? $active : $idle }}">
            <x-icon name="grid" class="h-6 w-6" />
            Accueil
        </a>
        <a href="{{ route('admin.courses.index') }}"
           class="{{ request()->routeIs('admin.courses.*', 'admin.chapters.*', 'admin.quizzes.*') ? $active : $idle }}">
            <x-icon name="book" class="h-6 w-6" />
            Cours
        </a>
        <a href="{{ route('admin.users.index') }}" class="{{ request()->routeIs('admin.users.*', 'admin.class-changes.*') ? $active : $idle }}">
            <x-icon name="users" class="h-6 w-6" />
            Utilisateurs
            @if ($pendingClassChanges > 0)
                <span class="absolute right-[calc(50%-1.25rem)] top-1 inline-flex min-w-4 items-center justify-center rounded-full bg-amber-500 px-1 text-[10px] font-bold leading-4 text-white"
                      aria-label="{{ $pendingClassChanges }} changement(s) de classe en attente">{{ $pendingClassChanges }}</span>
            @endif
        </a>
        <details class="relative">
            <summary class="{{ $moreOpen ? $active : $idle }} cursor-pointer list-none">
                <x-icon name="more" class="h-6 w-6" />
                Plus
                @if ($pendingPayments > 0)
                    <span class="absolute right-[calc(50%-1.25rem)] top-1 inline-flex min-w-4 items-center justify-center rounded-full bg-amber-500 px-1 text-[10px] font-bold leading-4 text-white"
                          aria-label="{{ $pendingPayments }} paiement(s) à vérifier">{{ $pendingPayments }}</span>
                @endif
            </summary>
            <div class="absolute bottom-[calc(100%+0.5rem)] right-2 w-56 rounded-2xl border bg-white p-2 shadow-xl">
                @if ($super)
                    <a href="{{ route('admin.faculties.index') }}"
                       class="{{ $menuLink }} {{ request()->routeIs('admin.faculties.*', 'admin.options.*', 'admin.promotions.*') ? 'bg-indigo-50 font-medium text-indigo-700' : 'text-slate-700' }}">
                        Structure académique
                    </a>
                    <a href="{{ route('admin.payments.index') }}"
                       class="{{ $menuLink }} flex items-center justify-between {{ request()->routeIs('admin.payments.*') ? 'bg-indigo-50 font-medium text-indigo-700' : 'text-slate-700' }}">
                        Paiements
                        @if ($pendingPayments > 0)
                            <span class="rounded-full bg-amber-500 px-1.5 text-[11px] font-bold text-white">{{ $pendingPayments }}</span>
                        @endif
                    </a>
                    <a href="{{ route('admin.settings.edit') }}"
                       class="{{ $menuLink }} {{ request()->routeIs('admin.settings.*') ? 'bg-indigo-50 font-medium text-indigo-700' : 'text-slate-700' }}">
                        Paramètres
                    </a>
                @endif
                <a href="{{ route('admin.notifications.index') }}"
                   class="{{ $menuLink }} {{ request()->routeIs('admin.notifications.*') ? 'bg-indigo-50 font-medium text-indigo-700' : 'text-slate-700' }}">
                    Mouvements
                </a>
                <a href="{{ route('dashboard') }}" class="{{ $menuLink }} text-slate-700">
                    Espace étudiant
                </a>
            </div>
        </details>
    </div>
</nav>
