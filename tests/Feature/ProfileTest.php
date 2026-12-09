<?php

namespace Tests\Feature;

use App\Livewire\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_requires_authentication(): void
    {
        $this->get(route('profile'))->assertRedirect(route('login'));
    }

    public function test_admin_link_opens_the_authenticated_profile_page(): void
    {
        $user = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'password' => 'current-password',
        ]);

        $this->actingAs($user)
            ->get(route('profile'))
            ->assertOk()
            ->assertSee('Profil admin');
    }

    public function test_admin_can_update_account_details(): void
    {
        $user = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'password' => 'current-password',
        ]);

        Livewire::actingAs($user)
            ->test(Profile::class)
            ->set('name', 'Sandra')
            ->set('email', 'sandra@example.test')
            ->call('saveProfile')
            ->assertHasNoErrors()
            ->assertSee('Profil berhasil diperbarui.');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Sandra',
            'email' => 'sandra@example.test',
        ]);
    }

    public function test_admin_must_provide_the_current_password_to_change_it(): void
    {
        $user = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'password' => 'current-password',
        ]);

        Livewire::actingAs($user)
            ->test(Profile::class)
            ->set('current_password', 'incorrect-password')
            ->set('password', 'new-password-123')
            ->set('password_confirmation', 'new-password-123')
            ->call('updatePassword')
            ->assertHasErrors(['current_password']);

        $this->assertTrue(Hash::check('current-password', $user->fresh()->password));
    }

    public function test_admin_can_update_password_with_their_current_password(): void
    {
        $user = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'password' => 'current-password',
        ]);

        Livewire::actingAs($user)
            ->test(Profile::class)
            ->set('current_password', 'current-password')
            ->set('password', 'new-password-123')
            ->set('password_confirmation', 'new-password-123')
            ->call('updatePassword')
            ->assertHasNoErrors()
            ->assertSee('Kata sandi berhasil diperbarui.');

        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
    }
}
