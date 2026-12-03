<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileAndPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_any_authenticated_user_can_upload_and_remove_their_own_profile_photo(): void
    {
        Storage::fake('public');
        $user = User::factory()->student()->create();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/pWQAAAAASUVORK5CYII=', true);

        $this->actingAs($user)
            ->post(route('profile.photo.update'), [
                'photo' => UploadedFile::fake()->createWithContent('avatar.png', $png),
            ])
            ->assertRedirect();

        $user->refresh();
        $this->assertNotNull($user->profile_photo_path);
        Storage::disk('public')->assertExists($user->profile_photo_path);
        $this->get(route('profile'))->assertOk()->assertSee($user->profilePhotoUrl(), false);

        $path = $user->profile_photo_path;
        $this->delete(route('profile.photo.delete'))->assertRedirect();
        $this->assertNull($user->fresh()->profile_photo_path);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_a_user_can_request_a_password_reset_and_reset_their_password(): void
    {
        Notification::fake();
        $user = User::factory()->student()->create(['email' => 'reset@capacademia.test']);

        $this->get(route('login'))->assertOk()->assertSee(route('password.request'));
        $this->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect()
            ->assertSessionHas('status');

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });

        $this->assertNotNull($token);
        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHas('status');

        $this->assertTrue(password_verify('new-password-123', $user->fresh()->password));
    }
}
