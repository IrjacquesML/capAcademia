<x-layouts.admin :title="$course->exists ? 'Modifier le cours' : 'Nouveau cours'">
    <a href="{{ route('admin.courses.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-indigo-700 hover:underline">← Cours</a>
    <h1 class="mb-6 mt-3 text-2xl font-extrabold sm:text-3xl">{{ $course->exists ? 'Modifier le cours' : 'Nouveau cours' }}</h1>

    <form method="POST"
          action="{{ $course->exists ? route('admin.courses.update', $course) : route('admin.courses.store') }}"
      class="w-full rounded-2xl border bg-white p-5 sm:p-8">
        @csrf
        @if ($course->exists)
            @method('PUT')
        @endif

        <label class="mb-1.5 block text-sm font-semibold text-slate-700">Titre</label>
        <input name="title" value="{{ old('title', $course->title) }}" required class="mb-4 w-full rounded-xl border px-3.5 py-2.5">

        <label class="mb-1.5 block text-sm font-semibold text-slate-700">Description</label>
        <p class="mb-2 text-xs text-slate-500">Mettez en forme la description avec les outils ci-dessous. Les images téléversées sont limitées à 5 Mo.</p>
        @php
            $descriptionHtml = app(\App\Support\HtmlSanitizer::class)->sanitizeForDisplay((string) old('description', $course->description));
        @endphp
        <div data-rich-editor
             data-image-upload-url="{{ route('admin.courses.description-images.store') }}"
             class="mb-6 overflow-hidden rounded-lg border bg-white">
            <div class="flex flex-wrap items-center gap-1 border-b bg-slate-50 p-2" role="toolbar" aria-label="Mise en forme de la description">
                <button type="button" data-command="bold" class="rounded-lg border bg-white px-2 py-1 text-sm hover:bg-indigo-50 font-bold" aria-label="Gras" title="Gras">G</button>
                <button type="button" data-command="italic" class="rounded-lg border bg-white px-2 py-1 text-sm hover:bg-indigo-50 italic" aria-label="Italique" title="Italique">I</button>
                <button type="button" data-command="underline" class="rounded-lg border bg-white px-2 py-1 text-sm hover:bg-indigo-50 underline" aria-label="Souligné" title="Souligné">S</button>
                <button type="button" data-command="strikeThrough" class="rounded-lg border bg-white px-2 py-1 text-sm hover:bg-indigo-50 line-through" aria-label="Barré" title="Barré">abc</button>
                <button type="button" data-action="subscript" class="rounded-lg border bg-white px-2 py-1 text-sm hover:bg-indigo-50" aria-label="Indice" title="Indice">x₂</button>
                <button type="button" data-action="superscript" class="rounded-lg border bg-white px-2 py-1 text-sm hover:bg-indigo-50" aria-label="Exposant" title="Exposant">x²</button>
                <select data-block-format class="min-h-8 rounded border bg-white px-2 text-sm" aria-label="Style de paragraphe">
                    <option value="p">Paragraphe</option>
                    <option value="h3">Titre 3</option>
                    <option value="h4">Titre 4</option>
                    <option value="h5">Titre 5</option>
                    <option value="h6">Titre 6</option>
                    <option value="blockquote">Citation</option>
                </select>
                <select data-font-size class="min-h-8 rounded border bg-white px-2 text-sm" aria-label="Taille du texte">
                    <option value="">Taille</option>
                    <option value="12px">12</option>
                    <option value="14px">14</option>
                    <option value="16px">16</option>
                    <option value="20px">20</option>
                    <option value="24px">24</option>
                    <option value="32px">32</option>
                </select>
                <select data-font-family class="min-h-8 rounded border bg-white px-2 text-sm" aria-label="Police de caractères">
                    <option value="">Police</option>
                    <option value="Arial, sans-serif">Arial</option>
                    <option value="Georgia, serif">Georgia</option>
                    <option value="'Times New Roman', serif">Times New Roman</option>
                    <option value="'Courier New', monospace">Courier New</option>
                </select>
                <label class="flex h-8 items-center gap-1 rounded border bg-white px-2 text-xs" title="Couleur du texte">
                    Texte <input type="color" data-text-color value="#111827" class="h-5 w-6 cursor-pointer border-0 p-0" aria-label="Couleur du texte">
                </label>
                <label class="flex h-8 items-center gap-1 rounded border bg-white px-2 text-xs" title="Surlignage">
                    Surligner <input type="color" data-highlight-color value="#fff176" class="h-5 w-6 cursor-pointer border-0 p-0" aria-label="Couleur de surlignage">
                </label>
                <button type="button" data-command="justifyLeft" class="rounded-lg border bg-white px-2 py-1 text-sm hover:bg-indigo-50" aria-label="Aligner à gauche" title="Aligner à gauche">⇤</button>
                <button type="button" data-command="justifyCenter" class="rounded-lg border bg-white px-2 py-1 text-sm hover:bg-indigo-50" aria-label="Centrer" title="Centrer">≡</button>
                <button type="button" data-command="justifyRight" class="rounded-lg border bg-white px-2 py-1 text-sm hover:bg-indigo-50" aria-label="Aligner à droite" title="Aligner à droite">⇥</button>
                <button type="button" data-command="justifyFull" class="rounded-lg border bg-white px-2 py-1 text-sm hover:bg-indigo-50" aria-label="Justifier" title="Justifier">☰</button>
                <button type="button" data-command="insertUnorderedList" class="rounded-lg border bg-white px-2 py-1 text-sm hover:bg-indigo-50" aria-label="Liste à puces" title="Liste à puces">• Liste</button>
                <button type="button" data-command="insertOrderedList" class="rounded-lg border bg-white px-2 py-1 text-sm hover:bg-indigo-50" aria-label="Liste numérotée" title="Liste numérotée">1. Liste</button>
                <button type="button" data-command="outdent" class="rounded-lg border bg-white px-2 py-1 text-sm hover:bg-indigo-50" aria-label="Diminuer le retrait" title="Diminuer le retrait">⇤ Retrait</button>
                <button type="button" data-command="indent" class="rounded-lg border bg-white px-2 py-1 text-sm hover:bg-indigo-50" aria-label="Augmenter le retrait" title="Augmenter le retrait">⇥ Retrait</button>
                <button type="button" data-action="link" class="rounded-lg border bg-white px-2 py-1 text-sm hover:bg-indigo-50" title="Insérer un lien">Lien</button>
                <button type="button" data-action="table" class="rounded-lg border bg-white px-2 py-1 text-sm hover:bg-indigo-50" title="Insérer un tableau">Tableau</button>
                <button type="button" data-action="image" class="rounded-lg border bg-white px-2 py-1 text-sm hover:bg-indigo-50" title="Ajouter une image">Image</button>
                <button type="button" data-action="horizontalRule" class="rounded-lg border bg-white px-2 py-1 text-sm hover:bg-indigo-50" title="Insérer une ligne horizontale">Ligne</button>
                <button type="button" data-command="undo" class="rounded-lg border bg-white px-2 py-1 text-sm hover:bg-indigo-50" title="Annuler">↶</button>
                <button type="button" data-command="redo" class="rounded-lg border bg-white px-2 py-1 text-sm hover:bg-indigo-50" title="Rétablir">↷</button>
                <button type="button" data-command="removeFormat" class="rounded-lg border bg-white px-2 py-1 text-sm hover:bg-indigo-50" title="Effacer la mise en forme">Effacer le format</button>
            </div>
            <div data-editor-surface contenteditable="true" role="textbox" aria-multiline="true" aria-label="Description du cours"
                 class="min-h-48 px-3 py-3 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-indigo-500">{!! $descriptionHtml !!}</div>
            <textarea data-editor-value name="description" class="hidden">{{ old('description', $course->description) }}</textarea>
            <input data-image-file type="file" accept="image/png,image/jpeg,image/gif,image/webp" class="hidden">
            <p data-editor-error class="hidden border-t border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700" role="alert"></p>
        </div>

        <style>
            [data-editor-surface] h3 { margin: .8rem 0 .35rem; font-size: 1.25rem; font-weight: 700; }
            [data-editor-surface] h4 { margin: .7rem 0 .3rem; font-size: 1.125rem; font-weight: 700; }
            [data-editor-surface] h5, [data-editor-surface] h6 { margin: .6rem 0 .25rem; font-weight: 700; }
            [data-editor-surface] ul { list-style: disc; padding-left: 1.5rem; }
            [data-editor-surface] ol { list-style: decimal; padding-left: 1.5rem; }
            [data-editor-surface] table { width: 100%; border-collapse: collapse; }
            [data-editor-surface] td, [data-editor-surface] th { border: 1px solid #cbd5e1; padding: .35rem; }
            [data-editor-surface] img { max-width: 100%; height: auto; }
        </style>

        <x-academic-cascade
            :faculties="$faculties"
            :options-json="$optionsJson"
            :promotions="$promotions"
            :selected-faculty="old('faculty_id', $course->faculty_id ?? auth()->user()->faculty_id)"
            :selected-option="old('option_id', $course->option_id)"
            :selected-promotion="old('promotion_id', $course->promotion_id)"
            :lock-faculty="auth()->user()->isAdmin() && (bool) auth()->user()->faculty_id"
        />


        <label class="mb-6 flex items-center gap-2 text-sm">
            <input type="checkbox" name="is_published" value="1" @checked(old('is_published', $course->is_published))>
            Publier (visible des étudiants du triplet académique)
        </label>

        @if ($errors->any())
            <ul class="mb-4 list-disc rounded-xl border border-red-200 bg-red-50 py-3 pe-3 ps-8 text-sm text-red-700">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        <x-submit-progress :label="$course->exists ? 'Enregistrement du cours…' : 'Création du cours en cours…'" />

        <button type="submit" data-busy-label="{{ $course->exists ? 'Enregistrement…' : 'Création…' }}"
                class="min-h-12 w-full rounded-xl bg-indigo-700 px-6 py-3 font-semibold text-white shadow-lift hover:bg-indigo-800 disabled:opacity-60 sm:w-auto">Enregistrer</button>
    </form>
    <script src="{{ asset('js/course-description-editor.js') }}" defer></script>
</x-layouts.admin>
