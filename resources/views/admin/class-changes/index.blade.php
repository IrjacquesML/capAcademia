<x-layouts.admin title="Changements de classe">
    <x-admin-subnav :items="[
        ['label' => 'Comptes', 'route' => 'admin.users.index', 'active' => 'admin.users.*'],
        ['label' => 'Changements de classe', 'route' => 'admin.class-changes.index', 'active' => 'admin.class-changes.*',
         'badge' => \App\Models\ClassChangeRequest::pendingCountFor(auth()->user())],
    ]" />
    <div class="mb-6">
        <h1 class="text-2xl font-extrabold sm:text-3xl">Changements de classe</h1>
        <p class="mt-1 text-sm text-slate-600">
            Demandes des étudiants pour changer de faculté, d’option ou de niveau. Une demande acceptée met à jour
            la classe de l’étudiant ; sa progression dans ses anciens cours est conservée.
        </p>
    </div>

    <h2 class="mb-3 font-bold text-indigo-950">En attente ({{ $pending->count() }})</h2>

    <div class="mb-10 space-y-4">
        @forelse ($pending as $request)
            <article class="rounded-2xl border border-amber-200 bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="font-semibold text-slate-900">{{ $request->user->name }}</p>
                        <p class="text-sm text-slate-500">{{ $request->user->email }}</p>
                    </div>
                    <p class="text-xs text-slate-400">Demandé le {{ $request->created_at->format('d/m/Y à H:i') }}</p>
                </div>

                <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                    <div class="rounded-xl bg-slate-50 p-3">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Classe actuelle</dt>
                        <dd class="mt-1 text-slate-800">{{ $request->fromLabel() }}</dd>
                    </div>
                    <div class="rounded-xl bg-indigo-50 p-3">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-indigo-700">Classe demandée</dt>
                        <dd class="mt-1 font-semibold text-indigo-950">{{ $request->targetLabel() }}</dd>
                    </div>
                </dl>

                @if ($request->reason)
                    <p class="mt-3 text-sm text-slate-700"><span class="font-semibold">Motif :</span> {{ $request->reason }}</p>
                @endif

                <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end">
                    <form method="POST" action="{{ route('admin.class-changes.approve', $request) }}" class="sm:shrink-0">
                        @csrf
                        <button class="min-h-11 w-full rounded-xl bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800 sm:w-auto">
                            Accepter
                        </button>
                    </form>
                    <form method="POST" action="{{ route('admin.class-changes.reject', $request) }}" class="flex flex-1 flex-col gap-2 sm:flex-row">
                        @csrf
                        <input name="review_note" maxlength="1000" placeholder="Motif du refus (facultatif, visible par l’étudiant)"
                               class="min-h-11 flex-1 rounded-xl border px-3 py-2 text-sm">
                        <button class="min-h-11 rounded-xl border border-red-300 px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">
                            Refuser
                        </button>
                    </form>
                </div>
            </article>
        @empty
            <p class="rounded-2xl border border-dashed bg-white p-8 text-center text-slate-500">
                Aucune demande en attente.
            </p>
        @endforelse
    </div>

    @if ($recent->isNotEmpty())
        <h2 class="mb-3 font-bold text-indigo-950">Dernières demandes traitées</h2>
        {{-- Mobile : une carte par demande ; tablette et plus : tableau (défilable si l'écran est étroit). --}}
        <ul class="space-y-3 md:hidden">
            @foreach ($recent as $request)
                <li class="rounded-2xl border bg-white p-4 text-sm">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <p class="min-w-0 font-semibold text-slate-900">{{ $request->user->name }}</p>
                        <span @class([
                            'shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold',
                            'bg-emerald-50 text-emerald-700' => $request->status === \App\Models\ClassChangeRequest::APPROVED,
                            'bg-red-50 text-red-700' => $request->status === \App\Models\ClassChangeRequest::REJECTED,
                        ])>{{ $request->statusLabel() }}</span>
                    </div>
                    <p class="mt-1 text-slate-700">{{ $request->targetLabel() }}</p>
                    <p class="mt-2 text-xs text-slate-500">
                        Par {{ $request->reviewer?->name ?? '—' }} · {{ $request->reviewed_at?->format('d/m/Y') }}
                    </p>
                </li>
            @endforeach
        </ul>
        <div class="hidden overflow-x-auto rounded-2xl border bg-white md:block">
            <table class="w-full min-w-[40rem] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Étudiant</th>
                        <th class="px-4 py-3">Classe demandée</th>
                        <th class="px-4 py-3">Décision</th>
                        <th class="px-4 py-3">Par</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @foreach ($recent as $request)
                        <tr>
                            <td class="px-4 py-3 font-medium">{{ $request->user->name }}</td>
                            <td class="px-4 py-3">{{ $request->targetLabel() }}</td>
                            <td class="px-4 py-3">
                                <span @class([
                                    'rounded-full px-2.5 py-1 text-xs font-semibold',
                                    'bg-emerald-50 text-emerald-700' => $request->status === \App\Models\ClassChangeRequest::APPROVED,
                                    'bg-red-50 text-red-700' => $request->status === \App\Models\ClassChangeRequest::REJECTED,
                                ])>{{ $request->statusLabel() }}</span>
                                <span class="ms-1 text-xs text-slate-400">{{ $request->reviewed_at?->format('d/m/Y') }}</span>
                            </td>
                            <td class="px-4 py-3 text-slate-600">{{ $request->reviewer?->name ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-layouts.admin>
