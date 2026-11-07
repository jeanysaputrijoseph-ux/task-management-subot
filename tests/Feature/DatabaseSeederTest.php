<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_requested_super_admin_and_accepts_username_or_email_login(): void
    {
        config([
            'admin.super_admin.name' => 'Super Admin',
            'admin.super_admin.username' => 'superadmin',
            'admin.super_admin.email' => 'superadmin@sukarobot.local',
            'admin.super_admin.password' => 'SuperAdmin123!',
        ]);

        $unrelatedUser = User::factory()->create([
            'email' => 'existing@example.test',
            'name' => 'Existing User',
            'role' => 'staff',
        ]);

        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $admin = User::query()->where('email', 'superadmin@sukarobot.local')->firstOrFail();
        $this->assertSame('superadmin', $admin->username);
        $this->assertSame('super_admin', $admin->role);
        $this->assertNull($admin->branch_id);
        $this->assertSame(1, User::query()->where('email', 'superadmin@sukarobot.local')->count());
        $this->assertTrue(Hash::check('SuperAdmin123!', $admin->password));
        $this->assertModelExists($unrelatedUser);
        $this->assertSame('staff', $unrelatedUser->fresh()->role);

        $this->post(route('login.store'), [
            'email' => 'superadmin',
            'password' => 'SuperAdmin123!',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($admin);

        $this->post(route('logout'));
        $this->post(route('login.store'), [
            'email' => 'superadmin@sukarobot.local',
            'password' => 'SuperAdmin123!',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($admin);
        $this->get(route('dashboard'))->assertOk()->assertSee('Selamat datang, Super Admin!');
    }

    public function test_seeder_requires_credentials_when_local_defaults_are_unavailable(): void
    {
        config([
            'admin.super_admin.username' => null,
            'admin.super_admin.email' => null,
            'admin.super_admin.password' => null,
        ]);
        $this->app['env'] = 'production';
        $this->expectException(RuntimeException::class);

        $this->app->make(SuperAdminSeeder::class)->run();
    }
}
