<?php

namespace Tests\Feature;

use App\Enums\QuestionType;
use App\Models\Answer;
use App\Models\Question;
use App\Models\QuizAttempt;
use App\Services\QuizVariantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesAcademicWorld;
use Tests\TestCase;

class QuizRetakeVariantTest extends TestCase
{
    use CreatesAcademicWorld;
    use RefreshDatabase;

    public function test_a_retake_draws_questions_not_asked_in_the_previous_attempt(): void
    {
        $world = $this->createAcademicWorld();
        $this->addQuestions($world['quiz'], 5); // banque de 6 questions
        $world['quiz']->update(['questions_per_attempt' => 3]);

        $variants = app(QuizVariantService::class);

        $first = $variants->questionsFor($world['quiz']->fresh(), $world['student']);
        $this->assertCount(3, $first);

        // Rendu identique tant que la tentative n'est pas soumise (page affichée = page corrigée).
        $this->assertSame(
            $first->pluck('id')->all(),
            $variants->questionsFor($world['quiz']->fresh(), $world['student'])->pluck('id')->all(),
        );

        $this->submitAll($world, $first);

        $attempt = QuizAttempt::query()->sole();
        $this->assertSame(3, $attempt->max_score);
        $this->assertTrue($attempt->passed);
        $this->assertEqualsCanonicalizing($first->pluck('id')->all(), array_column($attempt->breakdown, 'question_id'));

        $second = $variants->questionsFor($world['quiz']->fresh(), $world['student']);
        $this->assertCount(3, $second);
        $this->assertEmpty(array_intersect($first->pluck('id')->all(), $second->pluck('id')->all()));
    }

    public function test_answers_to_questions_outside_the_draw_are_ignored(): void
    {
        $world = $this->createAcademicWorld();
        $this->addQuestions($world['quiz'], 3);
        $world['quiz']->update(['questions_per_attempt' => 2]);

        $drawn = app(QuizVariantService::class)->questionsFor($world['quiz']->fresh(), $world['student']);
        $notDrawn = $world['quiz']->questions()->whereNotIn('id', $drawn->pluck('id'))->with('answers')->get();

        $answers = [];
        foreach ($notDrawn as $question) {
            $answers[$question->id] = $question->answers->firstWhere('is_correct', true)->id;
        }

        $this->actingAs($world['student'])
            ->post(route('quizzes.submit', [$world['course'], $world['chapter'], $world['quiz']]), ['answers' => $answers]);

        $attempt = QuizAttempt::query()->sole();
        $this->assertSame(2, $attempt->max_score);
        $this->assertSame(0, $attempt->score);
    }

    public function test_the_chapter_page_and_api_show_only_the_drawn_questions(): void
    {
        $world = $this->createAcademicWorld();
        $this->addQuestions($world['quiz'], 4);
        $world['quiz']->update(['questions_per_attempt' => 2]);

        $drawn = app(QuizVariantService::class)->questionsFor($world['quiz']->fresh(), $world['student']);

        $this->actingAs($world['student'])
            ->get(route('chapters.show', [$world['course'], $world['chapter']]))
            ->assertOk()
            ->assertSee('Question 1/2');

        Sanctum::actingAs($world['student']);
        $json = $this->getJson('/api/courses/'.$world['course']->id.'/chapters/'.$world['chapter']->id)
            ->assertOk()
            ->json('chapter.quiz.questions');

        $this->assertSame($drawn->pluck('id')->all(), array_column($json, 'id'));
    }

    public function test_after_an_attempt_the_chapter_shows_the_correction_and_a_redo_button_but_no_form(): void
    {
        $world = $this->createAcademicWorld();
        $this->submitAll($world, app(QuizVariantService::class)->questionsFor($world['quiz'], $world['student']));

        $this->actingAs($world['student'])
            ->get(route('chapters.show', [$world['course'], $world['chapter']]))
            ->assertOk()
            ->assertSee('Votre dernier corrigé')
            ->assertSee('Refaire l’interrogation')
            ->assertDontSee('Soumettre l\'interrogation', false)
            ->assertDontSee('questionnaire inédit')
            ->assertDontSee('(IA)');
    }

    public function test_redo_shows_only_a_new_questionnaire_without_the_previous_correction(): void
    {
        $world = $this->createAcademicWorld();
        $this->addQuestions($world['quiz'], 5);
        $world['quiz']->update(['questions_per_attempt' => 3]);
        $first = app(QuizVariantService::class)->questionsFor($world['quiz']->fresh(), $world['student']);
        $this->submitAll($world, $first);

        $second = app(QuizVariantService::class)->questionsFor($world['quiz']->fresh(), $world['student']);

        $response = $this->actingAs($world['student'])
            ->get(route('chapters.show', [$world['course'], $world['chapter'], 'refaire' => 1]))
            ->assertOk()
            ->assertSee('Nouvelle tentative — nouvelles questions')
            ->assertSee('Soumettre l\'interrogation', false)
            ->assertDontSee('Votre dernier corrigé');

        // Les questions affichées sont celles du nouveau tirage, différentes de la tentative précédente.
        foreach ($second as $question) {
            $response->assertSee('name="answers['.$question->id.']"', false);
        }
        foreach ($first as $question) {
            $response->assertDontSee('name="answers['.$question->id.']"', false);
        }
    }

    public function test_the_ai_retake_is_never_offered_to_students(): void
    {
        $world = $this->createAcademicWorld();
        $this->submitAll($world, app(QuizVariantService::class)->questionsFor($world['quiz'], $world['student']));
        $attempt = QuizAttempt::query()->sole();

        $this->actingAs($world['student'])
            ->get(route('quizzes.result', [$world['course'], $world['chapter'], $world['quiz'], $attempt]))
            ->assertOk()
            ->assertSee('Refaire l\'interrogation', false)
            ->assertDontSee('questionnaire IA');

        $this->actingAs($world['student'])
            ->post(route('practice.store', [$world['course'], $world['chapter'], $world['quiz']]))
            ->assertNotFound();
    }

    public function test_a_stale_questionnaire_is_rejected_and_the_new_series_is_shown(): void
    {
        $world = $this->createAcademicWorld();
        $this->addQuestions($world['quiz'], 5);
        $world['quiz']->update(['questions_per_attempt' => 3]);
        $first = app(QuizVariantService::class)->questionsFor($world['quiz']->fresh(), $world['student']);

        $this->actingAs($world['student'])
            ->get(route('chapters.show', [$world['course'], $world['chapter']]))
            ->assertSee('name="series" value="0"', false);

        $answers = $first->mapWithKeys(fn ($q) => [$q->id => $q->answers->firstWhere('is_correct', true)->id])->all();
        $url = route('quizzes.submit', [$world['course'], $world['chapter'], $world['quiz']]);

        $this->actingAs($world['student'])->post($url, ['answers' => $answers, 'series' => 0])->assertRedirect();

        // Même formulaire renvoyé (double clic, autre onglet) : refusé, rien n'est enregistré.
        $this->actingAs($world['student'])->post($url, ['answers' => $answers, 'series' => 0])
            ->assertRedirect(route('chapters.show', [$world['course'], $world['chapter'], 'refaire' => 1]).'#interrogation')
            ->assertSessionHas('error');
        $this->assertSame(1, QuizAttempt::query()->count());

        // La série suivante est acceptée.
        $this->actingAs($world['student'])->post($url, ['answers' => [$world['question']->id => null], 'series' => 1])->assertRedirect();
        $this->assertSame(2, QuizAttempt::query()->count());
    }

    public function test_the_api_exposes_the_series_and_answers_409_to_a_stale_submission(): void
    {
        $world = $this->createAcademicWorld();
        Sanctum::actingAs($world['student']);
        $base = '/api/courses/'.$world['course']->id.'/chapters/'.$world['chapter']->id;

        $this->assertSame(0, $this->getJson($base)->assertOk()->json('chapter.quiz.series'));

        $submit = $base.'/quizzes/'.$world['quiz']->id;
        $this->postJson($submit, ['answers' => [$world['question']->id => $world['correctAnswer']->id], 'series' => 0])->assertOk();
        $this->postJson($submit, ['answers' => [$world['question']->id => $world['correctAnswer']->id], 'series' => 0])
            ->assertStatus(409)
            ->assertJson(['stale' => true]);

        $this->assertSame(1, $this->getJson($base)->json('chapter.quiz.series'));
        $this->assertSame(1, QuizAttempt::query()->count());
    }

    public function test_once_the_bank_is_exhausted_failed_questions_come_back_before_mastered_ones(): void
    {
        $world = $this->createAcademicWorld();
        $this->addQuestions($world['quiz'], 3); // banque de 4 questions
        $world['quiz']->update(['questions_per_attempt' => 2]);
        $variants = app(QuizVariantService::class);

        // Série 1 : tout juste. Série 2 : tout faux. Toutes les questions ont été vues.
        $mastered = $variants->questionsFor($world['quiz']->fresh(), $world['student']);
        $this->submitAll($world, $mastered);
        $failed = $variants->questionsFor($world['quiz']->fresh(), $world['student']);
        $this->actingAs($world['student'])
            ->post(route('quizzes.submit', [$world['course'], $world['chapter'], $world['quiz']]), [
                'answers' => $failed->mapWithKeys(fn ($q) => [$q->id => null])->all(),
            ]);
        $this->assertSame(2, QuizAttempt::query()->count());

        $third = $variants->questionsFor($world['quiz']->fresh(), $world['student']);
        $this->assertEqualsCanonicalizing($failed->pluck('id')->all(), $third->pluck('id')->all());
    }

    public function test_a_draw_larger_than_the_bank_asks_every_question_once(): void
    {
        $world = $this->createAcademicWorld();
        $this->addQuestions($world['quiz'], 2);
        $world['quiz']->update(['questions_per_attempt' => 50]);

        $drawn = app(QuizVariantService::class)->questionsFor($world['quiz']->fresh(), $world['student']);

        $this->assertCount(3, $drawn);
        $this->assertCount(3, $drawn->pluck('id')->unique());
    }

    private function addQuestions($quiz, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $question = Question::factory()->create([
                'quiz_id' => $quiz->id,
                'type' => QuestionType::MultipleChoice,
                'points' => 1,
                'position' => $i + 2,
            ]);
            Answer::factory()->correct()->create(['question_id' => $question->id, 'position' => 1]);
            Answer::factory()->create(['question_id' => $question->id, 'position' => 2]);
        }
    }

    private function submitAll(array $world, $questions): void
    {
        $answers = [];
        foreach ($questions as $question) {
            $answers[$question->id] = $question->answers->firstWhere('is_correct', true)->id;
        }

        $this->actingAs($world['student'])
            ->post(route('quizzes.submit', [$world['course'], $world['chapter'], $world['quiz']]), ['answers' => $answers])
            ->assertRedirect();
    }
}
