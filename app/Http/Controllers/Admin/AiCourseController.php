<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateAiCourseJob;
use App\Models\Course;
use App\Models\Faculty;
use App\Models\Option;
use App\Models\Promotion;
use App\Services\Ai\AiCourseAuthor;
use App\Services\Ai\AiGenerator;
use App\Services\Ai\AiQuizAuthor;
use App\Support\UniqueSlug;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AiCourseController extends Controller
{
    public function __construct(private readonly AiGenerator $ai) {}

    public function create(Request $request): View
    {
        $this->authorize('create', Course::class);

        $faculties = Faculty::query()
            ->visibleToStaff($request->user())
            ->with('options:id,faculty_id,name')
            ->orderBy('name')
            ->get();

        return view('admin.courses.ai-create', [
            'aiReady' => $this->ai->isConfigured(),
            'faculties' => $faculties,
            'promotions' => Promotion::query()->orderBy('level')->get(),
            'optionsJson' => $faculties->mapWithKeys(fn (Faculty $faculty) => [
                $faculty->id => $faculty->options->map(fn (Option $option) => [
                    'id' => $option->id,
                    'name' => $option->name,
                ])->values(),
            ]),
            'maxChapters' => AiCourseAuthor::MAX_CHAPTERS,
            'maxQuestions' => AiQuizAuthor::MAX_QUESTIONS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Course::class);

        if (! $this->ai->isConfigured()) {
            return back()->withInput()->with('error', 'L’assistant IA n’est pas configuré (clé API manquante dans .env).');
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'objectives' => ['nullable', 'string', 'max:4000'],
            'chapters' => ['required', 'integer', 'min:1', 'max:'.AiCourseAuthor::MAX_CHAPTERS],
            'questions' => ['required', 'integer', 'min:3', 'max:'.AiQuizAuthor::MAX_QUESTIONS],
            'difficulty' => ['required', 'in:facile,standard,difficile'],
            'faculty_id' => ['required', 'exists:faculties,id'],
            'option_id' => ['required', 'exists:options,id'],
            'promotion_id' => ['required', 'exists:promotions,id'],
        ]);

        $option = Option::query()->with('faculty:id,name')->findOrFail($data['option_id']);
        abort_unless((int) $option->faculty_id === (int) $data['faculty_id'], 422, 'L’option ne correspond pas à la faculté.');

        $attributes = [
            'faculty_id' => (int) $data['faculty_id'],
            'option_id' => (int) $data['option_id'],
            'promotion_id' => (int) $data['promotion_id'],
            'title' => $data['title'],
        ];
        abort_unless($request->user()->canAccessCourse(new Course($attributes)), 403);

        $course = Course::query()->create($attributes + [
            'slug' => UniqueSlug::make(Course::class, $data['title'], [
                'faculty_id' => $attributes['faculty_id'],
                'option_id' => $attributes['option_id'],
                'promotion_id' => $attributes['promotion_id'],
            ], fallback: 'cours'),
            // Toujours en brouillon : un enseignant relit avant publication.
            'is_published' => false,
            'ai_status' => Course::AI_GENERATING,
        ]);

        $promotion = Promotion::query()->find($data['promotion_id']);

        GenerateAiCourseJob::dispatch($course->id, [
            'title' => $data['title'],
            'level' => (string) ($promotion?->name ?? ''),
            'field' => ($option->faculty?->name ?? '').' — '.$option->name,
            'objectives' => $data['objectives'] ?? null,
            'chapters' => (int) $data['chapters'],
            'with_quizzes' => $request->boolean('with_quizzes'),
            'questions' => (int) $data['questions'],
            'difficulty' => $data['difficulty'],
        ]);

        return redirect()
            ->route('admin.courses.show', $course)
            ->with('status', 'L’assistant IA rédige le cours. Les chapitres apparaîtront ici au fur et à mesure ; le cours reste en brouillon jusqu’à votre relecture.');
    }

    /**
     * Avancement de la rédaction IA, interrogé régulièrement par la page du cours.
     */
    public function progress(Course $course): JsonResponse
    {
        $this->authorize('update', $course);

        return response()->json($course->aiProgress());
    }
}
