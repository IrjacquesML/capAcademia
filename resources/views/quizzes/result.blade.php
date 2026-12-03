<x-layouts.app title="Corrigé de l'interrogation">
    <div class="mx-auto max-w-4xl">
    <a href="{{ route('chapters.show', [$course, $chapter]) }}" class="text-sm font-semibold text-indigo-700 hover:underline">← {{ $chapter->title }}</a>
    <h1 class="mt-3 mb-2 text-2xl font-extrabold">Corrigé — {{ $quiz->title }}</h1>
    <p class="mb-6 text-slate-600">{{ $course->title }}</p>

    <x-quiz-correction :attempt="$attempt" />

    <div class="mt-8 flex flex-col gap-3 sm:flex-row sm:flex-wrap">
        <a href="{{ route('chapters.show', [$course, $chapter]) }}"
           class="inline-flex min-h-12 items-center justify-center rounded-xl border-2 border-slate-200 bg-white px-4 py-3 font-semibold text-slate-700 hover:border-indigo-200 hover:text-indigo-800">
            Retour au chapitre
        </a>
        @if ((int) $attempt->user_id === (int) auth()->id())
            <a href="{{ route('chapters.show', [$course, $chapter, 'refaire' => 1]) }}#interrogation"
               class="inline-flex min-h-12 items-center justify-center rounded-xl border-2 border-indigo-200 bg-white px-4 py-3 font-semibold text-indigo-800 hover:border-indigo-400">
                Refaire l'interrogation
            </a>
        @endif
        @if ($nextUnlocked && $nextChapter)
            <a href="{{ route('chapters.show', [$course, $nextChapter]) }}"
               class="inline-flex min-h-12 items-center justify-center rounded-xl bg-indigo-700 px-5 py-3 text-center font-semibold text-white shadow-lift hover:bg-indigo-800">
                Chapitre suivant : {{ $nextChapter->title }}
            </a>
        @endif
    </div>
    </div>
</x-layouts.app>
