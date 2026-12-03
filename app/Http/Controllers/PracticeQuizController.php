<?php

namespace App\Http\Controllers;

use App\Models\Chapter;
use App\Models\Course;
use App\Models\PracticeQuiz;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\Ai\AiGenerationException;
use App\Services\ChapterUnlockService;
use App\Services\PracticeQuizService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Reprise d'une interrogation avec un questionnaire généré par l'IA.
 */
class PracticeQuizController extends Controller
{
    public function __construct(
        private readonly PracticeQuizService $practice,
        private readonly ChapterUnlockService $unlock,
    ) {}

    public function store(Request $request, Course $course, Chapter $chapter, Quiz $quiz): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeAccess($user, $course, $chapter, $quiz);

        if (! QuizAttempt::query()->where('user_id', $user->id)->where('quiz_id', $quiz->id)->exists()) {
            return redirect()
                ->to(route('chapters.show', [$course, $chapter]).'#interrogation')
                ->with('error', 'Passez d’abord l’interrogation officielle ; la reprise IA est proposée ensuite.');
        }

        $existing = $this->practice->pendingFor($user, $quiz);
        if ($existing !== null) {
            return redirect()->route('practice.show', [$course, $chapter, $quiz, $existing]);
        }

        if (! $this->practice->isAvailable()) {
            return back()->with('error', 'La reprise avec questionnaire IA n’est pas disponible pour le moment.');
        }

        @set_time_limit(300);

        try {
            $generated = $this->practice->generate($user, $quiz);
        } catch (AiGenerationException $e) {
            return redirect()
                ->to(route('chapters.show', [$course, $chapter]).'#interrogation')
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('practice.show', [$course, $chapter, $quiz, $generated])
            ->with('status', 'Nouveau questionnaire prêt. Il cible en priorité les notions manquées lors de votre dernière tentative.');
    }

    public function show(Request $request, Course $course, Chapter $chapter, Quiz $quiz, PracticeQuiz $practiceQuiz): View|RedirectResponse
    {
        $user = $request->user();
        $this->authorizeAccess($user, $course, $chapter, $quiz);
        $this->authorizeOwnership($user, $quiz, $practiceQuiz);

        if ($practiceQuiz->isSubmitted() && $practiceQuiz->quiz_attempt_id) {
            return redirect()->route('quizzes.result', [$course, $chapter, $quiz, $practiceQuiz->quiz_attempt_id]);
        }

        // Seuls les énoncés et propositions sont transmis à la vue (jamais l'indice correct).
        $questions = collect($practiceQuiz->questions)->values()->map(fn (array $q): array => [
            'prompt' => $q['prompt'],
            'points' => $q['points'],
            'choices' => array_values($q['choices']),
        ]);

        return view('practice.show', compact('course', 'chapter', 'quiz', 'practiceQuiz', 'questions'));
    }

    public function submit(Request $request, Course $course, Chapter $chapter, Quiz $quiz, PracticeQuiz $practiceQuiz): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeAccess($user, $course, $chapter, $quiz);
        $this->authorizeOwnership($user, $quiz, $practiceQuiz);

        $data = $request->validate([
            'answers' => ['required', 'array'],
            'answers.*' => ['nullable', 'integer', 'min:0', 'max:10'],
        ]);

        $attempt = $this->practice->grade($practiceQuiz, $data['answers']);

        if ($attempt === null) {
            $practiceQuiz->refresh();

            return $practiceQuiz->quiz_attempt_id
                ? redirect()->route('quizzes.result', [$course, $chapter, $quiz, $practiceQuiz->quiz_attempt_id])
                : redirect()->route('chapters.show', [$course, $chapter]);
        }

        return redirect()
            ->route('quizzes.result', [$course, $chapter, $quiz, $attempt])
            ->with('status', $attempt->passed
                ? "Reprise réussie : {$attempt->percentage} %."
                : "Score de reprise : {$attempt->percentage} % (minimum requis : {$quiz->passing_score} %). Vous pouvez générer un nouveau questionnaire.");
    }

    private function authorizeAccess(User $user, Course $course, Chapter $chapter, Quiz $quiz): void
    {
        abort_unless((bool) config('services.ai.student_retake'), 404);

        abort_unless($user->can('view', $course), 404);
        abort_unless((int) $chapter->course_id === (int) $course->id, 404);
        abort_unless((int) $quiz->chapter_id === (int) $chapter->id, 404);
        abort_unless(! $user->isStudent() || $chapter->is_published, 404);
        abort_unless($this->unlock->isUnlocked($user, $chapter), 403);
    }

    private function authorizeOwnership(User $user, Quiz $quiz, PracticeQuiz $practiceQuiz): void
    {
        abort_unless((int) $practiceQuiz->user_id === (int) $user->id, 404);
        abort_unless((int) $practiceQuiz->quiz_id === (int) $quiz->id, 404);
    }
}
