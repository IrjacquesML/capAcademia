<x-layouts.admin title="Paiements des frais de maintenance">
    <x-page-header title="Paiements"
                   subtitle="Vérifiez sur votre téléphone que chaque transaction est bien arrivée (référence et montant), puis validez-la.">
        <x-slot:actions>
            <a href="{{ route('admin.settings.edit') }}#frais" class="inline-flex min-h-11 items-center rounded-xl border border-indigo-200 bg-white px-4 text-sm font-semibold text-indigo-700 hover:bg-indigo-50">Réglages des frais</a>
        </x-slot:actions>
    </x-page-header>

    @unless ($feesEnabled)
        <p class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Les frais de maintenance sont désactivés : les étudiants ne voient aucune demande de paiement.
            Activez-les dans les <a href="{{ route('admin.settings.edit') }}#frais" class="font-semibold underline">paramètres</a>.
        </p>
    @endunless

    <div class="mb-6 grid grid-cols-2 gap-3 sm:max-w-md">
        <div class="rounded-2xl border bg-white p-4">
            <p class="text-2xl font-extrabold tabular-nums text-indigo-950">{{ $pending->count() }}</p>
            <p class="text-xs font-medium text-slate-500 sm:text-sm">À vérifier</p>
        </div>
        <div class="rounded-2xl border bg-white p-4">
            <p class="truncate text-2xl font-extrabold tabular-nums text-emerald-700">{{ $monthTotal }}</p>
            <p class="text-xs font-medium text-slate-500 sm:text-sm">Validés ce mois-ci</p>
        </div>
    </div>

    <h2 class="mb-3 font-bold text-indigo-950">À vérifier</h2>
    <div class="mb-10 space-y-4">
        @forelse ($pending as $payment)
            <article class="rounded-2xl border bg-white p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="font-semibold text-slate-900">{{ $payment->payer_name }}</p>
                        <p class="text-sm text-slate-500">
                            {{ $payment->user?->faculty?->name ?? 'Compte supprimé' }}{{ $payment->user?->promotion ? ' · Niveau '.$payment->user->promotion->name : '' }}
                        </p>
                    </div>
                    <p class="text-xs text-slate-400">Déclaré le {{ $payment->created_at->format('d/m/Y à H:i') }}</p>
                </div>

                <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
                    <div class="rounded-xl bg-indigo-50 p-3">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-indigo-700">Référence</dt>
                        <dd class="mt-1 break-all font-mono font-bold text-indigo-950">{{ $payment->reference }}</dd>
                    </div>
                    <div class="rounded-xl bg-slate-50 p-3">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Montant attendu</dt>
                        <dd class="mt-1 font-semibold text-slate-800">{{ $payment->formattedAmount() }}</dd>
                    </div>
                    <div class="rounded-xl bg-slate-50 p-3">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Envoyé vers</dt>
                        <dd class="mt-1 text-slate-800">{{ $payment->operator }}{{ $payment->receiving_number ? ' · '.$payment->receiving_number : '' }}</dd>
                    </div>
                    <div class="rounded-xl bg-slate-50 p-3">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Depuis · Période</dt>
                        <dd class="mt-1 text-slate-800">{{ $payment->payer_phone }} · {{ $payment->periodLabel() }}</dd>
                    </div>
                </dl>

                <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end">
                    <form method="POST" action="{{ route('admin.payments.approve', $payment) }}" class="sm:shrink-0">
                        @csrf
                        <button class="min-h-11 w-full rounded-xl bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800 sm:w-auto">Valider</button>
                    </form>
                    <form method="POST" action="{{ route('admin.payments.reject', $payment) }}" class="flex flex-1 flex-col gap-2 sm:flex-row"
                          onsubmit="return confirm('Refuser ce paiement ? L’étudiant pourra en déclarer un autre.');">
                        @csrf
                        <label for="note-{{ $payment->id }}" class="sr-only">Motif du refus</label>
                        <input id="note-{{ $payment->id }}" name="review_note" maxlength="1000" placeholder="Motif du refus (visible par l’étudiant)"
                               class="min-h-11 flex-1 rounded-xl border px-3 py-2 text-sm">
                        <button class="min-h-11 rounded-xl border border-red-300 px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">Refuser</button>
                    </form>
                </div>
            </article>
        @empty
            <p class="rounded-2xl border border-dashed bg-white p-8 text-center text-slate-500">Aucun paiement à vérifier.</p>
        @endforelse
    </div>

    <h2 class="mb-3 font-bold text-indigo-950">Historique</h2>
    <form method="GET" class="mb-4 flex flex-col gap-2 sm:flex-row">
        <label for="q" class="sr-only">Rechercher</label>
        <input id="q" name="q" value="{{ $search }}" placeholder="Nom, référence ou téléphone" class="min-h-11 flex-1 rounded-xl border px-3.5 py-2">
        <label for="statut" class="sr-only">Statut</label>
        <select id="statut" name="statut" class="min-h-11 rounded-xl border px-3.5 py-2">
            <option value="">Tous</option>
            <option value="approved" @selected($statusFilter === 'approved')>Validés</option>
            <option value="rejected" @selected($statusFilter === 'rejected')>Refusés</option>
        </select>
        <button class="min-h-11 rounded-xl bg-indigo-700 px-5 text-sm font-semibold text-white hover:bg-indigo-800">Filtrer</button>
    </form>

    @if ($history->isEmpty())
        <p class="rounded-2xl border border-dashed bg-white p-8 text-center text-slate-500">Aucun paiement traité.</p>
    @else
        {{-- Mobile : cartes ; tablette et plus : tableau. --}}
        <ul class="space-y-3 md:hidden">
            @foreach ($history as $payment)
                <li class="rounded-2xl border bg-white p-4 text-sm">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <p class="min-w-0 font-semibold text-slate-900">{{ $payment->payer_name }}</p>
                        <span @class(['shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold',
                            'bg-emerald-50 text-emerald-700' => $payment->status === 'approved',
                            'bg-red-50 text-red-700' => $payment->status === 'rejected'])>{{ $payment->statusLabel() }}</span>
                    </div>
                    <p class="mt-1 text-slate-700">{{ ucfirst($payment->periodLabel()) }} · {{ $payment->formattedAmount() }}</p>
                    <p class="mt-1 break-all text-xs text-slate-500">{{ $payment->operator }} · Réf. {{ $payment->reference }} · {{ $payment->reviewed_at?->format('d/m/Y') }}</p>
                </li>
            @endforeach
        </ul>
        <div class="hidden overflow-x-auto rounded-2xl border bg-white md:block">
            <table class="w-full min-w-[48rem] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Étudiant</th>
                        <th class="px-4 py-3">Période</th>
                        <th class="px-4 py-3">Montant</th>
                        <th class="px-4 py-3">Opérateur · Référence</th>
                        <th class="px-4 py-3">Décision</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @foreach ($history as $payment)
                        <tr>
                            <td class="px-4 py-3 font-medium">{{ $payment->payer_name }}</td>
                            <td class="px-4 py-3">{{ ucfirst($payment->periodLabel()) }}</td>
                            <td class="px-4 py-3 tabular-nums">{{ $payment->formattedAmount() }}</td>
                            <td class="px-4 py-3">{{ $payment->operator }} · <span class="font-mono">{{ $payment->reference }}</span></td>
                            <td class="px-4 py-3">
                                <span @class(['rounded-full px-2.5 py-1 text-xs font-semibold',
                                    'bg-emerald-50 text-emerald-700' => $payment->status === 'approved',
                                    'bg-red-50 text-red-700' => $payment->status === 'rejected'])>{{ $payment->statusLabel() }}</span>
                                <span class="ms-1 text-xs text-slate-400">{{ $payment->reviewed_at?->format('d/m/Y') }} · {{ $payment->reviewer?->name ?? '—' }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $history->links() }}</div>
    @endif
</x-layouts.admin>
