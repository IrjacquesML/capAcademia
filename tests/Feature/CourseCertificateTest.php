<?php

namespace Tests\Feature;

use App\Models\ChapterProgress;
use App\Models\QuizAttempt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAcademicWorld;
use Tests\TestCase;

class CourseCertificateTest extends TestCase
{
    use CreatesAcademicWorld;
    use RefreshDatabase;

    public function test_a_student_gets_a_certificate_only_after_completing_and_passing_every_quiz(): void
    {
        $world = $this->createAcademicWorld();

        $this->actingAs($world['student'])
            ->get(route('certificates.index'))
            ->assertOk()
            ->assertSee('Formations en cours')
            ->assertDontSee(route('certificates.show', $world['course']));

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
            'percentage' => 100,
            'passed' => true,
            'submitted_at' => now(),
        ]);

        $this->actingAs($world['student'])
            ->get(route('certificates.index'))
            ->assertOk()
            ->assertSee('Brevets disponibles')
            ->assertSee(route('certificates.show', $world['course']));

        $this->get(route('certificates.show', $world['course']))
            ->assertOk()
            ->assertSee('Brevet de réussite')
            ->assertSee('Imprimer / Enregistrer en PDF')
            ->assertSee($world['student']->name)
            ->assertSee($world['course']->title);
    }
}
