<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Division;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            ->assertSee('Database operasional')
            ->assertSee('class="dashboard-body dashboard-body--enlarged"', false)
            ->assertSee('id="task-management"', false)
            ->assertSee('welcome-card task-page__heading', false)
            ->assertSee('metric-card metric-card--blue task-kpi', false)
            ->assertSee('id="task-filter-assignee"', false)
            ->assertSee('id="task-detail-dialog"', false)
            ->assertSee('id="task-confirm-dialog"', false)
            ->assertDontSee('Data demo')
            ->assertDontSee($databaseTask->title);
    }

    public function test_task_data_returns_database_records_metrics_and_catalogs(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $branch = Branch::query()->create(['name' => 'Jakarta']);
        $division = Division::query()->create(['name' => 'Operasional']);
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
            ->assertJsonPath('catalogs.divisions.0.name', 'Operasional');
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
        $assignee = User::factory()->create();

        $createResponse = $this->actingAs($admin)->postJson(route('tasks.store'), [
            'title' => 'Periksa robot lini produksi',
            'description' => 'Pemeriksaan rutin',
            'branch' => 'Cabang Jakarta',
            'division' => 'Maintenance',
            'assignee_id' => $assignee->id,
            'due_at' => now()->addDay()->format('Y-m-d H:i:s'),
            'priority' => 'high',
            'status' => 'todo',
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

        $this->patchJson(route('tasks.update', $task), [
            'title' => 'Periksa ulang robot lini produksi',
            'description' => 'Pemeriksaan diperbarui',
            'branch' => 'Cabang Jakarta',
            'division' => 'Maintenance',
            'assignee_id' => $assignee->id,
            'due_at' => null,
            'priority' => 'medium',
            'status' => 'in_progress',
        ])->assertOk()
            ->assertJsonPath('task.title', 'Periksa ulang robot lini produksi');
        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'title' => 'Periksa ulang robot lini produksi',
            'status' => 'in_progress',
            'priority' => 'medium',
        ]);

        $commentResponse = $this->postJson(route('tasks.comments.store', $task), [
            'body' => 'Pemeriksaan mulai dilakukan.',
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
                'branch' => '',
                'division' => '',
                'priority' => '',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'branch', 'division', 'priority'])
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
        $assignee = User::factory()->create(['branch_id' => $branch->id]);

        $this->actingAs($branchAdmin)
            ->postJson(route('tasks.store'), [
                'title' => 'Tugas cabang Jakarta',
                'branch' => 'Nilai diabaikan untuk branch admin',
                'division' => $division->name,
                'assignee_id' => $assignee->id,
                'priority' => 'normal',
            ])
            ->assertCreated()
            ->assertJsonPath('task.branchId', $branch->id);

        $this->assertDatabaseHas('tasks', [
            'title' => 'Tugas cabang Jakarta',
            'branch_id' => $branch->id,
            'assignee_id' => $assignee->id,
        ]);
    }

    public function test_staff_cannot_create_tasks(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($staff)
            ->postJson(route('tasks.store'), [
                'title' => 'Tidak boleh dibuat',
                'branch' => 'Jakarta',
                'division' => 'Operasional',
                'priority' => 'normal',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('tasks', 0);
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
