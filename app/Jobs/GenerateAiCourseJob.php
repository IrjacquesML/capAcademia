<?php

namespace App\Jobs;

use App\Enums\QuestionType;
use App\Models\Chapter;
use App\Models\Course;
use App\Services\Ai\AiCourseAuthor;
use App\Services\Ai\AiGenerationException;
use App\Services\ChapterQuizWriter;
use App\Services\FinalAssessmentManager;
use App\Support\HtmlSanitizer;
use App\Support\UniqueSlug;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Rédige un cours complet (description, chapitres, interrogations) avec l'IA.
 * Plusieurs appels successifs : exécuté en file d'attente (php artisan queue:work).
 */
class GenerateAiCourseJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** Relances automatiques si le fournisseur d'IA est saturé (voir handle). */
    public int $tries = 6;

    /** Jusqu'à 3 h : un cours de 30 chapitres avec interrogations demande une soixantaine d'appels à l'IA. */
    public int $timeout = 10800;

    /**
     * @param  array{title: string, level: string, field: string, objectives: ?string, chapters: int, with_quizzes: bool, questions: int, difficulty: string}  $brief
     */
    public function __construct(
        public readonly int $courseId,
        public readonly array $brief,
    ) {}

    public function handle(AiCourseAuthor $author, HtmlSanitizer $sanitizer, ChapterQuizWriter $quizWriter): void
    {
        $course = Course::query()->find($this->courseId);
        if ($course === null) {
            return;
        }

        try {
            $withQuizzes = (bool) $this->brief['with_quizzes'];
            $total = 1 + $this->brief['chapters'] * ($withQuizzes ? 2 : 1);
            // Reprise après interruption : on garde le plan déjà établi (mêmes chapitres, même ordre).
            $plan = is_array($course->ai_plan) && ($course->ai_plan['chapters'] ?? []) !== [] ? $course->ai_plan : null;

            if ($plan === null) {
                $this->progress(0, $total, 'Préparation du plan du cours…');
                $plan = $author->plan($this->brief);

                $description = $sanitizer->sanitize($plan['description_html']);
                $course->update([
                    'description' => trim($description) !== '' ? $description : null,
                    'ai_plan' => $plan,
                ]);
            }

            // Le plan fixe le nombre réel de chapitres.
            $count = count($plan['chapters']);
            $total = 1 + $count * ($withQuizzes ? 2 : 1);
            $done = 1;

            foreach ($plan['chapters'] as $index => $outline) {
                $existing = Chapter::query()
                    ->where('course_id', $course->id)
                    ->where('position', $index + 1)
                    ->with('quiz')
                    ->first();

                // Déjà rédigé lors d'un essai précédent : on ne refait que ce qui manque.
                if ($existing !== null && trim(strip_tags((string) $existing->content)) !== '') {
                    $done++;

                    if ($withQuizzes) {
                        if ($existing->quiz === null) {
                            $this->progress($done, $total, 'Interrogation du chapitre '.($index + 1).'/'.$count.' : '.$outline['title']);
                            $this->writeQuiz($author, $quizWriter, $existing);
                        }
                        $done++;
                    }

                    continue;
                }

                $this->progress($done, $total, 'Rédaction du chapitre '.($index + 1).'/'.$count.' : '.$outline['title']);
                $html = $author->writeChapter($this->brief, $plan['chapters'], $index);
                $clean = $sanitizer->sanitize($html);
                $position = $index + 1;

                $chapter = Chapter::query()->updateOrCreate(
                    ['course_id' => $course->id, 'position' => $position],
                    [
                        'title' => $outline['title'],
                        'content' => trim($clean) !== '' ? $clean : $html,
                        'slug' => UniqueSlug::make(Chapter::class, $outline['title'], ['course_id' => $course->id], fallback: 'chapitre').'-'.$position,
                        'is_published' => true,
                    ],
                );

                $done++;

                if ($withQuizzes) {
                    $this->progress($done, $total, 'Interrogation du chapitre '.($index + 1).'/'.$count.' : '.$outline['title']);
                    $this->writeQuiz($author, $quizWriter, $chapter);
                    $done++;
                }
            }

            // Contenu rédigé : l'interrogation générale et l'examen viennent après tous les chapitres.
            app(FinalAssessmentManager::class)->ensure($course);

            $course->update([
                'ai_status' => Course::AI_READY,
                'ai_error' => null,
                'ai_progress_done' => $total,
                'ai_progress_total' => $total,
                'ai_progress_label' => null,
                'ai_plan' => null,
            ]);
        } catch (AiGenerationException $e) {
            if ($e->transient && $this->attempts() < $this->tries) {
                // IA saturée : on relance la rédaction plus tard au lieu d'abandonner le cours.
                Log::warning('Génération IA du cours reportée (IA saturée).', ['course_id' => $course->id, 'essai' => $this->attempts()]);
                $delay = 120 * $this->attempts();
                Course::query()->whereKey($course->id)->update([
                    'ai_progress_label' => 'L’IA est saturée : reprise vers '.now()->addSeconds($delay)->format('H:i')
                        .', là où la rédaction s’est arrêtée (essai '.($this->attempts() + 1).'/'.$this->tries.').',
                ]);
                $this->release($delay);

                return;
            }

            $course->update(['ai_status' => Course::AI_FAILED, 'ai_error' => $e->getMessage()]);
        } catch (Throwable $e) {
            Log::error('Génération IA du cours en échec.', ['course_id' => $course->id, 'exception' => $e]);
            $course->update(['ai_status' => Course::AI_FAILED, 'ai_error' => 'Erreur inattendue pendant la génération.']);
        }
    }

    public function failed(?Throwable $e): void
    {
        Course::query()->whereKey($this->courseId)->update([
            'ai_status' => Course::AI_FAILED,
            'ai_error' => 'La génération a été interrompue (délai dépassé ou erreur du serveur).',
        ]);
    }

    /**
     * Enregistre l'avancement sans déclencher les contrôles du modèle (écriture fréquente et légère).
     */
    private function progress(int $done, int $total, string $label): void
    {
        Course::query()->whereKey($this->courseId)->update([
            'ai_progress_done' => $done,
            'ai_progress_total' => $total,
            'ai_progress_label' => mb_substr($label, 0, 255),
        ]);
    }

    private function writeQuiz(AiCourseAuthor $author, ChapterQuizWriter $writer, Chapter $chapter): void
    {
        $quiz = $author->quizzes()->officialQuiz($chapter, $this->brief['questions'], $this->brief['difficulty']);

        $writer->save($chapter, [
            'title' => 'Interrogation — '.$chapter->title,
            'description' => $quiz['description'],
            'passing_score' => 50,
            'questions' => array_map(fn (array $q): array => $q['type'] === 'text'
                ? [
                    'prompt' => $q['prompt'],
                    'type' => QuestionType::Text,
                    'points' => $q['points'],
                    'accepted' => $q['accepted_answers'],
                ]
                : [
                    'prompt' => $q['prompt'],
                    'type' => QuestionType::MultipleChoice,
                    'points' => $q['points'],
                    'choices' => array_map(fn (string $label, int $i): array => [
                        'label' => $label,
                        'is_correct' => $i === $q['correct_index'],
                    ], $q['choices'], array_keys($q['choices'])),
                ], $quiz['questions']),
        ]);
    }
}
