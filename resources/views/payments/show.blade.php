<x-layouts.app title="Frais de maintenance">
    <div class="mx-auto w-full max-w-3xl">
        <x-page-header title="Frais de maintenance"
                       :subtitle="$status['required'] ? $status['amount'].' '.$periodLabel.', payables par Mobile Money.' : 'Aucun frais n’est demandé pour le moment.'" />

        @if ($status['required'])
            {{-- Situation de la période en cours --}}
            @php
                $tone = match ($status['state']) {
                    'paid' => 'border-emerald-200 bg-emerald-50 text-emerald-900',
                    'pending' => 'border-sky-200 bg-sky-50 text-sky-900',
                    'overdue' => 'border-red-200 bg-red-50 text-red-900',
                    default => 'border-amber-200 bg-amber-50 text-amber-900',
                };
                $title = match ($status['state']) {
                    'paid' => '✓ Vous êtes à jour',
                    'pending' => 'Paiement en cours de vérification',
                    'overdue' => 'Accès aux cours suspendu',
                    default => 'Paiement à effectuer',
                };
            @endphp
            <section class="mb-6 rounded-2xl border p-5 sm:p-6 {{ $tone }}" role="status">
                <h2 class="text-lg font-extrabold">{{ $title }}</h2>
                <p class="mt-1">
                    Période : <strong>{{ $status['period_label'] }}</strong> · Montant : <strong>{{ $status['amount'] }}</strong>
                </p>
                @if ($status['message'])
                    <p class="mt-2 text-sm">{{ $status['message'] }}</p>
                @endif
                @if ($status['state'] === 'due' && $status['days_left'] !== null)
                    <p class="mt-2 text-sm font-semibold">
                        {{ $status['days_left'] === 0 ? 'Dernier jour pour payer.' : 'Il vous reste '.$status['days_left'].' jour(s).' }}
                    </p>
                @endif
            </section>

            {{-- Étape 1 : envoyer l'argent --}}
            <section class="mb-6 rounded-2xl border bg-white p-5 sm:p-6">
                <h2 class="mb-1 font-bold text-indigo-950">1. Envoyez {{ $status['amount'] }} à l’un de ces numéros</h2>
                <p class="mb-4 text-sm text-slate-600">Depuis votre téléphone, par le menu Mobile Money de votre opérateur. Gardez le SMS de confirmation : il contient la référence de la transaction.</p>

                <ul class="grid gap-3 sm:grid-cols-2">
                    @foreach ($accounts as $account)
                        <li class="rounded-xl border border-indigo-100 bg-indigo-50/60 p-4">
                            <p class="text-xs font-semibold uppercase tracking-wide text-indigo-700">{{ $account['operator'] }}</p>
                            <p class="mt-1 flex flex-wrap items-center gap-2">
                                <span class="text-xl font-extrabold tabular-nums text-indigo-950" data-number>{{ $account['number'] }}</span>
                                <button type="button" data-copy="{{ $account['number'] }}"
                                        class="min-h-9 rounded-lg border border-indigo-200 bg-white px-3 text-xs font-semibold text-indigo-700 hover:bg-indigo-50">Copier</button>
                            </p>
                            @if ($account['name'] !== '')
                                <p class="mt-1 text-sm text-slate-600">Au nom de : {{ $account['name'] }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>

                @if ($instructions !== '')
                    <div class="mt-4 whitespace-pre-line rounded-xl bg-slate-50 p-4 text-sm text-slate-700">{{ $instructions }}</div>
                @endif
            </section>

            {{-- Étape 2 : déclarer le paiement --}}
            <section class="mb-6 rounded-2xl border bg-white p-5 sm:p-6">
                <h2 class="mb-1 font-bold text-indigo-950">2. Déclarez votre paiement</h2>
                @if ($status['can_declare'])
                    <p class="mb-4 text-sm text-slate-600">
                        {{ $status['state'] === 'paid' ? 'Vous pouvez payer dès maintenant la période suivante.' : 'L’administration vérifie la transaction puis valide votre paiement. Vous gardez l’accès à vos cours en attendant.' }}
                    </p>
                    <form method="POST" action="{{ route('payments.store') }}" class="grid gap-4 sm:grid-cols-2">
                        @csrf
                        <div class="sm:col-span-2">
                            <label for="operator" class="mb-1.5 block text-sm font-semibold text-slate-700">Numéro auquel vous avez envoyé l’argent</label>
                            <select id="operator" name="operator" required class="min-h-11 w-full rounded-xl border px-3.5 py-2.5">
                                @foreach ($accounts as $account)
                                    <option value="{{ $account['operator'] }}" @selected(old('operator') === $account['operator'])>{{ $account['operator'] }} — {{ $account['number'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="payer_phone" class="mb-1.5 block text-sm font-semibold text-slate-700">Votre numéro (celui qui a payé)</label>
                            <input id="payer_phone" name="payer_phone" type="tel" inputmode="tel" autocomplete="tel" required maxlength="20"
                                   value="{{ old('payer_phone') }}" placeholder="Ex. : 0812345678"
                                   class="min-h-11 w-full rounded-xl border px-3.5 py-2.5">
                        </div>
                        <div>
                            <label for="reference" class="mb-1.5 block text-sm font-semibold text-slate-700">Référence de la transaction</label>
                            <input id="reference" name="reference" required maxlength="100" autocapitalize="characters"
                                   value="{{ old('reference') }}" placeholder="Code reçu par SMS"
                                   class="min-h-11 w-full rounded-xl border px-3.5 py-2.5">
                        </div>

                        @if ($errors->any())
                            <ul class="list-disc rounded-xl border border-red-200 bg-red-50 py-3 pe-3 ps-8 text-sm text-red-700 sm:col-span-2">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        @endif

                        <div class="sm:col-span-2">
                            <button class="min-h-12 w-full rounded-xl bg-indigo-700 px-6 py-3 font-semibold text-white shadow-lift hover:bg-indigo-800 sm:w-auto">
                                Envoyer ma déclaration
                            </button>
                        </div>
                    </form>
                @else
                    <p class="text-sm text-slate-600">Un paiement est déjà enregistré pour cette période. Vous pourrez déclarer le prochain paiement ici.</p>
                @endif
            </section>
        @endif

        {{-- Historique --}}
        @if ($payments->isNotEmpty())
            <h2 class="mb-3 font-bold text-indigo-950">Mes paiements</h2>
            <ul class="space-y-3">
                @foreach ($payments as $payment)
                    <li class="rounded-2xl border bg-white p-4 text-sm">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <p class="font-semibold text-slate-900">{{ ucfirst($payment->periodLabel()) }} · {{ $payment->formattedAmount() }}</p>
                            <span @class([
                                'shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold',
                                'bg-emerald-50 text-emerald-700' => $payment->status === 'approved',
                                'bg-red-50 text-red-700' => $payment->status === 'rejected',
                                'bg-sky-50 text-sky-700' => $payment->status === 'pending',
                            ])>{{ $payment->statusLabel() }}</span>
                        </div>
                        <p class="mt-1 text-slate-500">{{ $payment->operator }} · Réf. {{ $payment->reference }} · déclaré le {{ $payment->created_at->format('d/m/Y') }}</p>
                        @if ($payment->review_note)
                            <p class="mt-1 text-red-700">Message de l’administration : {{ $payment->review_note }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    <script>
        document.querySelectorAll('[data-copy]').forEach((button) => button.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(button.dataset.copy);
                button.textContent = 'Copié ✓';
                setTimeout(() => { button.textContent = 'Copier'; }, 2000);
            } catch {
                // Presse-papiers indisponible : le numéro reste affiché et sélectionnable.
            }
        }));
    </script>
</x-layouts.app>
