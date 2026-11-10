<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_open_own_profile_form(): void
    {
        $user = User::factory()->create(['role' => 'staff']);

        $this->actingAs($user)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Informasi Akun')
            ->assertSee('name="name"', false)
            ->assertSee('name="email"', false)
            ->assertSee('name="password"', false)
            ->assertSee('Profile')
            ->assertSee('Logout')
            ->assertSee('sidebar-profile-menu__trigger');
    }

    public function test_guest_is_redirected_to_login_from_profile(): void
    {
        $this->get(route('profile.edit'))->assertRedirect(route('login'));
    }

    public function test_user_can_update_own_profile_without_changing_role_or_branch(): void
    {
        $branch = Branch::query()->create(['name' => 'Tasikmalaya']);
        $otherBranch = Branch::query()->create(['name' => 'Bogor']);
        $user = User::factory()->create([
            'name' => 'Old Name',
            'username' => 'old-name',
            'email' => 'old@example.test',
            'role' => 'staff',
            'branch_id' => $branch->id,
        ]);
        $passwordHash = $user->password;

        $this->actingAs($user)->put(route('profile.update'), [
            'name' => 'Updated Name',
            'username' => 'updated-name',
            'email' => 'updated@example.test',
            'password' => '',
            'password_confirmation' => '',
            'role' => 'super_admin',
            'branch_id' => $otherBranch->id,
            'is_active' => false,
        ])->assertRedirect(route('profile.edit'))->assertSessionHas('status');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Updated Name',
            'username' => 'updated-name',
            'email' => 'updated@example.test',
            'role' => 'staff',
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
        $this->assertSame($passwordHash, $user->fresh()->password);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'user.profile_updated',
        ]);
    }

    public function test_user_can_change_own_password_from_profile(): void
    {
        $user = User::factory()->create(['role' => 'staff']);

        $this->actingAs($user)->put(route('profile.update'), [
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'password' => 'a-new-secure-password',
            'password_confirmation' => 'a-new-secure-password',
        ])->assertRedirect(route('profile.edit'));

        $this->assertTrue(Hash::check('a-new-secure-password', $user->fresh()->password));
    }

    public function test_profile_update_rejects_an_email_used_by_another_user(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        $otherUser = User::factory()->create(['email' => 'taken@example.test']);

        $this->actingAs($user)->put(route('profile.update'), [
            'name' => $user->name,
            'username' => $user->username,
            'email' => $otherUser->email,
            'password' => '',
            'password_confirmation' => '',
        ])->assertSessionHasErrors('email');

        $this->assertSame($user->email, $user->fresh()->email);
    }
}
