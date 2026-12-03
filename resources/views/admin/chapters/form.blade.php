<x-layouts.admin :title="$chapter->title">
    <a href="{{ route('admin.courses.show', $course) }}" class="inline-flex items-center gap-1 text-sm font-semibold text-indigo-700 hover:underline">← {{ $course->title }}</a>
    <h1 class="mb-6 mt-3 text-2xl font-extrabold sm:text-3xl">Modifier le chapitre</h1>

    <form method="POST" action="{{ route('admin.chapters.update', [$course, $chapter]) }}"
          class="rounded-2xl border bg-white p-5 sm:p-8">
        @csrf
        @method('PUT')

        <label class="mb-1.5 block text-sm font-semibold text-slate-700">Titre</label>
        <input name="title" value="{{ old('title', $chapter->title) }}" required class="mb-4 w-full rounded-xl border px-3.5 py-2.5">

        @if ($course->sections->isNotEmpty())
            <label for="chapter-section" class="mb-1.5 block text-sm font-semibold text-slate-700">Partie</label>
            <select id="chapter-section" name="section_id" class="mb-4 w-full rounded-xl border px-3.5 py-2.5">
                <option value="">Aucune partie</option>
                @foreach ($course->sections as $section)
                    <option value="{{ $section->id }}" @selected((string) old('section_id', $chapter->section_id) === (string) $section->id)>{{ $section->title }}</option>
                @endforeach
            </select>
        @endif

        <label class="mb-1.5 block text-sm font-semibold text-slate-700">Contenu</label>
        <p class="mb-2 text-xs text-slate-500">
            La mise en forme Word (gras, italique, listes, tableaux, images, couleurs, alignement) est conservée.
            Vous pouvez ajuster le HTML si besoin.
        </p>
        <textarea name="content" rows="16" required class="mb-4 w-full rounded-lg border px-3 py-2 font-mono text-sm">{{ old('content', $chapter->content) }}</textarea>

        <p class="mb-2 text-sm font-medium">Aperçu</p>
        <x-chapter-body class="mb-6" :html="app(\App\Support\HtmlSanitizer::class)->sanitizeForDisplay((string) old('content', $chapter->content))" />

        <label class="mb-6 flex items-center gap-2 text-sm">
            <input type="checkbox" name="is_published" value="1" @checked(old('is_published', $chapter->is_published))>
            Chapitre publié
        </label>

        @if ($errors->any())
            <ul class="mb-4 list-disc rounded-xl border border-red-200 bg-red-50 py-3 pe-3 ps-8 text-sm text-red-700">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        <button class="min-h-12 w-full rounded-xl bg-indigo-700 px-6 py-3 font-semibold text-white shadow-lift hover:bg-indigo-800 sm:w-auto">Enregistrer</button>
    </form>

    <p class="mt-8 mb-3 text-sm font-medium">Interrogation</p>
    <a href="{{ route('admin.quizzes.edit', [$course, $chapter]) }}"
       class="inline-block rounded-lg border px-4 py-2 text-sm text-indigo-700 hover:bg-indigo-50">
        {{ $chapter->quiz ? 'Modifier l’interrogation' : 'Ajouter une interrogation' }}
    </a>
</x-layouts.admin>
