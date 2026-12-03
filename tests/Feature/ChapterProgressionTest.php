<?php

namespace Tests\Feature;

use App\Enums\QuestionType;
use App\Enums\UserRole;
use App\Models\Answer;
use App\Models\Chapter;
use App\Models\Question;
use App\Models\Quiz;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAcademicWorld;
use Tests\TestCase;

class ChapterProgressionTest extends TestCase
{
    use CreatesAcademicWorld;
    use RefreshDatabase;

    public function test_every_chapter_is_open_and_the_course_is_shown_in_full(): void
    {
        [$world, $chapterTwo] = $this->worldWithTwoChapters();
        $chapterTwo->update(['content' => '<p>Contenu du deuxième chapitre.</p>']);

        // Plus de progression chapitre par chapitre : le 2e chapitre est ouvert sans rien avoir fait.
        $this->actingAs($world['student'])
            ->get(route('chapters.show', [$world['course'], $chapterTwo]))
            ->assertOk()
            ->assertSee($chapterTwo->title);

        // La page du cours affiche tout le contenu, en entier.
        $this->actingAs($world['student'])
            ->get(route('courses.show', $world['course']))
            ->assertOk()
            ->assertSeeInOrder(['Sommaire', $world['chapter']->title, $chapterTwo->title, 'Contenu du deuxième chapitre.'])
            ->assertDontSee('Verrouillé');
    }

    public function test_word_html_formatting_is_rendered_in_the_chapter(): void
    {
        $world = $this->createAcademicWorld();
        $world['chapter']->update([
            'content' => '<p style="text-align: justify">Un <strong>algorithme</strong> est une suite.</p><p>Texte aligné à gauche.</p>',
        ]);

        // La mise en forme du document est respectée : la justification demandée est conservée,
        // et aucune justification n'est imposée au texte qui n'en demande pas.
        $this->actingAs($world['student'])
            ->get(route('chapters.show', [$world['course'], $world['chapter']]))
            ->assertOk()
            ->assertSee('<strong>algorithme</strong>', false)
            ->assertDontSee('&lt;strong&gt;')
            ->assertSee('<p style="text-align: justify">Un', false)
            ->assertSee('<p>Texte aligné à gauche.</p>', false);
    }

    public function test_submitting_the_previous_quiz_unlocks_the_next_chapter(): void
    {
        [$world, $chapterTwo] = $this->worldWithTwoChapters();

        $this->actingAs($world['student'])
            ->post(route('quizzes.submit', [
                $world['course'],
                $world['chapter'],
                $world['quiz'],
            ]), [
                'answers' => [
                    $world['question']->id => $world['correctAnswer']->id,
                ],
            ])
            ->assertRedirect();

        $this->actingAs($world['student'])
            ->get(route('chapters.show', [$world['course'], $chapterTwo]))
            ->assertOk()
            ->assertSee($chapterTwo->title);
    }

    public function test_a_failed_quiz_still_unlocks_the_next_chapter(): void
    {
        [$world, $chapterTwo] = $this->worldWithTwoChapters();
        $wrongAnswer = $world['question']->answers()->where('is_correct', false)->first();

        $this->actingAs($world['student'])
            ->post(route('quizzes.submit', [
                $world['course'],
                $world['chapter'],
                $world['quiz'],
            ]), [
                'answers' => [
                    $world['question']->id => $wrongAnswer->id,
                ],
            ])
            ->assertRedirect();

        $this->actingAs($world['student'])
            ->get(route('chapters.show', [$world['course'], $chapterTwo]))
            ->assertOk();
    }

    public function test_a_student_cannot_submit_a_final_assessment_before_finishing_the_course(): void
    {
        [$world, $chapterTwo] = $this->worldWithTwoChapters();
        // Le 2e « chapitre » est l'interrogation générale : elle attend que le chapitre 1 soit fait.
        $chapterTwo->update(['is_final' => true, 'final_type' => 'interrogation']);
        $quizTwo = $chapterTwo->quiz;
        $questionTwo = $quizTwo->questions()->first();
        $answerTwo = $questionTwo->answers()->where('is_correct', true)->first();

        $this->actingAs($world['student'])
            ->post(route('quizzes.submit', [
                $world['course'],
                $chapterTwo,
                $quizTwo,
            ]), [
                'answers' => [
                    $questionTwo->id => $answerTwo->id,
                ],
            ])
            ->assertForbidden();
    }

    public function test_a_teacher_can_open_any_chapter(): void
    {
        [$world, $chapterTwo] = $this->worldWithTwoChapters();
        $teacher = $world['student']->replicate();
        $teacher->email = 'teacher-unlock@univ.test';
        $teacher->role = UserRole::Teacher;
        $teacher->save();

        $this->actingAs($teacher)
            ->get(route('chapters.show', [$world['course'], $chapterTwo]))
            ->assertOk();
    }

    /**
     * @return array{0: array<string, mixed>, 1: Chapter}
     */
    private function worldWithTwoChapters(): array
    {
        $world = $this->createAcademicWorld();

        $chapterTwo = Chapter::factory()->create([
            'course_id' => $world['course']->id,
            'position' => 2,
            'is_published' => true,
            'title' => 'Chapitre verrouillé de test',
        ]);

        $quizTwo = Quiz::factory()->create([
            'chapter_id' => $chapterTwo->id,
            'passing_score' => 50,
        ]);

        $questionTwo = Question::factory()->create([
            'quiz_id' => $quizTwo->id,
            'type' => QuestionType::MultipleChoice,
            'points' => 1,
            'position' => 1,
        ]);

        Answer::factory()->correct()->create([
            'question_id' => $questionTwo->id,
            'position' => 1,
        ]);
        Answer::factory()->create([
            'question_id' => $questionTwo->id,
            'position' => 2,
        ]);

        $chapterTwo->load(['quiz.questions.answers']);

        return [$world, $chapterTwo];
    }
}
