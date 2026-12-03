<?php

namespace Tests\Feature;

use App\Models\ClassChangeRequest;
use App\Models\Course;
use App\Models\Faculty;
use App\Models\Option;
use App\Models\Promotion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesAcademicWorld;
use Tests\TestCase;

class ClassChangeRequestTest extends TestCase
{
    use CreatesAcademicWorld;
    use RefreshDatabase;

    /**
     * Une autre classe (même faculté, autre option et autre niveau) qui a un cours publié.
     *
     * @return array{option: Option, promotion: Promotion, course: Course}
     */
    private function otherClass(Faculty $faculty): array
    {
        $option = Option::factory()->create(['faculty_id' => $faculty->id]);
        $promotion = Promotion::factory()->create();
        $course = Course::factory()->create([
            'faculty_id' => $faculty->id,
            'option_id' => $option->id,
            'promotion_id' => $promotion->id,
            'is_published' => true,
        ]);

        return compact('option', 'promotion', 'course');
    }

    private function request(array $world, array $target, array $extra = []): TestResponse
    {
        return $this->actingAs($world['student'])
            ->from(route('profile'))
            ->post(route('profile.class-change.store'), [
                'faculty_id' => $world['faculty']->id,
                'option_id' => $target['option']->id,
                'promotion_id' => $target['promotion']->id,
            ] + $extra);
    }

    public function test_a_student_requests_a_class_change_and_keeps_the_current_class_meanwhile(): void
    {
        $world = $this->createAcademicWorld();
        $target = $this->otherClass($world['faculty']);
        $admin = User::factory()->admin()->create(['faculty_id' => $world['faculty']->id]);

        $this->request($world, $target, ['reason' => 'Passage en L2'])
            ->assertRedirect(route('profile'))
            ->assertSessionHas('status');

        $request = ClassChangeRequest::query()->sole();
        $this->assertSame(ClassChangeRequest::PENDING, $request->status);
        $this->assertSame('Passage en L2', $request->reason);
        $this->assertSame($world['option']->id, $request->from_option_id);

        // Rien ne change tant que l'administration n'a pas validé.
        $this->assertSame($world['option']->id, $world['student']->fresh()->option_id);

        // L'administrateur de la faculté est prévenu.
        $this->assertSame(1, $admin->unreadNotifications()->count());

        $this->actingAs($world['student'])->get(route('profile'))
            ->assertOk()
            ->assertSee('Demande en attente de validation')
            ->assertSee($target['option']->name);
    }

    public function test_invalid_requests_are_refused(): void
    {
        $world = $this->createAcademicWorld();

        // Sa classe actuelle.
        $this->request($world, ['option' => $world['option'], 'promotion' => $world['promotion']])
            ->assertSessionHasErrors('promotion_id', null, 'classChange');

        // Une classe sans aucun cours publié.
        $empty = ['option' => Option::factory()->create(['faculty_id' => $world['faculty']->id]), 'promotion' => Promotion::factory()->create()];
        $this->request($world, $empty)->assertSessionHasErrors('promotion_id', null, 'classChange');

        // Une option d'une autre faculté.
        $foreign = Option::factory()->create();
        $this->request($world, ['option' => $foreign, 'promotion' => $world['promotion']])
            ->assertSessionHasErrors('option_id', null, 'classChange');

        $this->assertSame(0, ClassChangeRequest::query()->count());

        // Une seule demande en attente à la fois.
        $target = $this->otherClass($world['faculty']);
        $this->request($world, $target);
        $this->request($world, $this->otherClass($world['faculty']))->assertSessionHas('error');
        $this->assertSame(1, ClassChangeRequest::query()->count());
    }

    public function test_an_admin_of_the_faculty_approves_and_the_student_changes_class(): void
    {
        $world = $this->createAcademicWorld();
        $target = $this->otherClass($world['faculty']);
        $admin = User::factory()->admin()->create(['faculty_id' => $world['faculty']->id]);
        $this->request($world, $target);
        $request = ClassChangeRequest::query()->sole();

        $this->actingAs($admin)->get(route('admin.class-changes.index'))
            ->assertOk()
            ->assertSee($world['student']->name);

        $this->actingAs($admin)
            ->post(route('admin.class-changes.approve', $request))
            ->assertSessionHas('status');

        $student = $world['student']->fresh();
        $this->assertSame($target['option']->id, $student->option_id);
        $this->assertSame($target['promotion']->id, $student->promotion_id);
        $this->assertSame(ClassChangeRequest::APPROVED, $request->fresh()->status);
        $this->assertSame($admin->id, $request->fresh()->reviewed_by);

        // L'étudiant voit maintenant les cours de sa nouvelle classe, plus ceux de l'ancienne.
        $this->actingAs($student)->get(route('courses.index'))
            ->assertSee($target['course']->title)
            ->assertDontSee($world['course']->title);
    }

    public function test_a_rejection_is_shown_to_the_student_with_the_reason(): void
    {
        $world = $this->createAcademicWorld();
        $target = $this->otherClass($world['faculty']);
        $super = User::factory()->superAdmin()->create();
        $this->request($world, $target);
        $request = ClassChangeRequest::query()->sole();

        $this->actingAs($super)
            ->post(route('admin.class-changes.reject', $request), ['review_note' => 'Dossier incomplet'])
            ->assertSessionHas('status');

        $this->assertSame(ClassChangeRequest::REJECTED, $request->fresh()->status);
        $this->assertSame($world['option']->id, $world['student']->fresh()->option_id);

        $this->actingAs($world['student'])->get(route('profile'))
            ->assertSee('Dossier incomplet')
            ->assertSee('Envoyer la demande');
    }

    public function test_an_admin_of_another_faculty_can_neither_see_nor_handle_the_request(): void
    {
        $world = $this->createAcademicWorld();
        $target = $this->otherClass($world['faculty']);
        $outsider = User::factory()->admin()->create(['faculty_id' => Faculty::factory()->create()->id]);
        $this->request($world, $target);
        $request = ClassChangeRequest::query()->sole();

        $this->actingAs($outsider)->get(route('admin.class-changes.index'))
            ->assertOk()
            ->assertDontSee($world['student']->name);

        $this->actingAs($outsider)->post(route('admin.class-changes.approve', $request))->assertNotFound();
        $this->actingAs($outsider)->post(route('admin.class-changes.reject', $request))->assertNotFound();

        $this->assertSame(ClassChangeRequest::PENDING, $request->fresh()->status);
    }

    public function test_a_student_can_cancel_only_their_own_pending_request(): void
    {
        $world = $this->createAcademicWorld();
        $target = $this->otherClass($world['faculty']);
        $this->request($world, $target);
        $request = ClassChangeRequest::query()->sole();

        $other = User::factory()->student()->create([
            'faculty_id' => $world['faculty']->id,
            'option_id' => $world['option']->id,
            'promotion_id' => $world['promotion']->id,
        ]);
        $this->actingAs($other)->delete(route('profile.class-change.destroy', $request))->assertNotFound();
        $this->assertSame(ClassChangeRequest::PENDING, $request->fresh()->status);

        $this->actingAs($world['student'])->delete(route('profile.class-change.destroy', $request))->assertSessionHas('status');
        $this->assertSame(ClassChangeRequest::CANCELLED, $request->fresh()->status);
    }

    public function test_staff_do_not_get_the_class_change_form(): void
    {
        $world = $this->createAcademicWorld();
        $admin = User::factory()->admin()->create(['faculty_id' => $world['faculty']->id]);

        $this->actingAs($admin)->get(route('profile'))->assertOk()->assertDontSee('Changer de classe');
        $this->actingAs($admin)->post(route('profile.class-change.store'), [])->assertForbidden();
    }
}
