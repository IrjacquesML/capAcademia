<x-layouts.admin :title="$chapter->quiz ? 'Modifier l’interrogation' : 'Ajouter une interrogation'">
    <a href="{{ route('admin.courses.show', $course) }}" class="inline-flex items-center gap-1 text-sm font-semibold text-indigo-700 hover:underline">← {{ $course->title }}</a>
    <h1 class="mb-2 mt-3 text-2xl font-extrabold sm:text-3xl">
        {{ $chapter->quiz ? 'Modifier l’interrogation' : 'Ajouter une interrogation' }}
    </h1>
    <p class="mb-6 text-slate-600">Chapitre {{ $chapter->position }} — {{ $chapter->title }}</p>

    @if ($aiReady)
        <form method="POST" action="{{ route('admin.quizzes.generate', [$course, $chapter]) }}"
              class="mb-6 rounded-xl border border-violet-200 bg-violet-50 p-4 sm:p-6"
              onsubmit="this.querySelector('button').disabled = true; this.querySelector('button').textContent = 'Rédaction en cours… (jusqu’à une minute)';">
            @csrf
            <p class="mb-1 font-medium text-violet-900">Assistant IA</p>
            <p class="mb-4 text-sm text-violet-800">
                L’IA lit le contenu du chapitre et propose une interrogation complète. Rien n’est enregistré :
                le formulaire ci-dessous est prérempli, vous relisez et corrigez avant d’enregistrer.
                @if ($quiz) Les questions actuelles seront remplacées seulement si vous enregistrez. @endif
            </p>
            <div class="flex flex-wrap items-end gap-3">
                <label class="text-sm">Nombre de questions
                    <input type="number" name="ai_count" min="1" max="{{ \App\Services\Ai\AiQuizAuthor::MAX_QUESTIONS }}" value="{{ old('ai_count', 10) }}"
                           class="mt-1 block w-28 rounded-lg border px-3 py-2">
                </label>
                <label class="text-sm">Difficulté
                    <select name="ai_difficulty" class="mt-1 block rounded-lg border px-3 py-2">
                        <option value="facile">Facile</option>
                        <option value="standard" selected>Standard</option>
                        <option value="difficile">Difficile</option>
                    </select>
                </label>
                <button class="min-h-11 rounded-xl bg-violet-700 px-4 py-2 text-sm font-medium text-white hover:bg-violet-800">
                    Générer avec l’IA
                </button>
            </div>
        </form>
    @endif

    @if ($aiDraft)
        <p class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Brouillon proposé par l’IA, non enregistré. Vérifiez chaque énoncé et chaque bonne réponse.
        </p>
    @endif

    <form method="POST" action="{{ route('admin.quizzes.update', [$course, $chapter]) }}" class="space-y-6">
        @csrf
        @method('PUT')

        <div class="rounded-2xl border bg-white p-5 sm:p-6">
            <label class="mb-1.5 block text-sm font-semibold text-slate-700">Titre de l’interrogation</label>
            <input name="title" value="{{ old('title', $quiz?->title ?? 'Interrogation — '.$chapter->title) }}"
                   required class="mb-4 w-full rounded-xl border px-3.5 py-2.5">

            <label class="mb-1.5 block text-sm font-semibold text-slate-700">Consigne (facultatif)</label>
            <textarea name="description" rows="2" class="mb-4 w-full rounded-xl border px-3.5 py-2.5">{{ old('description', $quiz?->description) }}</textarea>

            <label class="mb-1.5 block text-sm font-semibold text-slate-700">Seuil de réussite (%)</label>
            <input type="number" name="passing_score" min="1" max="100"
                   value="{{ old('passing_score', $quiz?->passing_score ?? 50) }}"
                   required class="w-32 rounded-lg border px-3 py-2">

            <label class="mt-4 mb-1.5 block text-sm font-semibold text-slate-700">Questions tirées par tentative (facultatif)</label>
            <input type="number" name="questions_per_attempt" min="1" max="40"
                   value="{{ old('questions_per_attempt', $quiz?->questions_per_attempt) }}"
                   placeholder="Toutes" class="w-32 rounded-lg border px-3 py-2">
            <p class="mt-1 text-xs text-slate-500">
                Banque de questions : rédigez plus de questions que ce nombre ; chaque tentative en tire une sélection différente
                (en priorité celles non posées à la tentative précédente). Laissez vide pour poser toutes les questions.
                L’ordre des questions et des propositions change à chaque tentative.
            </p>
        </div>

        <div id="questions" class="space-y-4">
            @foreach ($questions as $index => $question)
                @include('admin.quizzes.partial-question', ['index' => $index, 'question' => $question])
            @endforeach
        </div>

        <button type="button" id="add-question"
                class="rounded-lg border border-dashed px-4 py-2 text-sm text-indigo-700 hover:bg-indigo-50">
            Ajouter une question
        </button>

        @if ($errors->any())
            <ul class="list-disc rounded-xl border border-red-200 bg-red-50 py-3 pe-3 ps-8 text-sm text-red-700">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        <div class="flex flex-wrap items-center gap-3">
            <button class="min-h-12 w-full rounded-xl bg-indigo-700 px-6 py-3 font-semibold text-white shadow-lift hover:bg-indigo-800 sm:w-auto">Enregistrer l’interrogation</button>
            @if ($quiz)
                <button form="delete-quiz" class="rounded-lg border border-red-200 px-4 py-2 text-red-700"
                        onclick="return confirm('Supprimer cette interrogation ? Les tentatives des étudiants seront aussi effacées.')">
                    Supprimer
                </button>
            @endif
        </div>
    </form>

    @if ($quiz)
        <form id="delete-quiz" method="POST" action="{{ route('admin.quizzes.destroy', [$course, $chapter]) }}" class="hidden">
            @csrf
            @method('DELETE')
        </form>
    @endif

    <template id="question-template">
        @include('admin.quizzes.partial-question', [
            'index' => '__INDEX__',
            'question' => [
                'prompt' => '',
                'type' => 'multiple_choice',
                'points' => 1,
                'choices' => ['', '', '', ''],
                'correct' => '0',
                'accepted_text' => '',
            ],
        ])
    </template>

    <script>
        (function () {
            const list = document.getElementById('questions');
            const template = document.getElementById('question-template');
            const addButton = document.getElementById('add-question');
            if (!list || !template || !addButton) return;

            const nextIndex = () => {
                let max = -1;
                list.querySelectorAll('[data-question] textarea[name*="[prompt]"]').forEach((el) => {
                    const match = el.name.match(/questions\[(\d+)\]/);
                    if (match) {
                        max = Math.max(max, parseInt(match[1], 10));
                    }
                });
                return max + 1;
            };

            let seq = nextIndex();

            const bindQuestion = (root) => {
                const typeSelect = root.querySelector('[data-type]');
                const mcq = root.querySelector('[data-mcq]');
                const text = root.querySelector('[data-text]');
                const remove = root.querySelector('[data-remove]');
                const sync = () => {
                    const isText = typeSelect.value === 'text';
                    mcq.classList.toggle('hidden', isText);
                    text.classList.toggle('hidden', !isText);
                };
                typeSelect.addEventListener('change', sync);
                sync();
                remove.addEventListener('click', () => {
                    if (list.querySelectorAll('[data-question]').length < 2) return;
                    root.remove();
                });
            };

            list.querySelectorAll('[data-question]').forEach(bindQuestion);

            addButton.addEventListener('click', () => {
                const html = template.innerHTML.replaceAll('__INDEX__', String(seq++));
                const wrap = document.createElement('div');
                wrap.innerHTML = html.trim();
                const node = wrap.firstElementChild;
                list.appendChild(node);
                bindQuestion(node);
            });
        })();
    </script>
</x-layouts.admin>
