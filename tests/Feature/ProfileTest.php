<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_open_own_profile_form(): void
    {
        $user = User::factory()->create(['name' => 'Siti Aminah', 'role' => 'staff']);

        $response = $this->actingAs($user)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Informasi Utama')
            ->assertSee('Keamanan')
            ->assertSee('name="name"', false)
            ->assertSee('name="email"', false)
            ->assertSee('name="avatar"', false)
            ->assertSee('name="current_password"', false)
            ->assertSee('minlength="8" maxlength="12"', false)
            ->assertSee('data-password-toggle', false)
            ->assertSee('Profile')
            ->assertDontSee('Unggah Foto Baru')
            ->assertSee('Gunakan format JPG/PNG, maks. 2MB.')
            ->assertSee('Logout')
            ->assertSee('sidebar-profile-menu__trigger')
            ->assertSee('<span class="profile-avatar" aria-hidden="true">S</span>', false)
            ->assertSeeInOrder([
                '<div class="profile-photo__avatar" aria-hidden="true">',
                '<span>S</span>',
            ], false);

        $this->assertSame(3, substr_count($response->getContent(), 'data-password-toggle'));
    }

    public function test_guest_is_redirected_to_login_from_profile(): void
    {
        $this->get(route('profile.edit'))->assertRedirect(route('login'));
    }

    public function test_user_can_update_own_profile_without_changing_role_or_branch(): void
    {
        $branch = $this->createTestBranch('Tasikmalaya');
        $otherBranch = $this->createTestBranch('Bogor');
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

    public function test_user_can_change_own_password_with_current_password(): void
    {
        $user = User::factory()->create(['role' => 'staff']);

        $this->actingAs($user)->put(route('profile.password.update'), [
            'current_password' => 'password',
            'password' => 'newpass1',
            'password_confirmation' => 'newpass1',
        ])->assertRedirect(route('profile.edit'));

        $this->assertTrue(Hash::check('newpass1', $user->fresh()->password));
    }

    public function test_password_change_rejects_passwords_outside_eight_to_twelve_characters(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        $originalPasswordHash = $user->password;

        $this->actingAs($user)->from(route('profile.edit'))->put(route('profile.password.update'), [
            'current_password' => 'password',
            'password' => 'short77',
            'password_confirmation' => 'short77',
        ])->assertSessionHasErrors([
            'password' => 'Kata sandi baru minimal 8 karakter.',
        ]);

        $this->from(route('profile.edit'))->put(route('profile.password.update'), [
            'current_password' => 'password',
            'password' => 'longpassword1',
            'password_confirmation' => 'longpassword1',
        ])->assertSessionHasErrors([
            'password' => 'Kata sandi baru maksimal 12 karakter.',
        ]);

        $this->assertSame($originalPasswordHash, $user->fresh()->password);
    }

    public function test_password_change_rejects_an_incorrect_current_password(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        $originalPasswordHash = $user->password;

        $this->actingAs($user)->put(route('profile.password.update'), [
            'current_password' => 'incorrect-current-password',
            'password' => 'newpass1',
            'password_confirmation' => 'newpass1',
        ])->assertSessionHasErrors('current_password');

        $this->assertSame($originalPasswordHash, $user->fresh()->password);
    }

    public function test_user_can_upload_a_profile_photo_and_replace_the_previous_photo(): void
    {
        Storage::fake('public');
        $previousPhotoPath = 'profile-photos/previous.png';
        Storage::disk('public')->put($previousPhotoPath, 'previous photo');
        $user = User::factory()->create([
            'role' => 'staff',
            'profile_photo_path' => $previousPhotoPath,
        ]);
        $pngContent = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/VKkAAAAASUVORK5CYII=');
        $avatar = UploadedFile::fake()->createWithContent('avatar.png', $pngContent);

        $this->actingAs($user)->put(route('profile.update'), [
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'avatar' => $avatar,
        ])->assertRedirect(route('profile.edit'))->assertSessionHas('status');

        $user = $user->fresh();
        $this->assertNotSame($previousPhotoPath, $user->profile_photo_path);
        Storage::disk('public')->assertExists($user->profile_photo_path);
        Storage::disk('public')->assertMissing($previousPhotoPath);
    }

    public function test_profile_photo_upload_rejects_non_image_files(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['role' => 'staff']);

        $this->actingAs($user)->post(route('profile.avatar.update'), [
            'avatar' => UploadedFile::fake()->createWithContent('avatar.svg', '<svg></svg>'),
        ])->assertSessionHasErrors('avatar');

        $this->assertNull($user->fresh()->profile_photo_path);
        Storage::disk('public')->assertDirectoryEmpty('profile-photos');
    }

    public function test_profile_photo_upload_rejects_files_over_two_megabytes(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['role' => 'staff']);
        $pngContent = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/VKkAAAAASUVORK5CYII=');
        $oversizedAvatar = UploadedFile::fake()->createWithContent(
            'avatar.png',
            str_pad($pngContent, (2 * 1024 * 1024) + 1, "\0"),
        );

        $this->actingAs($user)->from(route('profile.edit'))->followingRedirects()->post(route('profile.avatar.update'), [
            'avatar' => $oversizedAvatar,
        ])->assertOk()->assertSeeText('Ukuran foto profil maksimal 2MB.');

        $this->assertNull($user->fresh()->profile_photo_path);
        Storage::disk('public')->assertDirectoryEmpty('profile-photos');
    }

    public function test_user_can_remove_a_profile_photo_to_restore_initials(): void
    {
        Storage::fake('public');
        $photoPath = 'profile-photos/avatar.png';
        Storage::disk('public')->put($photoPath, 'profile photo');
        $user = User::factory()->create([
            'role' => 'staff',
            'profile_photo_path' => $photoPath,
        ]);

        $this->actingAs($user)->delete(route('profile.avatar.destroy'))
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('status');

        $this->assertNull($user->fresh()->profile_photo_path);
        Storage::disk('public')->assertMissing($photoPath);
    }

    public function test_profile_update_rejects_an_email_used_by_another_user(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        $otherUser = User::factory()->create(['email' => 'taken@example.test']);

        $this->actingAs($user)->put(route('profile.update'), [
            'name' => $user->name,
            'username' => $user->username,
            'email' => $otherUser->email,
        ])->assertSessionHasErrors('email');

        $this->assertSame($user->email, $user->fresh()->email);
    }
}
