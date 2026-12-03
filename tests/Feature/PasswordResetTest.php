<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_has_requested_placeholders_orange_button_and_forgot_password_link(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('placeholder="Masukkan Username atau Email"', false)
            ->assertSee('placeholder="Masukkan Kata Sandi"', false)
            ->assertSee('button--orange', false)
            ->assertSee('Lupa Kata Sandi?')
            ->assertSee(route('password.request'));
    }

    public function test_forgot_password_sends_a_reset_notification_and_keeps_feedback_generic(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $message = 'Jika alamat email tersebut terdaftar, kami akan mengirimkan tautan untuk mengatur ulang kata sandi.';

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status', $message);

        Notification::assertSentTo($user, ResetPassword::class);

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'unknown@example.test'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status', $message);
    }

    public function test_forgot_and_reset_password_pages_are_available_to_guests(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('Lupa kata sandi?')
            ->assertSee('Alamat email');

        $this->get(route('password.reset', ['token' => $token]))
            ->assertOk()
            ->assertSee('Atur ulang kata sandi')
            ->assertSee('name="token"', false);
    }

    public function test_valid_reset_token_updates_password_and_invalid_token_has_generic_feedback(): void
    {
        $user = User::factory()->create(['password' => 'old-password-value']);
        $token = Password::createToken($user);
        $newPassword = 'newpass12345';

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => $newPassword,
            'password_confirmation' => $newPassword,
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Kata sandi berhasil diperbarui. Silakan masuk dengan kata sandi baru.');

        $this->assertTrue(Hash::check($newPassword, $user->fresh()->password));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);

        $this->from(route('password.reset', ['token' => 'invalid-token']))
            ->post(route('password.update'), [
                'token' => 'invalid-token',
                'email' => $user->email,
                'password' => $newPassword,
                'password_confirmation' => $newPassword,
            ])
            ->assertRedirect(route('password.reset', ['token' => 'invalid-token']))
            ->assertSessionHasErrors([
                'email' => 'Tautan atau data pemulihan tidak valid atau sudah kedaluwarsa. Silakan minta tautan baru.',
            ]);
    }

    public function test_password_reset_rejects_passwords_outside_eight_to_twelve_characters(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);
        $originalPasswordHash = $user->password;

        $this->from(route('password.reset', ['token' => $token]))
            ->post(route('password.update'), [
                'token' => $token,
                'email' => $user->email,
                'password' => 'short77',
                'password_confirmation' => 'short77',
            ])->assertSessionHasErrors([
                'password' => 'Kata sandi baru minimal 8 karakter.',
            ]);

        $this->from(route('password.reset', ['token' => $token]))
            ->post(route('password.update'), [
                'token' => $token,
                'email' => $user->email,
                'password' => 'longpassword1',
                'password_confirmation' => 'longpassword1',
            ])->assertSessionHasErrors([
                'password' => 'Kata sandi baru maksimal 12 karakter.',
            ]);

        $this->assertSame($originalPasswordHash, $user->fresh()->password);
    }
}
