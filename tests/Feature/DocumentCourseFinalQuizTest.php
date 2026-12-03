<?php

namespace Tests\Feature;

use App\Enums\QuestionType;
use App\Models\Answer;
use App\Models\AuditEvent;
use App\Models\Chapter;
use App\Models\Course;
use App\Models\CourseImport;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesAcademicWorld;
use Tests\TestCase;

/**
 * Cours importé : lu d'un seul tenant (« document »), interrogations de chapitre conservées, puis
 * deux évaluations de fin de cours : l'interrogation générale (ouverte quand tous les chapitres sont
 * faits) et l'examen final (ouvert après l'interrogation générale).
 */
class DocumentCourseFinalQuizTest extends TestCase
{
    use CreatesAcademicWorld;
    use RefreshDatabase;

    public function test_an_imported_file_ends_with_a_general_quiz_and_a_final_exam(): void
    {
        Storage::fake('local');
        $world = $this->createAcademicWorld();
        $super = User::factory()->superAdmin()->create();

        $csv = implode("\n", [
            'Chapitre;Contenu;Question;Type;Choix;Réponse',
            'Les bases;Un réseau relie des machines.;Un hub est-il intelligent ?;vrai_faux;;faux',
            'Le matériel;Câbles et commutateurs.;;;;',
            // Lignes des évaluations finales : elles alimentent ces évaluations, pas des chapitres.
            'Interrogation générale;;Combien de couches dans le modèle OSI ?;qcm;5 | 7 | 9;b',
            'Interrogation générale;;Le routeur relie des réseaux.;vrai_faux;;vrai',
            'Examen final;;Quel matériel relie deux réseaux ?;qcm;Hub | Routeur | Câble;b',
        ]);

        $this->actingAs($super)->postJson(route('admin.courses.import.store'), [
            'faculty_id' => $world['faculty']->id,
            'option_id' => $world['option']->id,
            'promotion_id' => $world['promotion']->id,
            'document' => UploadedFile::fake()->createWithContent('reseaux.csv', $csv),
        ])->assertStatus(202);

        $course = Course::query()->with('chapters.quiz.questions')->findOrFail(CourseImport::query()->sole()->course_id);

        $this->assertTrue($course->isDocument());
        $this->assertSame(['Les bases', 'Le matériel', 'Interrogation générale', 'Examen final'], $course->chapters->pluck('title')->all());
        $this->assertSame(1, $course->chapters[0]->quiz->questions->count()); // interrogation de chapitre conservée

        [$general, $exam] = [$course->chapters[2], $course->chapters[3]];
        $this->assertSame(['interrogation', true, 2], [$general->final_type, $general->is_published, $general->quiz->questions->count()]);
        $this->assertSame(['examen', true, 1], [$exam->final_type, $exam->is_published, $exam->quiz->questions->count()]);

        $report = CourseImport::query()->sole()->report;
        $this->assertContains('Interrogation générale créé(e) à la fin du cours : 2 question(s) reprises du fichier.', $report);
        $this->assertContains('Examen final créé(e) à la fin du cours : 1 question(s) reprises du fichier.', $report);
    }

    public function test_the_general_quiz_opens_after_the_whole_course_and_the_exam_after_the_general_quiz(): void
    {
        $world = $this->createAcademicWorld();
        $course = $world['course'];
        $course->update(['layout' => Course::LAYOUT_DOCUMENT]);
        $world['chapter']->update(['content' => '<p>Contenu du premier chapitre.</p>']);

        $second = Chapter::query()->create([
            'course_id' => $course->id, 'title' => 'Deuxième chapitre', 'slug' => 'deuxieme-2',
            'content' => '<p>Contenu du deuxième chapitre.</p>', 'position' => 2, 'is_published' => true,
        ]);
        [$general, $generalQuiz, $generalQuestion, $generalAnswer] = $this->finalWithQuestion($course, 3, 'interrogation', 'Interrogation générale');
        [$exam] = $this->finalWithQuestion($course, 4, 'examen', 'Examen final');
        $student = $world['student'];

        // Tout le contenu est lisible d'un seul tenant ; les deux évaluations finales sont verrouillées.
        $this->actingAs($student)->get(route('courses.show', $course))
            ->assertOk()
            ->assertSeeInOrder(['Sommaire', 'Contenu du premier chapitre.', 'Passer l’interrogation du chapitre', 'Contenu du deuxième chapitre.', 'La lecture s’enregistre automatiquement pendant que vous lisez.', '★ Interrogation générale', '★ Examen final'])
            ->assertSee('data-auto-read="'.route('chapters.read', [$course, $second]).'"', false)
            ->assertSee('encore 2 chapitre(s) à lire.', false)
            ->assertSee('data-read-zone', false)
            ->assertSee('S’ouvrira après : interrogation générale.', false);

        $this->actingAs($student)->get(route('chapters.show', [$course, $second]))->assertOk(); // lisible sans ordre imposé
        $this->actingAs($student)->get(route('chapters.show', [$course, $general]))->assertRedirect();
        $this->actingAs($student)->get(route('chapters.show', [$course, $exam]))->assertRedirect();

        // Tout le cours LU (affiché à l'écran) : l'interrogation générale s'ouvre, même si l'interrogation
        // du premier chapitre n'a pas été passée ; l'examen reste fermé.
        $this->actingAs($student)
            ->from(route('courses.show', $course))
            ->post(route('chapters.read', [$course, $second]), ['ancre' => 'chapitre-'.$second->id])
            ->assertRedirect(route('courses.show', $course).'#chapitre-'.$second->id);
        $this->actingAs($student)->get(route('chapters.show', [$course, $general]))->assertRedirect();
        $this->actingAs($student)->postJson(route('chapters.read', [$course, $world['chapter']]))
            ->assertOk()
            ->assertJsonPath('final.unlocked', true);

        $this->actingAs($student)->get(route('chapters.show', [$course, $general]))->assertOk();
        $this->actingAs($student)->get(route('chapters.show', [$course, $exam]))->assertRedirect();

        // Interrogation générale passée : l'examen final s'ouvre.
        $this->actingAs($student)->post(route('quizzes.submit', [$course, $general, $generalQuiz]), [
            'answers' => [$generalQuestion->id => $generalAnswer->id],
        ]);
        $this->actingAs($student)->get(route('chapters.show', [$course, $exam]))->assertOk();
        $this->actingAs($student)->get(route('courses.show', $course))->assertSee('Commencer : examen final');

        Sanctum::actingAs($student);
        $this->getJson('/api/courses/'.$course->id)
            ->assertOk()
            ->assertJsonPath('course.layout', 'document')
            ->assertJsonPath('course.chapters.2.final_type', 'interrogation')
            ->assertJsonPath('course.chapters.3.final_type', 'examen')
            ->assertJsonPath('course.chapters.3.is_unlocked', true);
    }

    public function test_the_course_and_chapter_tables_of_contents_link_to_each_section_and_the_api_sends_readable_html(): void
    {
        $world = $this->createAcademicWorld();
        $course = $world['course'];
        $course->update(['layout' => Course::LAYOUT_DOCUMENT]);
        $chapter = $world['chapter'];
        $chapter->update(['content' => '<h3>1. Définition</h3><p><span style="font-size: 11pt">Texte.</span></p><h4>a. Production</h4><p>Suite.</p><h3>2. Finalités</h3><p>Fin.</p>']);
        $anchor = 'c'.$chapter->id.'-1-definition';

        // Sommaire du cours : parties/chapitres ET intertitres, avec leurs ancres.
        $this->actingAs($world['student'])->get(route('courses.show', $course))
            ->assertOk()
            ->assertSee('href="#'.$anchor.'"', false)
            ->assertSee('<h3 id="'.$anchor.'">', false)
            ->assertSee('aria-label="Revenir au sommaire"', false)
            ->assertSee('↳ Début du chapitre');

        // Page du chapitre : « Dans ce chapitre ».
        $this->actingAs($world['student'])->get(route('chapters.show', [$course, $chapter]))
            ->assertOk()
            ->assertSeeInOrder(['Dans ce chapitre', '1. Définition', 'a. Production', '2. Finalités'])
            ->assertDontSee('font-size: 11pt', false);

        // API (application mobile) : HTML prêt à afficher + sommaire.
        Sanctum::actingAs($world['student']);
        $this->getJson('/api/courses/'.$course->id.'/chapters/'.$chapter->id)
            ->assertOk()
            ->assertJsonPath('chapter.sections.0.id', $anchor)
            ->assertJsonPath('chapter.sections.1.level', 4)
            ->assertJsonPath('chapter.content_html', fn (string $html) => str_contains($html, '<h3 id="'.$anchor.'">') && ! str_contains($html, '11pt'));
    }

    public function test_reading_is_recorded_automatically_in_the_background_without_any_button(): void
    {
        $world = $this->createAcademicWorld();
        $course = $world['course'];
        $course->update(['layout' => Course::LAYOUT_DOCUMENT]);
        $world['chapter']->quiz->delete(); // chapitre sans interrogation : la lecture suffit
        $second = Chapter::query()->create([
            'course_id' => $course->id, 'title' => 'Deuxième chapitre', 'slug' => 'deuxieme-2',
            'content' => '<p>Suite.</p>', 'position' => 2, 'is_published' => true,
        ]);
        [$general] = $this->finalWithQuestion($course, 3, 'interrogation', 'Interrogation générale');
        $student = $world['student'];

        // Aucun bouton visible : seulement le repère de fin de chapitre (le bouton n'existe qu'en <noscript>).
        $html = $this->actingAs($student)->get(route('chapters.show', [$course, $world['chapter']]))->assertOk()->getContent();
        $this->assertStringContainsString('La lecture s’enregistre automatiquement', $html);
        $this->assertStringNotContainsString('Marquer comme lu', $html);
        $visible = preg_replace('#<noscript>.*?</noscript>#s', '', $html);
        $this->assertStringNotContainsString('J’ai lu ce chapitre', $visible);

        // Envoi automatique (arrière-plan, JSON) : chapitre lu, chapitre suivant débloqué, évaluation pas encore ouverte.
        $this->actingAs($student)->postJson(route('chapters.read', [$course, $world['chapter']]))
            ->assertOk()
            ->assertJson(['read' => true, 'next_url' => route('chapters.show', [$course, $second]), 'final' => ['title' => 'Interrogation générale', 'unlocked' => false]]);

        // Dernier chapitre lu : l'interrogation générale s'ouvre ; la page peut afficher son lien sans se recharger.
        $this->actingAs($student)->postJson(route('chapters.read', [$course, $second]))
            ->assertOk()
            ->assertJsonPath('final.unlocked', true)
            ->assertJsonPath('final.url', route('chapters.show', [$course, $general]).'#interrogation');

        // Renvois répétés (la page revient sur la fin du chapitre) : une seule entrée au journal d'activité.
        $this->actingAs($student)->postJson(route('chapters.read', [$course, $second]))->assertOk();
        $this->assertSame(1, AuditEvent::query()->where('user_id', $student->id)->where('action', 'chapter_read')
            ->where('meta->chapter_id', $second->id)->count());

        // Évaluation finale : pas de lecture automatique (elle se « fait » en soumettant l'interrogation).
        $this->actingAs($student)->get(route('chapters.show', [$course, $general]))->assertOk()->assertDontSee('data-auto-read=', false);
    }

    public function test_an_automatic_read_on_a_locked_final_assessment_is_refused(): void
    {
        $world = $this->createAcademicWorld();
        [$general] = $this->finalWithQuestion($world['course'], 2, 'interrogation', 'Interrogation générale');

        // Le chapitre 1 n'est pas fait : l'interrogation générale reste fermée, même pour une « lecture ».
        $this->actingAs($world['student'])->postJson(route('chapters.read', [$world['course'], $general]))->assertStatus(423);
        $this->assertNull($general->progress()->first());
    }

    public function test_clicking_anywhere_on_a_course_card_opens_the_course(): void
    {
        $world = $this->createAcademicWorld();
        $course = $world['course'];
        $link = '<a href="'.route('courses.show', $course).'" aria-label="Ouvrir le cours '.e($course->title).'"';

        // « Mes cours », accueil et progression : la carte (ou l'en-tête du cours) EST le lien ; plus de bouton « Ouvrir ».
        foreach (['courses.index', 'dashboard', 'progress'] as $page) {
            $html = $this->actingAs($world['student'])->get(route($page))->assertOk()->getContent();
            $this->assertStringContainsString($link, $html, $page);
            $this->assertStringContainsString('course-card', $html, $page);
            $this->assertStringNotContainsString('Ouvrir →', $html, $page);
        }
    }

    public function test_admin_adds_the_final_assessments_in_order_and_they_stay_after_new_chapters(): void
    {
        $world = $this->createAcademicWorld();
        $super = User::factory()->superAdmin()->create();
        $course = $world['course'];

        // L'examen d'abord, puis l'interrogation générale : elle se place quand même AVANT l'examen.
        $this->actingAs($super)->post(route('admin.chapters.final.store', [$course, 'examen']))->assertRedirect();
        $this->actingAs($super)->post(route('admin.chapters.final.store', [$course, 'interrogation']))->assertRedirect();
        $this->actingAs($super)->post(route('admin.chapters.final.store', [$course, 'interrogation']))->assertRedirect(); // pas de doublon

        // Un chapitre ajouté ensuite passe avant les deux évaluations.
        $this->actingAs($super)->post(route('admin.chapters.store', $course), ['title' => 'Nouveau chapitre', 'content' => 'Texte.']);

        $this->assertSame(
            [$world['chapter']->title, 'Nouveau chapitre', 'Interrogation générale', 'Examen final'],
            $course->chapters()->pluck('title')->all(),
        );
        $this->assertSame([1, 2, 3, 4], $course->chapters()->pluck('position')->all());

        $this->actingAs($super)->get(route('admin.courses.show', $course))
            ->assertOk()
            ->assertSeeInOrder(['Évaluations de fin de cours', '★ Interrogation générale', 'invisible des étudiants', '★ Examen final']);

        // Enregistrer des questions rend l'examen visible.
        $exam = $course->chapters()->where('final_type', 'examen')->sole();
        $this->assertFalse($exam->is_published);
        $this->actingAs($super)->put(route('admin.quizzes.update', [$course, $exam]), [
            'title' => 'Examen final',
            'passing_score' => 50,
            'questions' => [[
                'type' => 'multiple_choice',
                'prompt' => 'Question d’examen ?',
                'points' => 1,
                'choices' => ['Oui', 'Non'],
                'correct' => 0,
            ]],
        ])->assertSessionHasNoErrors();
        $this->assertTrue($exam->fresh()->is_published);

        $this->actingAs($super)->post(route('admin.chapters.final.store', [$course, 'inconnu']))->assertNotFound();
    }

    /**
     * @return array{0: Chapter, 1: Quiz, 2: Question, 3: Answer}
     */
    private function finalWithQuestion(Course $course, int $position, string $type, string $title): array
    {
        $final = Chapter::query()->create([
            'course_id' => $course->id, 'title' => $title, 'slug' => $type, 'content' => '<p>Fin du cours.</p>',
            'position' => $position, 'is_published' => true, 'is_final' => true, 'final_type' => $type,
        ]);
        $quiz = Quiz::query()->create(['chapter_id' => $final->id, 'title' => $title, 'passing_score' => 50]);
        $question = Question::query()->create(['quiz_id' => $quiz->id, 'type' => QuestionType::MultipleChoice, 'prompt' => $title.' ?', 'points' => 1, 'position' => 1]);
        $correct = Answer::query()->create(['question_id' => $question->id, 'label' => 'Oui', 'is_correct' => true, 'position' => 1]);
        Answer::query()->create(['question_id' => $question->id, 'label' => 'Non', 'is_correct' => false, 'position' => 2]);

        return [$final, $quiz, $question, $correct];
    }
}
