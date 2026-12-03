<x-layouts.admin title="Cours">
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
        <h1 class="text-2xl font-extrabold sm:text-3xl">Cours</h1>
        <div class="grid grid-cols-1 gap-2 sm:flex sm:flex-wrap">
            <a href="{{ route('admin.courses.import.template') }}" class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl border bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-card hover:border-indigo-200 hover:text-indigo-800">Modèle Word</a>
            <a href="{{ route('admin.courses.import') }}" class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl border bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-card hover:border-indigo-200 hover:text-indigo-800">Importer un Word</a>
            <a href="{{ route('admin.courses.ai.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-violet-300 bg-violet-50 px-4 py-2 text-sm text-violet-800">Créer avec l’IA</a>
            <a href="{{ route('admin.courses.create') }}" class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl bg-indigo-700 px-4 py-2 text-sm font-semibold text-white shadow-lift hover:bg-indigo-800">Nouveau cours</a>
        </div>
    </div>

    <div class="space-y-3 md:hidden">
        @forelse ($courses as $course)
            <article class="rounded-2xl border bg-white p-4">
                <a href="{{ route('admin.courses.show', $course) }}" class="font-medium">{{ $course->title }}</a>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $course->faculty->name }} · {{ $course->option->name }} · Niveau {{ $course->promotion->name }}
                </p>
                <p class="mt-1 text-sm text-slate-500">{{ $course->chapters_count }} chapitre(s) · {{ $course->is_published ? 'Publié' : 'Brouillon' }}</p>
                <div class="mt-3 flex gap-4 text-sm">
                    <a href="{{ route('admin.courses.edit', $course) }}" class="font-semibold text-indigo-700 hover:underline">Modifier</a>
                    <form method="POST" action="{{ route('admin.courses.destroy', $course) }}"
                          onsubmit="return confirm('Supprimer ce cours et tous ses chapitres ?')">
                        @csrf
                        @method('DELETE')
                        <button class="font-semibold text-red-600 hover:underline">Supprimer</button>
                    </form>
                </div>
            </article>
        @empty
            <p class="rounded-2xl border-2 border-dashed border-slate-200 bg-white/60 p-8 text-center text-slate-500">Aucun cours.</p>
        @endforelse
    </div>

    <div class="hidden overflow-x-auto rounded-2xl border bg-white shadow-card md:block">
        <table class="min-w-full text-sm">
            <thead class="bg-indigo-50/60 text-left text-xs font-bold uppercase tracking-wider text-indigo-900/70">
                <tr>
                    <th class="px-4 py-3">Titre</th>
                    <th class="px-4 py-3">Affectation</th>
                    <th class="px-4 py-3">Chapitres</th>
                    <th class="px-4 py-3">Statut</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($courses as $course)
                    <tr class="border-t transition-colors hover:bg-slate-50/70">
                        <td class="px-4 py-3 font-medium">
                            <a href="{{ route('admin.courses.show', $course) }}" class="hover:text-indigo-700">{{ $course->title }}</a>
                        </td>
                        <td class="px-4 py-3 text-slate-600">
                            {{ $course->faculty->name }} · {{ $course->option->name }} · Niveau {{ $course->promotion->name }}
                        </td>
                        <td class="px-4 py-3">{{ $course->chapters_count }}</td>
                        <td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $course->is_published ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200' : 'bg-gold-50 text-gold-700 ring-1 ring-gold-200' }}">{{ $course->is_published ? 'Publié' : 'Brouillon' }}</span></td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <a href="{{ route('admin.courses.edit', $course) }}" class="font-semibold text-indigo-700 hover:underline">Modifier</a>
                            <form method="POST" action="{{ route('admin.courses.destroy', $course) }}" class="ml-3 inline"
                                  onsubmit="return confirm('Supprimer ce cours et tous ses chapitres ?')">
                                @csrf
                                @method('DELETE')
                                <button class="font-semibold text-red-600 hover:underline">Supprimer</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">Aucun cours.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $courses->links() }}</div>
</x-layouts.admin>
