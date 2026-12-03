<x-layouts.admin title="Utilisateurs">
    <x-admin-subnav :items="[
        ['label' => 'Comptes', 'route' => 'admin.users.index', 'active' => 'admin.users.*'],
        ['label' => 'Changements de classe', 'route' => 'admin.class-changes.index', 'active' => 'admin.class-changes.*',
         'badge' => \App\Models\ClassChangeRequest::pendingCountFor(auth()->user())],
    ]" />
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <h1 class="text-2xl font-extrabold sm:text-3xl">Utilisateurs</h1>
        <a href="{{ route('admin.users.create') }}" class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl bg-indigo-700 px-4 py-2 text-sm font-semibold text-white shadow-lift hover:bg-indigo-800">Nouvel utilisateur</a>
    </div>

    <div class="space-y-3 md:hidden">
        @forelse ($users as $user)
            <article class="rounded-2xl border bg-white p-4">
                <p class="font-medium">{{ $user->name }}</p>
                <p class="text-sm text-slate-600">{{ $user->email }}</p>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $user->roleLabel() }}
                    · {{ $user->faculty?->name ?? 'Toutes facultés' }}
                </p>
                <div class="mt-3 flex flex-wrap gap-4 text-sm">
                    <a href="{{ route('admin.users.audit', $user) }}" class="font-semibold text-indigo-700 hover:underline">Audit</a>
                    <a href="{{ route('admin.users.edit', $user) }}" class="font-semibold text-indigo-700 hover:underline">Modifier</a>
                    @if (! $user->is(auth()->user()))
                        <form method="POST" action="{{ route('admin.users.destroy', $user) }}"
                              onsubmit="return confirm('Supprimer cet utilisateur ?')">
                            @csrf
                            @method('DELETE')
                            <button class="font-semibold text-red-600 hover:underline">Supprimer</button>
                        </form>
                    @endif
                </div>
            </article>
        @empty
            <p class="rounded-2xl border-2 border-dashed border-slate-200 bg-white/60 p-8 text-center text-slate-500">Aucun utilisateur.</p>
        @endforelse
    </div>

    <div class="hidden overflow-x-auto rounded-2xl border bg-white shadow-card md:block">
        <table class="min-w-full text-sm">
            <thead class="bg-indigo-50/60 text-left text-xs font-bold uppercase tracking-wider text-indigo-900/70">
                <tr>
                    <th class="px-4 py-3">Nom</th>
                    <th class="px-4 py-3">E-mail</th>
                    <th class="px-4 py-3">Rôle</th>
                    <th class="px-4 py-3">Affectation</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($users as $user)
                    <tr class="border-t transition-colors hover:bg-slate-50/70">
                        <td class="px-4 py-3 font-medium">{{ $user->name }}</td>
                        <td class="px-4 py-3">{{ $user->email }}</td>
                        <td class="px-4 py-3">{{ $user->roleLabel() }}</td>
                        <td class="px-4 py-3 text-slate-600">
                            {{ $user->faculty?->name ?? 'Toutes facultés' }}
                            @if ($user->option) · {{ $user->option->name }} @endif
                            @if ($user->promotion) · Niveau {{ $user->promotion->name }} @endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <a href="{{ route('admin.users.audit', $user) }}" class="font-semibold text-indigo-700 hover:underline">Audit</a>
                            <a href="{{ route('admin.users.edit', $user) }}" class="ml-3 text-indigo-700">Modifier</a>
                            @if (! $user->is(auth()->user()))
                                <form method="POST" action="{{ route('admin.users.destroy', $user) }}" class="ml-3 inline"
                                      onsubmit="return confirm('Supprimer cet utilisateur ?')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="font-semibold text-red-600 hover:underline">Supprimer</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">Aucun utilisateur.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $users->links() }}</div>
</x-layouts.admin>
