<x-layouts.admin title="Options">
    <x-admin-subnav :items="[
        ['label' => 'Facultés', 'route' => 'admin.faculties.index', 'active' => 'admin.faculties.*'],
        ['label' => 'Options', 'route' => 'admin.options.index', 'active' => 'admin.options.*'],
        ['label' => 'Niveaux', 'route' => 'admin.promotions.index', 'active' => 'admin.promotions.*'],
    ]" />
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <h1 class="text-2xl font-extrabold sm:text-3xl">Options</h1>
        <a href="{{ route('admin.options.create') }}" class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl bg-indigo-700 px-4 py-2 text-sm font-semibold text-white shadow-lift hover:bg-indigo-800">Nouvelle option</a>
    </div>

    <div class="space-y-3 md:hidden">
        @forelse ($options as $option)
            <article class="rounded-2xl border bg-white p-4">
                <p class="font-medium">{{ $option->name }}</p>
                <p class="text-sm text-slate-500">{{ $option->faculty->name }} · {{ $option->courses_count }} cours</p>
                <div class="mt-3 flex gap-4 text-sm">
                    <a href="{{ route('admin.options.edit', $option) }}" class="font-semibold text-indigo-700 hover:underline">Modifier</a>
                    <form method="POST" action="{{ route('admin.options.destroy', $option) }}" onsubmit="return confirm('Supprimer cette option ?')">
                        @csrf
                        @method('DELETE')
                        <button class="font-semibold text-red-600 hover:underline">Supprimer</button>
                    </form>
                </div>
            </article>
        @empty
            <p class="rounded-2xl border-2 border-dashed border-slate-200 bg-white/60 p-8 text-center text-slate-500">Aucune option.</p>
        @endforelse
    </div>

    <div class="hidden overflow-x-auto rounded-2xl border bg-white shadow-card md:block">
        <table class="min-w-full text-sm">
            <thead class="bg-indigo-50/60 text-left text-xs font-bold uppercase tracking-wider text-indigo-900/70">
                <tr>
                    <th class="px-4 py-3">Nom</th>
                    <th class="px-4 py-3">Faculté</th>
                    <th class="px-4 py-3">Cours</th>
                    <th class="px-4 py-3">Utilisateurs</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($options as $option)
                    <tr class="border-t transition-colors hover:bg-slate-50/70">
                        <td class="px-4 py-3 font-medium">{{ $option->name }}</td>
                        <td class="px-4 py-3">{{ $option->faculty->name }}</td>
                        <td class="px-4 py-3">{{ $option->courses_count }}</td>
                        <td class="px-4 py-3">{{ $option->users_count }}</td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('admin.options.edit', $option) }}" class="font-semibold text-indigo-700 hover:underline">Modifier</a>
                            <form method="POST" action="{{ route('admin.options.destroy', $option) }}" class="ml-3 inline"
                                  onsubmit="return confirm('Supprimer cette option ?')">
                                @csrf
                                @method('DELETE')
                                <button class="font-semibold text-red-600 hover:underline">Supprimer</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">Aucune option.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.admin>
