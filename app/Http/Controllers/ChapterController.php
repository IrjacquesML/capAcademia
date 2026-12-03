<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Models\Chapter;
use App\Models\ChapterProgress;
use App\Models\Course;
use App\Services\AuditLogger;
use App\Services\ChapterUnlockService;
use App\Services\QuizVariantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ChapterController extends Controller
{
    public function __construct(
        private readonly ChapterUnlockService $unlock,
        private readonly AuditLogger $audit,
        private readonly QuizVariantService $variants,
    ) {}

    public function show(Request $request, Course $course, Chapter $chapter): View|RedirectResponse
    {
        abort_unless($request->user()->can('view', $course), 404);
        abort_unless((int) $chapter->course_id === (int) $course->id, 404);
        abort_if($request->user()->isStudent() && ! $chapter->is_published, 404);

        if ($redirect = $this->guardLockedChapter($request, $course, $chapter)) {
            return $redirect;
        }

        $chapter->load(['quiz.questions.answers', 'section:id,title']);

        $progress = $chapter->progressFor($request->user());

        $latestAttempt = $chapter->quiz
            ? $chapter->quiz->attempts()
                ->where('user_id', $request->user()->id)
                ->latest('submitted_at')
                ->first()
            : null;

        // Questionnaire propre à la prochaine tentative : il change à chaque reprise.
        $quizQuestions = $chapter->quiz
            ? $this->variants->questionsFor($chapter->quiz, $request->user())
            : collect();
        $quizSeries = $chapter->quiz ? $this->variants->seriesFor($chapter->quiz, $request->user()) : null;

        $nextChapter = $this->unlock->nextPublished($chapter);
        $nextUnlocked = $nextChapter !== null
            && $this->unlock->isUnlocked($request->user(), $nextChapter);

        // « Refaire l'interrogation » : on affiche uniquement le nouveau questionnaire, sans l'ancien corrigé.
        $retaking = $request->boolean('refaire');

        return view('chapters.show', compact(
            'course',
            'chapter',
            'progress',
            'latestAttempt',
            'quizQuestions',
            'quizSeries',
            'retaking',
            'nextChapter',
            'nextUnlocked',
        ));
    }

    /**
     * Enregistre la lecture d'un chapitre. Appelé AUTOMATIQUEMENT par la page quand l'étudiant arrive
     * à la fin du chapitre (aucun bouton à toucher) ; le formulaire classique reste en secours sans JavaScript.
     * La lecture n'est inscrite qu'une fois au journal d'activité, même si la page la renvoie plusieurs fois.
     */
    public function markAsRead(Request $request, Course $course, Chapter $chapter): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->can('view', $course), 404);
        abort_unless((int) $chapter->course_id === (int) $course->id, 404);
        abort_if($request->user()->isStudent() && ! $chapter->is_published, 404);

        if (! $this->unlock->isUnlocked($request->user(), $chapter)) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Chapitre verrouillé.'], 423)
                : $this->guardLockedChapter($request, $course, $chapter);
        }

        $progress = ChapterProgress::query()->firstOrNew([
            'user_id' => $request->user()->id,
            'chapter_id' => $chapter->id,
        ]);
        $firstRead = $progress->read_at === null;
        $progress->read_at ??= now();
        $progress->save();
        $progress->setRelation('chapter', $chapter);
        $progress->syncCompletion();

        if ($firstRead) {
            $this->audit->record($request->user(), AuditAction::ChapterRead, [
                'chapter_id' => $chapter->id,
                'chapter_title' => $chapter->title,
                'course_title' => $course->title,
            ]);
        }

        if ($request->expectsJson()) {
            // Ce que la page doit mettre à jour sans se recharger : évaluation de fin de cours désormais
            // ouverte, chapitre suivant débloqué.
            $final = $course->chapters()->published()->where('is_final', true)->orderBy('position')->first();
            $next = $this->unlock->nextPublished($chapter);

            return response()->json([
                'read' => true,
                'completed' => $progress->completed_at !== null,
                'final' => $final === null ? null : [
                    'title' => $final->title,
                    'unlocked' => $this->unlock->isUnlocked($request->user(), $final),
                    'url' => route('chapters.show', [$course, $final]).'#interrogation',
                ],
                'next_url' => $next !== null && ! $next->is_final && $this->unlock->isUnlocked($request->user(), $next)
                    ? route('chapters.show', [$course, $next])
                    : null,
            ]);
        }

        // Lecture d'un cours « document » : on revient au même endroit de la page (#chapitre-12).
        $anchor = (string) $request->input('ancre', '');
        $fragment = preg_match('/^[a-z0-9-]{1,40}$/', $anchor) ? '#'.$anchor : '';

        return redirect()->to(url()->previous().$fragment)->with('status', 'Chapitre marqué comme lu.');
    }

    private function guardLockedChapter(Request $request, Course $course, Chapter $chapter): ?RedirectResponse
    {
        if ($this->unlock->isUnlocked($request->user(), $chapter)) {
            return null;
        }

        return redirect()
            ->route('courses.show', $course)
            ->with('error', 'Cette évaluation s’ouvre quand tout le cours est fait (chapitres lus et, pour l’examen, l’interrogation générale passée).');
    }
}
