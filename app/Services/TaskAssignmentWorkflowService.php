<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Task;
use App\Models\TaskAssignee;
use App\Models\TaskAssigneeCancellation;
use App\Models\TaskAssigneeReassignment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TaskAssignmentWorkflowService
{
    public function updateDeadline(TaskAssignee $assignment, Carbon $deadline, User $actor): TaskAssignee
    {
        return DB::transaction(function () use ($assignment, $deadline, $actor): TaskAssignee {
            $assignment = TaskAssignee::query()
                ->with(['status', 'task'])
                ->lockForUpdate()
                ->findOrFail($assignment->id);

            $this->authorizeBranchScope($actor, $assignment);
            $this->ensureActiveUncompleted($assignment);

            if ($assignment->deadline_at?->equalTo($deadline)) {
                return $assignment;
            }

            $previousDeadline = $assignment->deadline_at;
            $changedAt = now();
            $assignment->update(['deadline_at' => $deadline]);
            $assignment->deadlineHistories()->create([
                'previous_deadline_at' => $previousDeadline,
                'new_deadline_at' => $deadline,
                'changed_by' => $actor->id,
                'changed_at' => $changedAt,
            ]);

            $this->recordActivity(
                $actor,
                $assignment,
                'task.assignment_deadline_updated',
                'memperbarui tenggat waktu penugasan untuk tugas '.$assignment->task->title,
                ['deadline_at' => $previousDeadline?->toIso8601String()],
                ['deadline_at' => $deadline->toIso8601String()],
            );

            return $assignment->fresh(['status', 'task']);
        }, attempts: 3);
    }

    public function reassign(TaskAssignee $assignment, User $replacement, User $actor): TaskAssignee
    {
        return DB::transaction(function () use ($assignment, $replacement, $actor): TaskAssignee {
            $assignment = TaskAssignee::query()
                ->with(['status', 'task'])
                ->lockForUpdate()
                ->findOrFail($assignment->id);
            $replacement = User::query()->with(['branch', 'division'])->lockForUpdate()->findOrFail($replacement->id);
            $task = Task::query()->lockForUpdate()->findOrFail($assignment->task_id);

            $this->authorizeBranchScope($actor, $assignment);
            $this->ensureActiveUncompleted($assignment);

            if ((int) $replacement->id === (int) $assignment->user_id) {
                throw ValidationException::withMessages([
                    'replacement_user_id' => 'Pilih penerima yang berbeda dari penerima saat ini.',
                ]);
            }

            if (! $replacement->is_active
                || ! in_array($replacement->role, $actor->isSuperAdmin() ? ['staff', 'branch_admin'] : ['staff'], true)
                || ! $replacement->branch?->is_active
                || ! $replacement->division?->is_active
                || (int) $replacement->division->branch_id !== (int) $replacement->branch_id) {
                throw ValidationException::withMessages([
                    'replacement_user_id' => 'Penerima pengganti harus merupakan pengguna aktif dengan cabang dan divisi yang valid.',
                ]);
            }

            if ($actor->isBranchAdmin()
                && ((int) $replacement->branch_id !== (int) $actor->branch_id
                    || (int) $assignment->branch_id !== (int) $actor->branch_id)) {
                abort(403);
            }

            if (TaskAssignee::query()
                ->where('task_id', $assignment->task_id)
                ->where('user_id', $replacement->id)
                ->where('lifecycle_status', 'active')
                ->exists()) {
                throw ValidationException::withMessages([
                    'replacement_user_id' => 'Pengguna tersebut sudah memiliki penugasan aktif pada tugas ini.',
                ]);
            }

            $status = $assignment->status;
            $changedAt = now();
            $assignment->update([
                'lifecycle_status' => 'reassigned',
                'lifecycle_ended_at' => $changedAt,
            ]);

            $newAssignment = $task->assignees()->create([
                'user_id' => $replacement->id,
                'task_status_id' => $status->id,
                'branch_id' => $replacement->branch_id,
                'division_id' => $replacement->division_id,
                'deadline_at' => $assignment->deadline_at,
                'lifecycle_status' => 'active',
                'history_tracking_started_at' => $changedAt,
                'baseline_task_status_id' => $status->id,
                'baseline_workflow_category' => $status->progress,
                'baseline_deadline_at' => $assignment->deadline_at,
            ]);

            $newAssignment->statusHistories()->create([
                'new_task_status_id' => $status->id,
                'new_status_name' => $status->name,
                'new_workflow_category' => $status->progress,
                'deadline_at' => $assignment->deadline_at,
                'changed_by' => $actor->id,
                'changed_at' => $changedAt,
            ]);
            $newAssignment->deadlineHistories()->create([
                'new_deadline_at' => $assignment->deadline_at,
                'changed_by' => $actor->id,
                'changed_at' => $changedAt,
            ]);

            TaskAssigneeReassignment::query()->create([
                'task_assignee_id' => $assignment->id,
                'new_task_assignee_id' => $newAssignment->id,
                'previous_assignee_id' => $assignment->user_id,
                'new_assignee_id' => $replacement->id,
                'changed_by' => $actor->id,
                'changed_at' => $changedAt,
            ]);

            if ((int) $task->assignee_id === (int) $assignment->user_id) {
                $task->update([
                    'assignee_id' => $replacement->id,
                    'branch_id' => $replacement->branch_id,
                    'division_id' => $replacement->division_id,
                ]);
            }

            $task->refreshAggregateStatus();

            $this->recordActivity(
                $actor,
                $assignment,
                'task.assignment_reassigned',
                'mengalihkan penugasan tugas '.$assignment->task->title,
                ['assignee_id' => $assignment->user_id],
                ['assignee_id' => $replacement->id, 'new_assignment_id' => $newAssignment->id],
            );

            return $newAssignment->fresh(['status', 'task']);
        }, attempts: 3);
    }

    public function cancel(TaskAssignee $assignment, string $reason, User $actor): TaskAssignee
    {
        return DB::transaction(function () use ($assignment, $reason, $actor): TaskAssignee {
            $assignment = TaskAssignee::query()
                ->with(['status', 'task'])
                ->lockForUpdate()
                ->findOrFail($assignment->id);
            $task = Task::query()->lockForUpdate()->findOrFail($assignment->task_id);

            $this->authorizeBranchScope($actor, $assignment);
            $this->ensureActiveUncompleted($assignment);

            $cancelledAt = now();
            $assignment->update([
                'lifecycle_status' => 'cancelled',
                'lifecycle_ended_at' => $cancelledAt,
            ]);
            TaskAssigneeCancellation::query()->create([
                'task_assignee_id' => $assignment->id,
                'cancelled_by' => $actor->id,
                'reason' => $reason,
                'cancelled_at' => $cancelledAt,
            ]);
            if ((int) $task->assignee_id === (int) $assignment->user_id) {
                $nextAssignment = $task->assignees()
                    ->where('lifecycle_status', 'active')
                    ->orderBy('id')
                    ->first();
                $task->update([
                    'assignee_id' => $nextAssignment?->user_id,
                    'branch_id' => $nextAssignment?->branch_id ?? $task->branch_id,
                    'division_id' => $nextAssignment?->division_id ?? $task->division_id,
                ]);
            }
            $task->refreshAggregateStatus();

            $this->recordActivity(
                $actor,
                $assignment,
                'task.assignment_cancelled',
                'membatalkan penugasan tugas '.$assignment->task->title,
                ['lifecycle_status' => 'active'],
                ['lifecycle_status' => 'cancelled', 'reason' => $reason],
            );

            return $assignment->fresh(['status', 'task']);
        }, attempts: 3);
    }

    private function authorizeBranchScope(User $actor, TaskAssignee $assignment): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        abort_unless(
            $actor->isBranchAdmin()
                && $actor->branch_id
                && (int) $assignment->branch_id === (int) $actor->branch_id,
            403,
        );
    }

    private function ensureActiveUncompleted(TaskAssignee $assignment): void
    {
        if ($assignment->lifecycle_status !== 'active') {
            throw ValidationException::withMessages([
                'assignment' => 'Assignment ini sudah dihentikan dan tidak dapat diubah.',
            ]);
        }

        if ($assignment->status?->progress === 'completed') {
            throw ValidationException::withMessages([
                'assignment' => 'Assignment yang sudah selesai tidak dapat diubah.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    private function recordActivity(
        User $actor,
        TaskAssignee $assignment,
        string $action,
        string $description,
        ?array $oldValues = null,
        ?array $newValues = null,
    ): void {
        ActivityLog::query()->create([
            'user_id' => $actor->id,
            'task_id' => $assignment->task_id,
            'branch_id' => $assignment->branch_id,
            'object_type' => 'task',
            'object_id' => $assignment->task_id,
            'action' => $action,
            'description' => $description,
            'old_values' => $oldValues,
            'new_values' => $newValues,
        ]);
    }
}
