<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Division;
use App\Models\Task;
use App\Models\TaskAssignee;
use App\Models\TaskComment;
use App\Models\TaskStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
            ->assertSee('data-task-initial-status', false)
            ->assertDontSee('name="personal"', false)
            ->assertSee('Simpan Task')
            ->assertDontSee('task-status-manager', false)
            ->assertDontSee('Data demo')
            ->assertDontSee($databaseTask->title);
    }

    public function test_super_admin_manages_task_statuses_from_settings(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $branchAdmin = User::factory()->create(['role' => 'branch_admin']);

        $this->actingAs($admin)
            ->get(route('settings.index'))
            ->assertOk()
            ->assertSee('Tambah status kustom')
            ->assertSee('Belum Dikerjakan');

        $this->post(route('tasks.statuses.store'), [
            'name' => 'Quality Review',
            'progress' => 'in_progress',
        ])->assertRedirect(route('settings.index'));

        $this->assertDatabaseHas('task_statuses', [
            'slug' => 'quality-review',
            'name' => 'Quality Review',
            'progress' => 'in_progress',
        ]);

        $this->from(route('settings.index'))
            ->post(route('tasks.statuses.store'), [
                'name' => 'Overdue',
                'progress' => 'in_progress',
            ])
            ->assertSessionHasErrors('name');

        $this->actingAs($branchAdmin)
            ->get(route('settings.index'))
            ->assertForbidden();
    }

    public function test_custom_status_name_is_shown_in_tabs_and_filters_tasks_by_exact_status(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $customStatus = TaskStatus::query()->create([
            'slug' => 'quality-review',
            'name' => 'Quality Review',
            'progress' => 'in_progress',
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
            ->assertSee('Quality Review');

        $this->getJson(route('tasks.data', ['status' => 'quality-review']))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('tasks.0.id', $customStatusTask->id);

        $export = $this->get(route('tasks.export', ['status' => 'quality-review']));

        $export->assertOk()
            ->assertDownload('tasks.csv');
        $csvContent = $export->streamedContent();
        $this->assertStringContainsString('Tugas quality review', $csvContent);
        $this->assertStringNotContainsString('Tugas status lainnya', $csvContent);
    }

    public function test_task_creation_applies_selected_status_and_sanitizes_rich_description(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $branch = Branch::query()->create(['name' => 'Jakarta']);
        $division = Division::query()->create(['name' => 'Maintenance']);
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
        $branch = Branch::query()->create(['name' => 'Jakarta']);
        $division = Division::query()->create(['name' => 'Operasional']);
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
            ->assertDownload('tasks.csv');
        $csvContent = $response->streamedContent();
        $this->assertStringContainsString('Task prioritas tinggi', $csvContent);
        $this->assertStringNotContainsString('Task prioritas normal', $csvContent);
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
            ->assertDownload('tasks.csv');
        $this->assertStringContainsString('Task ekspor', $response->streamedContent());
        $this->assertStringNotContainsString('Task lain', $response->streamedContent());
    }

    public function test_super_admin_can_create_update_archive_tasks_and_manage_comments(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $branch = Branch::query()->create(['name' => 'Cabang Jakarta']);
        $division = Division::query()->create(['name' => 'Maintenance']);
        $assignee = User::factory()->create(['branch_id' => $branch->id, 'division_id' => $division->id]);

        $createResponse = $this->actingAs($admin)->postJson(route('tasks.store'), [
            'title' => 'Periksa robot lini produksi',
            'description' => 'Pemeriksaan rutin',
            'assignee_ids' => [$assignee->id],
            'due_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'priority' => 'high',
        ]);

        $createResponse->assertCreated()
            ->assertJsonPath('task.title', 'Periksa robot lini produksi')
            ->assertJsonPath('task.code', 'TSK-001');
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
            'due_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'priority' => 'medium',
        ])->assertOk()
            ->assertJsonPath('task.title', 'Periksa ulang robot lini produksi');
        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'title' => 'Periksa ulang robot lini produksi',
            'status' => 'todo',
            'priority' => 'medium',
        ]);

        $commentResponse = $this->postJson(route('tasks.comments.store', $task), [
            'body' => 'Pemeriksaan mulai dilakukan.',
            'task_assignee_id' => $assignment->id,
        ]);
        $commentResponse->assertCreated()
            ->assertJsonPath('comment.text', 'Pemeriksaan mulai dilakukan.');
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

    public function test_branch_admin_cannot_mutate_another_branch_task(): void
    {
        $adminBranch = Branch::query()->create(['name' => 'Jakarta']);
        $otherBranch = Branch::query()->create(['name' => 'Bandung']);
        $division = Division::query()->create(['name' => 'Operasional']);
        $branchAdmin = User::factory()->create([
            'role' => 'branch_admin',
            'branch_id' => $adminBranch->id,
        ]);
        $task = Task::query()->create([
            'title' => 'Task cabang lain',
            'branch_id' => $otherBranch->id,
            'division_id' => $division->id,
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
        $branch = Branch::query()->create(['name' => 'Jakarta']);
        $division = Division::query()->create(['name' => 'Operasional']);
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
        $branch = Branch::query()->create(['name' => 'Tasikmalaya']);
        $division = Division::query()->create(['name' => 'Operasional']);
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

    public function test_cross_branch_task_has_individual_progress_and_comment_permissions(): void
    {
        $bogor = Branch::query()->create(['name' => 'Bogor']);
        $tasikmalaya = Branch::query()->create(['name' => 'Tasikmalaya']);
        $division = Division::query()->create(['name' => 'Operasional']);
        $bogorAdmin = User::factory()->create(['role' => 'branch_admin', 'branch_id' => $bogor->id]);
        $tasikmalayaAdmin = User::factory()->create(['role' => 'branch_admin', 'branch_id' => $tasikmalaya->id]);
        $andi = User::factory()->create(['name' => 'Andi Bogor', 'branch_id' => $bogor->id, 'division_id' => $division->id]);
        $budi = User::factory()->create(['name' => 'Budi Tasikmalaya', 'branch_id' => $tasikmalaya->id, 'division_id' => $division->id]);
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
        $branch = Branch::query()->create(['name' => 'Bogor']);
        $division = Division::query()->create(['name' => 'Operasional']);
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

    public function test_only_super_admin_can_create_custom_status_and_used_status_cannot_be_deleted(): void
    {
        $branch = Branch::query()->create(['name' => 'Bogor']);
        $division = Division::query()->create(['name' => 'Operasional']);
        $assignee = User::factory()->create(['branch_id' => $branch->id, 'division_id' => $division->id]);
        $admin = User::factory()->create(['role' => 'super_admin']);
        $branchAdmin = User::factory()->create(['role' => 'branch_admin', 'branch_id' => $branch->id]);

        $this->actingAs($branchAdmin)->postJson(route('tasks.statuses.store'), [
            'name' => 'Quality Review',
            'slug' => 'quality-review',
            'progress' => 'in_progress',
        ])->assertForbidden();

        $statusResponse = $this->actingAs($admin)->postJson(route('tasks.statuses.store'), [
            'name' => 'Quality Review',
            'slug' => 'quality-review',
            'progress' => 'in_progress',
        ])->assertCreated();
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
        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'in_progress']);
        $this->deleteJson(route('tasks.statuses.destroy', $statusId))
            ->assertUnprocessable();
    }

    private function createTask(User $creator, string $title): Task
    {
        $branch = Branch::query()->create(['name' => 'Cabang '.$title]);
        $division = Division::query()->create(['name' => 'Divisi '.$title]);

        return Task::query()->create([
            'title' => $title,
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'created_by' => $creator->id,
        ]);
    }
}
