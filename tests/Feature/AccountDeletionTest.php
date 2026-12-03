<?php

namespace Tests\Feature;

use App\Models\MaintenancePayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesAcademicWorld;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use CreatesAcademicWorld;
    use RefreshDatabase;

    public function test_the_privacy_policy_is_public_and_explains_how_to_delete_an_account(): void
    {
        $this->get(route('privacy'))
            ->assertOk()
            ->assertSee('Politique de confidentialité')
            ->assertSee('Supprimer votre compte')
            ->assertSee('Données collectées');
    }

    public function test_a_student_deletes_their_account_with_their_password(): void
    {
        $world = $this->createAcademicWorld();
        $student = $world['student'];
        $payment = MaintenancePayment::query()->create([
            'user_id' => $student->id, 'payer_name' => $student->name, 'period_start' => '2026-03-01', 'period_end' => '2026-03-31',
            'amount' => 1000, 'currency' => 'FC', 'operator' => 'M-Pesa', 'payer_phone' => '0811111111', 'reference' => 'REF1',
            'status' => MaintenancePayment::APPROVED,
        ]);

        $this->actingAs($student)->get(route('profile'))->assertOk()->assertSee('Supprimer mon compte');

        $this->actingAs($student)->from(route('profile'))->delete(route('account.destroy'), ['password' => 'mauvais'])
            ->assertSessionHasErrorsIn('deleteAccount', 'password');
        $this->assertModelExists($student);

        $this->actingAs($student)->delete(route('account.destroy'), ['password' => 'password'])
            ->assertRedirect(route('login'));
        $this->assertModelMissing($student);
        $this->assertGuest();

        // Le paiement reste pour la comptabilité, sans lien vers le compte supprimé.
        $this->assertNull($payment->fresh()->user_id);
        $this->assertSame($student->name, $payment->fresh()->payer_name);
    }

    public function test_the_mobile_app_can_delete_the_account(): void
    {
        $world = $this->createAcademicWorld();
        Sanctum::actingAs($world['student']);

        $this->postJson('/api/account/delete', ['password' => 'mauvais'])->assertUnprocessable();
        $this->postJson('/api/account/delete', ['password' => 'password'])->assertOk();
        $this->assertModelMissing($world['student']);
    }

    public function test_a_super_admin_cannot_delete_their_own_account(): void
    {
        $super = User::factory()->superAdmin()->create();

        $this->actingAs($super)->get(route('profile'))->assertOk()->assertDontSee('Supprimer mon compte');
        $this->actingAs($super)->delete(route('account.destroy'), ['password' => 'password'])
            ->assertSessionHasErrorsIn('deleteAccount', 'password');
        $this->assertModelExists($super);
    }
}
