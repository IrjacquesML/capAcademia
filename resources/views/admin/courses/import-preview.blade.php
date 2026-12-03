<x-layouts.admin title="Aperçu de l’import">
    @php
        $warnings = $document->allWarnings();
        $questionCount = $document->questionCount();
        $quizCount = collect($document->chapters)->filter(fn ($c) => $c->questions !== [])->count();
    @endphp

    <a href="{{ route('admin.courses.import') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-indigo-700 hover:underline">← Import Word</a>
    <h1 class="mb-1 mt-3 text-2xl font-extrabold sm:text-3xl">Aperçu de l’import</h1>
    <p class="mb-6 text-sm text-slate-600">
        {{ $meta['original_name'] }} →
        {{ $faculty?->name }} · {{ $option?->name }} · Niveau {{ $promotion?->name }}
        · {{ $meta['publish'] ? 'publié dès l’import' : 'brouillon' }}.
        <strong>Rien n’est encore créé</strong> : vérifiez le découpage, puis confirmez.
    </p>

    @php($imageTotal = collect($document->chapters)->sum(fn ($c) => substr_count($c->content, '<img') + collect($c->questions)->filter(fn ($q) => $q->image)->count()))
    <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
        <div class="rounded-2xl border bg-white p-4 text-center">
            <p class="text-2xl font-extrabold text-indigo-950">{{ count($document->chapters) }}</p>
            <p class="text-xs text-slate-500">chapitre(s)</p>
        </div>
        <div class="rounded-2xl border bg-white p-4 text-center">
            <p class="text-2xl font-extrabold text-indigo-950">{{ $quizCount }}</p>
            <p class="text-xs text-slate-500">interrogation(s)</p>
        </div>
        <div class="rounded-2xl border bg-white p-4 text-center">
            <p class="text-2xl font-extrabold text-indigo-950">{{ $questionCount }}</p>
            <p class="text-xs text-slate-500">question(s)</p>
        </div>
        <div class="rounded-2xl border bg-white p-4 text-center">
            <p class="text-2xl font-extrabold text-indigo-950">{{ $imageTotal }}</p>
            <p class="text-xs text-slate-500">image(s)</p>
        </div>
    </div>

    @foreach ($document->notes as $note)
        <p class="mb-3 rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">{{ $note }}</p>
    @endforeach

    @if ($warnings !== [])
        <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <p class="font-semibold">{{ count($warnings) }} point(s) à vérifier</p>
            <p class="mt-1">Ces éléments ne seront pas importés tels quels. Corrigez le fichier Word et renvoyez-le, ou importez puis complétez dans l’éditeur.</p>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.courses.import.confirm', $token) }}" class="mb-6">
        @csrf
        <label for="import-title" class="mb-1.5 block text-sm font-semibold text-slate-700">Titre du cours</label>
        <input id="import-title" name="title" value="{{ old('title', ($meta['title'] ?? null) ?: $document->title) }}" maxlength="255" required
               class="mb-4 w-full rounded-xl border bg-white px-3.5 py-2.5 font-semibold">

        @if ($document->description)
            <p class="mb-4 rounded-xl bg-slate-50 px-4 py-3 text-sm text-slate-600">
                <span class="font-semibold">Description :</span> {{ \Illuminate\Support\Str::limit(strip_tags($document->description), 300) }}
            </p>
        @endif

        <ol class="mb-6 space-y-3">
            @foreach ($document->chapters as $index => $chapter)
                {{-- Début d'une partie : son titre s'affiche avant son premier chapitre. --}}
                @if ($chapter->section !== null && ($index === 0 || $document->chapters[$index - 1]->section !== $chapter->section))
                    <li class="list-none pt-3 text-lg font-extrabold text-indigo-950">{{ $document->sections[$chapter->section]->title ?? '' }}</li>
                @endif
                @php($words = str_word_count(strip_tags(html_entity_decode($chapter->content)), 0, 'àâäéèêëîïôöùûüçœÀÂÄÉÈÊËÎÏÔÖÙÛÜÇŒ'))
                <li class="rounded-2xl border bg-white p-4 {{ $chapter->warnings !== [] ? 'border-amber-200' : '' }}">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <p class="font-semibold text-slate-900">
                            <span class="me-1 inline-flex h-6 min-w-6 items-center justify-center rounded-full bg-indigo-700 px-1.5 text-xs text-white">{{ $index + 1 }}</span>
                            {{ $chapter->title }}
                        </p>
                        @php($images = substr_count($chapter->content, '<img'))
                        <p class="text-xs text-slate-500">
                            {{ $words }} mot(s)
                            @if ($images > 0) · {{ $images }} image(s) @endif
                            · @if ($chapter->questions !== [])
                                <span class="font-semibold text-emerald-700">{{ count($chapter->questions) }} question(s)</span>
                            @else
                                pas d’interrogation
                            @endif
                        </p>
                    </div>

                    @if ($chapter->questions !== [])
                        <details class="mt-2 text-sm">
                            <summary class="cursor-pointer font-medium text-indigo-700">Voir les questions</summary>
                            <ol class="mt-2 list-decimal space-y-2 ps-6 text-slate-700">
                                @foreach ($chapter->questions as $question)
                                    <li>
                                        {{ $question->prompt }}
                                        @if ($question->image) <span class="text-xs font-semibold text-indigo-700">· avec image</span> @endif
                                        <span class="block text-xs text-slate-500">
                                            @if ($question->type->value === 'text')
                                                Réponse écrite attendue : {{ implode(' / ', $question->accepted) }}
                                            @else
                                                @foreach ($question->choices as $choice)
                                                    <span @class(['font-semibold text-emerald-700' => $choice['is_correct']])>{{ $choice['label'] }}@if ($choice['is_correct']) ✓@endif</span>@if (! $loop->last) · @endif
                                                @endforeach
                                            @endif
                                        </span>
                                    </li>
                                @endforeach
                            </ol>
                        </details>
                    @endif

                    @foreach ($chapter->warnings as $warning)
                        <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900">⚠ {{ $warning }}</p>
                    @endforeach
                </li>
            @endforeach
        </ol>

        <x-submit-progress label="Création du cours en cours…" />

        <div class="flex flex-col gap-3 sm:flex-row">
            <button type="submit" data-busy-label="Import en cours…"
                    class="min-h-12 rounded-xl bg-indigo-700 px-6 py-3 font-semibold text-white shadow-lift hover:bg-indigo-800 disabled:opacity-60">
                Confirmer l’import
            </button>
        </div>
    </form>

    <form method="POST" action="{{ route('admin.courses.import.cancel', $token) }}" class="mb-8">
        @csrf
        @method('DELETE')
        <button class="min-h-12 w-full rounded-xl border px-6 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50 sm:w-auto">
            Annuler (ne rien créer)
        </button>
    </form>

    <details class="rounded-2xl border bg-white p-5 text-sm text-slate-700">
        <summary class="cursor-pointer font-semibold text-indigo-950">Le découpage n’est pas bon ? Comment l’import lit votre document</summary>
        <ul class="mt-3 list-disc space-y-1.5 ps-5">
            <li><strong>Titre du cours</strong> : style Word « Titre », ou un unique « Titre 1 » en tête du document. Sinon, le nom du fichier.</li>
            <li><strong>Chapitres</strong> : chaque « Titre 2 » (ou chaque « Titre 1 » si le document en contient plusieurs). Sans styles, une ligne « Chapitre 1 : … », « Leçon 2 », « Partie III »… ouvre aussi un chapitre.</li>
            <li><strong>Interrogation</strong> : une section « Interrogation », « Exercices », « QCM », « Questions »… à la fin du chapitre, avec des questions numérotées (« 1. … », « Question 2 : … »).</li>
            <li><strong>Bonne réponse</strong> : « * » après la bonne proposition, proposition en gras, « (juste) », une ligne « Réponse : b », ou un corrigé « Corrigé : 1-b ; 2-a » à la fin.</li>
            <li><strong>Vrai ou faux</strong> : « Vrai ou faux : … » puis « Réponse : Vrai ».</li>
            <li><strong>Réponse écrite</strong> : une question sans propositions suivie de « Réponse : … » (une ligne par réponse acceptée).</li>
        </ul>
        <a href="{{ route('admin.courses.import.template') }}" class="mt-3 inline-flex font-semibold text-indigo-700 hover:underline">Télécharger le modèle Word</a>
    </details>
</x-layouts.admin>
