<x-layouts.admin title="Niveaux">
    <x-admin-subnav :items="[
        ['label' => 'Facultés', 'route' => 'admin.faculties.index', 'active' => 'admin.faculties.*'],
        ['label' => 'Options', 'route' => 'admin.options.index', 'active' => 'admin.options.*'],
        ['label' => 'Niveaux', 'route' => 'admin.promotions.index', 'active' => 'admin.promotions.*'],
    ]" />
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <h1 class="text-2xl font-extrabold sm:text-3xl">Niveaux</h1>
        <a href="{{ route('admin.promotions.create') }}" class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl bg-indigo-700 px-4 py-2 text-sm font-semibold text-white shadow-lift hover:bg-indigo-800">Nouveau niveau</a>
    </div>

    <div class="space-y-3 md:hidden">
        @forelse ($promotions as $promotion)
            <article class="rounded-2xl border bg-white p-4">
                <p class="font-medium">{{ $promotion->name }}</p>
                <p class="text-sm text-slate-500">Niveau {{ $promotion->level }} · {{ $promotion->courses_count }} cours</p>
                <div class="mt-3 flex gap-4 text-sm">
                    <a href="{{ route('admin.promotions.edit', $promotion) }}" class="font-semibold text-indigo-700 hover:underline">Modifier</a>
                    <form method="POST" action="{{ route('admin.promotions.destroy', $promotion) }}" onsubmit="return confirm('Supprimer ce niveau ?')">
                        @csrf
                        @method('DELETE')
                        <button class="font-semibold text-red-600 hover:underline">Supprimer</button>
                    </form>
                </div>
            </article>
        @empty
            <p class="rounded-2xl border-2 border-dashed border-slate-200 bg-white/60 p-8 text-center text-slate-500">Aucun niveau.</p>
        @endforelse
    </div>

    <div class="hidden overflow-x-auto rounded-2xl border bg-white shadow-card md:block">
        <table class="min-w-full text-sm">
            <thead class="bg-indigo-50/60 text-left text-xs font-bold uppercase tracking-wider text-indigo-900/70">
                <tr>
                    <th class="px-4 py-3">Nom</th>
                    <th class="px-4 py-3">Niveau</th>
                    <th class="px-4 py-3">Cours</th>
                    <th class="px-4 py-3">Utilisateurs</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($promotions as $promotion)
                    <tr class="border-t transition-colors hover:bg-slate-50/70">
                        <td class="px-4 py-3 font-medium">{{ $promotion->name }}</td>
                        <td class="px-4 py-3">{{ $promotion->level }}</td>
                        <td class="px-4 py-3">{{ $promotion->courses_count }}</td>
                        <td class="px-4 py-3">{{ $promotion->users_count }}</td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('admin.promotions.edit', $promotion) }}" class="font-semibold text-indigo-700 hover:underline">Modifier</a>
                            <form method="POST" action="{{ route('admin.promotions.destroy', $promotion) }}" class="ml-3 inline"
                                  onsubmit="return confirm('Supprimer ce niveau ?')">
                                @csrf
                                @method('DELETE')
                                <button class="font-semibold text-red-600 hover:underline">Supprimer</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">Aucun niveau.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.admin>
