<?php

namespace App\Services;

use App\Models\MaintenancePayment;
use App\Models\User;
use App\Support\PlatformSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Frais de maintenance payés par Mobile Money.
 *
 * - Le super administrateur fixe le montant, la fréquence (mois, trimestre…), QUAND payer (avant le jour X
 *   du premier mois de chaque période, cycle commençant au mois Y) et les numéros qui reçoivent l'argent ;
 *   les frais ne s'appliquent que s'il les a ACTIVÉS.
 * - Ex. trimestriel à partir d'octobre, avant le 10 : oct.–déc. (payer avant le 10 oct.), janv.–mars…
 * - L'étudiant envoie l'argent puis déclare la référence de la transaction ; un paiement en attente de
 *   validation lui laisse l'accès (il ne pâtit pas d'une validation tardive).
 * - Sans paiement validé ni déclaré pour la période en cours, l'accès aux cours est bloqué après la date
 *   limite. Un étudiant inscrit en cours de période dispose en plus du délai « nouveaux inscrits ».
 */
class MaintenanceFeeService
{
    public function __construct(private readonly PlatformSettings $settings) {}

    public function enabled(): bool
    {
        return $this->settings->bool('fees_enabled') && $this->settings->int('fee_amount') > 0;
    }

    public function appliesTo(?User $user): bool
    {
        return $user !== null && $user->isStudent() && $this->enabled();
    }

    /**
     * @return array{0: Carbon, 1: Carbon} début et fin (inclus) de la période contenant $date
     */
    public function periodFor(Carbon $date): array
    {
        $months = $this->settings->feePeriodMonths();
        // Mois comptés depuis l'an 0, décalés pour que le cycle commence au mois choisi.
        $anchor = $this->settings->feeStartMonth() - 1;
        $index = $date->year * 12 + ($date->month - 1) - $anchor;
        $first = intdiv($index, $months) * $months + $anchor;
        $start = Carbon::create(intdiv($first, 12), $first % 12 + 1, 1)->startOfDay();

        return [$start, $start->copy()->addMonthsNoOverflow($months)->subDay()->endOfDay()];
    }

    public function isBlocked(?User $user): bool
    {
        return $this->appliesTo($user) && $this->status($user)['blocked'];
    }

    /**
     * Situation de l'étudiant pour la période en cours.
     *
     * @return array{
     *     required: bool, state: string, blocked: bool, amount: string, period_label: string,
     *     period_start: ?Carbon, period_end: ?Carbon, deadline: ?Carbon, days_left: ?int,
     *     next_period_start: ?Carbon, can_declare: bool, message: ?string
     * }
     */
    public function status(User $user, ?Carbon $today = null): array
    {
        $today ??= Carbon::today();

        if (! $this->appliesTo($user)) {
            return [
                'required' => false, 'state' => 'not_required', 'blocked' => false, 'amount' => $this->settings->formattedFee(),
                'period_label' => '', 'period_start' => null, 'period_end' => null, 'deadline' => null, 'days_left' => null,
                'next_period_start' => null, 'can_declare' => false, 'message' => null,
            ];
        }

        [$start, $end] = $this->periodFor($today);
        $payments = MaintenancePayment::query()
            ->where('user_id', $user->id)
            ->whereIn('status', [MaintenancePayment::APPROVED, MaintenancePayment::PENDING])
            ->whereDate('period_end', '>=', $start->toDateString())
            ->get();

        $covers = fn (MaintenancePayment $p, Carbon $day): bool => $p->period_start->lte($day) && $p->period_end->gte($day->copy()->startOfDay());
        $current = $payments->filter(fn (MaintenancePayment $p): bool => $covers($p, $today));
        $paidNow = $current->contains('status', MaintenancePayment::APPROVED);
        $pendingNow = $current->contains('status', MaintenancePayment::PENDING);

        $deadline = $this->deadlineFor($start, $user);
        $daysLeft = (int) max(0, $today->copy()->startOfDay()->diffInDays($deadline->copy()->startOfDay(), false));

        // Période suivante déjà réglée (paiement anticipé) ?
        $nextStart = $end->copy()->addDay()->startOfDay();
        $nextCovered = $payments->contains(fn (MaintenancePayment $p): bool => $covers($p, $nextStart));

        $state = match (true) {
            $paidNow => 'paid',
            $pendingNow => 'pending',
            $today->gt($deadline) => 'overdue',
            default => 'due',
        };

        $periodLabel = $this->periodLabel($start, $end);
        $amount = $this->settings->formattedFee();
        $message = match ($state) {
            'paid' => null,
            'pending' => 'Votre paiement des frais de maintenance ('.$periodLabel.') est en attente de validation.',
            'overdue' => 'Accès aux cours suspendu : payez les frais de maintenance de '.$amount.' ('.$periodLabel.') pour le rétablir.',
            default => 'Frais de maintenance de '.$amount.' ('.$periodLabel.') à payer avant le '
                .$deadline->locale('fr')->translatedFormat('j F Y').'.',
        };

        return [
            'required' => true,
            'state' => $state,
            'blocked' => $state === 'overdue',
            'amount' => $amount,
            'period_label' => $periodLabel,
            'period_start' => $start,
            'period_end' => $end,
            'deadline' => $deadline,
            'days_left' => $state === 'due' ? $daysLeft : null,
            'next_period_start' => $nextStart,
            // Une déclaration à la fois : la période en cours, ou la suivante si celle-ci est déjà réglée.
            'can_declare' => ! $pendingNow && ! ($paidNow && $nextCovered),
            'message' => $message,
        ];
    }

    /**
     * Date limite de paiement d'une période : jour choisi du premier mois ; pour un étudiant inscrit
     * en cours de période, pas avant la fin du délai accordé aux nouveaux inscrits.
     */
    public function deadlineFor(Carbon $periodStart, ?User $user = null): Carbon
    {
        $deadline = $periodStart->copy()->day($this->settings->feeDueDay())->endOfDay();

        if ($user?->created_at && $user->created_at->gt($periodStart)) {
            $forNewcomer = $user->created_at->copy()->addDays(max(0, $this->settings->int('fee_grace_days')))->endOfDay();
            $deadline = $deadline->max($forNewcomer);
        }

        return $deadline;
    }

    /**
     * Prochaines échéances (aperçu pour le super administrateur).
     *
     * @return list<array{period: string, deadline: Carbon}>
     */
    public function upcomingDeadlines(int $count = 3, ?Carbon $from = null): array
    {
        [$start] = $this->periodFor($from ?? Carbon::today());
        $months = $this->settings->feePeriodMonths();
        $list = [];

        for ($i = 0; $i < $count; $i++) {
            [$s, $e] = $this->periodFor($start->copy()->addMonthsNoOverflow($i * $months));
            $list[] = ['period' => $this->periodLabel($s, $e), 'deadline' => $this->deadlineFor($s)];
        }

        return $list;
    }

    public function periodLabel(Carbon $start, Carbon $end): string
    {
        $s = $start->copy()->locale('fr');
        $e = $end->copy()->locale('fr');

        return $s->isSameMonth($e) ? $s->translatedFormat('F Y') : $s->translatedFormat('F Y').' – '.$e->translatedFormat('F Y');
    }

    /**
     * Déclaration d'un paiement par l'étudiant (après l'envoi de l'argent par Mobile Money).
     *
     * @param  array{operator: string, payer_phone: string, reference: string}  $data
     *
     * @throws ValidationException
     */
    public function declare(User $user, array $data, ?Carbon $today = null): MaintenancePayment
    {
        $status = $this->status($user, $today);
        if (! $status['required']) {
            throw ValidationException::withMessages(['reference' => 'Aucun frais de maintenance n’est demandé pour le moment.']);
        }
        if (! $status['can_declare']) {
            throw ValidationException::withMessages(['reference' => 'Un paiement est déjà enregistré pour cette période.']);
        }

        $reference = mb_strtoupper(preg_replace('/\s+/', '', $data['reference']));
        $alreadyUsed = MaintenancePayment::query()
            ->whereIn('status', [MaintenancePayment::PENDING, MaintenancePayment::APPROVED])
            ->where('reference', $reference)
            ->exists();
        if ($alreadyUsed) {
            throw ValidationException::withMessages(['reference' => 'Cette référence de transaction a déjà été déclarée.']);
        }

        // Période en cours, ou la suivante si la période en cours est déjà validée.
        $start = $status['state'] === 'paid' ? $status['next_period_start'] : $status['period_start'];
        [$start, $end] = $this->periodFor($start);
        $account = collect($this->settings->mobileMoneyAccounts())->firstWhere('operator', $data['operator']);

        return MaintenancePayment::query()->create([
            'user_id' => $user->id,
            'payer_name' => $user->name,
            'period_start' => $start->toDateString(),
            'period_end' => $end->toDateString(),
            'amount' => $this->settings->int('fee_amount'),
            'currency' => $this->settings->string('fee_currency') ?: 'FC',
            'operator' => $data['operator'],
            'receiving_number' => $account['number'] ?? null,
            'payer_phone' => trim($data['payer_phone']),
            'reference' => $reference,
            'status' => MaintenancePayment::PENDING,
        ]);
    }

    public function approve(MaintenancePayment $payment, User $reviewer): void
    {
        $this->review($payment, $reviewer, MaintenancePayment::APPROVED, null);
    }

    public function reject(MaintenancePayment $payment, User $reviewer, ?string $note): void
    {
        $this->review($payment, $reviewer, MaintenancePayment::REJECTED, $note);
    }

    private function review(MaintenancePayment $payment, User $reviewer, string $status, ?string $note): void
    {
        DB::transaction(function () use ($payment, $reviewer, $status, $note): void {
            $locked = MaintenancePayment::query()->lockForUpdate()->findOrFail($payment->id);
            if (! $locked->isPending()) {
                throw ValidationException::withMessages(['payment' => 'Ce paiement a déjà été traité.']);
            }

            $locked->update([
                'status' => $status,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            ]);
        });
    }
}
