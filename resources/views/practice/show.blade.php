<x-layouts.app :title="$practiceQuiz->title">
    <div class="mx-auto max-w-4xl">
    <a href="{{ route('chapters.show', [$course, $chapter]) }}" class="text-sm font-semibold text-indigo-700 hover:underline">← {{ $chapter->title }}</a>
    <p class="mt-3 inline-flex rounded-full bg-violet-100 px-3 py-1 text-xs font-medium text-violet-800">Questionnaire généré par l’IA</p>
    <h1 class="mt-2 mb-2 text-xl font-extrabold sm:text-2xl">{{ $practiceQuiz->title }}</h1>
    <p class="mb-6 text-slate-600">
        Nouvelles questions sur ce chapitre, centrées sur les notions à consolider.
        Seuil de réussite : {{ $quiz->passing_score }} %. Une réussite valide l’interrogation du chapitre.
    </p>

    <form method="POST" action="{{ route('practice.submit', [$course, $chapter, $quiz, $practiceQuiz]) }}"
          class="rounded-2xl border border-violet-100 bg-white p-5 shadow-card sm:p-8">
        @csrf
        @foreach ($questions as $index => $question)
            <fieldset class="mb-6 rounded-2xl border border-slate-200 bg-slate-50/50 p-4 sm:p-5">
                <legend class="mb-3 px-1 text-base font-semibold">
                    <span class="mr-2 inline-flex h-7 min-w-7 items-center justify-center rounded-full bg-violet-700 px-2 text-sm text-white">
                        {{ $loop->iteration }}
                    </span>
                    Question {{ $loop->iteration }}/{{ $questions->count() }}
                    <span class="text-sm font-normal text-slate-500">· {{ $question['points'] }} pt</span>
                </legend>
                <p class="mb-4 text-justify font-medium">{{ $question['prompt'] }}</p>

                @foreach ($question['choices'] as $choiceIndex => $choice)
                    <label class="mb-2 flex min-h-12 items-start gap-3 rounded-xl border border-slate-200 bg-white p-3">
                        <input type="radio" class="mt-1 h-4 w-4"
                               name="answers[{{ $index }}]" value="{{ $choiceIndex }}" required>
                        <span>
                            <span class="font-semibold text-slate-500">{{ chr(65 + $choiceIndex) }}.</span>
                            {{ $choice }}
                        </span>
                    </label>
                @endforeach
            </fieldset>
        @endforeach

        <button class="min-h-12 w-full rounded-xl bg-gradient-to-r from-violet-700 to-indigo-700 px-6 py-3 font-semibold text-white shadow-lift hover:from-violet-800 hover:to-indigo-800 sm:w-auto">
            Soumettre la reprise
        </button>
    </form>
    </div>
</x-layouts.app>
