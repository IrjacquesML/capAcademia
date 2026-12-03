<?php

namespace Tests\Feature;

use App\Jobs\GenerateAiCourseJob;
use App\Models\CertificateAppreciation;
use App\Models\ChapterProgress;
use App\Models\Course;
use App\Models\PracticeQuiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\Ai\AiCourseAuthor;
use App\Services\Ai\AiGenerator;
use App\Services\ChapterQuizWriter;
use App\Support\HtmlSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAcademicWorld;
use Tests\Fakes\FakeAiGenerator;
use Tests\TestCase;

class AiPedagogyTest extends TestCase
{
    use CreatesAcademicWorld;
    use RefreshDatabase;

    private FakeAiGenerator $ai;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ai = new FakeAiGenerator;
        $this->app->instance(AiGenerator::class, $this->ai);

        // La reprise IA côté étudiant est désactivée par défaut ; ces tests vérifient son code conservé.
        config(['services.ai.student_retake' => true]);
    }

    public function test_staff_gets_an_ai_quiz_draft_prefilled_for_review_without_saving_it(): void
    {
        $world = $this->createAcademicWorld();
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)
            ->followingRedirects()
            ->post(route('admin.quizzes.generate', [$world['course'], $world['chapter']]), [
                'ai_count' => 5,
                'ai_difficulty' => 'standard',
            ])
            ->assertOk()
            ->assertSee('Brouillon proposé par l’IA')
            ->assertSee('Quelle est la capitale du Sénégal ?')
            ->assertSee('Dakar');

        // Rien n'est écrit tant que l'enseignant n'a pas enregistré.
        $this->assertSame(1, $world['quiz']->questions()->count());
        $this->assertStringContainsString($world['chapter']->title, $this->ai->calls[0]['prompt']);
    }

    public function test_staff_can_have_a_full_course_written_by_ai_as_a_draft(): void
    {
        $world = $this->createAcademicWorld();
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)
            ->post(route('admin.courses.ai.store'), [
                'title' => 'Comptabilité générale',
                'objectives' => 'Insister sur le bilan.',
                'chapters' => 2,
                'questions' => 5,
                'difficulty' => 'standard',
                'with_quizzes' => '1',
                'faculty_id' => $world['faculty']->id,
                'option_id' => $world['option']->id,
                'promotion_id' => $world['promotion']->id,
            ])
            ->assertRedirect();

        $course = Course::query()->where('title', 'Comptabilité générale')->firstOrFail();

        $this->assertSame(Course::AI_READY, $course->ai_status);
        $this->assertFalse($course->is_published);
        $this->assertStringNotContainsString('<script', (string) $course->description);
        $this->assertCount(2, $course->chapters->where('is_final', false));
        // Le cours rédigé se termine par l'interrogation générale puis l'examen (à remplir).
        $this->assertSame(['interrogation', 'examen'], $course->chapters->where('is_final', true)->pluck('final_type')->values()->all());

        // Avancement : plan + 2 chapitres + 2 interrogations = 5 étapes, toutes faites.
        $this->assertSame(5, $course->ai_progress_total);
        $this->assertSame(5, $course->ai_progress_done);
        $this->assertSame(100, $course->aiProgressPercent());

        foreach ($course->chapters()->where('is_final', false)->with('quiz.questions')->get() as $chapter) {
            $this->assertStringNotContainsString('<script', $chapter->content);
            $this->assertNotNull($chapter->quiz);
            // La question invalide renvoyée par l'IA est écartée.
            $this->assertCount(2, $chapter->quiz->questions);
        }

        $this->actingAs($admin)->get(route('admin.courses.show', $course))
            ->assertOk()
            ->assertSee('Cours rédigé par l’IA');
    }

    public function test_ai_course_failure_is_reported_on_the_course(): void
    {
        $world = $this->createAcademicWorld();
        $admin = User::factory()->superAdmin()->create();
        $this->ai->fail = true;

        $this->actingAs($admin)->post(route('admin.courses.ai.store'), [
            'title' => 'Cours en échec',
            'chapters' => 2,
            'questions' => 5,
            'difficulty' => 'standard',
            'faculty_id' => $world['faculty']->id,
            'option_id' => $world['option']->id,
            'promotion_id' => $world['promotion']->id,
        ]);

        $course = Course::query()->where('title', 'Cours en échec')->firstOrFail();
        $this->assertSame(Course::AI_FAILED, $course->ai_status);
        $this->assertNotEmpty($course->ai_error);
    }

    public function test_the_ai_progress_endpoint_reports_the_writing_state_to_staff_only(): void
    {
        $world = $this->createAcademicWorld();
        $admin = User::factory()->superAdmin()->create();
        $course = Course::factory()->create([
            'faculty_id' => $world['faculty']->id,
            'option_id' => $world['option']->id,
            'promotion_id' => $world['promotion']->id,
            'ai_status' => Course::AI_GENERATING,
            'ai_progress_done' => 2,
            'ai_progress_total' => 8,
            'ai_progress_label' => 'Rédaction du chapitre 2/4 : Le bilan',
        ]);

        $this->actingAs($admin)
            ->getJson(route('admin.courses.ai.progress', $course))
            ->assertOk()
            ->assertJson([
                'status' => Course::AI_GENERATING,
                'percent' => 25,
                'done' => 2,
                'total' => 8,
                'label' => 'Rédaction du chapitre 2/4 : Le bilan',
            ]);

        $this->actingAs($admin)
            ->get(route('admin.courses.show', $course))
            ->assertOk()
            ->assertSee('25 %')
            ->assertSee('Rédaction du chapitre 2/4 : Le bilan');

        // Un étudiant est renvoyé hors de l'espace d'administration, sans données.
        $this->actingAs($world['student'])
            ->getJson(route('admin.courses.ai.progress', $course))
            ->assertRedirect()
            ->assertDontSee('Le bilan');
    }

    public function test_a_course_with_more_than_ten_chapters_can_be_written_by_ai(): void
    {
        $world = $this->createAcademicWorld();
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)->post(route('admin.courses.ai.store'), [
            'title' => 'Cours long',
            'chapters' => 15,
            'questions' => 5,
            'difficulty' => 'standard',
            'faculty_id' => $world['faculty']->id,
            'option_id' => $world['option']->id,
            'promotion_id' => $world['promotion']->id,
        ])->assertSessionHasNoErrors();

        $course = Course::query()->where('title', 'Cours long')->firstOrFail();
        $this->assertSame(Course::AI_READY, $course->ai_status);
        $this->assertCount(15, $course->chapters->where('is_final', false));
        $this->assertNull($course->ai_plan);

        $this->actingAs($admin)->post(route('admin.courses.ai.store'), [
            'title' => 'Cours trop long',
            'chapters' => AiCourseAuthor::MAX_CHAPTERS + 1,
            'questions' => 5,
            'difficulty' => 'standard',
            'faculty_id' => $world['faculty']->id,
            'option_id' => $world['option']->id,
            'promotion_id' => $world['promotion']->id,
        ])->assertSessionHasErrors('chapters');
    }

    public function test_an_interrupted_writing_resumes_where_it_stopped_with_the_same_plan(): void
    {
        $world = $this->createAcademicWorld();
        $course = Course::factory()->create([
            'faculty_id' => $world['faculty']->id,
            'option_id' => $world['option']->id,
            'promotion_id' => $world['promotion']->id,
            'ai_status' => Course::AI_GENERATING,
            'ai_plan' => [
                'description_html' => '<p>Plan conservé</p>',
                'chapters' => [
                    ['title' => 'Chapitre déjà écrit', 'summary' => 'Résumé 1'],
                    ['title' => 'Chapitre restant', 'summary' => 'Résumé 2'],
                ],
            ],
        ]);
        // Le premier chapitre a été rédigé avant l'interruption.
        $course->chapters()->create([
            'title' => 'Chapitre déjà écrit',
            'slug' => 'chapitre-deja-ecrit-1',
            'content' => '<p>Contenu rédigé avant l’interruption.</p>',
            'position' => 1,
            'is_published' => true,
        ]);

        $job = (new GenerateAiCourseJob($course->id, [
            'title' => $course->title, 'level' => 'L1', 'field' => 'Informatique', 'objectives' => null,
            'chapters' => 2, 'with_quizzes' => false, 'questions' => 5, 'difficulty' => 'standard',
        ]))->withFakeQueueInteractions();

        $job->handle(app(AiCourseAuthor::class), app(HtmlSanitizer::class), app(ChapterQuizWriter::class));

        // Une seule rédaction : le chapitre 2. Ni nouveau plan, ni réécriture du chapitre 1.
        $this->assertCount(1, $this->ai->calls);
        $this->assertStringContainsString('Chapitre restant', $this->ai->calls[0]['prompt']);

        $course->refresh();
        $this->assertSame(Course::AI_READY, $course->ai_status);
        $this->assertSame(['Chapitre déjà écrit', 'Chapitre restant'], $course->chapters->where('is_final', false)->pluck('title')->values()->all());
        $this->assertStringContainsString('avant l’interruption', $course->chapters->first()->content);
    }

    public function test_a_saturated_ai_requeues_the_course_instead_of_failing_it(): void
    {
        $world = $this->createAcademicWorld();
        $course = Course::factory()->create([
            'faculty_id' => $world['faculty']->id,
            'option_id' => $world['option']->id,
            'promotion_id' => $world['promotion']->id,
            'ai_status' => Course::AI_GENERATING,
        ]);
        $this->ai->overloaded = true;

        $job = (new GenerateAiCourseJob($course->id, [
            'title' => $course->title, 'level' => 'L1', 'field' => 'Informatique', 'objectives' => null,
            'chapters' => 2, 'with_quizzes' => false, 'questions' => 5, 'difficulty' => 'standard',
        ]))->withFakeQueueInteractions();

        $job->handle(app(AiCourseAuthor::class), app(HtmlSanitizer::class), app(ChapterQuizWriter::class));

        $job->assertReleased(delay: 120);
        $this->assertSame(Course::AI_GENERATING, $course->fresh()->ai_status);
        $this->assertStringContainsString('reprise vers', (string) $course->fresh()->ai_progress_label);
    }

    public function test_student_must_take_the_official_quiz_before_an_ai_retake(): void
    {
        $world = $this->createAcademicWorld();

        $this->actingAs($world['student'])
            ->post(route('practice.store', [$world['course'], $world['chapter'], $world['quiz']]))
            ->assertRedirect();

        $this->assertSame(0, PracticeQuiz::query()->count());
        $this->assertSame([], $this->ai->calls);
    }

    public function test_student_retakes_with_a_personalised_ai_quiz_that_counts_for_progress(): void
    {
        $world = $this->createAcademicWorld();
        $student = $world['student'];

        // Première tentative officielle ratée.
        $this->actingAs($student)->post(
            route('quizzes.submit', [$world['course'], $world['chapter'], $world['quiz']]),
            ['answers' => [$world['question']->id => 999999]],
        );
        $this->assertFalse((bool) QuizAttempt::query()->first()->passed);

        $this->actingAs($student)
            ->post(route('practice.store', [$world['course'], $world['chapter'], $world['quiz']]))
            ->assertRedirect();

        $practice = PracticeQuiz::query()->firstOrFail();
        $this->assertCount(2, $practice->questions);
        // Les erreurs de la dernière tentative orientent la génération.
        $this->assertStringContainsString($world['question']->prompt, $this->ai->calls[0]['prompt']);

        // Pas de doublon si l'étudiant reclique.
        $this->actingAs($student)
            ->post(route('practice.store', [$world['course'], $world['chapter'], $world['quiz']]))
            ->assertRedirect(route('practice.show', [$world['course'], $world['chapter'], $world['quiz'], $practice]));
        $this->assertSame(1, PracticeQuiz::query()->count());

        $page = $this->actingAs($student)
            ->get(route('practice.show', [$world['course'], $world['chapter'], $world['quiz'], $practice]))
            ->assertOk()
            ->assertSee('Quelle est la capitale du Sénégal ?')
            ->assertSee('Dakar');
        $page->assertDontSee('correct_index');
        $page->assertDontSee('Dakar est la capitale depuis 1960.');

        $this->actingAs($student)
            ->post(route('practice.submit', [$world['course'], $world['chapter'], $world['quiz'], $practice]), [
                'answers' => [0 => 1, 1 => 1],
            ])
            ->assertRedirect();

        $attempt = QuizAttempt::query()->latest('id')->firstOrFail();
        $this->assertTrue($attempt->passed);
        $this->assertSame(3, $attempt->score);
        $this->assertSame('ia', $attempt->breakdown[0]['source']);
        $this->assertNotNull(ChapterProgress::query()->where('user_id', $student->id)->value('quiz_passed_at'));

        // Un second envoi ne crée pas de nouvelle tentative.
        $this->actingAs($student)->post(
            route('practice.submit', [$world['course'], $world['chapter'], $world['quiz'], $practice]),
            ['answers' => [0 => 0, 1 => 0]],
        );
        $this->assertSame(2, QuizAttempt::query()->count());

        $this->actingAs($student)
            ->get(route('quizzes.result', [$world['course'], $world['chapter'], $world['quiz'], $attempt]))
            ->assertOk()
            ->assertSee('Dakar est la capitale depuis 1960.');
    }

    public function test_a_student_cannot_open_someone_elses_ai_retake(): void
    {
        $world = $this->createAcademicWorld();
        $classmate = User::factory()->student()->create([
            'faculty_id' => $world['faculty']->id,
            'option_id' => $world['option']->id,
            'promotion_id' => $world['promotion']->id,
        ]);

        $practice = PracticeQuiz::query()->create([
            'user_id' => $world['student']->id,
            'quiz_id' => $world['quiz']->id,
            'title' => 'Reprise',
            'questions' => [['prompt' => 'Q', 'type' => 'multiple_choice', 'points' => 1, 'choices' => ['a', 'b'], 'correct_index' => 0, 'explanation' => '']],
        ]);

        $this->actingAs($classmate)
            ->get(route('practice.show', [$world['course'], $world['chapter'], $world['quiz'], $practice]))
            ->assertNotFound();
    }

    public function test_merit_certificate_shows_mention_and_frozen_ai_appreciation(): void
    {
        $world = $this->createAcademicWorld();
        $this->completeCourse($world, 95);

        $this->actingAs($world['student'])
            ->get(route('certificates.show', $world['course']))
            ->assertOk()
            ->assertSee('Certificat de mérite')
            ->assertSee('Excellence')
            ->assertSee('Un parcours remarquable, mené avec rigueur et persévérance.');

        $this->assertSame(1, CertificateAppreciation::query()->count());

        // Seconde consultation : appréciation figée, pas de nouvel appel IA.
        $this->actingAs($world['student'])->get(route('certificates.show', $world['course']))->assertOk();
        $this->assertCount(1, $this->ai->calls);
    }

    public function test_merit_certificate_falls_back_when_ai_is_not_configured(): void
    {
        $this->ai->configured = false;
        $world = $this->createAcademicWorld();
        $this->completeCourse($world, 72);

        $this->actingAs($world['student'])
            ->get(route('certificates.show', $world['course']))
            ->assertOk()
            ->assertSee('Bien')
            ->assertSee('validé l’ensemble de ses interrogations', false);

        $this->assertSame(0, CertificateAppreciation::query()->count());
    }

    /**
     * @param  array<string, mixed>  $world
     */
    private function completeCourse(array $world, float $percentage): void
    {
        ChapterProgress::query()->create([
            'user_id' => $world['student']->id,
            'chapter_id' => $world['chapter']->id,
            'read_at' => now(),
            'quiz_passed_at' => now(),
            'completed_at' => now(),
        ]);
        QuizAttempt::query()->create([
            'user_id' => $world['student']->id,
            'quiz_id' => $world['quiz']->id,
            'score' => 1,
            'max_score' => 1,
            'percentage' => $percentage,
            'passed' => true,
            'submitted_at' => now(),
        ]);
    }
}
