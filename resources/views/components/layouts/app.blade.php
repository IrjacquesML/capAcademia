@props(['title' => 'CapAcademia'])

<!DOCTYPE html>
<html lang="fr">
<head>
    <x-layouts.meta />
    <title>{{ $title }} — {{ app(\App\Support\PlatformSettings::class)->name() }}</title>
</head>
<body class="app-shell bg-slate-50 text-slate-900 antialiased">
    <header class="z-30 shrink-0 border-b border-slate-200/80 bg-white/90 shadow-[0_1px_0_rgba(16,24,64,.02)] backdrop-blur-md"
            style="padding-top: env(safe-area-inset-top)">
        <div class="h-1 bg-gradient-to-r from-indigo-800 via-indigo-600 to-gold-400"></div>
        <div class="mx-auto flex h-16 max-w-6xl 2xl:max-w-7xl items-center justify-between gap-3 px-4">
            <x-brand :href="auth()->check() ? route(auth()->user()->homeRoute()) : route('login')" />

            @auth
                <x-student-nav class="hidden items-center gap-1 md:flex" />

                <div class="flex items-center gap-2 sm:gap-3">
                    <a href="{{ route('profile') }}" title="Mon profil" class="hidden items-center gap-2 rounded-full sm:flex hover:opacity-90">
                        <div class="text-right text-sm leading-tight">
                            <p class="font-semibold text-slate-800">{{ auth()->user()->name }}</p>
                            <p class="text-xs text-slate-500">{{ auth()->user()->roleLabel() }}</p>
                        </div>
                        <x-avatar :user="auth()->user()" />
                    </a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg text-sm text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                                aria-label="Déconnexion">
                            <span class="hidden sm:inline">Déconnexion</span>
                            <x-icon name="logout" class="h-5 w-5 sm:hidden" />
                        </button>
                    </form>
                </div>
            @endauth
        </div>
    </header>

    <main class="app-main mx-auto w-full max-w-6xl px-4 sm:px-6 2xl:max-w-7xl pt-5 pb-8 md:pt-8 md:pb-8">
        @if (session('status'))
            <p role="status" class="mb-4 rounded-xl border border-emerald-200 border-l-4 border-l-emerald-500 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 md:mb-6">{{ session('status') }}</p>
        @endif
        @if (session('error'))
            <p role="alert" class="mb-4 rounded-xl border border-red-200 border-l-4 border-l-red-500 bg-red-50 px-4 py-3 text-sm font-medium text-red-800 md:mb-6">{{ session('error') }}</p>
        @endif

        {{-- Rappel des frais de maintenance (étudiants, quand les frais sont activés). --}}
        @auth
            @php $fee = app(\App\Services\MaintenanceFeeService::class)->status(auth()->user()); @endphp
            @if ($fee['required'] && in_array($fee['state'], ['due', 'overdue', 'pending'], true) && ! request()->routeIs('payments.*'))
                <div @class([
                    'mb-4 flex flex-col gap-3 rounded-xl border px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between md:mb-6',
                    'border-red-200 bg-red-50 text-red-900' => $fee['state'] === 'overdue',
                    'border-amber-200 bg-amber-50 text-amber-900' => $fee['state'] === 'due',
                    'border-sky-200 bg-sky-50 text-sky-900' => $fee['state'] === 'pending',
                ]) role="status">
                    <p class="font-medium">{{ $fee['message'] }}</p>
                    @if ($fee['state'] !== 'pending')
                        <a href="{{ route('payments.show') }}" class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-xl bg-indigo-700 px-4 font-semibold text-white hover:bg-indigo-800">Payer maintenant</a>
                    @endif
                </div>
            @endif
        @endauth

        {{ $slot }}

        <x-site-footer class="mt-12 border-t border-slate-200 pt-6" />
    </main>

    @auth
        <x-student-tabbar />
    @endauth
</body>
</html>
