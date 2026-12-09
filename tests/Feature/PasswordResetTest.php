<?php

namespace Tests\Feature;

use App\Livewire\ForgotPassword;
use App\Livewire\ResetPassword;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_open_the_password_recovery_flow_from_login(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee(route('password.request'));

        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('Lupa kata sandi?');
    }

    public function test_reset_link_response_does_not_disclose_unknown_emails(): void
    {
        Notification::fake();

        Livewire::test(ForgotPassword::class)
            ->set('email', 'unknown@example.test')
            ->call('sendResetLink')
            ->assertHasNoErrors()
            ->assertSee('Jika email tersebut terdaftar, tautan reset kata sandi akan dikirim.');

        Notification::assertNothingSent();
    }

    public function test_admin_can_reset_their_password_with_a_valid_email_token(): void
    {
        Notification::fake();
        $user = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'password' => 'old-password-123',
        ]);

        Livewire::test(ForgotPassword::class)
            ->set('email', $user->email)
            ->call('sendResetLink')
            ->assertSee('Jika email tersebut terdaftar, tautan reset kata sandi akan dikirim.');

        Notification::assertSentTo($user, ResetPasswordNotification::class);
        $token = Notification::sent($user, ResetPasswordNotification::class)->first()->token;

        Livewire::test(ResetPassword::class, ['token' => $token])
            ->set('email', $user->email)
            ->set('password', 'new-password-123')
            ->set('password_confirmation', 'new-password-123')
            ->call('resetPassword')
            ->assertHasNoErrors()
            ->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
    }

    public function test_invalid_reset_token_does_not_change_the_password(): void
    {
        $user = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'password' => 'old-password-123',
        ]);

        Livewire::test(ResetPassword::class, ['token' => 'invalid-token'])
            ->set('email', $user->email)
            ->set('password', 'new-password-123')
            ->set('password_confirmation', 'new-password-123')
            ->call('resetPassword')
            ->assertHasErrors(['email']);

        $this->assertTrue(Hash::check('old-password-123', $user->fresh()->password));
    }
}
