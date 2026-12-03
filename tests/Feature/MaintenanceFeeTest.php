<?php

namespace Tests\Feature;

use App\Models\MaintenancePayment;
use App\Models\User;
use App\Services\MaintenanceFeeService;
use App\Support\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesAcademicWorld;
use Tests\TestCase;

class MaintenanceFeeTest extends TestCase
{
    use CreatesAcademicWorld;
    use RefreshDatabase;

    private function enableFees(array $overrides = []): void
    {
        app(PlatformSettings::class)->save(array_merge([
            'fees_enabled' => true,
            'fee_amount' => 1000,
            'fee_currency' => 'FC',
            'fee_period_months' => 1,
            'fee_due_day' => 8,
            'fee_start_month' => 1,
            'fee_grace_days' => 7,
            'mobile_money_accounts' => json_encode([['operator' => 'M-Pesa (Vodacom)', 'number' => '0812345678', 'name' => 'HEC-KIN']]),
        ], $overrides));
    }

    /** Étudiant inscrit de longue date, au 20 mars 2026 (délai de grâce du mois de mars écoulé le 8). */
    private function overdueStudent(): array
    {
        $world = $this->createAcademicWorld();
        $world['student']->forceFill(['created_at' => Carbon::parse('2025-09-01')])->save();
        $this->travelTo(Carbon::parse('2026-03-20 10:00'));
        $this->enableFees();

        return $world;
    }

    public function test_fees_are_off_by_default_and_nothing_is_blocked(): void
    {
        $world = $this->createAcademicWorld();
        $world['student']->forceFill(['created_at' => now()->subYear()])->save();

        $this->actingAs($world['student'])->get(route('courses.show', $world['course']))
            ->assertOk()
            ->assertDontSee('Frais de maintenance');
        $this->assertFalse(app(MaintenanceFeeService::class)->isBlocked($world['student']));
    }

    public function test_only_the_super_admin_edits_the_settings_and_fees_need_a_mobile_money_number(): void
    {
        Storage::fake('public');
        $super = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $payload = [
            'platform_name' => 'Campus HEC', 'platform_tagline' => 'Apprendre partout', 'institution_name' => 'HEC-KIN',
            'contact_email' => 'contact@example.org', 'contact_phone' => '+243 81 000 0000', 'contact_whatsapp' => '', 'contact_address' => 'Kinshasa',
            'footer_text' => 'Campus numérique officiel.', 'footer_credit' => 'Développé par ML DATA', 'privacy_policy' => '',
            'fees_enabled' => '1', 'fee_amount' => 1000, 'fee_currency' => 'FC', 'fee_period_months' => 3, 'fee_due_day' => 5, 'fee_start_month' => 10, 'fee_grace_days' => 10,
            'fee_instructions' => 'Indiquez votre nom en motif.',
            'accounts' => [['operator' => '', 'number' => '', 'name' => '']],
        ];

        $this->actingAs($admin)->get(route('admin.settings.edit'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.payments.index'))->assertForbidden();

        // Frais activés sans aucun numéro : refusé.
        $this->actingAs($super)->from(route('admin.settings.edit'))->put(route('admin.settings.update'), $payload)
            ->assertSessionHasErrors('accounts');
        $this->assertFalse(app(MaintenanceFeeService::class)->enabled());

        $payload['accounts'] = [
            ['operator' => 'Orange Money', 'number' => '0899 000 111', 'name' => 'Caisse HEC'],
            ['operator' => '', 'number' => '', 'name' => ''],
        ];
        $payload['logo'] = UploadedFile::fake()->image('logo.png', 200, 200);
        $this->actingAs($super)->put(route('admin.settings.update'), $payload)
            ->assertRedirect(route('admin.settings.edit'))
            ->assertSessionHas('status');

        $settings = app(PlatformSettings::class);
        $this->assertTrue(app(MaintenanceFeeService::class)->enabled());
        $this->assertSame(3, $settings->feePeriodMonths());
        $this->assertSame(5, $settings->feeDueDay());
        $this->assertSame(10, $settings->feeStartMonth());
        $this->assertSame([['operator' => 'Orange Money', 'number' => '0899 000 111', 'name' => 'Caisse HEC']], $settings->mobileMoneyAccounts());
        Storage::disk('public')->assertExists($settings->string('logo_path'));

        // Identité, pied de page et coordonnées repris partout (page de connexion, API publique de l'application).
        $this->post('/logout');
        $this->get(route('login'))->assertOk()
            ->assertSee('<title>Connexion — Campus HEC</title>', false)
            ->assertSee('Campus numérique officiel.')
            ->assertSee('contact@example.org')
            ->assertSee('Développé par ML DATA');
        $this->getJson('/api/settings')->assertOk()
            ->assertJsonPath('platform.name', 'Campus HEC')
            ->assertJsonPath('footer.credit', 'Développé par ML DATA')
            ->assertJsonPath('privacy_url', route('privacy'));
    }

    public function test_periods_follow_the_calendar(): void
    {
        $this->enableFees(['fee_period_months' => 3]);
        [$start, $end] = app(MaintenanceFeeService::class)->periodFor(Carbon::parse('2026-05-17'));

        $this->assertSame('2026-04-01', $start->toDateString());
        $this->assertSame('2026-06-30', $end->toDateString());
    }

    public function test_the_super_admin_decides_when_students_pay(): void
    {
        // Trimestriel, cycle à partir d'octobre (année académique), à payer avant le 10.
        $this->enableFees(['fee_period_months' => 3, 'fee_start_month' => 10, 'fee_due_day' => 10]);
        $fees = app(MaintenanceFeeService::class);

        [$start, $end] = $fees->periodFor(Carbon::parse('2026-11-15'));
        $this->assertSame(['2026-10-01', '2026-12-31'], [$start->toDateString(), $end->toDateString()]);
        $this->assertSame('2026-10-10', $fees->deadlineFor($start)->toDateString());

        [$start, $end] = $fees->periodFor(Carbon::parse('2027-02-01'));
        $this->assertSame(['2027-01-01', '2027-03-31'], [$start->toDateString(), $end->toDateString()]);

        [$start] = $fees->periodFor(Carbon::parse('2026-09-30'));
        $this->assertSame('2026-07-01', $start->toDateString());

        // Aperçu des prochaines échéances sur la page des paramètres.
        $this->travelTo(Carbon::parse('2026-11-15'));
        $this->actingAs(User::factory()->superAdmin()->create())->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertSee('Prochaines échéances')
            ->assertSee('10 octobre 2026')
            ->assertSee('10 janvier 2027');
    }

    public function test_a_student_keeps_access_during_the_grace_period_then_courses_are_suspended(): void
    {
        $world = $this->createAcademicWorld();
        $world['student']->forceFill(['created_at' => Carbon::parse('2025-09-01')])->save();
        $this->enableFees();

        // 5 mars : dans le délai de grâce (jusqu'au 8) → accès, avec rappel.
        $this->travelTo(Carbon::parse('2026-03-05 09:00'));
        $this->actingAs($world['student'])->get(route('courses.show', $world['course']))
            ->assertOk()
            ->assertSee('à payer avant le 8 mars 2026')
            ->assertSee('Payer maintenant');

        // 20 mars : délai écoulé → cours suspendus (web et application), le reste reste ouvert.
        $this->travelTo(Carbon::parse('2026-03-20 09:00'));
        $this->actingAs($world['student'])->get(route('courses.show', $world['course']))
            ->assertRedirect(route('payments.show'));
        $this->actingAs($world['student'])->get(route('chapters.show', [$world['course'], $world['chapter']]))
            ->assertRedirect(route('payments.show'));
        $this->actingAs($world['student'])->get(route('profile'))->assertOk()->assertSee('accès aux cours suspendu');
        $this->actingAs($world['student'])->get(route('dashboard'))->assertOk();
        $this->actingAs($world['student'])->get(route('payments.show'))
            ->assertOk()
            ->assertSee('Accès aux cours suspendu')
            ->assertSee('0812345678')
            ->assertSee('1 000 FC');

        Sanctum::actingAs($world['student']);
        $this->getJson('/api/courses/'.$world['course']->id)
            ->assertStatus(402)
            ->assertJsonPath('code', 'maintenance_fee_required');
        $this->getJson('/api/payments')->assertOk()
            ->assertJsonPath('fees.state', 'overdue')
            ->assertJsonPath('fees.blocked', true)
            ->assertJsonPath('accounts.0.number', '0812345678');
    }

    public function test_a_new_student_gets_the_grace_period_from_registration(): void
    {
        $this->travelTo(Carbon::parse('2026-03-20 09:00'));
        $world = $this->createAcademicWorld(); // inscrit le 20 mars
        $this->enableFees();

        $this->actingAs($world['student'])->get(route('courses.show', $world['course']))->assertOk();
        $this->assertSame('2026-03-27', app(MaintenanceFeeService::class)->status($world['student'])['deadline']->toDateString());
    }

    public function test_a_declared_payment_restores_access_and_the_super_admin_validates_it(): void
    {
        $world = $this->overdueStudent();
        $student = $world['student'];
        $super = User::factory()->superAdmin()->create();

        $this->actingAs($student)->post(route('payments.store'), [
            'operator' => 'M-Pesa (Vodacom)', 'payer_phone' => '0811111111', 'reference' => 'mp 2603 abcd',
        ])->assertRedirect(route('payments.show'))->assertSessionHas('status');

        $payment = MaintenancePayment::query()->sole();
        $this->assertSame('MP2603ABCD', $payment->reference);
        $this->assertSame('2026-03-01', $payment->period_start->toDateString());
        $this->assertSame(1000, $payment->amount);
        $this->assertSame('0812345678', $payment->receiving_number);

        // En attente de validation : l'accès revient ; pas de seconde déclaration pour la même période.
        $this->actingAs($student)->get(route('courses.show', $world['course']))->assertOk()->assertSee('en attente de validation');
        $this->actingAs($student)->post(route('payments.store'), [
            'operator' => 'M-Pesa (Vodacom)', 'payer_phone' => '0811111111', 'reference' => 'AUTRE123',
        ])->assertSessionHasErrors('reference');

        // Un autre étudiant ne peut pas réutiliser la même référence.
        $other = User::factory()->student()->create(['created_at' => Carbon::parse('2025-01-01')]);
        $this->actingAs($other)->post(route('payments.store'), [
            'operator' => 'M-Pesa (Vodacom)', 'payer_phone' => '0822222222', 'reference' => 'MP2603ABCD',
        ])->assertSessionHasErrors('reference');

        // Le super administrateur voit le paiement à vérifier et le valide.
        $this->actingAs($super)->get(route('admin.payments.index'))->assertOk()->assertSee('MP2603ABCD')->assertSee($student->name);
        $this->actingAs($super)->post(route('admin.payments.approve', $payment))->assertSessionHas('status');
        $this->assertSame(MaintenancePayment::APPROVED, $payment->fresh()->status);
        $this->assertSame('paid', app(MaintenanceFeeService::class)->status($student)['state']);

        // Déjà traité : pas de double validation.
        $this->actingAs($super)->post(route('admin.payments.reject', $payment))->assertSessionHasErrors('payment');

        // À jour : il peut payer d'avance la période suivante (avril).
        $this->actingAs($student)->post(route('payments.store'), [
            'operator' => 'M-Pesa (Vodacom)', 'payer_phone' => '0811111111', 'reference' => 'AVRIL001',
        ])->assertSessionHas('status');
        $this->assertSame('2026-04-01', MaintenancePayment::query()->where('reference', 'AVRIL001')->sole()->period_start->toDateString());
    }

    public function test_a_rejected_payment_blocks_again_and_the_student_can_declare_another(): void
    {
        $world = $this->overdueStudent();
        $super = User::factory()->superAdmin()->create();

        Sanctum::actingAs($world['student']);
        $this->postJson('/api/payments', ['operator' => 'M-Pesa (Vodacom)', 'payer_phone' => '0811111111', 'reference' => 'FAUX0001'])
            ->assertCreated()
            ->assertJsonPath('fees.state', 'pending');

        $payment = MaintenancePayment::query()->sole();
        $this->actingAs($super)->post(route('admin.payments.reject', $payment), ['review_note' => 'Transaction introuvable.']);
        $this->assertSame('overdue', app(MaintenanceFeeService::class)->status($world['student'])['state']);

        $this->actingAs($world['student'])->get(route('payments.show'))->assertOk()->assertSee('Transaction introuvable.');
        Sanctum::actingAs($world['student']);
        $this->postJson('/api/payments', ['operator' => 'M-Pesa (Vodacom)', 'payer_phone' => '0811111111', 'reference' => 'VRAI0002'])
            ->assertCreated();
        // Opérateur absent de la liste : refusé.
        $this->postJson('/api/payments', ['operator' => 'Banque X', 'payer_phone' => '0811111111', 'reference' => 'XX0003'])
            ->assertUnprocessable();
    }

    public function test_staff_are_never_asked_to_pay(): void
    {
        $this->overdueStudent();
        $teacher = User::factory()->teacher()->create(['created_at' => Carbon::parse('2025-01-01')]);

        $this->assertFalse(app(MaintenanceFeeService::class)->isBlocked($teacher));
    }
}
