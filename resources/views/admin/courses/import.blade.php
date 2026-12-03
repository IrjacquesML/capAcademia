<x-layouts.admin title="Importer un cours">
    <a href="{{ route('admin.courses.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-indigo-700 hover:underline">← Cours</a>
    <h1 class="mb-2 mt-3 text-2xl font-extrabold sm:text-3xl">Importer un cours</h1>
    <p class="mb-6 text-slate-600">
        <strong>Word (.docx)</strong> : le document est découpé en chapitres et interrogations, avec un
        <strong>aperçu</strong> avant création.
        <strong>Tableur (.csv, .xlsx), texte délimité (.txt) ou JSON</strong> : le cours et ses banques de questions
        sont créés en arrière-plan ; vous suivez l’avancement et le rapport d’erreurs ligne par ligne.
        <strong>PDF</strong> : traité de la même façon, mais seuls les chapitres et leur texte sont repris (pas de questions).
    </p>

    <div class="mb-8 flex flex-wrap gap-3">
        <a href="{{ route('admin.courses.import.template') }}"
           class="inline-flex items-center rounded-lg bg-indigo-600 px-4 py-2 text-sm text-white hover:bg-indigo-700">
            Télécharger le modèle Word
        </a>
        <a href="{{ route('admin.courses.import.csv-template') }}"
           class="inline-flex items-center rounded-lg border border-indigo-600 px-4 py-2 text-sm text-indigo-700 hover:bg-indigo-50">
            Télécharger le modèle CSV / Excel
        </a>
    </div>

    <details class="mb-8 rounded-xl border bg-white p-6 text-sm leading-relaxed text-slate-700">
        <summary class="cursor-pointer font-medium text-slate-900">Structure attendue pour un tableur (CSV, Excel, TXT), un JSON ou un PDF</summary>
        <p class="mt-3">Première ligne = en-têtes. Une ligne par question ; une ligne sans question ajoute du contenu au chapitre.</p>
        <ul class="mt-3 list-disc space-y-1 ps-5">
            <li><code>chapitre</code> (obligatoire) : les lignes portant le même titre forment un seul chapitre, dans l’ordre d’apparition.</li>
            <li><code>contenu</code> : texte du chapitre (une ligne vide = nouveau paragraphe).</li>
            <li><code>question</code> : énoncé. <code>type</code> : <code>qcm</code>, <code>texte</code> ou <code>vrai_faux</code> (déduit si vide).</li>
            <li><code>choix</code> : propositions séparées par <code>|</code> (ex. <code>Cotonou | Porto-Novo</code>).</li>
            <li><code>reponse</code> : lettre(s) <code>b</code> ou <code>a,c</code>, ou le texte exact ; pour <code>texte</code>, les réponses acceptées séparées par <code>|</code>.</li>
            <li><code>points</code> : entier de 1 à 100 (1 par défaut).</li>
            <li>Séparateur <code>;</code>, <code>,</code> ou tabulation détecté automatiquement. Les lignes invalides sont ignorées et listées dans le rapport.</li>
            <li>JSON : <code>{"title", "description", "chapters": [{"title", "content", "questions": [{"prompt", "type", "choices", "answer", "points"}]}]}</code>.</li>
            <li>PDF (texte, pas scanné) : les chapitres sont retrouvés d’après les titres numérotés (<code>I.1.</code>, <code>I.2.</code>… ou <code>Chapitre 1</code>). Sommaire, numéros de page et en-têtes sont retirés. Les images et tableaux ne sont pas repris et aucune question n’est créée : ajoutez-les ensuite dans chaque chapitre.</li>
        </ul>
    </details>

    <div class="mb-8 rounded-xl border bg-white p-6 text-sm leading-relaxed text-slate-700">
        <p class="font-medium text-slate-900">Structure attendue dans Word (.docx)</p>
        <p class="mt-2">
            Commencez par le modèle : il illustre les six niveaux de titres et les formats de questions.
            La mise en forme Word (gras, italique, souligné, barré, exposant, indice, couleurs, surlignage,
            taille de texte, alignement, retraits, listes, tableaux, liens et images) est conservée à l’import.
        </p>
        <ul class="mt-3 list-disc space-y-1 ps-5">
            <li><strong>Titre du cours</strong> : style Word « Titre », ou un seul <strong>Titre 1</strong> au début. Sinon, le nom du fichier est utilisé.</li>
            <li>Paragraphes avant le premier chapitre : description du cours.</li>
            <li><strong>Chapitres</strong> : chaque <strong>Titre 2</strong>. Si le document contient plusieurs <strong>Titre 1</strong>, chacun devient un chapitre. Sans styles, une ligne « Chapitre 1 : … », « Leçon 2 », « Module », « Partie III »… ouvre aussi un chapitre.</li>
            <li><strong>Titres suivants</strong> (3 à 6) : sections dans le chapitre. Les sous-numérotations <code>1.1</code>, <code>a)</code> ne coupent jamais un chapitre.</li>
            <li><strong>Interrogation</strong> : une section ou une ligne « Interrogation », « Exercices », « QCM », « Quiz », « Questions », « Évaluation »… ; une nouvelle section ramène au contenu du chapitre.</li>
            <li>Questions numérotées : <code>1. …</code>, <code>1) …</code> ou <code>Question 1 : …</code> (l’énoncé peut tenir sur plusieurs lignes).</li>
            <li>Propositions : <code>a) …</code>, <code>b) …</code> ou une liste Word alphabétique automatique.</li>
            <li>Bonne réponse : <code>*</code>, <code>(juste)</code> ou <code>[x]</code> sur la proposition, proposition <strong>en gras</strong>, une ligne <code>Réponse : b</code>, ou un corrigé en fin d’interrogation <code>Corrigé : 1-b ; 2-a</code>.</li>
            <li>Vrai ou faux : <code>Vrai ou faux : …</code> puis <code>Réponse : Vrai</code>.</li>
            <li>Question à réponse écrite : pas de propositions, une ligne <code>Réponse : …</code> par réponse acceptée.</li>
            <li>Les questions incomplètes (sans bonne réponse, une seule proposition…) sont signalées dans l’aperçu.</li>
        </ul>
    </div>

    <form method="POST" action="{{ route('admin.courses.import.store') }}" enctype="multipart/form-data"
          data-course-import-form
          class="w-full max-w-lg rounded-2xl border bg-white p-5 sm:p-8">
        @csrf

        <x-academic-cascade
            :faculties="$faculties"
            :options-json="$optionsJson"
            :promotions="$promotions"
            :selected-faculty="old('faculty_id', auth()->user()->faculty_id)"
            :selected-option="old('option_id')"
            :selected-promotion="old('promotion_id')"
            :lock-faculty="auth()->user()->isAdmin() && (bool) auth()->user()->faculty_id"
        />

        <label for="import-title" class="mb-1.5 block text-sm font-semibold text-slate-700">Titre du cours <span class="font-normal text-slate-500">(facultatif)</span></label>
        <input id="import-title" type="text" name="title" value="{{ old('title') }}" maxlength="255"
               placeholder="Sinon : titre du document ou nom du fichier"
               class="mb-4 w-full rounded-lg border px-3 py-2">

        <label class="mb-1.5 block text-sm font-semibold text-slate-700">Fichier (.docx, .pdf, .csv, .xlsx, .txt, .json)</label>
        <input type="file" name="document" accept=".docx,.pdf,.csv,.xlsx,.txt,.json"
               required class="mb-2 w-full rounded-lg border px-3 py-2">
        <p class="mb-4 text-xs text-slate-500">Taille maximale : {{ $maxUploadLabel }}. Compressez les images dans Word si le fichier est plus lourd.</p>

        <label class="mb-6 flex items-center gap-2 text-sm">
            {{-- Case décochée : on envoie explicitement 0, sinon le cours serait publié par défaut. --}}
            <input type="hidden" name="is_published" value="0">
            <input type="checkbox" name="is_published" value="1" @checked(old('is_published', true))>
            Publier immédiatement
        </label>

        {{-- Évaluations de fin de cours créées par l'IA à partir du contenu importé (questions relisables ensuite). --}}
        <label class="-mt-4 mb-6 flex items-start gap-2 text-sm">
            <input type="hidden" name="auto_assessments" value="0">
            <input type="checkbox" name="auto_assessments" value="1" class="mt-1" @checked(old('auto_assessments', true))>
            <span>
                Créer automatiquement l’<strong>interrogation générale</strong> et l’<strong>examen final</strong> à partir du contenu du cours
                <span class="block text-xs text-slate-500">
                    Questions rédigées par l’IA sur l’ensemble des chapitres, puis tirées au hasard à chaque tentative. Vous pourrez les relire et les modifier.
                    Les questions déjà présentes dans le fichier sont conservées.
                </span>
            </span>
        </label>

        <div data-upload-progress hidden class="mb-4" aria-live="polite">
            <div class="mb-2 flex justify-between gap-4 text-sm text-slate-600">
                <span data-upload-status>Étape 1/2 · Préparation de l’envoi…</span>
                <span data-upload-percent>0 %</span>
            </div>
            <div class="h-2 overflow-hidden rounded-full bg-slate-200">
                <div data-upload-bar role="progressbar" aria-label="Progression de l’envoi du fichier"
                     aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"
                     class="h-full w-0 rounded-full bg-indigo-600 transition-[width] duration-150"></div>
            </div>
        </div>

        @if ($errors->any())
            <ul class="mb-4 list-disc rounded-xl border border-red-200 bg-red-50 py-3 pe-3 ps-8 text-sm text-red-700">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        <button type="submit" class="min-h-12 w-full rounded-xl bg-indigo-700 px-6 py-3 font-semibold text-white shadow-lift hover:bg-indigo-800 sm:w-auto">Envoyer le fichier</button>
    </form>

    <script>
        document.querySelectorAll('[data-course-import-form]').forEach((form) => {
            form.addEventListener('submit', (event) => {
                event.preventDefault();

                const progress = form.querySelector('[data-upload-progress]');
                const status = form.querySelector('[data-upload-status]');
                const percent = form.querySelector('[data-upload-percent]');
                const bar = form.querySelector('[data-upload-bar]');
                const submit = form.querySelector('button[type="submit"]');
                const request = new XMLHttpRequest();

                progress.hidden = false;
                submit.disabled = true;
                submit.textContent = 'Envoi en cours…';

                request.open('POST', form.action);
                request.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
                request.setRequestHeader('Accept', 'application/json');
                request.upload.addEventListener('progress', (uploadEvent) => {
                    if (!uploadEvent.lengthComputable) {
                        status.textContent = 'Envoi du fichier en cours…';
                        return;
                    }

                    const uploaded = Math.min(100, Math.round((uploadEvent.loaded / uploadEvent.total) * 100));
                    if (uploaded < 100) {
                        percent.textContent = `${uploaded} %`;
                        bar.style.width = `${uploaded}%`;
                        bar.setAttribute('aria-valuenow', String(uploaded));
                        status.textContent = 'Étape 1/2 · Envoi du fichier…';
                        return;
                    }

                    // Fichier reçu : le serveur analyse le document (durée inconnue) → barre animée.
                    percent.textContent = '';
                    bar.removeAttribute('aria-valuenow');
                    bar.style.width = '';
                    bar.classList.remove('w-0', 'transition-[width]');
                    bar.classList.add('w-1/3', 'submit-progress-indeterminate');
                    status.textContent = 'Étape 2/2 · Vérification du fichier par le serveur…';
                });

                request.addEventListener('load', () => {
                    if (request.status >= 200 && request.status < 300) {
                        try {
                            const response = JSON.parse(request.responseText);
                            if (response.redirect_url) {
                                window.location.assign(response.redirect_url);
                                return;
                            }
                        } catch {
                            status.textContent = 'Réponse invalide du serveur. Réessayez ou rechargez la page.';
                        }

                        submit.disabled = false;
                        submit.textContent = 'Envoyer le fichier';
                        return;
                    }

                    let message = 'L’importation a échoué. Vérifiez le fichier et réessayez.';
                    try {
                        const response = JSON.parse(request.responseText);
                        message = response.message || message;
                    } catch {}

                    bar.classList.remove('w-1/3', 'submit-progress-indeterminate');
                    bar.classList.add('w-0', 'transition-[width]');
                    percent.textContent = '';
                    status.textContent = request.status === 413
                        ? 'Le fichier dépasse la taille maximale autorisée par le serveur.'
                        : message;
                    submit.disabled = false;
                    submit.textContent = 'Envoyer le fichier';
                });

                request.addEventListener('error', () => {
                    status.textContent = 'Impossible de contacter le serveur. Vérifiez votre connexion et réessayez.';
                    submit.disabled = false;
                    submit.textContent = 'Envoyer le fichier';
                });

                request.send(new FormData(form));
            });
        });
    </script>
</x-layouts.admin>
