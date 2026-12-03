@php $settings = app(\App\Support\PlatformSettings::class); @endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <x-layouts.meta />
    <title>Politique de confidentialité — {{ $settings->name() }}</title>
</head>
<body class="min-h-screen bg-[#f5f7fb] text-slate-900 antialiased">
    <header class="border-b bg-white">
        <div class="mx-auto flex h-16 max-w-3xl items-center justify-between gap-3 px-4">
            <x-brand :href="route('login')" />
        </div>
    </header>

    <main class="mx-auto w-full max-w-3xl px-4 py-8 sm:py-12">
        <article class="rounded-2xl border bg-white p-5 sm:p-10">
            <h1 class="mb-6 text-2xl font-extrabold sm:text-3xl">Politique de confidentialité</h1>

            {{-- Texte simple : paragraphes séparés par une ligne vide ; « - » en début de ligne = liste ;
                 une ligne courte isolée = intertitre. Tout est échappé (aucun HTML accepté). --}}
            <div class="space-y-4 text-justify leading-relaxed text-slate-700 hyphens-auto" lang="fr">
                @foreach (preg_split('/\R{2,}/', trim($policy)) as $block)
                    @php $lines = preg_split('/\R/', trim($block)); @endphp
                    @if (count($lines) === 1 && mb_strlen($lines[0]) <= 60 && ! str_starts_with($lines[0], '-'))
                        <h2 class="pt-2 text-lg font-bold text-indigo-950">{{ $lines[0] }}</h2>
                    @else
                        @php
                            $heading = ! str_starts_with($lines[0], '-') && mb_strlen($lines[0]) <= 60 && count($lines) > 1 ? array_shift($lines) : null;
                            $items = array_filter($lines, fn ($l) => str_starts_with(ltrim($l), '-'));
                            $text = array_filter($lines, fn ($l) => ! str_starts_with(ltrim($l), '-'));
                        @endphp
                        @if ($heading)
                            <h2 class="pt-2 text-lg font-bold text-indigo-950">{{ $heading }}</h2>
                        @endif
                        @if ($text !== [])
                            <p>{{ implode(' ', $text) }}</p>
                        @endif
                        @if ($items !== [])
                            <ul class="list-disc space-y-1 ps-6">
                                @foreach ($items as $item)
                                    <li>{{ ltrim(ltrim($item), '- ') }}</li>
                                @endforeach
                            </ul>
                        @endif
                    @endif
                @endforeach
            </div>

            <h2 id="suppression" class="mt-8 scroll-mt-4 text-lg font-bold text-indigo-950">Supprimer votre compte</h2>
            <p class="mt-2 text-justify leading-relaxed text-slate-700">
                Connectez-vous sur le site ou dans l’application, ouvrez « Mon profil », puis « Supprimer mon compte ».
                Votre mot de passe vous est demandé pour confirmer ; la suppression est immédiate et définitive.
            </p>
        </article>

        <x-site-footer class="mt-8" />
    </main>
</body>
</html>
