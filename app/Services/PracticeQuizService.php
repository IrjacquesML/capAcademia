<?php

namespace App\Services;

use App\Models\PracticeQuiz;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\Ai\AiGenerationException;
use App\Services\Ai\AiQuizAuthor;
use Illuminate\Support\Arr;

/**
 * Reprise d'une interrogation : l'IA génère un nouveau questionnaire personnalisé
 * (axé sur les erreurs de la dernière tentative), corrigé côté serveur et compté
 * comme une tentative de l'interrogation officielle du chapitre.
 */
class PracticeQuizService
{
    public function __construct(
        private readonly AiQuizAuthor $author,
        private readonly QuizGradingService $grading,
    ) {}

    public function isAvailable(): bool
    {
        return $this->author->isAvailable();
    }

    /**
     * Questionnaire en cours non soumis, s'il existe (évite de régénérer à chaque clic).
     */
    public function pendingFor(User $user, Quiz $quiz): ?PracticeQuiz
    {
        return PracticeQuiz::query()
            ->where('user_id', $user->id)
            ->where('quiz_id', $quiz->id)
            ->whereNull('submitted_at')
            ->latest()
            ->first();
    }

    /**
     * @throws AiGenerationException
     */
    public function generate(User $user, Quiz $quiz): PracticeQuiz
    {
        $quiz->loadMissing('chapter.course', 'questions');

        $lastAttempt = QuizAttempt::query()
            ->where('user_id', $user->id)
            ->where('quiz_id', $quiz->id)
            ->latest('submitted_at')
            ->latest('id')
            ->first();

        $weakPoints = collect($lastAttempt?->breakdown ?? [])
            ->reject(fn (array $item): bool => (bool) ($item['correct'] ?? false))
            ->pluck('prompt')
            ->filter()
            ->map(fn (mixed $p): string => (string) $p)
            ->values()
            ->all();

        $seen = $quiz->questions->pluck('prompt')
            ->merge(PracticeQuiz::query()
                ->where('user_id', $user->id)
                ->where('quiz_id', $quiz->id)
                ->latest()
                ->limit(3)
                ->get()
                ->flatMap(fn (PracticeQuiz $p): array => Arr::pluck($p->questions, 'prompt')))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $count = max(5, min(AiQuizAuthor::MAX_QUESTIONS, $quiz->questions->count() ?: 10));

        $draft = $this->author->practiceQuiz($quiz->chapter, $count, $weakPoints, $seen);

        return PracticeQuiz::query()->create([
            'user_id' => $user->id,
            'quiz_id' => $quiz->id,
            'title' => 'Reprise — '.$quiz->chapter->title,
            'questions' => $draft['questions'],
        ]);
    }

    /**
     * Correction serveur : seuls les indices de propositions sont acceptés.
     *
     * @param  array<int|string, mixed>  $answers  index de question => index de proposition
     * @return QuizAttempt|null null si le questionnaire avait déjà été soumis
     */
    public function grade(PracticeQuiz $practice, array $answers): ?QuizAttempt
    {
        // Réservation atomique : un double envoi ne crée jamais deux tentatives.
        $claimed = PracticeQuiz::query()
            ->whereKey($practice->id)
            ->whereNull('submitted_at')
            ->update(['submitted_at' => now()]);

        if ($claimed === 0) {
            return null;
        }

        $practice->refresh()->loadMissing('quiz', 'user');

        $earned = 0;
        $max = 0;
        $breakdown = [];

        foreach (array_values($practice->questions) as $index => $question) {
            $points = (int) $question['points'];
            $max += $points;

            $given = $answers[$index] ?? $answers[(string) $index] ?? null;
            $givenIndex = is_numeric($given) ? (int) $given : null;
            $choices = array_values($question['choices']);
            $isCorrect = $givenIndex !== null && $givenIndex === (int) $question['correct_index'];

            if ($isCorrect) {
                $earned += $points;
            }

            $breakdown[] = [
                'question_id' => null,
                'source' => 'ia',
                'prompt' => $question['prompt'],
                'type' => 'multiple_choice',
                'points' => $points,
                'earned' => $isCorrect ? $points : 0,
                'correct' => $isCorrect,
                'student_answer' => $givenIndex !== null && isset($choices[$givenIndex]) ? $choices[$givenIndex] : 'Non répondu',
                'expected_answers' => [$choices[(int) $question['correct_index']] ?? ''],
                'explanation' => $question['explanation'] ?? '',
            ];
        }

        $attempt = $this->grading->recordAttempt(
            $practice->quiz,
            $practice->user,
            $earned,
            $max,
            $breakdown,
            ['practice_quiz_id' => $practice->id, 'source' => 'reprise_ia'],
        );

        $practice->update(['quiz_attempt_id' => $attempt->id]);

        return $attempt;
    }
}
