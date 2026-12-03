<?php

namespace App\Jobs;

use App\Models\Course;
use App\Services\FinalAssessmentGenerator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Après un import : crée en arrière-plan les questions de l'interrogation générale et de l'examen final
 * à partir du contenu du cours (plusieurs appels à l'IA, trop longs pour la requête HTTP).
 */
class GenerateFinalAssessmentsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly int $courseId) {}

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

        $generator->generateMissing($course);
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

        FinalAssessmentGenerator::rememberStatus($course, 'pending');
        self::dispatch($course->id);

        return true;
    }
}
