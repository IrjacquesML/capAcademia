<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Questionnaire de reprise généré par l'IA pour UN étudiant.
 *
 * @property list<array{prompt: string, type: string, points: int, choices: list<string>, correct_index: int, explanation: string}> $questions
 */
class PracticeQuiz extends Model
{
    protected $fillable = [
        'user_id',
        'quiz_id',
        'title',
        'questions',
        'quiz_attempt_id',
        'submitted_at',
    ];

    /**
     * Les bonnes réponses ne doivent jamais fuiter dans une réponse JSON.
     */
    protected $hidden = [
        'questions',
    ];

    protected function casts(): array
    {
        return [
            'questions' => 'array',
            'submitted_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(QuizAttempt::class, 'quiz_attempt_id');
    }

    public function isSubmitted(): bool
    {
        return $this->submitted_at !== null;
    }
}
