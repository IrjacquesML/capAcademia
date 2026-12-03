<x-layouts.app :title="$chapter->title">
    {{-- Même colonne de lecture centrée que la page du cours. --}}
    <div class="mx-auto w-full max-w-3xl">
    <a href="{{ route('courses.show', $course) }}" class="back-link inline-flex items-center gap-1 text-sm font-semibold text-indigo-700 hover:underline">← {{ $course->title }}</a>
    <p class="mt-4 w-fit rounded-full bg-indigo-50 px-3 py-1 text-xs font-bold uppercase tracking-wider text-indigo-700 ring-1 ring-indigo-100">@if ($chapter->is_final) Fin du cours · {{ $chapter->title }} @else Chapitre {{ $chapter->position }}@if ($chapter->section) · {{ $chapter->section->title }}@endif @endif</p>
    <h1 class="mt-3 mb-6 text-2xl font-extrabold leading-tight sm:text-4xl">{{ $chapter->title }}</h1>

    {{-- « Dans ce chapitre » : intertitres du chapitre (h3, et h4 en retrait), repliable. --}}
    @php $headings = collect($chapter->readable()['headings'])->whereIn('level', [3, 4])->values(); @endphp
    @if ($headings->count() >= 2)
        <details open data-collapse-on-mobile class="group mb-6 rounded-2xl border bg-white">
            <summary class="flex cursor-pointer list-none items-center gap-2 px-4 py-3 font-semibold text-indigo-950 sm:px-5">
                <span aria-hidden="true" class="inline-block transition-transform group-open:rotate-90">▸</span> Dans ce chapitre
                <span class="text-sm font-normal text-slate-500">({{ $headings->where('level', 3)->count() ?: $headings->count() }} sections)</span>
            </summary>
            <nav aria-label="Sections du chapitre" class="border-t px-4 pb-3 pt-2 text-[0.95rem] sm:px-5">
                <ol class="space-y-0.5">
                    @foreach ($headings as $heading)
                        <li class="{{ $heading['level'] === 4 ? 'ms-4 text-sm' : '' }}">
                            <a href="#{{ $heading['id'] }}" class="toc-link block py-1 {{ $heading['level'] === 4 ? 'text-slate-600' : 'text-slate-800' }} hover:text-indigo-700 hover:underline">{{ $heading['text'] }}</a>
                        </li>
                    @endforeach
                </ol>
            </nav>
        </details>
        <script>
            document.querySelectorAll('[data-collapse-on-mobile]').forEach((el) => {
                if (window.matchMedia('(max-width: 639px)').matches) el.removeAttribute('open');
            });
        </script>
    @endif

    <x-chapter-body class="mb-8" :html="$chapter->renderedHtml()" />

    {{-- Lecture enregistrée automatiquement quand l'étudiant arrive à la fin du chapitre (aucun bouton). --}}
    @if (auth()->user()->isStudent() && ! $chapter->is_final)
        <x-auto-read :course="$course" :chapter="$chapter" :read="(bool) $progress?->read_at" :counts-as-done="true" />
    @endif
    @if ($progress?->read_at)
        <p class="mb-10 inline-flex items-center gap-2 rounded-full bg-emerald-50 px-4 py-2 text-sm font-semibold text-emerald-700 ring-1 ring-emerald-200">✓ Chapitre lu.</p>
    @elseif (! $chapter->is_final)
        <p data-read-status="{{ $chapter->id }}" class="mb-10 text-sm text-slate-500">La lecture s’enregistre automatiquement quand vous arrivez à la fin du chapitre.</p>
    @endif

    @if ($chapter->quiz)
        <section id="interrogation" class="rounded-2xl border border-indigo-100 bg-white p-5 shadow-card sm:p-8">
            <p class="mb-2 text-xs font-bold uppercase tracking-widest text-gold-700">Interrogation</p>
            <h2 class="mb-2 text-xl font-extrabold text-indigo-950">{{ $chapter->quiz->title }}</h2>
            @if ($chapter->quiz->description)
                <p class="mb-4 text-justify text-slate-600">{{ $chapter->quiz->description }}</p>
            @endif
            <p class="mb-6 rounded-xl bg-slate-50 px-4 py-3 text-sm text-slate-600">
                Seuil de réussite : {{ $chapter->quiz->passing_score }} %.
                Vous pouvez la refaire : de nouvelles questions sont tirées à chaque tentative.
            </p>

            @if ($latestAttempt && ! $retaking)
                {{-- Dernier résultat ; le questionnaire n'apparaît qu'après « Refaire l'interrogation ». --}}
                <h3 class="mb-4 font-medium">Votre dernier corrigé</h3>
                <x-quiz-correction :attempt="$latestAttempt" />
                <div class="mt-6 rounded-xl border border-indigo-100 bg-indigo-50/60 p-4">
                    <p class="mb-3 text-sm text-slate-700">
                        Refaites l’interrogation quand vous voulez : vous aurez de nouvelles questions,
                        dans un nouvel ordre. Une réussite déjà obtenue reste acquise.
                    </p>
                    <a href="{{ route('chapters.show', [$course, $chapter, 'refaire' => 1]) }}#interrogation"
                       class="inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-indigo-700 px-6 py-3 font-semibold text-white shadow-lift hover:bg-indigo-800 sm:w-auto">
                        Refaire l’interrogation
                    </a>
                </div>
            @else

            <h3 class="mb-4 font-medium">{{ $latestAttempt ? 'Nouvelle tentative — nouvelles questions' : 'Répondre à l\'interrogation' }}</h3>

            {{-- Le bouton se désactive au premier envoi (anti double-clic) ; le serveur refuse de toute façon
                 un questionnaire dont la série n'est plus la série en cours. --}}
            <form method="POST" action="{{ route('quizzes.submit', [$course, $chapter, $chapter->quiz]) }}"
                  onsubmit="this.querySelectorAll('button').forEach((b) => { b.disabled = true; b.setAttribute('aria-busy', 'true'); })">
                @csrf
                <input type="hidden" name="series" value="{{ $quizSeries }}">
                @php($totalQuestions = $quizQuestions->count())
                @foreach ($quizQuestions as $question)
                    <fieldset class="mb-6 rounded-2xl border border-slate-200 bg-slate-50/50 p-4 sm:p-5">
                        <legend class="mb-3 px-1 text-base font-semibold">
                            <span class="mr-2 inline-flex h-7 min-w-7 items-center justify-center rounded-full bg-indigo-700 px-2 text-sm text-white">
                                {{ $loop->iteration }}
                            </span>
                            Question {{ $loop->iteration }}/{{ $totalQuestions }}
                        </legend>
                        <p class="mb-4 text-justify font-medium">{{ $question->prompt }}</p>
                        @if ($question->image_url)
                            <img src="{{ $question->image_url }}" alt="Illustration de la question" loading="lazy"
                                 class="mb-4 max-h-80 max-w-full rounded-lg border border-slate-200 bg-white object-contain">
                        @endif

                        @if ($question->type->value === 'multiple_choice')
                            @foreach ($question->answers as $answer)
                                <label class="mb-2 flex min-h-12 items-start gap-3 rounded-xl border border-slate-200 bg-white p-3">
                                    <input type="radio"
                                           class="mt-1 h-4 w-4"
                                           name="answers[{{ $question->id }}]"
                                           value="{{ $answer->id }}"
                                           required>
                                    <span>
                                        <span class="font-semibold text-slate-500">{{ chr(64 + $loop->iteration) }}.</span>
                                        {{ $answer->label }}
                                    </span>
                                </label>
                            @endforeach
                        @else
                            <input type="text"
                                   name="answers[{{ $question->id }}]"
                                   class="min-h-12 w-full rounded-xl border px-3 py-3"
                                   required>
                        @endif
                    </fieldset>
                @endforeach

                <button class="min-h-12 w-full rounded-xl bg-indigo-700 px-6 py-3 font-semibold text-white shadow-lift hover:bg-indigo-800 sm:w-auto">
                    Soumettre l'interrogation
                </button>
                @if ($latestAttempt)
                    <a href="{{ route('chapters.show', [$course, $chapter]) }}#interrogation"
                       class="mt-3 inline-flex min-h-12 w-full items-center justify-center rounded-xl px-4 py-3 text-sm font-semibold text-slate-600 hover:text-indigo-800 sm:ms-3 sm:mt-0 sm:w-auto">
                        Annuler et revoir mon corrigé
                    </a>
                @endif
            </form>
            @endif
        </section>
    @elseif ($nextUnlocked && $nextChapter)
        <p class="mt-6 text-sm text-emerald-700">Chapitre suivant débloqué.</p>
    @endif

    @if ($nextUnlocked && $nextChapter)
        <a href="{{ route('chapters.show', [$course, $nextChapter]) }}"
           class="mt-8 inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-indigo-700 px-5 py-3 text-center font-semibold text-white shadow-lift hover:bg-indigo-800 sm:w-auto">
            Chapitre suivant : {{ $nextChapter->title }}
        </a>
    @elseif ($chapter->quiz && ! $latestAttempt)
        <p class="mt-8 text-sm text-slate-500">Soumettez l’interrogation : elle compte pour ouvrir l’interrogation générale en fin de cours.</p>
    @elseif ($nextChapter && ! $nextChapter->is_final)
        {{-- Chapitre sans interrogation : le suivant s'ouvre dès que la lecture est enregistrée (automatiquement). --}}
        <a href="{{ route('chapters.show', [$course, $nextChapter]) }}" data-next-link style="display: none"
           class="mt-8 inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-indigo-700 px-5 py-3 text-center font-semibold text-white shadow-lift hover:bg-indigo-800 sm:w-auto">
            Chapitre suivant : {{ $nextChapter->title }}
        </a>
    @endif
    </div>
</x-layouts.app>
