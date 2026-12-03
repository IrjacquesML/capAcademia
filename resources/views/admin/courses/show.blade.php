<x-layouts.admin :title="$course->title">
    <a href="{{ route('admin.courses.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-indigo-700 hover:underline">← Cours</a>
    <div class="mb-6 mt-3 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold">{{ $course->title }}</h1>
            <p class="mt-1 text-slate-600">
                {{ $course->faculty->name }} · {{ $course->option->name }} · Niveau {{ $course->promotion->name }}
                · {{ $course->is_published ? 'Publié' : 'Brouillon' }}
            </p>
        </div>
        <a href="{{ route('admin.courses.edit', $course) }}" class="inline-flex min-h-11 w-full items-center justify-center rounded-xl border px-4 py-2 text-sm sm:w-auto">Modifier le cours</a>
    </div>

    @if ($course->ai_status === \App\Models\Course::AI_GENERATING)
        @php $progress = $course->aiProgress(); @endphp
        <noscript><meta http-equiv="refresh" content="15"></noscript>
        <div data-ai-progress data-url="{{ route('admin.courses.ai.progress', $course) }}"
             class="mb-6 rounded-xl border border-violet-200 bg-violet-50 px-4 py-4 text-sm text-violet-900" aria-live="polite">
            <div class="mb-2 flex items-baseline justify-between gap-4">
                <p class="font-semibold">L’assistant IA rédige ce cours…</p>
                <span data-ai-percent class="text-lg font-extrabold tabular-nums">{{ $progress['percent'] }} %</span>
            </div>
            <div class="h-3 overflow-hidden rounded-full bg-violet-200">
                <div data-ai-bar role="progressbar" aria-label="Avancement de la rédaction du cours"
                     aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progress['percent'] }}"
                     style="width: {{ max(3, $progress['percent']) }}%"
                     class="ai-progress-bar h-full rounded-full bg-violet-600 transition-[width] duration-700"></div>
            </div>
            <p class="mt-2 font-medium" data-ai-label>{{ $progress['label'] ?? 'En attente de démarrage…' }}</p>
            <p class="mt-1 text-violet-800">
                Étape <span data-ai-done>{{ $progress['done'] }}</span>/<span data-ai-total>{{ $progress['total'] ?: '…' }}</span>
                · <span data-ai-chapters>{{ $progress['chapters'] }}</span> chapitre(s) rédigé(s).
                Cette page se met à jour toute seule ; vous pouvez la quitter, la rédaction continue.
            </p>
            <p data-ai-stalled @class(['mt-2 rounded-lg bg-amber-100 px-3 py-2 text-amber-900', 'hidden' => $progress['label'] !== null])>
                La rédaction n’a pas encore démarré. Vérifiez que la file d’attente tourne
                (<code>php artisan queue:work</code>, ou double-cliquez sur <code>demarrer.bat</code>).
            </p>
        </div>
        <style>
            .ai-progress-bar { background-image: linear-gradient(45deg, rgba(255,255,255,.25) 25%, transparent 25%, transparent 50%, rgba(255,255,255,.25) 50%, rgba(255,255,255,.25) 75%, transparent 75%); background-size: 1rem 1rem; animation: ai-stripes 1s linear infinite; }
            @keyframes ai-stripes { to { background-position: 1rem 0; } }
            @media (prefers-reduced-motion: reduce) { .ai-progress-bar { animation: none; } }
        </style>
        <script>
            (() => {
                const box = document.querySelector('[data-ai-progress]');
                if (!box) return;
                const $ = (name) => box.querySelector(`[data-ai-${name}]`);
                let chapters = Number($('chapters').textContent);

                const refresh = async () => {
                    try {
                        const response = await fetch(box.dataset.url, { headers: { Accept: 'application/json' } });
                        if (!response.ok) return;
                        const p = await response.json();

                        // Terminé, en échec, ou nouveau chapitre : on recharge pour afficher le contenu.
                        if (p.status !== 'generating' || p.chapters !== chapters) {
                            window.location.reload();
                            return;
                        }

                        $('percent').textContent = `${p.percent} %`;
                        $('bar').style.width = `${Math.max(3, p.percent)}%`;
                        $('bar').setAttribute('aria-valuenow', String(p.percent));
                        $('label').textContent = p.label || 'En attente de démarrage…';
                        $('done').textContent = p.done;
                        $('total').textContent = p.total || '…';
                        $('stalled').classList.toggle('hidden', p.label !== null);
                        chapters = p.chapters;
                    } catch {
                        // Réseau momentanément indisponible : on réessaiera au prochain tour.
                    }
                };

                setInterval(refresh, 4000);
            })();
        </script>
    @elseif ($course->ai_status === \App\Models\Course::AI_FAILED)
        <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <p class="font-medium">La génération IA n’a pas abouti.</p>
            <p class="mt-1">{{ $course->ai_error }} Les chapitres déjà rédigés sont conservés ; vous pouvez les compléter manuellement.</p>
        </div>
    @elseif ($course->ai_status === \App\Models\Course::AI_READY && ! $course->is_published)
        <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Cours rédigé par l’IA. Relisez chaque chapitre et chaque interrogation, puis publiez-le depuis « Modifier le cours ».
        </div>
    @endif

    @if ($course->description)
        <div class="course-description mb-8 text-justify text-slate-700 hyphens-auto">
            {!! app(\App\Support\HtmlSanitizer::class)->sanitizeForDisplay((string) $course->description) !!}
        </div>
    @endif

    <h2 class="mb-4 font-bold text-indigo-950">{{ $course->sections->isNotEmpty() ? 'Parties et chapitres' : 'Chapitres' }}</h2>
    @forelse ($course->chapterGroups($course->chapters->where('is_final', false), withEmptySections: true) as $group)
        @php $section = $group['section']; @endphp
        <div @class(['mb-6', 'rounded-2xl border border-indigo-100 bg-indigo-50/40 p-3 sm:p-4' => $section])>
            @if ($section)
                <div class="mb-3 flex flex-wrap items-center justify-between gap-3 px-2">
                    <h3 class="text-lg font-extrabold text-indigo-950">{{ $section->title }}</h3>
                    <form method="POST" action="{{ route('admin.sections.destroy', [$course, $section]) }}"
                          onsubmit="return confirm('Supprimer cette partie ? Ses chapitres sont conservés.')">
                        @csrf
                        @method('DELETE')
                        <button class="text-sm font-semibold text-red-600 hover:underline">Supprimer la partie</button>
                    </form>
                </div>
                <details class="mb-3 rounded-xl border bg-white px-4 py-3 text-sm">
                    <summary class="cursor-pointer font-semibold text-indigo-700">Modifier le titre, l’introduction et la conclusion de la partie</summary>
                    <form method="POST" action="{{ route('admin.sections.update', [$course, $section]) }}" class="mt-3">
                        @csrf
                        @method('PUT')
                        <label class="mb-1 block font-semibold text-slate-700">Titre</label>
                        <input name="title" value="{{ $section->title }}" required maxlength="255" class="mb-3 w-full rounded-lg border px-3 py-2">
                        <label class="mb-1 block font-semibold text-slate-700">Introduction (texte simple ou HTML)</label>
                        <textarea name="introduction" rows="4" class="mb-3 w-full rounded-lg border px-3 py-2 font-mono text-xs">{{ $section->introduction }}</textarea>
                        <label class="mb-1 block font-semibold text-slate-700">Conclusion (texte simple ou HTML)</label>
                        <textarea name="conclusion" rows="4" class="mb-3 w-full rounded-lg border px-3 py-2 font-mono text-xs">{{ $section->conclusion }}</textarea>
                        <button class="rounded-lg bg-indigo-700 px-4 py-2 font-semibold text-white hover:bg-indigo-800">Enregistrer la partie</button>
                    </form>
                </details>
            @endif

            @forelse ($group['chapters'] as $chapter)
                <div class="mb-3 flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-white p-5">
                    <div>
                        <p class="font-medium">{{ $chapter->position }}. {{ $chapter->title }}</p>
                        <p class="text-sm text-slate-500">
                            {{ $chapter->quiz ? $chapter->quiz->questions->count().' question(s) d’interrogation' : 'Pas d’interrogation' }}
                        </p>
                    </div>
                    {{-- Téléphone : vrais boutons (≥ 40 px), « Supprimer » écarté des autres actions. Ordinateur : liens texte. --}}
                    <div class="flex w-full flex-wrap items-center gap-2 text-sm sm:w-auto sm:gap-3">
                        <a href="{{ route('admin.quizzes.edit', [$course, $chapter]) }}" class="admin-action font-semibold text-indigo-700 hover:underline">
                            {{ $chapter->quiz ? 'Modifier l’interrogation' : 'Ajouter une interrogation' }}
                        </a>
                        <a href="{{ route('admin.chapters.edit', [$course, $chapter]) }}" class="admin-action font-semibold text-indigo-700 hover:underline">Modifier le chapitre</a>
                        <form method="POST" action="{{ route('admin.chapters.destroy', [$course, $chapter]) }}" class="ms-auto sm:ms-0"
                              onsubmit="return confirm('Supprimer ce chapitre ?')">
                            @csrf
                            @method('DELETE')
                            <button class="admin-action admin-action-danger font-semibold text-red-600 hover:underline">Supprimer</button>
                        </form>
                    </div>
                </div>
            @empty
                <p class="px-2 pb-2 text-sm text-slate-500">Aucun chapitre dans cette partie : choisissez-la dans « Modifier le chapitre ».</p>
            @endforelse
        </div>
    @empty
        <p class="mb-6 rounded-2xl border-2 border-dashed border-slate-200 bg-white/60 p-6 text-center text-slate-500">Aucun chapitre pour l’instant.</p>
    @endforelse

    {{-- Évaluations de fin de cours : interrogation générale puis examen final, toujours après le contenu. --}}
    <h2 class="mb-4 mt-8 font-bold text-indigo-950">Évaluations de fin de cours</h2>
    @php $generation = \App\Services\FinalAssessmentGenerator::status($course); @endphp
    @if (($generation['status'] ?? null) === 'pending')
        {{-- Barre de progression : avancement réel (évaluations terminées) + estimation de l'étape en cours. --}}
        <div data-final-progress="{{ route('admin.chapters.final.status', $course) }}"
             class="mb-3 rounded-xl border border-violet-200 bg-violet-50 px-4 py-3 text-sm text-violet-900"
             role="status" aria-live="polite">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <p class="font-semibold">
                    <span aria-hidden="true" class="me-1 inline-block animate-spin">⟳</span>
                    <span data-progress-label>{{ $generation['message'] !== '' ? $generation['message'] : 'Création automatique en cours' }}</span>
                </p>
                <p class="tabular-nums">
                    <span data-progress-steps>{{ $generation['done'] }} / {{ $generation['total'] }} évaluation(s)</span>
                    · <strong data-progress-percent>{{ $generation['percent'] }} %</strong>
                </p>
            </div>
            <div class="mt-2 h-2.5 w-full overflow-hidden rounded-full bg-violet-200"
                 role="progressbar" aria-label="Création des questions" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $generation['percent'] }}">
                <div data-progress-bar class="h-full rounded-full bg-violet-600 transition-[width] duration-700 ease-out" style="width: {{ $generation['percent'] }}%"></div>
            </div>
            <p class="mt-2 text-xs text-violet-800">
                L’IA rédige les questions à partir de tout le cours : comptez quelques minutes. Vous pouvez quitter la page, la création continue.
                <span data-progress-stalled @if ($generation['elapsed'] < 900) hidden @endif>
                    Rien ne bouge depuis longtemps : vérifiez que la file d’attente tourne sur le serveur (<code>php artisan queue:work</code>).
                </span>
            </p>
        </div>
        <script>
            (() => {
                const box = document.querySelector('[data-final-progress]');
                if (!box) return;
                const $ = (sel) => box.querySelector(sel);
                const poll = async () => {
                    try {
                        const response = await fetch(box.dataset.finalProgress, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                        if (response.ok) {
                            const s = await response.json();
                            if (s.status !== 'pending') {
                                $('[data-progress-bar]').style.width = '100%';
                                $('[data-progress-percent]').textContent = '100 %';
                                setTimeout(() => window.location.reload(), 600); // résultat : questions créées ou erreur
                                return;
                            }
                            $('[data-progress-bar]').style.width = s.percent + '%';
                            $('[data-progress-bar]').parentElement.setAttribute('aria-valuenow', s.percent);
                            $('[data-progress-percent]').textContent = s.percent + ' %';
                            $('[data-progress-steps]').textContent = s.done + ' / ' + s.total + ' évaluation(s)';
                            if (s.message) $('[data-progress-label]').textContent = s.message;
                            $('[data-progress-stalled]').hidden = s.elapsed < 900;
                        }
                    } catch {
                        // Réseau momentanément indisponible : nouvel essai au prochain tour.
                    }
                    setTimeout(poll, 4000);
                };
                setTimeout(poll, 4000);
            })();
        </script>
    @elseif (($generation['status'] ?? null) === 'done' && $generation['message'] !== '')
        <p class="mb-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">✓ {{ $generation['message'] }}</p>
    @elseif (($generation['status'] ?? null) === 'failed' && $generation['message'] !== '')
        <p class="mb-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Création automatique incomplète : {{ $generation['message'] }}
        </p>
    @endif
    @foreach (\App\Support\FinalAssessments::TYPES as $type => $definition)
        @php $final = $course->finalChapters->firstWhere('final_type', $type); @endphp
        <div class="mb-3 rounded-2xl border-2 border-indigo-200 bg-white p-5 sm:p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="text-lg font-extrabold text-indigo-950">★ {{ $definition['title'] }}</h3>
                    <p class="text-sm text-slate-600">
                        @if (! $final)
                            Absente de ce cours. {{ $definition['intro'] }}
                        @elseif ($final->quiz && $final->quiz->questions->isNotEmpty())
                            {{ $final->quiz->questions->count() }} question(s){{ $final->quiz->questions_per_attempt ? ' · '.$final->quiz->questions_per_attempt.' tirée(s) par tentative' : '' }} · visible des étudiants
                        @else
                            Pas encore de questions : invisible des étudiants.
                        @endif
                    </p>
                </div>
                @if ($final)
                    <div class="flex flex-wrap items-center gap-2">
                        <form method="POST" action="{{ route('admin.chapters.final.generate', [$course, $final]) }}"
                              @if ($final->quiz && $final->quiz->questions->isNotEmpty()) onsubmit="return confirm('Remplacer les questions actuelles par de nouvelles questions créées à partir du cours ?')" @endif>
                            @csrf
                            <button class="rounded-xl border border-violet-300 px-4 py-2 text-sm font-semibold text-violet-800 hover:bg-violet-50">
                                {{ $final->quiz && $final->quiz->questions->isNotEmpty() ? 'Régénérer automatiquement' : 'Générer automatiquement' }}
                            </button>
                        </form>
                        <a href="{{ route('admin.quizzes.edit', [$course, $final]) }}" class="rounded-xl bg-indigo-700 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-800">
                            {{ $final->quiz ? 'Modifier les questions' : 'Ajouter les questions' }}
                        </a>
                    </div>
                @else
                    <form method="POST" action="{{ route('admin.chapters.final.store', [$course, $type]) }}">
                        @csrf
                        <button class="rounded-xl bg-indigo-700 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-800">Ajouter : {{ mb_strtolower($definition['title']) }}</button>
                    </form>
                @endif
            </div>
        </div>
    @endforeach

    <h2 class="mb-4 mt-10 font-bold text-indigo-950">Ajouter une partie</h2>
    <form method="POST" action="{{ route('admin.sections.store', $course) }}" class="flex flex-col gap-3 rounded-2xl border bg-white p-5 sm:flex-row sm:p-6">
        @csrf
        <label for="new-section-title" class="sr-only">Titre de la partie</label>
        <input id="new-section-title" name="title" required maxlength="255" placeholder="Ex. : I. Le concept et les bases"
               class="w-full flex-1 rounded-xl border px-3.5 py-2.5">
        <button class="min-h-11 rounded-xl border border-indigo-200 px-5 py-2 font-semibold text-indigo-700 hover:bg-indigo-50">Ajouter la partie</button>
    </form>

    <h2 class="mb-4 mt-10 font-bold text-indigo-950">Ajouter un chapitre</h2>
    <form method="POST" action="{{ route('admin.chapters.store', $course) }}" class="rounded-2xl border bg-white p-5 sm:p-8">
        @csrf
        <label class="mb-1.5 block text-sm font-semibold text-slate-700">Titre</label>
        <input name="title" value="{{ old('title') }}" required class="mb-4 w-full rounded-xl border px-3.5 py-2.5">

        @if ($course->sections->isNotEmpty())
            <label for="new-chapter-section" class="mb-1.5 block text-sm font-semibold text-slate-700">Partie</label>
            <select id="new-chapter-section" name="section_id" class="mb-4 w-full rounded-xl border px-3.5 py-2.5">
                <option value="">Aucune partie</option>
                @foreach ($course->sections as $section)
                    <option value="{{ $section->id }}" @selected((string) old('section_id', $course->sections->last()->id) === (string) $section->id)>{{ $section->title }}</option>
                @endforeach
            </select>
        @endif

        <label class="mb-1.5 block text-sm font-semibold text-slate-700">Contenu</label>
        <p class="mb-2 text-xs text-slate-500">Texte simple ou HTML (gras, listes, tableaux…).</p>
        <textarea name="content" rows="8" required class="mb-4 w-full rounded-xl border px-3.5 py-2.5">{{ old('content') }}</textarea>

        @error('title') <p class="mb-2 text-sm text-red-600">{{ $message }}</p> @enderror
        @error('content') <p class="mb-2 text-sm text-red-600">{{ $message }}</p> @enderror

        <button class="min-h-12 w-full rounded-xl bg-indigo-700 px-6 py-3 font-semibold text-white shadow-lift hover:bg-indigo-800 sm:w-auto">Ajouter le chapitre</button>
    </form>
</x-layouts.admin>
