<?php

namespace App\Services;

use App\Enums\QuestionType;
use App\Models\Chapter;
use App\Models\Course;
use App\Models\Quiz;
use App\Services\Ai\AiGenerationException;
use App\Services\Ai\AiQuizAuthor;
use App\Support\FinalAssessments;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Crée automatiquement les questions des évaluations de fin de cours (interrogation générale, examen
 * final) à partir du CONTENU du cours, tel qu'il a été rédigé : l'IA lit l'ensemble des chapitres
 * (voir AiQuizAuthor::courseContext) et propose une banque de questions par évaluation.
 *
 * - Une évaluation qui a déjà des questions (venues du fichier importé ou de l'enseignant) n'est pas touchée.
 * - L'examen ne reprend pas les questions de l'interrogation générale.
 * - L'évaluation devient visible des étudiants dès qu'elle a ses questions ; l'enseignant peut les relire
 *   et les modifier comme n'importe quelle interrogation.
 * - L'état (en cours / terminé / échec) est gardé 1 jour en cache pour l'afficher sur la page admin du cours.
 */
class FinalAssessmentGenerator
{
    /** Réglages par évaluation : taille de la banque, questions tirées par tentative, difficulté. */
    public const SETTINGS = [
        FinalAssessments::INTERROGATION => ['count' => 20, 'per_attempt' => 10, 'difficulty' => 'standard', 'allow_text' => true],
        FinalAssessments::EXAM => ['count' => 20, 'per_attempt' => 15, 'difficulty' => 'difficile', 'allow_text' => false],
    ];

    public function __construct(
        private readonly AiQuizAuthor $ai,
        private readonly ChapterQuizWriter $writer,
    ) {}

    public function isAvailable(): bool
    {
        return $this->ai->isAvailable();
    }

    /**
     * Génère les évaluations encore vides du cours, dans l'ordre (interrogation puis examen).
     *
     * @return array{generated: list<string>, failed: list<string>}
     */
    public function generateMissing(Course $course): array
    {
        $result = ['generated' => [], 'failed' => []];
        $todo = $course->finalChapters()->with('quiz.questions')->get()
            ->filter(fn (Chapter $final): bool => ! $final->quiz?->questions->isNotEmpty())
            ->values();

        foreach ($todo as $index => $final) {
            self::rememberProgress($course, $index, $todo->count(), 'Rédaction des questions : '.$final->title);

            try {
                $this->generate($final);
                $result['generated'][] = $final->title;
            } catch (AiGenerationException $e) {
                $result['failed'][] = $final->title.' : '.$e->getMessage();
            }
        }

        self::rememberStatus($course, $result['failed'] === [] ? 'done' : 'failed', implode(' ', $result['failed']));

        return $result;
    }

    /**
     * Génère (ou régénère) la banque de questions d'UNE évaluation de fin de cours.
     *
     * @throws AiGenerationException
     */
    public function generate(Chapter $final): Quiz
    {
        abort_unless($final->is_final, 422);

        $type = $final->final_type ?? FinalAssessments::INTERROGATION;
        $settings = self::SETTINGS[$type] ?? self::SETTINGS[FinalAssessments::INTERROGATION];

        // Énoncés des AUTRES évaluations finales du cours : à ne pas reprendre.
        $avoid = Chapter::query()
            ->where('course_id', $final->course_id)
            ->where('is_final', true)
            ->whereKeyNot($final->id)
            ->with('quiz.questions:id,quiz_id,prompt')
            ->get()
            ->flatMap(fn (Chapter $c) => $c->quiz?->questions->pluck('prompt') ?? [])
            ->values()
            ->all();

        $draft = $this->ai->officialQuiz($final, $settings['count'], $settings['difficulty'], $settings['allow_text'], $avoid);

        $questions = array_map(function (array $q): array {
            if ($q['type'] === 'text') {
                return ['prompt' => $q['prompt'], 'type' => QuestionType::Text, 'points' => $q['points'], 'accepted' => $q['accepted_answers']];
            }

            return [
                'prompt' => $q['prompt'],
                'type' => QuestionType::MultipleChoice,
                'points' => $q['points'],
                'choices' => array_map(fn (string $label, int $i): array => ['label' => $label, 'is_correct' => $i === $q['correct_index']], $q['choices'], array_keys($q['choices'])),
            ];
        }, $draft['questions']);

        $quiz = $this->writer->save($final, [
            'title' => FinalAssessments::title($type).' — '.$final->course()->value('title'),
            'description' => 'Questions créées automatiquement à partir de l’ensemble du cours.',
            'passing_score' => 50,
            // Tirage de k questions parmi la banque, nouvelle série à chaque tentative.
            'questions_per_attempt' => min($settings['per_attempt'], count($questions)),
            'questions' => $questions,
        ]);

        $final->update(['is_published' => true]);

        Log::info('Évaluation de fin de cours générée.', ['chapter_id' => $final->id, 'type' => $type, 'questions' => count($questions)]);

        return $quiz;
    }

    /** Durée typique d'une rédaction par l'IA (secondes) : sert à estimer l'avancement pendant l'appel. */
    public const TYPICAL_STEP_SECONDS = 90;

    public static function rememberStatus(Course $course, string $status, string $message = ''): void
    {
        Cache::put(self::cacheKey($course), [
            'status' => $status,
            'message' => $message,
            'done' => 0,
            'total' => 1,
            // « pending » posé avant le démarrage du job : en file d'attente, pas encore en rédaction.
            'queued' => $status === 'pending',
            'step_started_at' => now()->timestamp,
        ], now()->addDay());
    }

    /**
     * Avancement réel : $done évaluations terminées sur $total, l'étape $label vient de commencer.
     */
    public static function rememberProgress(Course $course, int $done, int $total, string $label): void
    {
        Cache::put(self::cacheKey($course), [
            'status' => 'pending',
            'message' => $label,
            'done' => $done,
            'total' => max(1, $total),
            'queued' => false,
            'step_started_at' => now()->timestamp,
        ], now()->addDay());
    }

    /**
     * @return array{status: string, message: string, done: int, total: int, queued: bool, elapsed: int, percent: int}|null
     */
    public static function status(Course $course): ?array
    {
        $status = Cache::get(self::cacheKey($course));
        if (! is_array($status)) {
            return null;
        }

        $status += ['done' => 0, 'total' => 1, 'queued' => false, 'step_started_at' => now()->timestamp];
        $status['elapsed'] = max(0, now()->timestamp - (int) $status['step_started_at']);
        $status['percent'] = self::percent($status);
        unset($status['step_started_at']);

        return $status;
    }

    /**
     * Pourcentage affiché : étapes terminées + estimation de l'étape en cours d'après le temps écoulé
     * (courbe qui ralentit et plafonne à 95 % : la barre n'atteint 100 % que lorsque c'est vraiment fini).
     *
     * @param  array{status: string, done: int, total: int, queued: bool, elapsed: int}  $status
     */
    public static function percent(array $status): int
    {
        if ($status['status'] !== 'pending') {
            return 100;
        }

        $fraction = $status['queued'] ? 0.02 : 0.95 * (1 - exp(-$status['elapsed'] / self::TYPICAL_STEP_SECONDS));

        return (int) max(2, min(99, round(($status['done'] + $fraction) / max(1, $status['total']) * 100)));
    }

    private static function cacheKey(Course $course): string
    {
        return 'final-assessments:'.$course->id;
    }
}
