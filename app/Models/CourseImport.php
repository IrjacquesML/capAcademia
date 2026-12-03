<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Import de cours asynchrone (voir App\Jobs\ImportCourseJob).
 */
class CourseImport extends Model
{
    public const PENDING = 'pending';

    public const PROCESSING = 'processing';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    /** Formats traités en file d'attente (le .docx garde son aperçu interactif). */
    public const FORMATS = ['csv', 'txt', 'xlsx', 'json', 'pdf'];

    protected $fillable = [
        'uuid',
        'user_id',
        'faculty_id',
        'option_id',
        'promotion_id',
        'course_id',
        'format',
        'original_name',
        'stored_path',
        'title',
        'publish',
        'auto_assessments',
        'status',
        'chapters_count',
        'questions_count',
        'rows_rejected',
        'report',
        'error',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'publish' => 'boolean',
            'auto_assessments' => 'boolean',
            'chapters_count' => 'integer',
            'questions_count' => 'integer',
            'rows_rejected' => 'integer',
            'report' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (CourseImport $import): void {
            $import->uuid ??= (string) Str::uuid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::COMPLETED, self::FAILED], true);
    }

    /**
     * Seul l'auteur de l'import (ou un super administrateur) suit son avancement.
     */
    public function isVisibleTo(User $user): bool
    {
        return (int) $this->user_id === (int) $user->id || $user->isSuperAdmin();
    }

    /**
     * Charge utile JSON du point de suivi, lue par la page de progression.
     *
     * @return array<string, mixed>
     */
    public function toStatusPayload(): array
    {
        return [
            'id' => $this->uuid,
            'status' => $this->status,
            'original_name' => $this->original_name,
            'chapters' => $this->chapters_count,
            'questions' => $this->questions_count,
            'rows_rejected' => $this->rows_rejected,
            'report' => array_values($this->report ?? []),
            'error' => $this->error,
            'course_url' => $this->course_id !== null ? route('admin.courses.show', $this->course_id) : null,
            'started_at' => $this->started_at?->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(),
            // Toujours en attente après 2 min : le worker de file d'attente ne tourne probablement pas.
            'stalled' => $this->status === self::PENDING && $this->created_at?->lt(now()->subMinutes(2)),
        ];
    }
}
