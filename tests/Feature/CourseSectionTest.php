<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\CourseSection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesAcademicWorld;
use Tests\TestCase;

/**
 * Parties d'un cours : elles regroupent des chapitres, sans en être.
 */
class CourseSectionTest extends TestCase
{
    use CreatesAcademicWorld;
    use RefreshDatabase;

    public function test_students_see_chapters_grouped_by_part_on_the_web_and_in_the_api(): void
    {
        $world = $this->createAcademicWorld();
        $section = CourseSection::query()->create([
            'course_id' => $world['course']->id,
            'title' => 'I. Le concept et les bases',
            'introduction' => '<p>Dans cette partie, beaucoup de théorie.</p>',
            'conclusion' => '<p>Direction la seconde partie.</p>',
            'position' => 1,
        ]);
        $world['chapter']->update(['section_id' => $section->id]);
        Chapter::query()->create([
            'course_id' => $world['course']->id,
            'title' => 'Annexe hors partie',
            'slug' => 'annexe-2',
            'content' => '<p>Annexe.</p>',
            'position' => 2,
            'is_published' => true,
        ]);

        $this->actingAs($world['student'])
            ->get(route('courses.show', $world['course']))
            ->assertOk()
            ->assertSeeInOrder([
                'Sommaire',
                'I. Le concept et les bases',
                'Dans cette partie, beaucoup de théorie.',
                $world['chapter']->title,
                'Direction la seconde partie.',
                'Annexe hors partie',
            ]);

        $this->actingAs($world['student'])
            ->get(route('chapters.show', [$world['course'], $world['chapter']]))
            ->assertOk()
            ->assertSee('I. Le concept et les bases');

        Sanctum::actingAs($world['student']);
        $this->getJson('/api/courses/'.$world['course']->id)
            ->assertOk()
            ->assertJsonPath('course.sections.0.title', 'I. Le concept et les bases')
            ->assertJsonPath('course.sections.0.introduction', '<p>Dans cette partie, beaucoup de théorie.</p>')
            ->assertJsonPath('course.chapters.0.section_id', $section->id)
            ->assertJsonPath('course.chapters.1.section_id', null);
    }

    public function test_an_admin_manages_parts_and_deleting_one_keeps_its_chapters(): void
    {
        $world = $this->createAcademicWorld();
        $super = User::factory()->superAdmin()->create();
        $course = $world['course'];

        $this->actingAs($super)
            ->post(route('admin.sections.store', $course), ['title' => 'I. Les bases'])
            ->assertRedirect(route('admin.courses.show', $course));
        $section = CourseSection::query()->sole();

        $this->actingAs($super)
            ->put(route('admin.sections.update', [$course, $section]), [
                'title' => 'I. Les bases du réseau',
                'introduction' => '<p>Intro</p><script>alert(1)</script>',
                'conclusion' => "Premier paragraphe.\n\nSecond paragraphe.",
            ])
            ->assertRedirect();
        $section->refresh();
        $this->assertSame('I. Les bases du réseau', $section->title);
        $this->assertStringNotContainsString('<script', (string) $section->introduction);
        $this->assertSame('<p>Premier paragraphe.</p><p>Second paragraphe.</p>', $section->conclusion);

        // Rattacher le chapitre à la partie.
        $this->actingAs($super)
            ->put(route('admin.chapters.update', [$course, $world['chapter']]), [
                'title' => $world['chapter']->title,
                'content' => '<p>Contenu</p>',
                'section_id' => $section->id,
            ])
            ->assertRedirect();
        $this->assertSame($section->id, $world['chapter']->fresh()->section_id);

        $this->actingAs($super)
            ->get(route('admin.courses.show', $course))
            ->assertOk()
            ->assertSeeInOrder(['Parties et chapitres', 'I. Les bases du réseau', $world['chapter']->title]);

        // Une modification sans le champ « partie » ne détache pas le chapitre.
        $this->actingAs($super)
            ->put(route('admin.chapters.update', [$course, $world['chapter']]), ['title' => 'Nouveau titre', 'content' => '<p>Contenu</p>'])
            ->assertRedirect();
        $this->assertSame($section->id, $world['chapter']->fresh()->section_id);

        $this->actingAs($super)
            ->delete(route('admin.sections.destroy', [$course, $section]))
            ->assertRedirect();
        $this->assertSame(0, CourseSection::query()->count());
        $this->assertNull($world['chapter']->fresh()->section_id); // chapitre conservé, sans partie
    }

    public function test_a_chapter_cannot_be_attached_to_a_part_of_another_course(): void
    {
        $world = $this->createAcademicWorld();
        $other = $this->createAcademicWorld();
        $super = User::factory()->superAdmin()->create();
        $foreign = CourseSection::query()->create(['course_id' => $other['course']->id, 'title' => 'Autre cours', 'position' => 1]);

        $this->actingAs($super)
            ->put(route('admin.chapters.update', [$world['course'], $world['chapter']]), [
                'title' => 'Titre',
                'content' => '<p>Contenu</p>',
                'section_id' => $foreign->id,
            ])
            ->assertSessionHasErrors('section_id');

        // Une partie d'un autre cours n'est pas modifiable via ce cours.
        $this->actingAs($super)
            ->put(route('admin.sections.update', [$world['course'], $foreign]), ['title' => 'Piratage'])
            ->assertNotFound();

        $this->assertNull($world['chapter']->fresh()->section_id);
    }

    public function test_a_student_cannot_manage_parts(): void
    {
        $world = $this->createAcademicWorld();

        $this->actingAs($world['student'])
            ->post(route('admin.sections.store', $world['course']), ['title' => 'Intrus'])
            ->assertRedirect(); // l'espace d'administration renvoie les étudiants ailleurs

        $this->assertSame(0, CourseSection::query()->count());
    }
}
