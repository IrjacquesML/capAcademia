<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

class Course extends Model
{
    use HasFactory;

    protected $fillable = [
        'faculty_id',
        'option_id',
        'promotion_id',
        'title',
        'slug',
        'description',
        'is_published',
        'layout',
        'ai_status',
        'ai_error',
        'ai_progress_done',
        'ai_progress_total',
        'ai_progress_label',
        'ai_plan',
    ];

    /** Le cours se lit d'un seul tenant, en entier, suivi de l'interrogation générale et de l'examen. */
    public const LAYOUT_DOCUMENT = 'document';

    /** Valeurs par défaut d'un nouveau cours. */
    protected $attributes = ['layout' => self::LAYOUT_DOCUMENT];

    public const AI_GENERATING = 'generating';

    public const AI_READY = 'ready';

    public const AI_FAILED = 'failed';

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'ai_progress_done' => 'integer',
            'ai_progress_total' => 'integer',
            'ai_plan' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Course $course): void {
            $course->assertOptionBelongsToFaculty();
        });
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

    public function chapters(): HasMany
    {
        return $this->hasMany(Chapter::class)->orderBy('position');
    }

    /**
     * Tout cours s'affiche en entier (le mode « chapitre par chapitre » n'existe plus).
     */
    public function isDocument(): bool
    {
        return true;
    }

    /**
     * Évaluations de fin de cours (interrogation générale, examen final), dans leur ordre de passage.
     */
    public function finalChapters(): HasMany
    {
        return $this->hasMany(Chapter::class)->where('is_final', true)->orderBy('position');
    }

    /**
     * Parties du cours (facultatives) : chacune regroupe des chapitres consécutifs.
     */
    public function sections(): HasMany
    {
        return $this->hasMany(CourseSection::class)->orderBy('position');
    }

    /**
     * Chapitres regroupés par partie, dans l'ordre de lecture (chapters.position).
     * Les chapitres consécutifs d'une même partie forment un groupe ; un chapitre sans partie
     * forme un groupe dont « section » vaut null. Une partie sans chapitre (encore vide) est
     * ajoutée à la fin, pour que l'administrateur la voie.
     *
     * @param  iterable<Chapter>|null  $chapters  chapitres à grouper (par défaut : tous, déjà chargés)
     * @return list<array{section: ?CourseSection, chapters: list<Chapter>}>
     */
    public function chapterGroups(?iterable $chapters = null, bool $withEmptySections = false): array
    {
        $sections = $this->sections->keyBy('id');
        $groups = [];
        $used = [];

        foreach ($chapters ?? $this->chapters as $chapter) {
            $section = $chapter->section_id !== null ? $sections->get($chapter->section_id) : null;
            $last = array_key_last($groups);

            if ($last === null || $groups[$last]['section']?->id !== $section?->id) {
                $groups[] = ['section' => $section, 'chapters' => []];
                $last = array_key_last($groups);
            }

            $groups[$last]['chapters'][] = $chapter;
            if ($section !== null) {
                $used[$section->id] = true;
            }
        }

        if ($withEmptySections) {
            foreach ($sections as $section) {
                if (! isset($used[$section->id])) {
                    $groups[] = ['section' => $section, 'chapters' => []];
                }
            }
        }

        return $groups;
    }

    public function isAiGenerating(): bool
    {
        return $this->ai_status === self::AI_GENERATING;
    }

    /**
     * Pourcentage d'avancement de la rédaction IA (0 à 100).
     */
    public function aiProgressPercent(): int
    {
        if ($this->ai_status === self::AI_READY) {
            return 100;
        }

        if ($this->ai_progress_total <= 0) {
            return 0;
        }

        return (int) min(100, floor(($this->ai_progress_done / $this->ai_progress_total) * 100));
    }

    /**
     * État de la rédaction IA, pour l'affichage et le suivi en direct.
     *
     * @return array{status: ?string, percent: int, done: int, total: int, label: ?string, chapters: int, error: ?string}
     */
    public function aiProgress(): array
    {
        return [
            'status' => $this->ai_status,
            'percent' => $this->aiProgressPercent(),
            'done' => (int) $this->ai_progress_done,
            'total' => (int) $this->ai_progress_total,
            'label' => $this->ai_progress_label,
            'chapters' => $this->chapters()->count(),
            'error' => $this->ai_error,
        ];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    /**
     * Isolation académique : un étudiant ne voit que les cours de SON triplet.
     * Ne jamais lister Course::all() dans un contrôleur étudiant.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        if ($user->isAdmin()) {
            return $user->faculty_id
                ? $query->where('faculty_id', $user->faculty_id)
                : $query;
        }

        if ($user->isTeacher()) {
            return $query->where('faculty_id', $user->faculty_id);
        }

        return $query
            ->published()
            ->forStudent($user);
    }

    /**
     * Fail-closed : sans faculté/option/promotion, le résultat est vide (jamais « tous les cours »).
     */
    public function scopeForStudent(Builder $query, User $user): Builder
    {
        if (! $user->hasCompleteAcademicContext()) {
            return $query->whereRaw('0 = 1');
        }

        return $query
            ->where('faculty_id', $user->faculty_id)
            ->where('option_id', $user->option_id)
            ->where('promotion_id', $user->promotion_id);
    }

    private function assertOptionBelongsToFaculty(): void
    {
        $optionFacultyId = Option::query()->whereKey($this->option_id)->value('faculty_id');

        if ((int) $optionFacultyId !== (int) $this->faculty_id) {
            throw new InvalidArgumentException(
                'Incohérence académique : l\'option du cours n\'appartient pas à la faculté indiquée.'
            );
        }
    }
}
