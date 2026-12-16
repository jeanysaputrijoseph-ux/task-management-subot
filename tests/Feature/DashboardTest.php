<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\TaskAssignee;
use App\Models\TaskStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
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
            ->assertSee('Selamat')
            ->assertSee(', Super Admin!', false)
            ->assertDontSee('<strong>Super Admin</strong>!', false)
            ->assertSee('👋')
            ->assertSee('calendar_today')
            ->assertSee('dashboard-welcome-card', false)
            ->assertSee('data-action="open-task-form"', false)
            ->assertSee('Buat Tugas Baru')
            ->assertSee('data-task-form', false)
            ->assertSee('data-rich-text-editor', false)
            ->assertSeeInOrder([
                'data-editor-command="bold"',
                'data-editor-command="italic"',
                'data-editor-command="insertUnorderedList"',
                'data-editor-command="insertOrderedList"',
            ], false)
            ->assertSee('data-file-upload', false)
            ->assertSee('Seret File ke sini atau', false)
            ->assertSee('cloud_upload', false)
            ->assertSee('data-assignee-picker', false)
            ->assertSee('class="form-field assignee-picker" data-assignee-picker', false)
            ->assertSee('data-assignee-search-url="'.route('tasks.assignees').'"', false)
            ->assertSee('data-task-initial-status', false)
            ->assertDontSee('name="personal"', false)
            ->assertSee('id="branch-filter"', false)
            ->assertSee('id="division-filter"', false)
            ->assertSee('<option value="custom"', false)
            ->assertSee('Simpan Tugas')
            ->assertSee('Pengguna Terdaftar')
            ->assertSee('Kelola Pengguna')
            ->assertSee('href="'.route('users.index').'"', false)
            ->assertDontSee('aria-label="Tambah pengguna"', false)
            ->assertDontSee('person_add')
            ->assertSee('<span class="sidebar__profile-copy"><strong>Super Admin</strong><small>Admin Super</small></span>', false)
            ->assertSee('Belum ada tugas')
            ->assertDontSee('MOCK DATA')
            ->assertSee('Total Tugas')
            ->assertDontSee('topbar__users')
            ->assertDontSee('topbar__create')
            ->assertDontSee('profile-avatar--button')
            ->assertDontSee('welcome-card__actions')
            ->assertSee('alt="Sukarobot Academy"', false)
            ->assertSee('images/sukarobot-academy.png')
            ->assertSeeInOrder([
                'Dasbor',
                'Ruang Kerja',
                'Manajemen Tugas',
                'Manajemen Pengguna',
                'Organisasi',
                'Manajemen Cabang',
                'Pemantauan',
                'Laporan & Analitik',
                'Riwayat Audit',
                'Preferensi',
                'Pengaturan',
            ])
            ->assertSee('class="navigation__branch-menu"', false)
            ->assertSee('href="'.route('branches.index').'"', false)
            ->assertDontSee('Division Management')
            ->assertDontSee('Pengaturan belum tersedia')
            ->assertSee('<title>Dasbor Admin Super - Sukarobot Task Management</title>', false);
    }

    public function test_dashboard_title_matches_the_authenticated_users_role(): void
    {
        $branch = $this->createTestBranch('Jakarta');
        $branchAdmin = User::factory()->create(['role' => 'branch_admin', 'branch_id' => $branch->id]);
        $this->actingAs($branchAdmin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('id="branch-filter"', false)
            ->assertSee('id="division-filter"', false)
            ->assertSee('<option value="custom"', false)
            ->assertSee('<small>Admin Cabang [Jakarta]</small>', false)
            ->assertSee('<title>Dasbor Admin Cabang - Sukarobot Task Management</title>', false);

        $staff = User::factory()->create(['role' => 'staff', 'branch_id' => $branch->id]);
        $this->actingAs($staff)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('id="branch-filter"', false)
            ->assertDontSee('id="division-filter"', false)
            ->assertSee('data-date-range-always-visible="true"', false)
            ->assertSee('id="custom-range"', false)
            ->assertDontSee('<option value="custom"', false)
            ->assertSee('<small>Karyawan [Jakarta]</small>', false)
            ->assertSee('<title>Dasbor Karyawan - Sukarobot Task Management</title>', false);
    }

    public function test_dashboard_date_range_overrides_the_selected_period(): void
    {
        $this->travelTo('2026-12-04 10:00:00');
        $admin = User::factory()->create(['role' => 'super_admin']);
        $branch = $this->createTestBranch('Jakarta');
        $division = $this->createTestDivision($branch, 'Operasional');
        $rangeTask = Task::query()->create([
            'title' => 'Task dalam rentang tanggal',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'created_by' => $admin->id,
            'status' => 'todo',
        ]);
        $rangeTask->created_at = now()->subDays(2);
        $rangeTask->save();
        Task::query()->create([
            'title' => 'Task hari ini',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'created_by' => $admin->id,
            'status' => 'todo',
        ]);

        $this->actingAs($admin)
            ->get(route('dashboard', [
                'period' => 'today',
                'start' => '2026-12-02',
                'end' => '2026-12-02',
            ]))
            ->assertOk()
            ->assertViewHas('metrics', fn (array $metrics): bool => $metrics['total'] === 1);
    }

    public function test_dashboard_requires_both_dates_when_a_date_range_is_applied(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);

        $this->actingAs($admin)
            ->get(route('dashboard', ['period' => 'today', 'start' => '2026-12-02']))
            ->assertInvalid(['end']);
    }

    public function test_dashboard_greeting_matches_the_access_time(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($admin);

        try {
            $this->travelTo('2026-11-07 07:00:00');
            $this->get(route('dashboard'))->assertOk()->assertSee('Selamat pagi');

            $this->travelTo('2026-11-07 12:00:00');
            $this->get(route('dashboard'))->assertOk()->assertSee('Selamat siang');

            $this->travelTo('2026-11-07 16:00:00');
            $this->get(route('dashboard'))->assertOk()->assertSee('Selamat sore');

            $this->travelTo('2026-11-07 20:00:00');
            $this->get(route('dashboard'))->assertOk()->assertSee('Selamat malam');
        } finally {
            $this->travelBack();
        }
    }

    public function test_dashboard_only_offers_active_staff_with_branch_and_division_as_recipients(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $branch = $this->createTestBranch('Jakarta');
        $division = $this->createTestDivision($branch, 'Operasional');
        $assignee = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
        User::factory()->create(['role' => 'staff']);
        User::factory()->create([
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'is_active' => false,
        ]);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('assignees', fn (Collection $assignees): bool => $assignees->modelKeys() === [$assignee->id]);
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
        ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('show_dashboard_loader', true);

        $this->assertAuthenticatedAs($user);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('class="dashboard-navigation-loading"', false)
            ->assertDontSee('class="dashboard-load-screen__logo"', false)
            ->assertSee('alt="Sukarobot Academy"', false)
            ->assertSee('aria-busy="true"', false);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('class="dashboard-navigation-loading"', false)
            ->assertDontSee('aria-busy="true"', false);

        $this->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_creating_a_task_persists_its_organization_and_activity_log(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $branch = $this->createTestBranch('Cabang Jakarta');
        $division = $this->createTestDivision($branch, 'Maintenance');
        $assignee = User::factory()->create(['branch_id' => $branch->id, 'division_id' => $division->id]);

        $this->actingAs($admin)->post(route('tasks.store'), [
            'title' => 'Periksa robot lini produksi',
            'description' => 'Pemeriksaan rutin',
            'assignee_ids' => [$assignee->id],
            'due_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'priority' => 'high',
        ])->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('branches', ['name' => 'Cabang Jakarta']);
        $this->assertDatabaseHas('divisions', ['name' => 'Maintenance']);
        $this->assertDatabaseHas('tasks', [
            'title' => 'Periksa robot lini produksi',
            'assignee_id' => $assignee->id,
            'created_by' => $admin->id,
            'status' => 'todo',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'task.created',
        ]);
    }

    public function test_task_status_changes_are_saved_and_overdue_is_calculated_from_deadline(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $branch = $this->createTestBranch('Jakarta');
        $division = $this->createTestDivision($branch, 'Operasional');
        $task = Task::query()->create([
            'title' => 'Task terlambat',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'created_by' => $admin->id,
            'due_at' => now()->subHour(),
            'status' => 'in_progress',
        ]);
        $assignment = TaskAssignee::query()->create([
            'task_id' => $task->id,
            'user_id' => User::factory()->create(['branch_id' => $branch->id, 'division_id' => $division->id])->id,
            'task_status_id' => TaskStatus::query()->where('slug', 'in_progress')->firstOrFail()->id,
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('metrics', fn (array $metrics): bool => $metrics['overdue'] === 1);

        $this->actingAs($admin)->patch(route('tasks.status', $task), [
            'status' => 'completed',
            'task_assignee_id' => $assignment->id,
        ])
            ->assertRedirect();

        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'completed']);
        $this->assertDatabaseHas('activity_logs', ['task_id' => $task->id, 'action' => 'task.status_updated']);
    }

    public function test_staff_cannot_create_users_but_super_admin_can(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $staff = User::factory()->create(['role' => 'staff']);
        $branch = $this->createTestBranch('Tasikmalaya');
        $division = $this->createTestDivision($branch, 'Operations');

        $this->actingAs($staff)->post(route('users.store'), [
            'name' => 'New Member',
            'username' => 'new-member',
            'email' => 'member@example.test',
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'password' => 'Secure12345!',
            'password_confirmation' => 'Secure12345!',
        ])->assertForbidden();

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'New Member',
            'username' => 'new-member',
            'email' => 'member@example.test',
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'password' => 'Secure12345!',
            'password_confirmation' => 'Secure12345!',
        ])->assertRedirect(route('users.index'));

        $user = User::query()->where('email', 'member@example.test')->firstOrFail();
        $this->assertSame('staff', $user->role);
        $this->assertSame($branch->id, $user->branch_id);
        $this->assertTrue(Hash::check('Secure12345!', $user->password));
    }

    public function test_staff_task_data_contains_only_tasks_assigned_to_them(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $otherStaff = User::factory()->create(['role' => 'staff']);
        $branch = $this->createTestBranch('Jakarta');
        $division = $this->createTestDivision($branch, 'Maintenance');
        $staff->update(['branch_id' => $branch->id, 'division_id' => $division->id]);
        $otherStaff->update(['branch_id' => $branch->id, 'division_id' => $division->id]);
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
        foreach ([$visibleTask, Task::query()->where('title', 'Task pengguna lain')->firstOrFail()] as $task) {
            $assignee = $task->assignee;
            TaskAssignee::query()->create([
                'task_id' => $task->id,
                'user_id' => $assignee->id,
                'task_status_id' => TaskStatus::query()->where('slug', 'todo')->firstOrFail()->id,
                'branch_id' => $branch->id,
                'division_id' => $division->id,
            ]);
        }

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
