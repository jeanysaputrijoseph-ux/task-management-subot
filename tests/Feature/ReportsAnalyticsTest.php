<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Division;
use App\Models\Task;
use App\Models\TaskAssignee;
use App\Models\TaskAssigneeStatusHistory;
use App\Models\TaskStatus;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReportsAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_reports_and_export_are_restricted_to_report_roles(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($staff)
            ->get(route('reports.index'))
            ->assertForbidden();

        $this->get(route('reports.export'))
            ->assertForbidden();
    }

    public function test_branch_admin_can_only_view_and_export_assignments_from_their_branch(): void
    {
        $ownBranch = $this->createTestBranch('Bogor');
        $ownDivision = $this->createTestDivision($ownBranch, 'Operasional');
        $otherBranch = $this->createTestBranch('Sukabumi');
        $otherDivision = $this->createTestDivision($otherBranch, 'Operasional');
        $branchAdmin = User::factory()->create([
            'role' => 'branch_admin',
            'branch_id' => $ownBranch->id,
            'division_id' => $ownDivision->id,
        ]);
        $ownAssignment = $this->createAssignment($branchAdmin, $ownBranch, $ownDivision, 'Task Cabang Sendiri');
        $otherAssignment = $this->createAssignment($branchAdmin, $otherBranch, $otherDivision, 'Task Cabang Lain');

        $this->actingAs($branchAdmin)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee($ownAssignment->task->title)
            ->assertDontSee($otherAssignment->task->title);

        $this->get(route('reports.index', ['branch' => $otherBranch->id]))
            ->assertForbidden();

        $this->get(route('reports.export', ['branch' => $otherBranch->id]))
            ->assertForbidden();

        $export = $this->get(route('reports.export'))->assertOk();
        $export->assertDownload('reports-analytics.pdf')
            ->assertHeader('content-type', 'application/pdf');
        $pdf = $export->getContent();

        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString('%%EOF', substr($pdf, -32));

        $this->post(route('reports.assignments.cancel', $otherAssignment), [
            'reason' => 'Tidak sesuai cabang',
        ])->assertForbidden();
    }

    public function test_super_admin_report_counts_each_assignee_as_an_assignment(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $branch = $this->createTestBranch('Bogor');
        $division = $this->createTestDivision($branch, 'Operasional');
        $task = Task::query()->create([
            'title' => 'Task dengan dua assignee',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'created_by' => $admin->id,
            'due_at' => now()->addDay(),
            'priority' => 'high',
            'status' => 'todo',
            'personal' => false,
        ]);
        $todoStatus = TaskStatus::query()->where('progress', 'todo')->firstOrFail();

        foreach ([now()->subDay(), now()->addDay()] as $deadline) {
            $assignee = User::factory()->create([
                'role' => 'staff',
                'branch_id' => $branch->id,
                'division_id' => $division->id,
            ]);
            TaskAssignee::query()->create([
                'task_id' => $task->id,
                'user_id' => $assignee->id,
                'task_status_id' => $todoStatus->id,
                'branch_id' => $branch->id,
                'division_id' => $division->id,
                'deadline_at' => $deadline,
                'lifecycle_status' => 'active',
                'history_tracking_started_at' => now(),
                'baseline_task_status_id' => $todoStatus->id,
                'baseline_workflow_category' => $todoStatus->progress,
                'baseline_deadline_at' => $deadline,
            ]);
        }

        $this->actingAs($admin)
            ->get(route('reports.index', ['period' => 'today']))
            ->assertOk()
            ->assertViewHas('summary', fn (array $summary): bool => $summary['total_assignments'] === 2
                && $summary['current_overdue'] === 1)
            ->assertViewHas('branchPerformance', fn ($branches): bool => $branches->sole()['total'] === 2);
    }

    public function test_empty_report_period_displays_zero_for_unavailable_overdue_metrics(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        DB::table('reporting_metadata')
            ->where('id', 1)
            ->update(['history_tracking_started_at' => now()->addDay()]);

        $response = $this->actingAs($admin)
            ->get(route('reports.index', ['period' => 'today']))
            ->assertOk()
            ->assertViewHas('summary', fn (array $summary): bool => $summary['total_assignments'] === 0
                && $summary['became_overdue'] === null
                && $summary['overdue_at_period_end'] === null);

        $response->assertSee('<div><span>Menjadi terlambat pada periode</span><strong>0</strong></div>', false)
            ->assertSee('<div><span>Terlambat pada akhir periode</span><strong>0</strong></div>', false);
    }

    public function test_overdue_report_loads_assignment_histories_when_tracking_is_available(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $branch = $this->createTestBranch('Cimahi');
        $division = $this->createTestDivision($branch, 'Operasional');
        $this->createAssignment($admin, $branch, $division, 'Task untuk laporan terlambat');
        DB::table('reporting_metadata')
            ->where('id', 1)
            ->update(['history_tracking_started_at' => now()->subDay()]);

        $this->actingAs($admin)
            ->get(route('reports.index', ['period' => 'today']))
            ->assertOk()
            ->assertViewHas('summary', fn (array $summary): bool => $summary['became_overdue'] === 0);
    }

    public function test_report_tables_paginate_independently_with_selected_page_sizes(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $trackingStartedAt = now()->startOfMonth();
        DB::table('reporting_metadata')
            ->where('id', 1)
            ->update(['history_tracking_started_at' => $trackingStartedAt]);
        $todoStatus = TaskStatus::query()->where('progress', 'todo')->firstOrFail();
        $completedStatus = TaskStatus::query()->where('progress', 'completed')->firstOrFail();

        foreach (range(1, 7) as $number) {
            $branch = $this->createTestBranch('Cabang '.str_pad((string) $number, 2, '0', STR_PAD_LEFT));
            $division = $this->createTestDivision($branch, 'Operasional');
            $assignment = $this->createAssignment($admin, $branch, $division, 'Task '.str_pad((string) $number, 2, '0', STR_PAD_LEFT));
            TaskAssigneeStatusHistory::query()->create([
                'task_assignee_id' => $assignment->id,
                'previous_task_status_id' => $todoStatus->id,
                'new_task_status_id' => $completedStatus->id,
                'previous_status_name' => $todoStatus->name,
                'new_status_name' => $completedStatus->name,
                'previous_workflow_category' => 'todo',
                'new_workflow_category' => 'completed',
                'deadline_at' => $assignment->deadline_at,
                'changed_by' => $admin->id,
                'changed_at' => now(),
            ]);
        }

        $response = $this->actingAs($admin)->get(route('reports.index', [
            'branch_page' => 2,
            'branch_per_page' => 6,
            'employee_page' => 2,
            'employee_per_page' => 6,
            'assignment_page' => 2,
            'assignment_per_page' => 6,
        ]));

        $response->assertOk()
            ->assertViewHas('branchPerformance', fn (LengthAwarePaginator $branches): bool => $branches->currentPage() === 2
                && $branches->perPage() === 6
                && $branches->total() === 7
                && $branches->count() === 1)
            ->assertViewHas('employeePerformance', fn (LengthAwarePaginator $employees): bool => $employees->currentPage() === 2
                && $employees->perPage() === 6
                && $employees->total() === 7
                && $employees->count() === 1)
            ->assertViewHas('assignments', fn (LengthAwarePaginator $assignments): bool => $assignments->currentPage() === 2
                && $assignments->perPage() === 6
                && $assignments->total() === 7
                && $assignments->count() === 1)
            ->assertViewHas('comparison', fn (array $comparison): bool => $comparison['assignments_created']['current'] === 7
                && $comparison['completed']['current'] === 7)
            ->assertSee('Baris per halaman', false)
            ->assertSee('name="branch_per_page"', false)
            ->assertSee('name="employee_per_page"', false)
            ->assertSee('name="assignment_per_page"', false);
    }

    public function test_super_admin_can_update_deadline_and_completion_uses_that_deadline(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $branch = $this->createTestBranch('Tasikmalaya');
        $division = $this->createTestDivision($branch, 'Produk');
        $assignment = $this->createAssignment($admin, $branch, $division, 'Task dengan deadline baru');
        $latestDeadline = now()->addDays(3)->startOfMinute();

        $this->actingAs($admin)
            ->put(route('reports.assignments.deadline', $assignment), [
                'deadline_at' => $latestDeadline->format('Y-m-d H:i:s'),
            ])
            ->assertRedirect();

        $assignment->refresh();
        $this->assertTrue($assignment->deadline_at->equalTo($latestDeadline));
        $this->assertDatabaseHas('task_assignee_deadline_histories', [
            'task_assignee_id' => $assignment->id,
            'new_deadline_at' => $latestDeadline->format('Y-m-d H:i:s'),
        ]);

        $this->patchJson(route('tasks.status', $assignment->task), [
            'status' => 'completed',
            'task_assignee_id' => $assignment->id,
        ])->assertOk();

        $assignment->refresh();
        $this->assertNotNull($assignment->completed_at);
        $this->assertTrue($assignment->completion_deadline_at->equalTo($latestDeadline));
        $this->assertDatabaseHas('task_assignee_status_histories', [
            'task_assignee_id' => $assignment->id,
            'new_workflow_category' => 'completed',
            'deadline_at' => $latestDeadline->format('Y-m-d H:i:s'),
        ]);
    }

    public function test_super_admin_can_manage_a_completed_task_from_its_report_row(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $branch = $this->createTestBranch('Jakarta');
        $division = $this->createTestDivision($branch, 'Operasional');
        $assignment = $this->createAssignment($admin, $branch, $division, 'Task selesai yang perlu dikelola');
        $completedStatus = TaskStatus::query()->where('progress', 'completed')->firstOrFail();
        $assignment->update([
            'task_status_id' => $completedStatus->id,
            'completed_at' => now(),
            'completion_deadline_at' => $assignment->deadline_at,
        ]);
        $assignment->task->update(['status' => 'completed']);

        $this->actingAs($admin)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('href="'.route('tasks.index', ['task' => $assignment->task_id]).'"', false)
            ->assertDontSee(route('reports.assignments.deadline', $assignment), false);

        $this->get(route('tasks.index', ['task' => $assignment->task_id]))
            ->assertOk();

        $this->getJson(route('tasks.data', ['task' => $assignment->task_id]))
            ->assertOk()
            ->assertJsonPath('tasks.0.id', $assignment->task_id);

        $this->patchJson(route('tasks.update', $assignment->task), [
            'title' => 'Task selesai berhasil dikelola',
            'description' => 'Pembaruan oleh Super Admin',
            'due_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'priority' => 'high',
        ])->assertOk()
            ->assertJsonPath('task.title', 'Task selesai berhasil dikelola');
    }

    public function test_reassignment_and_cancellation_keep_lifecycle_history(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $branch = $this->createTestBranch('Bandung');
        $division = $this->createTestDivision($branch, 'Operasional');
        $assignment = $this->createAssignment($admin, $branch, $division, 'Task yang dialihkan');
        $replacement = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);

        $this->actingAs($admin)
            ->post(route('reports.assignments.reassign', $assignment), [
                'replacement_user_id' => $replacement->id,
            ])
            ->assertRedirect();

        $assignment->refresh();
        $this->assertSame('reassigned', $assignment->lifecycle_status);
        $this->assertDatabaseHas('task_assignee_reassignments', [
            'task_assignee_id' => $assignment->id,
            'new_assignee_id' => $replacement->id,
        ]);
        $this->assertDatabaseHas('task_assignees', [
            'task_id' => $assignment->task_id,
            'user_id' => $replacement->id,
            'lifecycle_status' => 'active',
        ]);

        $cancellableAssignment = $this->createAssignment($admin, $branch, $division, 'Task yang dibatalkan');
        $this->post(route('reports.assignments.cancel', $cancellableAssignment), [
            'reason' => 'Scope pekerjaan berubah',
        ])->assertRedirect();

        $cancellableAssignment->refresh();
        $this->assertSame('cancelled', $cancellableAssignment->lifecycle_status);
        $this->assertDatabaseHas('task_assignee_cancellations', [
            'task_assignee_id' => $cancellableAssignment->id,
            'reason' => 'Scope pekerjaan berubah',
        ]);
    }

    private function createAssignment(User $creator, Branch $branch, Division $division, string $title): TaskAssignee
    {
        $assignee = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
        $deadline = now()->addDay()->startOfMinute();
        $task = Task::query()->create([
            'title' => $title,
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'created_by' => $creator->id,
            'due_at' => $deadline,
            'priority' => 'medium',
            'status' => 'todo',
            'personal' => false,
        ]);
        $status = TaskStatus::query()->where('progress', 'todo')->firstOrFail();

        return TaskAssignee::query()->create([
            'task_id' => $task->id,
            'user_id' => $assignee->id,
            'task_status_id' => $status->id,
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'deadline_at' => $deadline,
            'lifecycle_status' => 'active',
            'history_tracking_started_at' => now(),
            'baseline_task_status_id' => $status->id,
            'baseline_workflow_category' => $status->progress,
            'baseline_deadline_at' => $deadline,
        ]);
    }
}
