<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateFinalAssessmentsJob;
use App\Models\Chapter;
use App\Models\Course;
use App\Services\FinalAssessmentGenerator;
use App\Services\FinalAssessmentManager;
use App\Support\FinalAssessments;
use App\Support\HtmlSanitizer;
use App\Support\UniqueSlug;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ChapterController extends Controller
{
    public function __construct(private readonly HtmlSanitizer $sanitizer) {}

    public function store(Request $request, Course $course): RedirectResponse
    {
        $this->authorize('update', $course);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string'],
            'section_id' => $this->sectionRule($course),
        ]);

        // Les évaluations de fin de cours (interrogation générale, examen) restent toujours en dernier :
        // le nouveau chapitre se glisse juste avant elles.
        $position = app(FinalAssessmentManager::class)->contentPosition($course);

        Chapter::query()->create([
            'course_id' => $course->id,
            'section_id' => $data['section_id'] ?? null,
            'title' => $data['title'],
            'content' => $this->sanitizeContent($data['content']),
            'position' => $position,
            'slug' => UniqueSlug::make(Chapter::class, $data['title'], ['course_id' => $course->id], fallback: 'chapitre').'-'.$position,
            'is_published' => true,
        ]);

        return redirect()->route('admin.courses.show', $course)->with('status', 'Chapitre ajouté.');
    }

    /**
     * Ajoute une évaluation de fin de cours (interrogation générale ou examen final) si le cours ne l'a pas.
     * Elle prend sa place dans l'ordre de passage (l'interrogation avant l'examen) et reste non publiée
     * tant qu'elle n'a pas de questions.
     */
    public function storeFinal(Request $request, Course $course, string $type, FinalAssessmentManager $finals): RedirectResponse
    {
        $this->authorize('update', $course);
        abort_unless(isset(FinalAssessments::TYPES[$type]), 404);

        $final = $finals->create($course, $type);

        return redirect()->route('admin.quizzes.edit', [$course, $final])
            ->with('status', 'Ajoutez la banque de questions de « '.$final->title.' » (ou générez-la par IA).');
    }

    /**
     * Crée (ou recrée) automatiquement les questions d'une évaluation de fin de cours à partir du contenu
     * du cours. Les questions existantes de cette évaluation sont remplacées : l'enseignant le confirme.
     */
    public function generateFinal(Request $request, Course $course, Chapter $chapter, FinalAssessmentGenerator $generator): RedirectResponse
    {
        $this->authorize('update', $course);
        abort_unless((int) $chapter->course_id === (int) $course->id && $chapter->is_final, 404);

        if (! $generator->isAvailable()) {
            return back()->with('error', 'L’IA n’est pas configurée sur ce serveur : ajoutez les questions manuellement.');
        }

        // En arrière-plan : la création prend plusieurs minutes, la page se met à jour d'elle-même.
        FinalAssessmentGenerator::rememberStatus($course, 'pending', 'En attente de démarrage : '.$chapter->title);
        GenerateFinalAssessmentsJob::dispatch($course->id, $chapter->id);

        return redirect()->route('admin.courses.show', $course)
            ->with('status', '« '.$chapter->title.' » : création des questions lancée. Cela prend quelques minutes ; la page se met à jour toute seule.');
    }

    /**
     * Avancement de la création automatique des évaluations finales (barre de progression de la page du cours).
     */
    public function finalStatus(Course $course): JsonResponse
    {
        $this->authorize('update', $course);

        return response()->json(FinalAssessmentGenerator::status($course) ?? ['status' => 'none', 'percent' => 0]);
    }

    public function edit(Request $request, Course $course, Chapter $chapter): View
    {
        $this->authorize('update', $course);
        abort_unless((int) $chapter->course_id === (int) $course->id, 404);
        $chapter->loadMissing('quiz');
        $course->loadMissing('sections');

        return view('admin.chapters.form', compact('course', 'chapter'));
    }

    public function update(Request $request, Course $course, Chapter $chapter): RedirectResponse
    {
        $this->authorize('update', $course);
        abort_unless((int) $chapter->course_id === (int) $course->id, 404);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string'],
            'is_published' => ['sometimes', 'boolean'],
            'section_id' => $this->sectionRule($course),
        ]);

        $chapter->update([
            // Champ absent (ancien formulaire, autre client) : la partie actuelle est conservée.
            'section_id' => $request->has('section_id') ? ($data['section_id'] ?? null) : $chapter->section_id,
            'title' => $data['title'],
            'content' => $this->sanitizeContent($data['content']),
            'is_published' => $request->boolean('is_published', $chapter->is_published),
            'slug' => UniqueSlug::make(Chapter::class, $data['title'], ['course_id' => $course->id], $chapter->id, 'chapitre'),
        ]);

        return redirect()->route('admin.courses.show', $course)->with('status', 'Chapitre mis à jour.');
    }

    public function destroy(Request $request, Course $course, Chapter $chapter): RedirectResponse
    {
        $this->authorize('update', $course);
        abort_unless((int) $chapter->course_id === (int) $course->id, 404);

        $chapter->delete();

        $course->chapters()->orderBy('position')->get()->each(function (Chapter $item, int $index): void {
            $item->update(['position' => $index + 1]);
        });

        return redirect()->route('admin.courses.show', $course)->with('status', 'Chapitre supprimé.');
    }

    /**
     * La partie choisie doit appartenir à CE cours (pas d'ID d'une partie d'un autre cours).
     *
     * @return list<mixed>
     */
    private function sectionRule(Course $course): array
    {
        return ['nullable', 'integer', Rule::exists('course_sections', 'id')->where('course_id', $course->id)];
    }

    private function sanitizeContent(string $content): string
    {
        $clean = $this->sanitizer->looksLikeHtml($content)
            ? $this->sanitizer->sanitize($content)
            : $content;

        return trim($clean) !== '' ? $clean : $content;
    }
}
