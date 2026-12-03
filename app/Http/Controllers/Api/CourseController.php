<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Services\StudentCatalogService;
use App\Support\HtmlSanitizer;
use App\Support\StudentApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CourseController extends Controller
{
    public function __construct(private readonly StudentCatalogService $catalog) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->authorize('viewAny', Course::class);

        $courses = $this->catalog->coursesWithProgress($user);

        return response()->json([
            'user' => StudentApi::user($user),
            'courses' => $courses->map(fn (Course $course) => StudentApi::courseCard($course))->values(),
        ]);
    }

    public function show(Request $request, Course $course): JsonResponse
    {
        abort_unless($request->user()->can('view', $course), 404);

        $course->load([
            'faculty:id,name',
            'option:id,name',
            'promotion:id,name',
            'sections',
            'chapters' => function ($query) use ($request): void {
                if ($request->user()->isStudent()) {
                    $query->published();
                }
            },
            'chapters.quiz',
            'chapters.quiz.attempts' => fn ($query) => $query->where('user_id', $request->user()->id),
            'chapters.progress' => fn ($query) => $query->where('user_id', $request->user()->id),
        ]);

        $this->catalog->decorateCourseProgress($request->user(), $course);

        return response()->json([
            'course' => [
                ...StudentApi::courseCard($course),
                // Le cours se lit en entier ; l'interrogation générale et l'examen viennent après.
                'layout' => Course::LAYOUT_DOCUMENT,
                // Le cours s'affiche EN ENTIER dans l'application : chaque chapitre arrive avec son contenu prêt à lire.
                'chapters' => $course->chapters->map(fn ($chapter) => [
                    ...StudentApi::chapterSummary($chapter),
                    'content_html' => $chapter->is_final ? null : $chapter->renderedHtml(),
                ])->values(),
                // Parties contenant au moins un chapitre visible, dans l'ordre (les chapitres y renvoient par section_id).
                'sections' => collect($course->chapterGroups())
                    ->pluck('section')->filter()->unique('id')
                    ->map(fn ($section) => [
                        'id' => $section->id,
                        'title' => $section->title,
                        'introduction' => $section->introduction,
                        'conclusion' => $section->conclusion,
                        // Même rendu que le site (mise en forme respectée, adaptée à l'écran).
                        'introduction_html' => $section->introduction ? app(HtmlSanitizer::class)->sanitizeForDisplay($section->introduction, 'p'.$section->id.'i') : null,
                        'conclusion_html' => $section->conclusion ? app(HtmlSanitizer::class)->sanitizeForDisplay($section->conclusion, 'p'.$section->id.'c') : null,
                    ])->values(),
            ],
        ]);
    }
}
