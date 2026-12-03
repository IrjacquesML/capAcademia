<?php

namespace App\Models;

use App\Support\HtmlSanitizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Chapter extends Model
{
    use HasFactory;

    protected $fillable = [
        'course_id',
        'section_id',
        'is_final',
        'final_type',
        'title',
        'slug',
        'content',
        'position',
        'is_published',
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'is_final' => 'boolean',
            'position' => 'integer',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(CourseSection::class, 'section_id');
    }

    public function renderedHtml(): string
    {
        return $this->readable()['html'];
    }

    /**
     * Contenu prêt à lire (voir ReadableHtml) et ses intertitres, pour le sommaire « Dans ce chapitre ».
     * Ancres préfixées par le chapitre : plusieurs chapitres peuvent être affichés sur la même page.
     *
     * @return array{html: string, headings: list<array{id: string, level: int, text: string}>}
     */
    public function readable(): array
    {
        return $this->readableCache ??= app(HtmlSanitizer::class)->readable((string) $this->content, 'c'.$this->id);
    }

    /** @var array{html: string, headings: list<array{id: string, level: int, text: string}>}|null */
    private ?array $readableCache = null;

    /**
     * Relation au pluriel requise par le scoped route binding Laravel ({quiz}).
     * La contrainte unique chapter_id garantit au plus un quiz par chapitre.
     */
    public function quizzes(): HasMany
    {
        return $this->hasMany(Quiz::class);
    }

    public function quiz(): HasOne
    {
        return $this->hasOne(Quiz::class);
    }

    public function progress(): HasMany
    {
        return $this->hasMany(ChapterProgress::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    public function progressFor(User $user): ?ChapterProgress
    {
        if ($this->relationLoaded('progress')) {
            return $this->progress->firstWhere('user_id', $user->id)
                ?? $this->progress->first();
        }

        return $this->progress()->where('user_id', $user->id)->first();
    }

    public function hasSubmittedQuizFor(User $user): bool
    {
        $this->loadMissing('quiz');

        if ($this->quiz === null) {
            return false;
        }

        if ($this->quiz->relationLoaded('attempts')) {
            return $this->quiz->attempts->isNotEmpty();
        }

        return $this->quiz->attempts()->where('user_id', $user->id)->exists();
    }
}
