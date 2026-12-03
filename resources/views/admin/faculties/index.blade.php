<x-layouts.admin title="Facultés">
    <x-admin-subnav :items="[
        ['label' => 'Facultés', 'route' => 'admin.faculties.index', 'active' => 'admin.faculties.*'],
        ['label' => 'Options', 'route' => 'admin.options.index', 'active' => 'admin.options.*'],
        ['label' => 'Niveaux', 'route' => 'admin.promotions.index', 'active' => 'admin.promotions.*'],
    ]" />
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <h1 class="text-2xl font-extrabold sm:text-3xl">Facultés</h1>
        <a href="{{ route('admin.faculties.create') }}" class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl bg-indigo-700 px-4 py-2 text-sm font-semibold text-white shadow-lift hover:bg-indigo-800">Nouvelle faculté</a>
    </div>

    <div class="space-y-3 md:hidden">
        @forelse ($faculties as $faculty)
            <article class="rounded-2xl border bg-white p-4">
                <p class="font-medium">{{ $faculty->name }}</p>
                <p class="text-sm text-slate-500">{{ $faculty->code ?? '—' }} · {{ $faculty->options_count }} option(s) · {{ $faculty->courses_count }} cours</p>
                <div class="mt-3 flex gap-4 text-sm">
                    <a href="{{ route('admin.faculties.edit', $faculty) }}" class="font-semibold text-indigo-700 hover:underline">Modifier</a>
                    <form method="POST" action="{{ route('admin.faculties.destroy', $faculty) }}" onsubmit="return confirm('Supprimer cette faculté ?')">
                        @csrf
                        @method('DELETE')
                        <button class="font-semibold text-red-600 hover:underline">Supprimer</button>
                    </form>
                </div>
            </article>
        @empty
            <p class="rounded-2xl border-2 border-dashed border-slate-200 bg-white/60 p-8 text-center text-slate-500">Aucune faculté.</p>
        @endforelse
    </div>

    <div class="hidden overflow-x-auto rounded-2xl border bg-white shadow-card md:block">
        <table class="min-w-full text-sm">
            <thead class="bg-indigo-50/60 text-left text-xs font-bold uppercase tracking-wider text-indigo-900/70">
                <tr>
                    <th class="px-4 py-3">Nom</th>
                    <th class="px-4 py-3">Code</th>
                    <th class="px-4 py-3">Options</th>
                    <th class="px-4 py-3">Cours</th>
                    <th class="px-4 py-3">Utilisateurs</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($faculties as $faculty)
                    <tr class="border-t transition-colors hover:bg-slate-50/70">
                        <td class="px-4 py-3 font-medium">{{ $faculty->name }}</td>
                        <td class="px-4 py-3">{{ $faculty->code ?? '—' }}</td>
                        <td class="px-4 py-3">{{ $faculty->options_count }}</td>
                        <td class="px-4 py-3">{{ $faculty->courses_count }}</td>
                        <td class="px-4 py-3">{{ $faculty->users_count }}</td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('admin.faculties.edit', $faculty) }}" class="font-semibold text-indigo-700 hover:underline">Modifier</a>
                            <form method="POST" action="{{ route('admin.faculties.destroy', $faculty) }}" class="ml-3 inline"
                                  onsubmit="return confirm('Supprimer cette faculté ?')">
                                @csrf
                                @method('DELETE')
                                <button class="font-semibold text-red-600 hover:underline">Supprimer</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">Aucune faculté.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.admin>
