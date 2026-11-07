<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Division;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_requires_login_and_displays_empty_database_state(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create(['name' => 'Super Admin', 'role' => 'super_admin']))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Selamat datang')
            ->assertSee('<div class="sidebar__profile-copy"><strong>Super Admin</strong><small>Super Admin</small></div>', false)
            ->assertSee('Belum ada task')
            ->assertDontSee('MOCK DATA')
            ->assertSee('Total Tasks')
            ->assertDontSee('topbar__users')
            ->assertDontSee('topbar__create')
            ->assertDontSee('profile-avatar--button')
            ->assertDontSee('welcome-card__actions')
            ->assertSee('alt="Sukarobot Academy"', false)
            ->assertSee('images/sukarobot-academy.png')
            ->assertSeeInOrder([
                'Dashboard',
                'Workspace',
                'Task Management',
                'Users Management',
                'Organization',
                'Branch Management',
                'Division Management',
                'Monitoring',
                'Reports & Analytics',
                'Audit Trail',
                'Preference',
                'Settings',
            ])
            ->assertSee('Pengaturan belum tersedia')
            ->assertSee('<title>Dashboard Super Admin · Sukarobot</title>', false);
    }

    public function test_dashboard_uses_the_super_admin_url_and_redirects_the_legacy_url(): void
    {
        $this->assertSame('/dashboard-super-admin', parse_url(route('dashboard'), PHP_URL_PATH));

        $this->get('/dashboard')->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_login_regenerates_authentication_and_logout_ends_the_session(): void
    {
        $user = User::factory()->create(['email' => 'admin@example.test', 'password' => 'correct-password']);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'correct-password',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);

        $this->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_creating_a_task_persists_its_organization_and_activity_log(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $assignee = User::factory()->create();

        $this->actingAs($admin)->post(route('tasks.store'), [
            'title' => 'Periksa robot lini produksi',
            'description' => 'Pemeriksaan rutin',
            'branch' => 'Cabang Jakarta',
            'division' => 'Maintenance',
            'assignee_id' => $assignee->id,
            'due_at' => now()->addDay()->format('Y-m-d H:i:s'),
            'priority' => 'high',
        ])->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('branches', ['name' => 'Cabang Jakarta']);
        $this->assertDatabaseHas('divisions', ['name' => 'Maintenance']);
        $this->assertDatabaseHas('tasks', [
            'title' => 'Periksa robot lini produksi',
            'assignee_id' => $assignee->id,
            'created_by' => $admin->id,
            'status' => 'in_progress',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'task.created',
        ]);
    }

    public function test_task_status_changes_are_saved_and_overdue_is_calculated_from_deadline(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $branch = Branch::query()->create(['name' => 'Jakarta']);
        $division = Division::query()->create(['name' => 'Operasional']);
        $task = Task::query()->create([
            'title' => 'Task terlambat',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'created_by' => $admin->id,
            'due_at' => now()->subHour(),
            'status' => 'in_progress',
        ]);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('metrics', fn (array $metrics): bool => $metrics['overdue'] === 1);

        $this->actingAs($admin)->patch(route('tasks.status', $task), ['status' => 'completed'])
            ->assertRedirect();

        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'completed']);
        $this->assertDatabaseHas('activity_logs', ['task_id' => $task->id, 'action' => 'task.status_updated']);
    }

    public function test_only_super_admin_can_create_persistent_users(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($staff)->post(route('users.store'), [
            'name' => 'New Member',
            'email' => 'member@example.test',
            'role' => 'staff',
            'password' => 'secure-password-123',
            'password_confirmation' => 'secure-password-123',
        ])->assertForbidden();

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'New Member',
            'email' => 'member@example.test',
            'role' => 'staff',
            'password' => 'secure-password-123',
            'password_confirmation' => 'secure-password-123',
        ])->assertRedirect(route('dashboard'));

        $user = User::query()->where('email', 'member@example.test')->firstOrFail();
        $this->assertSame('staff', $user->role);
        $this->assertTrue(Hash::check('secure-password-123', $user->password));
    }

    public function test_staff_task_data_contains_only_tasks_assigned_to_them(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $otherStaff = User::factory()->create(['role' => 'staff']);
        $branch = Branch::query()->create(['name' => 'Jakarta']);
        $division = Division::query()->create(['name' => 'Maintenance']);
        $visibleTask = Task::query()->create([
            'title' => 'Task milik saya',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'assignee_id' => $staff->id,
            'created_by' => $staff->id,
        ]);
        Task::query()->create([
            'title' => 'Task pengguna lain',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'assignee_id' => $otherStaff->id,
            'created_by' => $otherStaff->id,
        ]);

        $this->actingAs($staff)->getJson(route('tasks.data'))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('tasks.0.id', $visibleTask->id)
            ->assertJsonPath('tasks.0.title', 'Task milik saya')
            ->assertJsonMissing(['title' => 'Task pengguna lain']);
    }

    public function test_the_application_root_opens_the_login_flow(): void
    {
        $this->get('/')->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }
}
