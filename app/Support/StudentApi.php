<?php

namespace App\Support;

use App\Models\Chapter;
use App\Models\ChapterProgress;
use App\Models\Course;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Support\Collection;

class StudentApi
{
    /**
     * @return array<string, mixed>
     */
    public static function user(User $user): array
    {
        $user->loadMissing(['faculty:id,name', 'option:id,name', 'promotion:id,name']);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'photo_url' => $user->profilePhotoUrl(),
            'role' => $user->role->value,
            'role_label' => $user->roleLabel(),
            'faculty' => $user->faculty ? ['id' => $user->faculty->id, 'name' => $user->faculty->name] : null,
            'option' => $user->option ? ['id' => $user->option->id, 'name' => $user->option->name] : null,
            'level' => $user->promotion ? ['id' => $user->promotion->id, 'name' => $user->promotion->name] : null,
            'promotion' => $user->promotion ? ['id' => $user->promotion->id, 'name' => $user->promotion->name] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function courseCard(Course $course): array
    {
        return [
            'id' => $course->id,
            'title' => $course->title,
            'description' => $course->description === null
                ? null
                : trim(html_entity_decode(
                    strip_tags(preg_replace(
                        '/<\/(p|div|h[1-6]|li|tr|blockquote)>|<br\s*\/?>/i',
                        "\n",
                        $course->description,
                    ) ?? ''),
                    ENT_QUOTES | ENT_HTML5,
                    'UTF-8',
                )),
            'faculty' => $course->faculty?->name,
            'option' => $course->option?->name,
            'level' => $course->promotion?->name,
            'promotion' => $course->promotion?->name,
            'progress_done' => (int) ($course->progress_done ?? 0),
            'progress_total' => (int) ($course->progress_total ?? $course->published_chapters_count ?? 0),
            'progress_percent' => (int) ($course->progress_percent ?? 0),
            'resume_chapter' => $course->resume_chapter
                ? [
                    'id' => $course->resume_chapter->id,
                    'title' => $course->resume_chapter->title,
                    'position' => $course->resume_chapter->position,
                ]
                : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function chapterSummary(Chapter $chapter): array
    {
        $progress = $chapter->progress->first();
        $attempts = $chapter->quiz?->attempts;

        return [
            'id' => $chapter->id,
            'title' => $chapter->title,
            'position' => $chapter->position,
            'section_id' => $chapter->section_id, // null = chapitre hors partie
            'is_final' => (bool) $chapter->is_final, // évaluation de fin de cours
            'final_type' => $chapter->final_type,     // « interrogation » (générale) ou « examen »
            'is_unlocked' => (bool) $chapter->is_unlocked,
            'has_quiz' => $chapter->quiz !== null,
            'quiz_id' => $chapter->quiz?->id,
            'read' => $progress?->read_at !== null,
            'completed' => $progress?->completed_at !== null,
            'quiz_submitted' => $attempts !== null && $attempts->isNotEmpty(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @param  Collection<int, Question>|null  $quizQuestions  questions tirées pour la prochaine tentative
     */
    public static function chapterDetail(Chapter $chapter, ?ChapterProgress $progress, ?QuizAttempt $latestAttempt, ?Collection $quizQuestions = null, ?int $quizSeries = null): array
    {
        $quiz = $chapter->quiz;

        return [
            'id' => $chapter->id,
            'title' => $chapter->title,
            'position' => $chapter->position,
            'content' => $chapter->content,
            // Contenu prêt à afficher (même rendu que le site : mise en forme respectée, adaptée au mobile)
            // et ses intertitres, pour le sommaire « Dans ce chapitre ».
            'content_html' => $chapter->renderedHtml(),
            'is_final' => (bool) $chapter->is_final, // évaluation de fin de cours : pas de lecture automatique
            'sections' => collect($chapter->readable()['headings'])->whereIn('level', [3, 4])->values(),
            'read' => $progress?->read_at !== null,
            'completed' => $progress?->completed_at !== null,
            'latest_attempt' => $latestAttempt ? self::attempt($latestAttempt) : null,
            'quiz' => $quiz ? self::quizForStudent($quiz, $quizQuestions, $quizSeries) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @param  Collection<int, Question>|null  $questions
     */
    public static function quizForStudent(Quiz $quiz, ?Collection $questions = null, ?int $series = null): array
    {
        return [
            'id' => $quiz->id,
            // À renvoyer avec les réponses : permet au serveur de refuser un questionnaire périmé.
            'series' => $series,
            'title' => $quiz->title,
            'description' => $quiz->description,
            'passing_score' => $quiz->passing_score,
            'questions' => ($questions ?? $quiz->questions)->map(fn ($question): array => [
                'id' => $question->id,
                'type' => $question->type->value,
                'prompt' => $question->prompt,
                'image_url' => $question->image_url ? url($question->image_url) : null,
                'points' => $question->points,
                'answers' => $question->answers->map(fn ($answer): array => [
                    'id' => $answer->id,
                    'label' => $answer->label,
                ])->values()->all(),
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function attempt(QuizAttempt $attempt): array
    {
        return [
            'id' => $attempt->id,
            'score' => $attempt->score,
            'max_score' => $attempt->max_score,
            'percentage' => (float) $attempt->percentage,
            'passed' => $attempt->passed,
            'breakdown' => array_map(
                fn (array $item): array => ! empty($item['image_url']) ? ['image_url' => url($item['image_url'])] + $item : $item,
                $attempt->breakdown ?? [],
            ),
            'submitted_at' => $attempt->submitted_at?->toIso8601String(),
        ];
    }
}
