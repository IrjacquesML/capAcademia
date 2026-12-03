@props([
    'title',
    'heading' => 'Vos cours, toujours avec vous',
    'tagline' => 'Connectez-vous pour continuer l’étude sur téléphone comme sur ordinateur.',
])

<!DOCTYPE html>
<html lang="fr">
<head>
    <x-layouts.meta />
    <title>{{ $title }} — {{ app(\App\Support\PlatformSettings::class)->name() }}</title>
</head>
<body class="min-h-screen bg-indigo-900 antialiased lg:bg-[#f5f7fb]">
    <div class="flex min-h-screen flex-col lg:flex-row"
         style="padding-top: env(safe-area-inset-top); padding-bottom: env(safe-area-inset-bottom)">

        {{-- Panneau de marque --}}
        <aside class="relative flex flex-1 flex-col justify-center overflow-hidden bg-gradient-to-br from-indigo-950 via-indigo-800 to-indigo-600 px-6 py-10 text-white lg:sticky lg:top-0 lg:h-screen lg:w-1/2 lg:flex-none lg:px-16">
            <div aria-hidden="true" class="pointer-events-none absolute -right-24 -top-24 h-72 w-72 rounded-full bg-gold-400/20 blur-3xl"></div>
            <div aria-hidden="true" class="pointer-events-none absolute -bottom-32 -left-20 h-80 w-80 rounded-full bg-indigo-400/30 blur-3xl"></div>
            <div aria-hidden="true" class="pointer-events-none absolute inset-0 opacity-[.07]"
                 style="background-image: radial-gradient(#fff 1px, transparent 1px); background-size: 22px 22px;"></div>

            <div class="relative max-w-md">
                <x-brand size="lg" light class="mb-8" />
                <h1 class="text-3xl font-extrabold leading-tight text-white sm:text-4xl">{{ $heading }}</h1>
                <p class="mt-4 text-indigo-100">{{ $tagline }}</p>

                <ul class="mt-8 hidden space-y-3 text-sm text-indigo-50 lg:block">
                    @foreach ([
                        'Des cours structurés, chapitre après chapitre',
                        'Des interrogations corrigées instantanément',
                        'Une reprise personnalisée par l’assistant IA',
                        'Des brevets de mérite à imprimer',
                    ] as $feature)
                        <li class="flex items-center gap-3">
                            <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-gold-400 text-indigo-950">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0L3.3 9.7a1 1 0 1 1 1.4-1.4l3.8 3.8 6.8-6.8a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                            </span>
                            {{ $feature }}
                        </li>
                    @endforeach
                </ul>
            </div>
        </aside>

        {{-- Contenu (formulaire) --}}
        <main class="flex lg:flex-1 lg:items-center lg:justify-center lg:p-10">
            <div class="w-full rounded-t-3xl bg-white p-6 shadow-2xl sm:p-8 lg:max-w-lg lg:rounded-3xl lg:border lg:shadow-lift">
                {{ $slot }}

                <x-site-footer class="mt-8 border-t border-slate-100 pt-5" />
            </div>
        </main>
    </div>
</body>
</html>
