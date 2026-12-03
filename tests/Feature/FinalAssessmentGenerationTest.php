<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseImport;
use App\Models\User;
use App\Services\Ai\AiGenerator;
use App\Services\FinalAssessmentGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesAcademicWorld;
use Tests\Fakes\FakeAiGenerator;
use Tests\TestCase;

/**
 * Création automatique de l'interrogation générale et de l'examen final à partir du contenu du cours importé.
 */
class FinalAssessmentGenerationTest extends TestCase
{
    use CreatesAcademicWorld;
    use RefreshDatabase;

    private FakeAiGenerator $ai;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->ai = new FakeAiGenerator;
        $this->app->instance(AiGenerator::class, $this->ai);
    }

    public function test_an_import_creates_the_general_quiz_and_the_exam_from_the_course_content(): void
    {
        $world = $this->createAcademicWorld();
        $course = $this->import($world, [
            'Les bases;Un réseau relie des machines entre elles.;;;;',
            'Le matériel;Le commutateur relie les postes d’un réseau local.;;;;',
        ]);

        $finals = $course->chapters()->where('is_final', true)->orderBy('position')->with('quiz.questions.answers')->get();
        $this->assertSame(['interrogation', 'examen'], $finals->pluck('final_type')->all());

        foreach ($finals as $final) {
            $this->assertTrue($final->is_published, $final->title.' visible');
            $this->assertSame(2, $final->quiz->questions->count()); // l'IA factice renvoie 2 questions valides
            $this->assertSame(2, $final->quiz->questions_per_attempt); // tirage limité à la taille de la banque
            $this->assertTrue($final->quiz->questions->every(fn ($q) => $q->answers->where('is_correct', true)->count() === 1));
        }

        // L'IA a lu le CONTENU du cours (tous les chapitres), et l'examen évite les questions de l'interrogation.
        $this->assertCount(2, $this->ai->calls);
        $this->assertStringContainsString('Un réseau relie des machines entre elles.', $this->ai->calls[0]['prompt']);
        $this->assertStringContainsString('Le commutateur relie les postes', $this->ai->calls[0]['prompt']);
        $this->assertStringContainsString('Ne reprends pas ces questions déjà posées', $this->ai->calls[1]['prompt']);
        $this->assertStringContainsString('Quelle est la capitale du Sénégal ?', $this->ai->calls[1]['prompt']);

        $report = CourseImport::query()->sole()->report;
        $this->assertContains('Examen final : questions en cours de création automatique à partir du contenu du cours.', $report);
        $this->assertSame('done', FinalAssessmentGenerator::status($course)['status']);
    }

    public function test_questions_written_in_the_file_are_kept_and_unchecking_the_option_disables_generation(): void
    {
        $world = $this->createAcademicWorld();

        // L'interrogation générale vient du fichier : seule l'examen est créé automatiquement.
        $course = $this->import($world, [
            'Les bases;Texte.;;;;',
            'Interrogation générale;;Le hub est-il intelligent ?;vrai_faux;;faux',
        ]);
        $general = $course->chapters()->where('final_type', 'interrogation')->sole();
        $this->assertSame(['Le hub est-il intelligent ?'], $general->quiz->questions()->pluck('prompt')->all());
        $this->assertCount(1, $this->ai->calls);

        // Option décochée : aucune génération, évaluations vides et invisibles.
        $this->ai->calls = [];
        $other = $this->import($world, ['Autre cours;Texte.;;;;'], title: 'Cours sans génération', auto: false);
        $this->assertSame([], $this->ai->calls);
        $this->assertFalse($other->chapters()->where('is_final', true)->where('is_published', true)->exists());
    }

    public function test_an_ai_failure_keeps_the_course_and_the_admin_can_generate_later(): void
    {
        $world = $this->createAcademicWorld();
        $super = User::factory()->superAdmin()->create();
        $this->ai->fail = true;

        $course = $this->import($world, ['Les bases;Texte.;;;;']);
        $this->assertSame(CourseImport::COMPLETED, CourseImport::query()->sole()->status); // l'import réussit quand même
        $this->assertSame('failed', FinalAssessmentGenerator::status($course)['status']);

        $this->actingAs($super)->get(route('admin.courses.show', $course))
            ->assertOk()
            ->assertSee('Création automatique incomplète')
            ->assertSee('Générer automatiquement');

        // Bouton « Générer automatiquement » une fois l'IA rétablie.
        $this->ai->fail = false;
        $exam = $course->chapters()->where('final_type', 'examen')->sole();
        $this->actingAs($super)->post(route('admin.chapters.final.generate', [$course, $exam]))
            ->assertRedirect(route('admin.courses.show', $course))
            ->assertSessionHas('status');
        $this->assertTrue($exam->fresh()->is_published);
        $this->assertSame(2, $exam->quiz()->first()->questions()->count());
        // Création en arrière-plan (file d'attente) : la page du cours affiche le résultat.
        $this->actingAs($super)->get(route('admin.courses.show', $course))
            ->assertOk()
            ->assertSee('question(s) créée(s) à partir du cours', false);

        // Un chapitre ordinaire ne peut pas être « généré » comme une évaluation finale.
        $ordinary = $course->chapters()->where('is_final', false)->first();
        $this->actingAs($super)->post(route('admin.chapters.final.generate', [$course, $ordinary]))->assertNotFound();
    }

    public function test_without_ai_configured_nothing_is_called_and_the_admin_is_told(): void
    {
        $this->app->instance(AiGenerator::class, $this->ai = new FakeAiGenerator(configured: false));
        $world = $this->createAcademicWorld();
        $super = User::factory()->superAdmin()->create();

        $course = $this->import($world, ['Les bases;Texte.;;;;']);
        $this->assertSame([], $this->ai->calls);

        $final = $course->chapters()->where('final_type', 'interrogation')->sole();
        $this->actingAs($super)->from(route('admin.courses.show', $course))
            ->post(route('admin.chapters.final.generate', [$course, $final]))
            ->assertSessionHas('error', 'L’IA n’est pas configurée sur ce serveur : ajoutez les questions manuellement.');
    }

    public function test_the_course_page_shows_a_progress_bar_while_the_questions_are_written(): void
    {
        $world = $this->createAcademicWorld();
        $super = User::factory()->superAdmin()->create();
        $course = $this->import($world, ['Les bases;Texte.;;;;'], auto: false);

        // Deuxième évaluation sur deux en cours de rédaction : au moins 50 %, jamais 100 % avant la fin.
        FinalAssessmentGenerator::rememberProgress($course, 1, 2, 'Rédaction des questions : Examen final');
        $this->actingAs($super)->get(route('admin.courses.show', $course))
            ->assertOk()
            ->assertSee('data-final-progress="'.route('admin.chapters.final.status', $course).'"', false)
            ->assertSee('role="progressbar"', false)
            ->assertSee('Rédaction des questions : Examen final')
            ->assertSee('1 / 2 évaluation(s)');
        $this->actingAs($super)->getJson(route('admin.chapters.final.status', $course))
            ->assertOk()
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('done', 1)
            ->assertJsonPath('total', 2)
            ->assertJsonPath('percent', fn (int $percent) => $percent >= 50 && $percent < 100);

        // Terminé : 100 %. Un étudiant n'a pas accès à l'avancement.
        FinalAssessmentGenerator::rememberStatus($course, 'done');
        $this->actingAs($super)->getJson(route('admin.chapters.final.status', $course))->assertJsonPath('percent', 100);
        $this->actingAs($world['student'])->getJson(route('admin.chapters.final.status', $course))
            ->assertDontSee('percent');
    }

    /**
     * @param  list<string>  $rows  lignes CSV « chapitre;contenu;question;type;choix;réponse »
     */
    private function import(array $world, array $rows, string $title = 'Cours importé', bool $auto = true): Course
    {
        $super = User::factory()->superAdmin()->create();
        $csv = implode("\n", ['Chapitre;Contenu;Question;Type;Choix;Réponse', ...$rows]);

        $this->actingAs($super)->postJson(route('admin.courses.import.store'), [
            'faculty_id' => $world['faculty']->id,
            'option_id' => $world['option']->id,
            'promotion_id' => $world['promotion']->id,
            'title' => $title,
            'auto_assessments' => $auto ? '1' : '0',
            'document' => UploadedFile::fake()->createWithContent('cours.csv', $csv),
        ])->assertStatus(202);

        return Course::query()->findOrFail(CourseImport::query()->latest('id')->firstOrFail()->course_id);
    }
}
