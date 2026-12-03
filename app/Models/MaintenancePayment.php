<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Paiement des frais de maintenance par Mobile Money : l'étudiant envoie l'argent à un numéro de la
 * plateforme puis déclare la référence de la transaction ; le super administrateur valide ou refuse.
 */
class MaintenancePayment extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    protected $fillable = [
        'user_id', 'payer_name', 'period_start', 'period_end', 'amount', 'currency', 'operator',
        'receiving_number', 'payer_phone', 'reference', 'status', 'reviewed_by', 'reviewed_at', 'review_note',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'reviewed_at' => 'datetime',
            'amount' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::PENDING);
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::APPROVED => 'Validé',
            self::REJECTED => 'Refusé',
            default => 'En attente de validation',
        };
    }

    public function periodLabel(): string
    {
        $start = $this->period_start->locale('fr');
        $end = $this->period_end->locale('fr');

        return $start->isSameMonth($end)
            ? $start->translatedFormat('F Y')
            : $start->translatedFormat('F Y').' – '.$end->translatedFormat('F Y');
    }

    public function formattedAmount(): string
    {
        return number_format($this->amount, 0, ',', ' ').' '.$this->currency;
    }
}
