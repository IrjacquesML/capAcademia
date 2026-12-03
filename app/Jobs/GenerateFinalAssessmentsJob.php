<?php

namespace App\Jobs;

use App\Models\Chapter;
use App\Models\Course;
use App\Services\Ai\AiGenerationException;
use App\Services\FinalAssessmentGenerator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Crée en arrière-plan les questions de l'interrogation générale et de l'examen final à partir du contenu
 * du cours (appels à l'IA de plusieurs minutes, bien trop longs pour une requête HTTP : 504 derrière nginx).
 *  - sans chapterId (après un import) : seulement les évaluations encore vides ;
 *  - avec chapterId (bouton « Générer / Régénérer automatiquement ») : cette évaluation-là, remplacée.
 */
class GenerateFinalAssessmentsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly int $courseId, public readonly ?int $chapterId = null) {}

    public function handle(FinalAssessmentGenerator $generator): void
    {
        $course = Course::query()->find($this->courseId);
        if ($course === null) {
            return;
        }

        if (! $generator->isAvailable()) {
            FinalAssessmentGenerator::rememberStatus($course, 'failed', 'L’IA n’est pas configurée : ajoutez les questions manuellement.');

            return;
        }

        if ($this->chapterId === null) {
            $generator->generateMissing($course);

            return;
        }

        $final = Chapter::query()->where('course_id', $course->id)->where('is_final', true)->find($this->chapterId);
        if ($final === null) {
            return;
        }

        FinalAssessmentGenerator::rememberProgress($course, 0, 1, 'Rédaction des questions : '.$final->title);

        try {
            $quiz = $generator->generate($final);
            FinalAssessmentGenerator::rememberStatus($course, 'done',
                '« '.$final->title.' » : '.$quiz->questions()->count().' question(s) créée(s) à partir du cours. Relisez-les depuis « Modifier les questions ».');
        } catch (AiGenerationException $e) {
            FinalAssessmentGenerator::rememberStatus($course, 'failed', $final->title.' : '.$e->getMessage());
        }
    }

    public function failed(?Throwable $e): void
    {
        $course = Course::query()->find($this->courseId);
        if ($course !== null) {
            FinalAssessmentGenerator::rememberStatus($course, 'failed', 'La création automatique a été interrompue. Relancez-la depuis la page du cours.');
        }
    }

    /**
     * Met le cours en file si l'IA est disponible ; sinon, note pourquoi rien n'est généré.
     */
    public static function queueFor(Course $course, FinalAssessmentGenerator $generator): bool
    {
        if (! $generator->isAvailable()) {
            FinalAssessmentGenerator::rememberStatus($course, 'failed', 'L’IA n’est pas configurée : ajoutez les questions manuellement.');

            return false;
        }

        FinalAssessmentGenerator::rememberStatus($course, 'pending', 'En attente de démarrage');
        self::dispatch($course->id);

        return true;
    }
}
