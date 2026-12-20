<?php

namespace Tests\Feature;

use App\Models\CalendarConnection;
use App\Models\Task;
use App\Models\TaskAssignee;
use App\Models\TaskAttachment;
use App\Models\TaskComment;
use App\Models\TaskStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TaskManagementPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_task_management_page_requires_authentication(): void
    {
        $this->get(route('tasks.index'))
            ->assertRedirect(route('login'));
    }

    public function test_authenticated_page_uses_database_task_management_controls(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $databaseTask = $this->createTask($admin, 'Task database');

        $this->actingAs($admin)
            ->get(route('tasks.index'))
            ->assertOk()
            ->assertSee('class="dashboard-body"', false)
            ->assertDontSee('dashboard-body--enlarged', false)
            ->assertSee('id="task-management"', false)
            ->assertSee('welcome-card task-page__heading', false)
            ->assertSee('<h1 id="task-page-title">Manajemen Tugas</h1>', false)
            ->assertSeeInOrder([
                'id="task-page-title"',
                'class="welcome-card__meta"',
                'Kelola penugasan dan pantau progres cabang.',
            ], false)
            ->assertSee('metric-card metric-card--blue task-kpi', false)
            ->assertSee('id="task-filter-assignee"', false)
            ->assertSee('id="task-filter-priority"', false)
            ->assertSee('role="group" aria-label="Rentang tenggat waktu"', false)
            ->assertSee('class="task-filter-form filter-panel card" id="task-filters"', false)
            ->assertSeeInOrder([
                'id="task-search"',
                'task-filter-date-range',
                'id="task-filter-branch"',
                'id="task-filter-division"',
                'id="task-filter-assignee"',
                'id="task-filter-deadline"',
                'id="task-filter-priority"',
                'Reset Filter',
            ], false)
            ->assertDontSee('task-filter-column', false)
            ->assertDontSee('id="task-filter-status"', false)
            ->assertSee('data-status-tab="all"', false)
            ->assertSee('data-status-tab="todo" aria-pressed="false">Belum Dikerjakan</button>', false)
            ->assertSee('Tugas &amp; Referensi', false)
            ->assertSee('<th scope="col">Aksi</th>', false)
            ->assertSee('id="task-empty"', false)
            ->assertSee('id="task-detail-dialog"', false)
            ->assertSee('id="task-confirm-dialog"', false)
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
            ->assertSee('data-task-initial-status', false)
            ->assertSeeInOrder([
                'id="task-status"',
                'id="task-attachment-url"',
            ], false)
            ->assertSee('data-max-size="5242880"', false)
            ->assertSee('maksimal 5 MB. File disimpan privat di server.')
            ->assertDontSee('name="personal"', false)
            ->assertSee('Simpan Tugas')
            ->assertDontSee('task-status-manager', false)
            ->assertDontSee('Data demo')
            ->assertDontSee($databaseTask->title);
    }

    public function test_branch_admin_does_not_see_the_task_branch_filter(): void
    {
        $branchAdmin = User::factory()->create(['role' => 'branch_admin']);

        $this->actingAs($branchAdmin)
            ->get(route('tasks.index'))
            ->assertOk()
            ->assertDontSee('id="task-filter-branch"', false)
            ->assertSee('id="task-filter-division"', false);
    }

    public function test_staff_does_not_see_the_task_branch_or_division_filters(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($staff)
            ->get(route('tasks.index'))
            ->assertOk()
            ->assertDontSee('id="task-filter-branch"', false)
            ->assertDontSee('id="task-filter-division"', false);
    }

    public function test_super_admin_manages_task_statuses_from_settings(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);

        $this->actingAs($admin)
            ->get(route('settings.index'))
            ->assertOk()
            ->assertSee('Tambah Status Kustom')
            ->assertSee('data-dialog="create-task-status-dialog"', false)
            ->assertSee('id="create-task-status-dialog"', false)
            ->assertSee('Belum Dimulai')
            ->assertSee('Sedang Dikerjakan')
            ->assertSee('Selesai')
            ->assertSee('Belum Dikerjakan')
            ->assertSee('aria-label="Aksi status Belum Dikerjakan"', false)
            ->assertSee('more_vert', false)
            ->assertSee('Ubah', false)
            ->assertSee('Hapus', false)
            ->assertSee('type="color"', false)
            ->assertSee('class="settings-status__badge"', false)
            ->assertSee('--status-color: #64748b', false)
            ->assertDontSee('Kelompok progres')
            ->assertSee('id="task-status-progress"', false);

        $this->post(route('tasks.statuses.store'), [
            'name' => 'Quality Review',
            'color' => '#1d4ed8',
            'progress' => 'todo',
        ])->assertRedirect(route('settings.index'));

        $this->assertDatabaseHas('task_statuses', [
            'slug' => 'quality-review',
            'name' => 'Quality Review',
            'progress' => 'todo',
            'color' => '#1d4ed8',
        ]);

        $this->from(route('settings.index'))
            ->post(route('tasks.statuses.store'), [
                'name' => 'Overdue',
                'progress' => 'todo',
            ])
            ->assertSessionHasErrors('name');
    }

    public function test_branch_admin_can_open_settings_without_task_status_controls(): void
    {
        $branchAdmin = User::factory()->create(['role' => 'branch_admin']);

        $this->actingAs($branchAdmin)
            ->get(route('settings.index'))
            ->assertOk()
            ->assertSee(route('settings.index'), false)
            ->assertSee('Belum terhubung')
            ->assertDontSee('create-task-status-dialog');

        $this->post(route('tasks.statuses.store'), [
            'name' => 'Branch Status',
            'color' => '#1d4ed8',
        ])->assertForbidden();
    }

    public function test_users_manage_only_their_google_calendar_connection_from_settings(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        $otherUser = User::factory()->create(['role' => 'staff']);

        $this->actingAs($user)
            ->get(route('settings.index'))
            ->assertOk()
            ->assertSee('Belum terhubung')
            ->assertSee('settings-google-calendar__badge is-disconnected', false)
            ->assertSee('google-calendar-connect-button', false)
            ->assertSee('calendar_month', false)
            ->assertSee('Hubungkan akun untuk menyinkronkan jadwal dua arah.')
            ->assertSee('Hubungkan Google Calendar')
            ->assertSee(route('schedule.google.connect', ['return_to' => 'settings']))
            ->assertDontSee('create-task-status-dialog');

        CalendarConnection::query()->create([
            'user_id' => $user->id,
            'google_id' => 'google-account-owned',
            'email' => 'owned-calendar@example.com',
            'access_token' => 'owned-access-token',
            'refresh_token' => 'owned-refresh-token',
            'last_synced_at' => now()->subMinutes(5),
        ]);
        CalendarConnection::query()->create([
            'user_id' => $otherUser->id,
            'google_id' => 'google-account-other',
            'email' => 'other-calendar@example.com',
            'access_token' => 'other-access-token',
            'refresh_token' => 'other-refresh-token',
        ]);

        $this->get(route('settings.index'))
            ->assertOk()
            ->assertSee('Terhubung')
            ->assertSee('settings-google-calendar__badge is-connected', false)
            ->assertSee('owned-calendar@example.com')
            ->assertSee('Sinkronisasi terakhir')
            ->assertSee('Sinkronkan sekarang')
            ->assertSee('Putuskan koneksi')
            ->assertDontSee('other-calendar@example.com')
            ->assertDontSee('create-task-status-dialog');
    }

    public function test_custom_status_rejects_an_invalid_hex_color(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);

        $this->actingAs($admin)
            ->postJson(route('tasks.statuses.store'), [
                'name' => 'Unsafe Color',
                'color' => '#12345678',
            ])
            ->assertUnprocessable()
            ->assertInvalid(['color' => 'Warna status harus berupa kode HEX 6 digit yang valid.']);

        $this->assertDatabaseMissing('task_statuses', ['slug' => 'unsafe-color']);
    }

    public function test_super_admin_can_edit_and_delete_unused_default_statuses(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $todoStatus = TaskStatus::query()->where('slug', 'todo')->firstOrFail();
        $completedStatus = TaskStatus::query()->where('slug', 'completed')->firstOrFail();

        $this->actingAs($admin)
            ->from(route('settings.index'))
            ->put(route('tasks.statuses.update', $todoStatus), [
                'name' => 'Belum Dimulai',
                'color' => '#dc2626',
                'progress' => 'todo',
            ])
            ->assertRedirect(route('settings.index'));

        $this->assertDatabaseHas('task_statuses', [
            'id' => $todoStatus->id,
            'slug' => 'todo',
            'name' => 'Belum Dimulai',
            'progress' => 'todo',
            'color' => '#dc2626',
            'is_default' => true,
        ]);

        $this->delete(route('tasks.statuses.destroy', $completedStatus))
            ->assertRedirect(route('settings.index'));

        $this->assertDatabaseMissing('task_statuses', ['id' => $completedStatus->id]);
    }

    public function test_default_status_used_by_a_task_cannot_be_deleted(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $status = TaskStatus::query()->where('slug', 'todo')->firstOrFail();
        $task = $this->createTask($admin, 'Task dengan status bawaan');
        $assignee = User::factory()->create();

        TaskAssignee::query()->create([
            'task_id' => $task->id,
            'user_id' => $assignee->id,
            'task_status_id' => $status->id,
            'branch_id' => $task->branch_id,
            'division_id' => $task->division_id,
        ]);

        $this->actingAs($admin)
            ->deleteJson(route('tasks.statuses.destroy', $status))
            ->assertUnprocessable()
            ->assertInvalid(['status']);

        $this->assertModelExists($status);
    }

    public function test_task_creation_uses_an_available_status_after_default_status_is_deleted(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $todoStatus = TaskStatus::query()->where('slug', 'todo')->firstOrFail();
        $availableStatus = TaskStatus::query()->where('slug', 'in_progress')->firstOrFail();

        $this->actingAs($admin)
            ->delete(route('tasks.statuses.destroy', $todoStatus))
            ->assertRedirect(route('settings.index'));

        $this->get(route('tasks.index'))
            ->assertOk()
            ->assertViewHas('defaultTaskStatus', 'in_progress');

        $branch = $this->createTestBranch('Cabang status pengganti');
        $division = $this->createTestDivision($branch, 'Divisi status pengganti');
        $assignee = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);

        $response = $this->postJson(route('tasks.store'), [
            'title' => 'Task dengan status pengganti',
            'assignee_ids' => [$assignee->id],
            'due_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'priority' => 'low',
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('task_assignees', [
            'task_id' => $response->json('task.id'),
            'task_status_id' => $availableStatus->id,
        ]);
    }

    public function test_super_admin_must_keep_one_task_status(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($admin);
        $statuses = TaskStatus::query()->orderBy('sort_order')->get();

        foreach ($statuses->take($statuses->count() - 1) as $status) {
            $this->deleteJson(route('tasks.statuses.destroy', $status))->assertOk();
        }

        $lastStatus = TaskStatus::query()->firstOrFail();
        $this->deleteJson(route('tasks.statuses.destroy', $lastStatus))
            ->assertUnprocessable()
            ->assertInvalid(['status']);

        $this->assertModelExists($lastStatus);
    }

    public function test_custom_status_name_is_shown_in_tabs_and_filters_tasks_by_exact_status(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $customStatus = TaskStatus::query()->create([
            'slug' => 'quality-review',
            'name' => 'Quality Review',
            'progress' => 'in_progress',
            'color' => '#f97316',
            'is_default' => false,
            'sort_order' => 4,
        ]);
        $defaultStatus = TaskStatus::query()->where('slug', 'in_progress')->firstOrFail();
        $customStatusTask = $this->createTask($admin, 'Tugas quality review');
        $customStatusTask->update(['status' => 'in_progress']);
        $customStatusTask->assignees()->create([
            'user_id' => User::factory()->create(['role' => 'staff'])->id,
            'task_status_id' => $customStatus->id,
            'branch_id' => $customStatusTask->branch_id,
            'division_id' => $customStatusTask->division_id,
        ]);
        $otherTask = $this->createTask($admin, 'Tugas status lainnya');
        $otherTask->update(['status' => 'in_progress']);
        $otherTask->assignees()->create([
            'user_id' => User::factory()->create(['role' => 'staff'])->id,
            'task_status_id' => $defaultStatus->id,
            'branch_id' => $otherTask->branch_id,
            'division_id' => $otherTask->division_id,
        ]);

        $this->actingAs($admin)
            ->get(route('tasks.index'))
            ->assertOk()
            ->assertSee('data-status-tab="quality-review"', false)
            ->assertSee('--status-color: #f97316', false)
            ->assertSee('Quality Review');

        $this->getJson(route('tasks.data', ['status' => 'quality-review']))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('tasks.0.id', $customStatusTask->id)
            ->assertJsonPath('tasks.0.statusColor', '#f97316')
            ->assertJsonPath('catalogs.statuses.3.color', '#f97316');

        $export = $this->get(route('tasks.export', ['status' => 'quality-review']));

        $export->assertOk()
            ->assertDownload('tasks.pdf')
            ->assertHeader('content-type', 'application/pdf');
        $pdfContent = $export->getContent();
        $this->assertStringStartsWith('%PDF-', $pdfContent);
        $this->assertStringContainsString('%%EOF', substr($pdfContent, -32));
    }

    public function test_task_creation_applies_selected_status_and_sanitizes_rich_description(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $branch = $this->createTestBranch('Jakarta');
        $division = $this->createTestDivision($branch, 'Maintenance');
        $assignees = User::factory()->count(2)->create([
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
        $status = TaskStatus::query()->create([
            'slug' => 'ready-for-review',
            'name' => 'Ready for Review',
            'progress' => 'in_progress',
            'is_default' => false,
            'sort_order' => 4,
        ]);
        $description = '<p><strong>Periksa sensor</strong></p><script>alert(1)</script><ul><li>Catat hasil</li></ul>';

        $response = $this->actingAs($admin)->postJson(route('tasks.store'), [
            'title' => 'Pemeriksaan sensor',
            'description' => $description,
            'assignee_ids' => $assignees->pluck('id')->all(),
            'due_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'priority' => 'medium',
            'status' => $status->slug,
        ]);

        $response->assertCreated()
            ->assertJsonPath('task.description', '<p><strong>Periksa sensor</strong></p><ul><li>Catat hasil</li></ul>')
            ->assertJsonPath('task.descriptionText', 'Periksa sensor Catat hasil')
            ->assertJsonPath('task.status', 'in_progress')
            ->assertJsonPath('task.statusName', 'Ready for Review');

        $task = Task::query()->firstOrFail();
        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => 'in_progress',
            'description' => '<p><strong>Periksa sensor</strong></p><ul><li>Catat hasil</li></ul>',
        ]);
        $this->assertSame(
            [$status->id, $status->id],
            TaskAssignee::query()->where('task_id', $task->id)->orderBy('user_id')->pluck('task_status_id')->all(),
        );
    }

    public function test_task_data_returns_database_records_metrics_and_catalogs(): void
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
        Task::query()->create([
            'title' => 'Tugas tertunda',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'created_by' => $admin->id,
            'status' => 'todo',
        ]);
        Task::query()->create([
            'title' => 'Tugas terlambat',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'created_by' => $admin->id,
            'status' => 'in_progress',
            'due_at' => now()->subDay(),
        ]);
        Task::query()->create([
            'title' => 'Tugas selesai',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'created_by' => $admin->id,
            'status' => 'completed',
        ]);

        $this->actingAs($admin)
            ->getJson(route('tasks.data'))
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('metrics.all', 3)
            ->assertJsonPath('metrics.todo', 1)
            ->assertJsonPath('metrics.in_progress', 0)
            ->assertJsonPath('metrics.completed', 1)
            ->assertJsonPath('metrics.overdue', 1)
            ->assertJsonPath('tasks.0.code', 'TSK-003')
            ->assertJsonPath('catalogs.branches.0.name', 'Jakarta')
            ->assertJsonPath('catalogs.divisions.0.name', 'Operasional')
            ->assertJsonCount(1, 'catalogs.assignees')
            ->assertJsonPath('catalogs.assignees.0.id', $assignee->id);
    }

    public function test_assignee_search_matches_name_username_branch_and_division_case_insensitively(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $branch = $this->createTestBranch('Bogor Selatan');
        $division = $this->createTestDivision($branch, 'Marketing');
        $assignee = User::factory()->create([
            'name' => 'Ilyas Pratama',
            'username' => 'admin_ilyas',
            'profile_photo_path' => 'profile-photos/ilyas.png',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);

        $this->actingAs($admin)
            ->getJson(route('tasks.assignees', ['q' => 'LYAS']))
            ->assertOk()
            ->assertJsonCount(1, 'assignees')
            ->assertJsonPath('assignees.0.id', $assignee->id)
            ->assertJsonPath('assignees.0.username', 'admin_ilyas')
            ->assertJsonPath('assignees.0.profile_photo_url', Storage::disk('public')->url('profile-photos/ilyas.png'))
            ->assertJsonPath('assignees.0.branch.name', 'Bogor Selatan')
            ->assertJsonPath('assignees.0.division.name', 'Marketing');

        $this->getJson(route('tasks.assignees', ['q' => 'ADMIN']))
            ->assertOk()
            ->assertJsonPath('assignees.0.id', $assignee->id);

        $this->getJson(route('tasks.assignees', ['q' => 'OGO']))
            ->assertOk()
            ->assertJsonPath('assignees.0.id', $assignee->id);

        $this->getJson(route('tasks.assignees', ['q' => 'KET']))
            ->assertOk()
            ->assertJsonPath('assignees.0.id', $assignee->id);
    }

    public function test_assignee_search_is_limited_and_scoped_by_user_role(): void
    {
        $branch = $this->createTestBranch('Jakarta');
        $otherBranch = $this->createTestBranch('Bandung');
        $division = $this->createTestDivision($branch, 'Operasional');
        $otherDivision = $this->createTestDivision($otherBranch, 'Operasional');
        $branchAdmin = User::factory()->create([
            'role' => 'branch_admin',
            'branch_id' => $branch->id,
        ]);
        $localStaff = User::factory()->create([
            'name' => 'Staff Jakarta',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
        $outsideStaff = User::factory()->create([
            'name' => 'Staff Bandung',
            'branch_id' => $otherBranch->id,
            'division_id' => $otherDivision->id,
        ]);

        $this->actingAs($branchAdmin)
            ->getJson(route('tasks.assignees', ['q' => 'Staff']))
            ->assertOk()
            ->assertJsonCount(1, 'assignees')
            ->assertJsonPath('assignees.0.id', $localStaff->id)
            ->assertJsonMissing(['id' => $outsideStaff->id]);

        $this->postJson(route('tasks.store'), [
            'title' => 'Task untuk cabang lain',
            'assignee_ids' => [$outsideStaff->id],
            'due_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'priority' => 'medium',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['assignee_ids']);
        $this->assertDatabaseCount('tasks', 0);

        $this->actingAs($localStaff)
            ->getJson(route('tasks.assignees', ['q' => 'Jakarta']))
            ->assertOk()
            ->assertJsonCount(1, 'assignees')
            ->assertJsonPath('assignees.0.id', $localStaff->id);

        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($superAdmin)
            ->getJson(route('tasks.assignees', ['q' => 'Staff']))
            ->assertOk()
            ->assertJsonCount(2, 'assignees')
            ->assertJsonFragment(['id' => $localStaff->id, 'name' => 'Staff Jakarta'])
            ->assertJsonFragment(['id' => $outsideStaff->id, 'name' => 'Staff Bandung']);

        User::factory()->count(22)->create([
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
        $this->getJson(route('tasks.assignees', ['q' => 'Jakarta']))
            ->assertOk()
            ->assertJsonCount(20, 'assignees');
    }

    public function test_super_admin_can_find_and_assign_multiple_staff_and_branch_admins(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $branch = $this->createTestBranch('Bogor');
        $division = $this->createTestDivision($branch, 'IT');
        $staff = User::factory()->create([
            'name' => 'Staff Bogor',
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
        $branchAdmin = User::factory()->create([
            'name' => 'Ajeng Bogor',
            'username' => 'ajeng_bogor',
            'role' => 'branch_admin',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
        $otherSuperAdmin = User::factory()->create([
            'role' => 'super_admin',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);

        $this->actingAs($admin)
            ->getJson(route('tasks.data'))
            ->assertOk()
            ->assertJsonCount(2, 'catalogs.assignees')
            ->assertJsonFragment(['id' => $staff->id, 'name' => 'Staff Bogor'])
            ->assertJsonFragment(['id' => $branchAdmin->id, 'name' => 'Ajeng Bogor'])
            ->assertJsonMissing(['id' => $otherSuperAdmin->id]);

        $this->getJson(route('tasks.assignees', ['q' => 'ajeng']))
            ->assertOk()
            ->assertJsonCount(1, 'assignees')
            ->assertJsonPath('assignees.0.username', 'ajeng_bogor');

        $response = $this->postJson(route('tasks.store'), [
            'title' => 'Task untuk beberapa penerima',
            'assignee_ids' => [$staff->id, $branchAdmin->id],
            'due_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'priority' => 'medium',
        ])->assertCreated();

        $this->assertCount(2, $response->json('task.assignees'));
        $this->assertDatabaseHas('task_assignees', ['user_id' => $staff->id]);
        $this->assertDatabaseHas('task_assignees', ['user_id' => $branchAdmin->id]);

        $this->postJson(route('tasks.store'), [
            'title' => 'Task untuk Super Admin lain',
            'assignee_ids' => [$otherSuperAdmin->id],
            'due_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'priority' => 'medium',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['assignee_ids']);
    }

    public function test_branch_admin_cannot_assign_tasks_to_another_branch_admin(): void
    {
        $branch = $this->createTestBranch('Bogor');
        $division = $this->createTestDivision($branch, 'IT');
        $branchAdmin = User::factory()->create([
            'role' => 'branch_admin',
            'branch_id' => $branch->id,
        ]);
        $anotherBranchAdmin = User::factory()->create([
            'role' => 'branch_admin',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);

        $this->actingAs($branchAdmin)
            ->getJson(route('tasks.data'))
            ->assertOk()
            ->assertJsonPath('catalogs.assignees', []);

        $this->postJson(route('tasks.store'), [
            'title' => 'Task untuk admin cabang lain',
            'assignee_ids' => [$anotherBranchAdmin->id],
            'due_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'priority' => 'medium',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['assignee_ids']);

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_task_data_applies_database_filters(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $matchingTask = $this->createTask($admin, 'Task yang dicari');
        $this->createTask($admin, 'Task lainnya');

        $this->actingAs($admin)
            ->getJson(route('tasks.data', ['q' => $matchingTask->title]))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('tasks.0.id', $matchingTask->id);
    }

    public function test_task_data_and_export_filter_by_priority(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $highPriorityTask = $this->createTask($admin, 'Task prioritas tinggi');
        $highPriorityTask->update(['priority' => 'high']);
        $normalPriorityTask = $this->createTask($admin, 'Task prioritas normal');

        $this->actingAs($admin)
            ->getJson(route('tasks.data', ['priority' => 'high']))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('tasks.0.id', $highPriorityTask->id);

        $response = $this->get(route('tasks.export', ['priority' => 'high']));

        $response->assertOk()
            ->assertDownload('tasks.pdf')
            ->assertHeader('content-type', 'application/pdf');
        $pdfContent = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $pdfContent);
        $this->assertStringContainsString('%%EOF', substr($pdfContent, -32));
    }

    public function test_personal_task_filter_returns_only_personal_tasks(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $personalTask = $this->createTask($admin, 'Task personal');
        $personalTask->update(['personal' => true]);
        $this->createTask($admin, 'Task umum');

        $this->actingAs($admin)
            ->getJson(route('tasks.data', ['personal' => 1]))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('tasks.0.id', $personalTask->id);
    }

    public function test_task_export_contains_filtered_database_records(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $task = $this->createTask($admin, 'Task ekspor');
        $this->createTask($admin, 'Task lain');

        $response = $this->actingAs($admin)
            ->get(route('tasks.export', ['q' => 'Task ekspor']));

        $response->assertOk()
            ->assertDownload('tasks.pdf')
            ->assertHeader('content-type', 'application/pdf');
        $pdfContent = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $pdfContent);
        $this->assertStringContainsString('%%EOF', substr($pdfContent, -32));
    }

    public function test_super_admin_can_create_update_archive_tasks_and_manage_comments(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $branch = $this->createTestBranch('Cabang Jakarta');
        $division = $this->createTestDivision($branch, 'Maintenance');
        $assignee = User::factory()->create(['branch_id' => $branch->id, 'division_id' => $division->id]);

        $createResponse = $this->actingAs($admin)->postJson(route('tasks.store'), [
            'title' => 'Periksa robot lini produksi',
            'description' => 'Pemeriksaan rutin',
            'attachment_url' => 'https://docs.example.com/tasks/robot-check',
            'assignee_ids' => [$assignee->id],
            'due_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'priority' => 'high',
        ]);

        $createResponse->assertCreated()
            ->assertJsonPath('task.title', 'Periksa robot lini produksi')
            ->assertJsonPath('task.attachmentUrl', 'https://docs.example.com/tasks/robot-check')
            ->assertJsonPath('task.code', 'TSK-001')
            ->assertJsonPath('task.assignees.0.role', 'Karyawan');
        $task = Task::query()->firstOrFail();
        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'assignee_id' => $assignee->id,
            'created_by' => $admin->id,
            'status' => 'todo',
        ]);
        $assignment = TaskAssignee::query()->where('task_id', $task->id)->firstOrFail();

        $this->patchJson(route('tasks.update', $task), [
            'title' => 'Periksa ulang robot lini produksi',
            'description' => 'Pemeriksaan diperbarui',
            'attachment_url' => 'https://docs.example.com/tasks/robot-check-updated',
            'due_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'priority' => 'medium',
        ])->assertOk()
            ->assertJsonPath('task.title', 'Periksa ulang robot lini produksi')
            ->assertJsonPath('task.attachmentUrl', 'https://docs.example.com/tasks/robot-check-updated');
        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'title' => 'Periksa ulang robot lini produksi',
            'attachment_url' => 'https://docs.example.com/tasks/robot-check-updated',
            'status' => 'todo',
            'priority' => 'medium',
        ]);

        $commentResponse = $this->postJson(route('tasks.comments.store', $task), [
            'body' => 'Pemeriksaan mulai dilakukan.',
            'task_assignee_id' => $assignment->id,
        ]);
        $commentResponse->assertCreated()
            ->assertJsonPath('comment.text', 'Pemeriksaan mulai dilakukan.')
            ->assertJsonPath('comment.role', 'Admin Super');
        $comment = TaskComment::query()->firstOrFail();

        $this->patchJson(route('tasks.comments.update', [$task, $comment]), [
            'body' => 'Pemeriksaan selesai dilakukan.',
        ])->assertOk()
            ->assertJsonPath('comment.text', 'Pemeriksaan selesai dilakukan.');
        $this->assertDatabaseHas('task_comments', [
            'id' => $comment->id,
            'body' => 'Pemeriksaan selesai dilakukan.',
        ]);

        $this->deleteJson(route('tasks.comments.destroy', [$task, $comment]))
            ->assertOk();
        $this->assertSoftDeleted('task_comments', ['id' => $comment->id]);

        $this->deleteJson(route('tasks.destroy', $task))
            ->assertOk();
        $this->assertSoftDeleted('tasks', ['id' => $task->id]);
        $this->assertDatabaseHas('activity_logs', [
            'task_id' => $task->id,
            'action' => 'task.archived',
        ]);
    }

    public function test_task_creation_rejects_missing_required_fields(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);

        $this->actingAs($admin)
            ->postJson(route('tasks.store'), [
                'title' => '',
                'assignee_ids' => [],
                'due_at' => '',
                'priority' => '',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'assignee_ids', 'due_at', 'priority'])
            ->assertJsonFragment(['title' => ['The title field is required.']]);

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_super_admin_cannot_create_personal_task(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);

        $response = $this->actingAs($admin)->postJson(route('tasks.store'), [
            'title' => 'Catatan pribadi',
            'personal' => true,
            'due_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'priority' => 'low',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['personal']);

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_super_admin_cannot_assign_task_to_their_own_account(): void
    {
        $branch = $this->createTestBranch('Bogor');
        $division = $this->createTestDivision($branch, 'IT');
        $admin = User::factory()->create([
            'role' => 'super_admin',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);

        $this->actingAs($admin)->postJson(route('tasks.store'), [
            'title' => 'Task untuk diri sendiri',
            'assignee_ids' => [$admin->id],
            'due_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'priority' => 'low',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['assignee_ids']);

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_non_super_admin_cannot_create_personal_task(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($staff)->postJson(route('tasks.store'), [
            'title' => 'Task personal terlarang',
            'personal' => true,
            'due_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'priority' => 'low',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['personal']);

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_new_tasks_reject_assignees_from_inactive_branches_or_divisions(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $inactiveBranch = $this->createTestBranch('Inactive Branch');
        $inactiveBranch->update(['is_active' => false]);
        $inactiveBranchDivision = $this->createTestDivision($inactiveBranch, 'Inactive Branch Division');
        $inactiveBranchStaff = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $inactiveBranch->id,
            'division_id' => $inactiveBranchDivision->id,
        ]);
        $activeBranch = $this->createTestBranch('Active Branch');
        $inactiveDivision = $this->createTestDivision($activeBranch, 'Inactive Division');
        $inactiveDivision->update(['is_active' => false]);
        $inactiveDivisionStaff = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $activeBranch->id,
            'division_id' => $inactiveDivision->id,
        ]);

        foreach ([$inactiveBranchStaff, $inactiveDivisionStaff] as $assignee) {
            $this->actingAs($admin)->postJson(route('tasks.store'), [
                'title' => 'Task untuk penerima nonaktif',
                'assignee_ids' => [$assignee->id],
                'due_at' => now()->addDay()->format('Y-m-d\TH:i'),
                'priority' => 'low',
            ])->assertUnprocessable()
                ->assertJsonValidationErrors(['assignee_ids']);
        }

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_branch_admin_cannot_mutate_another_branch_task(): void
    {
        $adminBranch = $this->createTestBranch('Jakarta');
        $otherBranch = $this->createTestBranch('Bandung');
        $otherDivision = $this->createTestDivision($otherBranch, 'Operasional');
        $branchAdmin = User::factory()->create([
            'role' => 'branch_admin',
            'branch_id' => $adminBranch->id,
        ]);
        $task = Task::query()->create([
            'title' => 'Task cabang lain',
            'branch_id' => $otherBranch->id,
            'division_id' => $otherDivision->id,
            'created_by' => $branchAdmin->id,
        ]);

        $this->actingAs($branchAdmin)
            ->patchJson(route('tasks.update', $task), [
                'title' => 'Tidak boleh diubah',
                'branch' => 'Bandung',
                'division' => 'Operasional',
                'priority' => 'normal',
                'status' => 'completed',
            ])
            ->assertForbidden();

        $this->patchJson(route('tasks.status', $task), ['status' => 'completed'])
            ->assertForbidden();
        $this->deleteJson(route('tasks.destroy', $task))
            ->assertForbidden();
        $this->postJson(route('tasks.comments.store', $task), ['body' => 'Komentar tidak diizinkan.'])
            ->assertForbidden();
        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'title' => 'Task cabang lain',
            'status' => 'in_progress',
            'deleted_at' => null,
        ]);
    }

    public function test_branch_admin_can_create_a_task_in_their_branch(): void
    {
        $branch = $this->createTestBranch('Jakarta');
        $division = $this->createTestDivision($branch, 'Operasional');
        $branchAdmin = User::factory()->create([
            'role' => 'branch_admin',
            'branch_id' => $branch->id,
        ]);
        $assignee = User::factory()->create(['branch_id' => $branch->id, 'division_id' => $division->id]);

        $this->actingAs($branchAdmin)
            ->postJson(route('tasks.store'), [
                'title' => 'Tugas cabang Jakarta',
                'assignee_ids' => [$assignee->id],
                'due_at' => now()->addDay()->format('Y-m-d\TH:i'),
                'priority' => 'low',
            ])
            ->assertCreated()
            ->assertJsonPath('task.branchId', $branch->id);

        $this->assertDatabaseHas('tasks', [
            'title' => 'Tugas cabang Jakarta',
            'branch_id' => $branch->id,
            'assignee_id' => $assignee->id,
        ]);
    }

    public function test_staff_can_create_a_task_only_for_themselves(): void
    {
        $branch = $this->createTestBranch('Tasikmalaya');
        $division = $this->createTestDivision($branch, 'Operasional');
        $staff = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);

        $this->actingAs($staff)
            ->postJson(route('tasks.store'), [
                'title' => 'Task saya',
                'due_at' => now()->addDay()->format('Y-m-d\TH:i'),
                'priority' => 'medium',
            ])
            ->assertCreated()
            ->assertJsonPath('task.assignees.0.userId', $staff->id);

        $this->assertDatabaseHas('task_assignees', ['user_id' => $staff->id]);
    }

    public function test_task_data_includes_assignment_completion_dates_for_the_detail_modal(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $task = $this->createTask($admin, 'Task selesai');
        $assignee = User::factory()->create([
            'branch_id' => $task->branch_id,
            'division_id' => $task->division_id,
        ]);
        $deadline = Carbon::parse('2026-12-20 17:00:00');
        $completedAt = Carbon::parse('2026-12-20 18:00:00');

        $task->update([
            'assignee_id' => $assignee->id,
            'due_at' => $deadline,
            'status' => 'completed',
        ]);
        TaskAssignee::query()->create([
            'task_id' => $task->id,
            'user_id' => $assignee->id,
            'task_status_id' => TaskStatus::query()->where('slug', 'completed')->firstOrFail()->id,
            'branch_id' => $task->branch_id,
            'division_id' => $task->division_id,
            'deadline_at' => $deadline,
            'completion_deadline_at' => $deadline,
            'completed_at' => $completedAt,
        ]);

        $this->actingAs($admin)
            ->getJson(route('tasks.data'))
            ->assertOk()
            ->assertJsonPath('tasks.0.assignees.0.completedAt', $completedAt->toIso8601String())
            ->assertJsonPath('tasks.0.assignees.0.completionDeadlineAt', $deadline->toIso8601String());
    }

    public function test_cross_branch_task_has_individual_progress_and_comment_permissions(): void
    {
        $bogor = $this->createTestBranch('Bogor');
        $tasikmalaya = $this->createTestBranch('Tasikmalaya');
        $bogorDivision = $this->createTestDivision($bogor, 'Operasional');
        $tasikmalayaDivision = $this->createTestDivision($tasikmalaya, 'Operasional');
        $bogorAdmin = User::factory()->create(['role' => 'branch_admin', 'branch_id' => $bogor->id]);
        $tasikmalayaAdmin = User::factory()->create(['role' => 'branch_admin', 'branch_id' => $tasikmalaya->id]);
        $andi = User::factory()->create(['name' => 'Andi Bogor', 'branch_id' => $bogor->id, 'division_id' => $bogorDivision->id]);
        $budi = User::factory()->create(['name' => 'Budi Tasikmalaya', 'branch_id' => $tasikmalaya->id, 'division_id' => $tasikmalayaDivision->id]);
        $admin = User::factory()->create(['role' => 'super_admin']);

        $response = $this->actingAs($admin)->postJson(route('tasks.store'), [
            'title' => 'Task lintas cabang',
            'assignee_ids' => [$andi->id, $budi->id],
            'due_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'priority' => 'high',
        ])->assertCreated();
        $task = Task::query()->firstOrFail();
        $assignments = TaskAssignee::query()->where('task_id', $task->id)->orderBy('id')->get();
        $this->assertCount(2, $assignments);
        $this->assertSame('todo', $task->status);

        $bogorPayload = $this->actingAs($bogorAdmin)->getJson(route('tasks.data'))->assertOk()
            ->assertJsonPath('meta.total', 1)->json('tasks.0');
        $this->assertCount(1, $bogorPayload['assignees']);
        $this->assertSame($andi->id, $bogorPayload['assignees'][0]['userId']);

        $this->patchJson(route('tasks.status', $task), [
            'status' => 'in_progress',
            'task_assignee_id' => $assignments[0]->id,
        ])->assertOk();
        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'in_progress']);
        $this->patchJson(route('tasks.status', $task), [
            'status' => 'completed',
            'task_assignee_id' => $assignments[1]->id,
        ])->assertForbidden();

        $this->postJson(route('tasks.comments.store', $task), [
            'body' => 'Catatan untuk Andi',
            'task_assignee_id' => $assignments[0]->id,
        ])->assertCreated();
        $this->postJson(route('tasks.comments.store', $task), [
            'body' => 'Tidak boleh untuk Budi',
            'task_assignee_id' => $assignments[1]->id,
        ])->assertForbidden();
        $this->assertDatabaseHas('task_comments', [
            'task_assignee_id' => $assignments[0]->id,
            'body' => 'Catatan untuk Andi',
        ]);
        $otherBranchComment = $assignments[1]->comments()->create([
            'task_id' => $task->id,
            'user_id' => $budi->id,
            'body' => 'Komentar milik Budi',
        ]);
        $this->patchJson(route('tasks.comments.update', [$task, $otherBranchComment]), [
            'body' => 'Tidak boleh diubah admin Bogor',
        ])->assertForbidden();
        $this->deleteJson(route('tasks.comments.destroy', [$task, $otherBranchComment]))
            ->assertForbidden();

        $this->actingAs($admin)->patchJson(route('tasks.status', $task), [
            'status' => 'completed',
            'task_assignee_id' => $assignments[1]->id,
        ])->assertOk();
        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'in_progress']);
        $this->patchJson(route('tasks.status', $task), [
            'status' => 'completed',
            'task_assignee_id' => $assignments[0]->id,
        ])->assertOk();
        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'completed']);
    }

    public function test_deadline_and_priority_are_validated_and_upload_is_private(): void
    {
        Storage::fake('local');
        $branch = $this->createTestBranch('Bogor');
        $division = $this->createTestDivision($branch, 'Operasional');
        $assignee = User::factory()->create(['branch_id' => $branch->id, 'division_id' => $division->id]);
        $admin = User::factory()->create(['role' => 'super_admin']);

        $this->actingAs($admin)->postJson(route('tasks.store'), [
            'title' => 'Deadline lampau',
            'assignee_ids' => [$assignee->id],
            'due_at' => now()->subMinute()->format('Y-m-d\TH:i'),
            'priority' => 'urgent',
        ])->assertUnprocessable()->assertJsonValidationErrors(['due_at', 'priority']);

        $response = $this->postJson(route('tasks.store'), [
            'title' => 'Task dengan lampiran',
            'assignee_ids' => [$assignee->id],
            'due_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'priority' => 'low',
            'attachment' => UploadedFile::fake()->createWithContent('catatan.csv', "task\nperiksa\n"),
        ])->assertCreated();

        $attachmentId = $response->json('task.attachments.0.id');
        $task = Task::query()->firstOrFail();
        $this->get(route('tasks.attachments.download', [$task, $attachmentId]))->assertOk();
        Storage::disk('local')->assertExists($task->attachments()->firstOrFail()->path);

        $this->postJson(route('tasks.store'), [
            'title' => 'Lampiran tidak diizinkan',
            'assignee_ids' => [$assignee->id],
            'due_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'priority' => 'medium',
            'attachment' => UploadedFile::fake()->createWithContent('program.exe', 'not allowed'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['attachment']);
    }

    public function test_task_attachment_link_is_saved_and_returned_in_task_details(): void
    {
        $branch = $this->createTestBranch('Bogor');
        $division = $this->createTestDivision($branch, 'Operasional');
        $assignee = User::factory()->create(['branch_id' => $branch->id, 'division_id' => $division->id]);
        $admin = User::factory()->create(['role' => 'super_admin']);
        $attachmentUrl = 'https://docs.example.com/tasks/attachment';

        $response = $this->actingAs($admin)->postJson(route('tasks.store'), [
            'title' => 'Task dengan link lampiran',
            'assignee_ids' => [$assignee->id],
            'due_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'priority' => 'medium',
            'attachment_url' => $attachmentUrl,
        ]);

        $response->assertCreated()
            ->assertJsonPath('task.attachmentUrl', $attachmentUrl);
        $task = Task::query()->firstOrFail();
        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'attachment_url' => $attachmentUrl]);
        $this->getJson(route('tasks.data'))
            ->assertOk()
            ->assertJsonPath('tasks.0.attachmentUrl', $attachmentUrl);
    }

    public function test_task_creation_rejects_attachment_links_with_non_http_protocols(): void
    {
        $branch = $this->createTestBranch('Bogor');
        $division = $this->createTestDivision($branch, 'Operasional');
        $assignee = User::factory()->create(['branch_id' => $branch->id, 'division_id' => $division->id]);
        $admin = User::factory()->create(['role' => 'super_admin']);

        $this->actingAs($admin)->postJson(route('tasks.store'), [
            'title' => 'Task dengan link tidak aman',
            'assignee_ids' => [$assignee->id],
            'due_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'priority' => 'medium',
            'attachment_url' => 'javascript:alert(1)',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['attachment_url']);

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_task_creation_accepts_an_attachment_of_exactly_five_megabytes(): void
    {
        Storage::fake('local');
        $branch = $this->createTestBranch('Bogor');
        $division = $this->createTestDivision($branch, 'Operasional');
        $assignee = User::factory()->create(['branch_id' => $branch->id, 'division_id' => $division->id]);
        $admin = User::factory()->create(['role' => 'super_admin']);

        $response = $this->actingAs($admin)->postJson(route('tasks.store'), [
            'title' => 'Task dengan lampiran lima MB',
            'assignee_ids' => [$assignee->id],
            'due_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'priority' => 'medium',
            'attachment' => UploadedFile::fake()->create('lampiran.pdf', 5120, 'application/pdf'),
        ]);

        $response->assertCreated();
        $attachment = TaskAttachment::query()->firstOrFail();
        $this->assertSame(5 * 1024 * 1024, (int) $attachment->size);
        Storage::disk('local')->assertExists($attachment->path);
    }

    public function test_task_creation_rejects_attachments_over_five_megabytes(): void
    {
        $branch = $this->createTestBranch('Bogor');
        $division = $this->createTestDivision($branch, 'Operasional');
        $assignee = User::factory()->create(['branch_id' => $branch->id, 'division_id' => $division->id]);
        $admin = User::factory()->create(['role' => 'super_admin']);

        $this->actingAs($admin)->postJson(route('tasks.store'), [
            'title' => 'Task dengan lampiran terlalu besar',
            'assignee_ids' => [$assignee->id],
            'due_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'priority' => 'medium',
            'attachment' => UploadedFile::fake()->create('lampiran.pdf', 5121, 'application/pdf'),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['attachment']);

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_only_super_admin_can_create_custom_status_and_used_status_cannot_be_deleted(): void
    {
        $branch = $this->createTestBranch('Bogor');
        $division = $this->createTestDivision($branch, 'Operasional');
        $assignee = User::factory()->create(['branch_id' => $branch->id, 'division_id' => $division->id]);
        $admin = User::factory()->create(['role' => 'super_admin']);
        $branchAdmin = User::factory()->create(['role' => 'branch_admin', 'branch_id' => $branch->id]);

        $this->actingAs($branchAdmin)->postJson(route('tasks.statuses.store'), [
            'name' => 'Quality Review',
            'slug' => 'quality-review',
        ])->assertForbidden();
        $defaultStatus = TaskStatus::query()->where('slug', 'todo')->firstOrFail();
        $this->putJson(route('tasks.statuses.update', $defaultStatus), [
            'name' => 'Belum Dimulai',
        ])->assertForbidden();
        $this->deleteJson(route('tasks.statuses.destroy', $defaultStatus))
            ->assertForbidden();

        $statusResponse = $this->actingAs($admin)->postJson(route('tasks.statuses.store'), [
            'name' => 'Quality Review',
            'slug' => 'quality-review',
            'progress' => 'todo',
        ])->assertCreated();
        $statusResponse->assertJsonPath('status.progress', 'todo');
        $statusResponse->assertJsonPath('status.color', '#8b5cf6');
        $statusId = $statusResponse->json('status.id');
        $this->postJson(route('tasks.store'), [
            'title' => 'Task review',
            'assignee_ids' => [$assignee->id],
            'due_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'priority' => 'low',
        ])->assertCreated();
        $task = Task::query()->firstOrFail();
        $assignment = TaskAssignee::query()->where('task_id', $task->id)->firstOrFail();

        $this->patchJson(route('tasks.status', $task), [
            'status' => 'quality-review',
            'task_assignee_id' => $assignment->id,
        ])->assertOk()->assertJsonPath('task.assignees.0.status', 'quality-review');
        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'todo']);
        $this->deleteJson(route('tasks.statuses.destroy', $statusId))
            ->assertUnprocessable();
    }

    private function createTask(User $creator, string $title): Task
    {
        $branch = $this->createTestBranch('Cabang '.$title);
        $division = $this->createTestDivision($branch, 'Divisi '.$title);

        return Task::query()->create([
            'title' => $title,
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'created_by' => $creator->id,
        ]);
    }
}
