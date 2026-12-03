<?php

namespace App\Jobs;

use App\Models\CourseImport;
use App\Models\User;
use App\Services\CourseImport\StructuredCourseParser;
use App\Services\FinalAssessmentGenerator;
use App\Services\WordImport\WordCourseImporter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Throwable;

/**
 * Crée un cours (chapitres + banques de questions) à partir d'un fichier CSV / TXT / XLSX / JSON / PDF,
 * hors de la requête HTTP. L'avancement est lu par le front via CourseImport::toStatusPayload().
 *
 * - Lignes invalides : ignorées une à une et listées dans le rapport (l'import continue).
 * - Erreur globale : transaction annulée, statut « failed » avec un message lisible.
 */
class ImportCourseJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** Pas de relance automatique : une erreur de fichier se reproduirait à l'identique. */
    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public readonly int $courseImportId) {}

    public function handle(StructuredCourseParser $parser, WordCourseImporter $importer, FinalAssessmentGenerator $generator): void
    {
        // Passage atomique pending → processing : si le job est livré deux fois (ou à deux workers),
        // un seul l'emporte et on ne crée jamais deux cours pour le même fichier.
        $claimed = CourseImport::query()
            ->whereKey($this->courseImportId)
            ->where('status', CourseImport::PENDING)
            ->update(['status' => CourseImport::PROCESSING, 'started_at' => now()]);

        $import = CourseImport::query()->find($this->courseImportId);
        if ($claimed === 0 || $import === null) {
            return;
        }

        try {
            $actor = User::query()->find($import->user_id);
            if ($actor === null) {
                throw new InvalidArgumentException('Le compte qui a lancé l’import n’existe plus.');
            }

            $path = Storage::disk('local')->path((string) $import->stored_path);
            if (! is_file($path)) {
                throw new InvalidArgumentException('Le fichier envoyé est introuvable sur le serveur. Renvoyez-le.');
            }

            ['document' => $document, 'report' => $report, 'rejected' => $rejected] = $parser->parse(
                $path,
                $import->format,
                pathinfo($import->original_name, PATHINFO_FILENAME) ?: 'Cours importé',
            );

            if (filled($import->title)) {
                $document->title = (string) $import->title;
            }

            // Droits revérifiés ici : ils ont pu changer entre l'envoi et le traitement.
            $course = $importer->importParsed(
                $actor,
                $document,
                $import->faculty_id,
                $import->option_id,
                $import->promotion_id,
                $import->publish,
            );

            // Évaluations de fin de cours : celles dont le fichier fournit les questions sont prêtes ;
            // les autres sont créées automatiquement à partir du cours (IA, en arrière-plan) si demandé.
            $queued = false;
            if ($import->auto_assessments && $course->chapters->where('is_final', true)->contains(fn ($final) => ($final->quiz?->questions->count() ?? 0) === 0)) {
                try {
                    $queued = GenerateFinalAssessmentsJob::queueFor($course, $generator);
                } catch (Throwable $e) {
                    // Le cours est créé : un souci de génération ne doit pas faire échouer l'import.
                    Log::warning('Création automatique des évaluations non lancée.', ['course_id' => $course->id, 'exception' => $e]);
                }
            }

            foreach ($course->chapters->where('is_final', true) as $final) {
                $count = $final->quiz?->questions->count() ?? 0;
                $report[] = match (true) {
                    $count > 0 => "{$final->title} créé(e) à la fin du cours : {$count} question(s) reprises du fichier.",
                    $queued => "{$final->title} : questions en cours de création automatique à partir du contenu du cours.",
                    default => "{$final->title} créé(e) à la fin du cours, sans question pour l’instant : ajoutez sa banque de questions (ou générez-la automatiquement depuis la page du cours).",
                };
            }

            $import->update([
                'status' => CourseImport::COMPLETED,
                'course_id' => $course->id,
                'chapters_count' => $course->chapters->where('is_final', false)->count(),
                'questions_count' => $document->questionCount(),
                'rows_rejected' => $rejected,
                'report' => $report,
                'finished_at' => now(),
            ]);
        } catch (InvalidArgumentException $e) {
            $this->markFailed($import, $e->getMessage());
        } catch (Throwable $e) {
            Log::error('Import de cours en échec.', ['course_import_id' => $import->id, 'exception' => $e]);
            $this->markFailed($import, 'Erreur inattendue pendant l’import. Aucun cours n’a été créé.');
        } finally {
            $this->deleteUpload($import);
        }
    }

    /**
     * Appelé par Laravel si le job est tué (délai dépassé, worker arrêté…).
     */
    public function failed(?Throwable $e): void
    {
        $import = CourseImport::query()->find($this->courseImportId);

        if ($import !== null && ! $import->isFinished()) {
            $this->markFailed($import, 'L’import a été interrompu (délai dépassé ou erreur du serveur).');
            $this->deleteUpload($import);
        }
    }

    private function markFailed(CourseImport $import, string $message): void
    {
        $import->update([
            'status' => CourseImport::FAILED,
            'error' => mb_substr($message, 0, 255),
            'finished_at' => now(),
        ]);
    }

    private function deleteUpload(CourseImport $import): void
    {
        if ($import->stored_path !== null) {
            Storage::disk('local')->delete($import->stored_path);
            $import->update(['stored_path' => null]);
        }
    }
}
