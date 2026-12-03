<x-layouts.admin title="Créer un cours avec l’IA">
    <a href="{{ route('admin.courses.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-indigo-700 hover:underline">← Cours</a>
    <h1 class="mb-2 mt-3 text-2xl font-extrabold sm:text-3xl">Créer un cours avec l’IA</h1>
    <p class="mb-6 max-w-3xl text-slate-600">
        Décrivez le cours : l’assistant IA rédige le plan, la description, le contenu de chaque chapitre
        et, si vous le souhaitez, une interrogation par chapitre. Le cours est créé <strong>en brouillon</strong> :
        relisez et corrigez avant de le publier.
    </p>

    @unless ($aiReady)
        <p class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            L’assistant IA n’est pas configuré. Renseignez <code>GEMINI_API_KEY</code> (avec <code>AI_PROVIDER=gemini</code>) ou <code>ANTHROPIC_API_KEY</code> dans le fichier <code>.env</code> du serveur.
        </p>
    @endunless

    <form method="POST" action="{{ route('admin.courses.ai.store') }}" class="w-full rounded-2xl border bg-white p-5 sm:p-8">
        @csrf

        <label class="mb-1.5 block text-sm font-semibold text-slate-700">Titre du cours</label>
        <input name="title" value="{{ old('title') }}" required maxlength="255"
               placeholder="Ex. : Introduction à la comptabilité générale"
               class="mb-4 w-full rounded-xl border px-3.5 py-2.5">

        <label class="mb-1.5 block text-sm font-semibold text-slate-700">Objectifs, plan souhaité ou consignes (facultatif)</label>
        <textarea name="objectives" rows="5" maxlength="4000"
                  placeholder="Ex. : insister sur le bilan et le compte de résultat, exemples tirés d’une PME locale, prérequis : aucun."
                  class="mb-4 w-full rounded-xl border px-3.5 py-2.5">{{ old('objectives') }}</textarea>

        <x-academic-cascade
            :faculties="$faculties"
            :options-json="$optionsJson"
            :promotions="$promotions"
            :selected-faculty="old('faculty_id', auth()->user()->faculty_id)"
            :selected-option="old('option_id')"
            :selected-promotion="old('promotion_id')"
            :lock-faculty="auth()->user()->isAdmin() && (bool) auth()->user()->faculty_id"
        />

        <div class="mb-6 grid gap-4 sm:grid-cols-3">
            <label class="text-sm">Nombre de chapitres
                <input type="number" name="chapters" min="1" max="{{ $maxChapters }}" value="{{ old('chapters', 4) }}" required
                       class="mt-1 block w-full rounded-lg border px-3 py-2">
                <span class="mt-1 block text-xs text-slate-500">De 1 à {{ $maxChapters }} chapitres.</span>
            </label>
            <label class="text-sm">Questions par interrogation
                <input type="number" name="questions" min="3" max="{{ $maxQuestions }}" value="{{ old('questions', 10) }}" required
                       class="mt-1 block w-full rounded-lg border px-3 py-2">
            </label>
            <label class="text-sm">Difficulté des interrogations
                <select name="difficulty" class="mt-1 block w-full rounded-lg border px-3 py-2">
                    @foreach (['facile' => 'Facile', 'standard' => 'Standard', 'difficile' => 'Difficile'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('difficulty', 'standard') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        </div>

        <label class="mb-6 flex items-center gap-2 text-sm">
            <input type="checkbox" name="with_quizzes" value="1" @checked(old('with_quizzes', true))>
            Générer aussi une interrogation pour chaque chapitre
        </label>

        @if ($errors->any())
            <ul class="mb-4 list-disc rounded-xl border border-red-200 bg-red-50 py-3 pe-3 ps-8 text-sm text-red-700">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        <x-submit-progress label="Création du cours et mise en file de la rédaction…" color="bg-violet-600" />

        <button type="submit" @disabled(! $aiReady) data-busy-label="Préparation…"
                class="min-h-12 w-full rounded-xl bg-violet-700 px-4 py-3 text-white hover:bg-violet-800 disabled:opacity-50 sm:w-auto">
            Lancer la rédaction par l’IA
        </button>
        <p class="mt-3 text-xs text-slate-500">
            La rédaction prend généralement 1 à 2 minutes par chapitre (un cours de 20 chapitres : environ 30 à 40 minutes).
            Vous pouvez quitter la page ; si l’IA est saturée, la rédaction reprend plus tard là où elle s’était arrêtée.
        </p>
        <p class="mt-1 text-xs text-slate-500" data-ai-requests></p>
        <script>
            (() => {
                const form = document.currentScript.closest('form');
                const out = form.querySelector('[data-ai-requests]');
                const chapters = form.querySelector('[name="chapters"]');
                const quizzes = form.querySelector('[name="with_quizzes"]');
                const update = () => {
                    const n = Math.max(1, Number(chapters.value) || 1);
                    const calls = 1 + n * (quizzes && quizzes.checked ? 2 : 1);
                    out.textContent = `Ce cours demandera environ ${calls} appels à l’IA.`
                        + (calls > 40 ? ' Attention : avec la clé gratuite Gemini (environ 20 appels par modèle et par jour), le quota du jour risque de ne pas suffire.' : '');
                };
                chapters.addEventListener('input', update);
                quizzes?.addEventListener('change', update);
                update();
            })();
        </script>
    </form>
</x-layouts.admin>
