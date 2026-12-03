@props(['title' => 'Administration'])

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
        <div class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-3 px-4">
            <x-brand :href="route('admin.dashboard')" compact>
                <span class="ml-1 text-xs font-normal uppercase tracking-wide text-slate-400">Admin</span>
            </x-brand>

            <x-admin-nav class="hidden items-center gap-0.5 xl:flex" />

            <div class="flex items-center gap-1 sm:gap-3">
                <x-admin-notifications />
                <a href="{{ route('profile') }}" title="Mon profil" class="hidden items-center gap-2 rounded-full sm:flex hover:opacity-90">
                    <div class="text-right text-sm leading-tight xl:hidden 2xl:block">
                        <p class="font-semibold text-slate-800">{{ auth()->user()->name }}</p>
                        <p class="text-xs text-slate-500">{{ auth()->user()->roleLabel() }}</p>
                    </div>
                    <x-avatar :user="auth()->user()" />
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg text-sm text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                            aria-label="Déconnexion">
                        <span class="hidden sm:inline xl:hidden 2xl:inline">Déconnexion</span>
                        <x-icon name="logout" class="h-5 w-5 sm:hidden xl:inline 2xl:hidden" />
                    </button>
                </form>
            </div>
        </div>
    </header>

    <main class="admin-main mx-auto w-full max-w-6xl px-4 sm:px-6 2xl:max-w-7xl pt-5 pb-8 lg:pt-8 lg:pb-8">
        @if (session('status'))
            <p role="status" class="mb-4 rounded-xl border border-emerald-200 border-l-4 border-l-emerald-500 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 lg:mb-6">{{ session('status') }}</p>
        @endif
        @if (session('error'))
            <p role="alert" class="mb-4 rounded-xl border border-red-200 border-l-4 border-l-red-500 bg-red-50 px-4 py-3 text-sm font-medium text-red-800 lg:mb-6">{{ session('error') }}</p>
        @endif

        {{ $slot }}

        <x-site-footer class="mt-12 border-t border-slate-200 pt-6" />
    </main>

    <x-admin-tabbar />

    {{-- Barre de progression des formulaires contenant <x-submit-progress> --}}
    <style>
        .submit-progress-indeterminate { animation: submit-progress 1.2s ease-in-out infinite; }
        @keyframes submit-progress { 0% { transform: translateX(-100%); } 100% { transform: translateX(300%); } }
        @media (prefers-reduced-motion: reduce) { .submit-progress-indeterminate { animation: none; width: 100%; opacity: .6; } }
    </style>
    <script>
        document.addEventListener('submit', (event) => {
            const form = event.target;
            const progress = form.querySelector('[data-submit-progress]');
            if (!progress || event.defaultPrevented) return;
            progress.hidden = false;
            form.querySelectorAll('button[type="submit"], button:not([type])').forEach((button) => {
                button.disabled = true;
                if (button.dataset.busyLabel) {
                    button.dataset.idleLabel = button.textContent;
                    button.textContent = button.dataset.busyLabel;
                }
            });
        });
        // Retour arrière du navigateur : la page restaurée ne doit pas rester bloquée.
        window.addEventListener('pageshow', (event) => {
            if (!event.persisted) return;
            document.querySelectorAll('[data-submit-progress]').forEach((progress) => { progress.hidden = true; });
            document.querySelectorAll('button[disabled][data-busy-label]').forEach((button) => {
                button.disabled = false;
                if (button.dataset.idleLabel) button.textContent = button.dataset.idleLabel;
            });
        });
    </script>
</body>
</html>
