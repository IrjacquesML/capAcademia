<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesAcademicWorld;
use Tests\TestCase;

class CourseDescriptionEditorTest extends TestCase
{
    use CreatesAcademicWorld;
    use RefreshDatabase;

    public function test_staff_can_save_and_view_a_sanitized_formatted_course_description(): void
    {
        ['student' => $student, 'course' => $course] = $this->createAcademicWorld();
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)
            ->put(route('admin.courses.update', $course), [
                'title' => $course->title,
                'description' => '<h3>Présentation</h3><p>Une <strong>description</strong> formatée.</p><script>alert(1)</script><p onclick="alert(2)">Texte sûr</p>',
                'faculty_id' => $course->faculty_id,
                'option_id' => $course->option_id,
                'promotion_id' => $course->promotion_id,
                'is_published' => '1',
            ])
            ->assertRedirect(route('admin.courses.show', $course));

        $course->refresh();
        $this->assertStringContainsString('<strong>description</strong>', $course->description);
        $this->assertStringNotContainsString('<script', $course->description);
        $this->assertStringNotContainsString('onclick', $course->description);

        $this->actingAs($student)
            ->get(route('courses.show', $course))
            ->assertOk()
            ->assertSee('<h3', false)
            ->assertSee('<strong>description</strong>', false)
            ->assertDontSee('alert(1)', false);
    }

    public function test_course_form_exposes_the_rich_description_editor_and_image_upload(): void
    {
        ['course' => $course] = $this->createAcademicWorld();
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)
            ->get(route('admin.courses.edit', $course))
            ->assertOk()
            ->assertSee('data-rich-editor', false)
            ->assertSee('data-editor-surface', false)
            ->assertSee('data-image-upload-url', false)
            ->assertSee('Titre 6');
    }

    public function test_staff_can_upload_an_image_for_a_course_description(): void
    {
        Storage::fake('public');
        $admin = User::factory()->superAdmin()->create();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/pWQAAAAASUVORK5CYII=', true);

        $response = $this->actingAs($admin)
            ->postJson(route('admin.courses.description-images.store'), [
                'image' => UploadedFile::fake()->createWithContent('diagram.png', $png),
            ])
            ->assertOk()
            ->assertJsonStructure(['url']);

        $this->assertCount(1, Storage::disk('public')->allFiles('course-descriptions'));
    }
}
