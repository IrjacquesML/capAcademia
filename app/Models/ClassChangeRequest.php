<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Demande d'un étudiant pour changer de classe (faculté + option + niveau).
 * Le changement n'est appliqué au compte qu'après validation par un administrateur.
 */
class ClassChangeRequest extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    protected $fillable = [
        'user_id',
        'from_faculty_id',
        'from_option_id',
        'from_promotion_id',
        'faculty_id',
        'option_id',
        'promotion_id',
        'reason',
        'status',
        'reviewed_by',
        'reviewed_at',
        'review_note',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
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

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    public function option(): BelongsTo
    {
        return $this->belongsTo(Option::class);
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    public function fromFaculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class, 'from_faculty_id');
    }

    public function fromOption(): BelongsTo
    {
        return $this->belongsTo(Option::class, 'from_option_id');
    }

    public function fromPromotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class, 'from_promotion_id');
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::PENDING => 'En attente',
            self::APPROVED => 'Acceptée',
            self::REJECTED => 'Refusée',
            self::CANCELLED => 'Annulée',
            default => $this->status,
        };
    }

    public function targetLabel(): string
    {
        return $this->classLabel($this->faculty, $this->option, $this->promotion);
    }

    public function fromLabel(): string
    {
        return $this->classLabel($this->fromFaculty, $this->fromOption, $this->fromPromotion);
    }

    /**
     * Demandes qu'un administrateur peut traiter : celles des étudiants qu'il gère.
     */
    public function scopeReviewableBy(Builder $query, User $admin): Builder
    {
        return $query->whereHas('user', fn (Builder $users) => $users->manageableBy($admin));
    }

    /**
     * Nombre de demandes en attente qu'un administrateur peut traiter (calculé une fois par requête HTTP).
     */
    public static function pendingCountFor(?User $admin): int
    {
        if ($admin === null || ! $admin->isPrivileged()) {
            return 0;
        }

        return once(fn (): int => self::query()
            ->reviewableBy($admin)
            ->where('status', self::PENDING)
            ->count());
    }

    private function classLabel(?Faculty $faculty, ?Option $option, ?Promotion $promotion): string
    {
        $parts = array_filter([
            $faculty?->name,
            $option?->name,
            $promotion ? 'Niveau '.$promotion->name : null,
        ]);

        return $parts === [] ? '—' : implode(' · ', $parts);
    }
}
