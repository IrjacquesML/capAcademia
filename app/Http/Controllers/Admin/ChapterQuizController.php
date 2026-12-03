<?php

namespace App\Http\Controllers\Admin;

use App\Enums\QuestionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveChapterQuizRequest;
use App\Models\Chapter;
use App\Models\Course;
use App\Models\Quiz;
use App\Services\Ai\AiGenerationException;
use App\Services\Ai\AiQuizAuthor;
use App\Services\ChapterQuizWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ChapterQuizController extends Controller
{
    public function edit(Request $request, Course $course, Chapter $chapter, AiQuizAuthor $ai): View
    {
        $this->authorize('update', $course);
        abort_unless((int) $chapter->course_id === (int) $course->id, 404);

        $chapter->load('quiz.questions.answers');

        return view('admin.quizzes.form', [
            'course' => $course,
            'chapter' => $chapter,
            'quiz' => $chapter->quiz,
            'questions' => old('questions', $this->questionsForForm($chapter->quiz)),
            'aiReady' => $ai->isAvailable(),
            'aiDraft' => session()->has('ai_draft'),
        ]);
    }

    public function update(SaveChapterQuizRequest $request, Course $course, Chapter $chapter, ChapterQuizWriter $writer): RedirectResponse
    {
        abort_unless((int) $chapter->course_id === (int) $course->id, 404);

        $writer->save($chapter, $request->payload());

        // Interrogation générale : visible des étudiants dès qu'elle a des questions, masquée sinon.
        if ($chapter->is_final) {
            $chapter->update(['is_published' => $chapter->quiz()->whereHas('questions')->exists()]);
        }

        return redirect()
            ->route('admin.courses.show', $course)
            ->with('status', 'Interrogation enregistrée pour « '.$chapter->title.' ».');
    }

    /**
     * L'IA propose une interrogation à partir du contenu du chapitre.
     * Rien n'est enregistré : le formulaire est prérempli pour relecture par l'enseignant.
     */
    public function generate(Request $request, Course $course, Chapter $chapter, AiQuizAuthor $ai): RedirectResponse
    {
        $this->authorize('update', $course);
        abort_unless((int) $chapter->course_id === (int) $course->id, 404);

        $data = $request->validate([
            'ai_count' => ['required', 'integer', 'min:1', 'max:'.AiQuizAuthor::MAX_QUESTIONS],
            'ai_difficulty' => ['required', 'in:facile,standard,difficile'],
        ]);

        @set_time_limit(300);

        try {
            $draft = $ai->officialQuiz($chapter, (int) $data['ai_count'], $data['ai_difficulty']);
        } catch (AiGenerationException $e) {
            return redirect()->route('admin.quizzes.edit', [$course, $chapter])->with('error', $e->getMessage());
        }

        $chapter->loadMissing('quiz');

        return redirect()
            ->route('admin.quizzes.edit', [$course, $chapter])
            ->withInput([
                'title' => $chapter->quiz?->title ?? 'Interrogation — '.$chapter->title,
                'description' => $draft['description'],
                'passing_score' => $chapter->quiz?->passing_score ?? 50,
                'questions_per_attempt' => $chapter->quiz?->questions_per_attempt,
                'questions' => $ai->toAdminFormRows($draft['questions']),
            ])
            ->with('ai_draft', true)
            ->with('status', count($draft['questions']).' question(s) proposée(s) par l’IA. Relisez-les puis cliquez sur « Enregistrer l’interrogation ».');
    }

    public function destroy(Request $request, Course $course, Chapter $chapter, ChapterQuizWriter $writer): RedirectResponse
    {
        $this->authorize('update', $course);
        abort_unless((int) $chapter->course_id === (int) $course->id, 404);

        $writer->delete($chapter);

        return redirect()
            ->route('admin.courses.show', $course)
            ->with('status', 'Interrogation supprimée.');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function questionsForForm(?Quiz $quiz): array
    {
        if ($quiz === null || $quiz->questions->isEmpty()) {
            return [$this->blankQuestion()];
        }

        return $quiz->questions->map(function ($question): array {
            if ($question->type === QuestionType::Text) {
                return [
                    'prompt' => $question->prompt,
                    'image_url' => $question->image_url,
                    'type' => QuestionType::Text->value,
                    'points' => $question->points,
                    'choices' => ['', '', '', ''],
                    'correct' => '0',
                    'accepted_text' => $question->answers->pluck('label')->implode("\n"),
                ];
            }

            $labels = $question->answers->pluck('label')->values()->all();
            $correctIndex = $question->answers->values()->search(fn ($answer): bool => (bool) $answer->is_correct);
            while (count($labels) < 4) {
                $labels[] = '';
            }

            return [
                'prompt' => $question->prompt,
                'image_url' => $question->image_url,
                'type' => QuestionType::MultipleChoice->value,
                'points' => $question->points,
                'choices' => $labels,
                'correct' => $correctIndex === false ? '0' : (string) $correctIndex,
                'accepted_text' => '',
            ];
        })->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function blankQuestion(): array
    {
        return [
            'prompt' => '',
            'type' => QuestionType::MultipleChoice->value,
            'points' => 1,
            'choices' => ['', '', '', ''],
            'correct' => '0',
            'accepted_text' => '',
        ];
    }
}
