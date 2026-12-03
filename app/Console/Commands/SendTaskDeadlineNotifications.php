<?php

namespace App\Console\Commands;

use App\Models\Task;
use App\Models\TaskAssignee;
use App\Support\TaskNotificationService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

#[Signature('tasks:notify-deadlines')]
#[Description('Create one-time notifications for approaching and overdue tasks')]
class SendTaskDeadlineNotifications extends Command
{
    public function handle(TaskNotificationService $notifications): int
    {
        $now = now();
        $approaching = 0;
        $overdue = 0;

        Task::query()
            ->with(['assignees.status'])
            ->where('status', '!=', 'completed')
            ->whereNotNull('due_at')
            ->where('due_at', '>', $now)
            ->where('due_at', '<=', $now->copy()->addHours(24))
            ->whereHas('assignees.status', fn (Builder $statuses) => $statuses->where('progress', '!=', 'completed'))
            ->chunkById(100, function ($tasks) use ($notifications, &$approaching): void {
                foreach ($tasks as $task) {
                    $assignmentIds = $this->incompleteAssignmentIds($task->assignees);
                    $dueAt = $task->due_at->format('YmdHis');
                    $notifications->notifyTask(
                        $task,
                        'task.deadline_approaching',
                        'Tenggat tugas mendekat',
                        'Tugas "'.$task->title.'" jatuh tempo dalam 24 jam ('.$task->due_at->format('d M Y H:i').').',
                        'task:'.$task->id.':deadline-approaching:'.$dueAt,
                        assignmentIds: $assignmentIds,
                    );
                    $approaching++;
                }
            });

        Task::query()
            ->with(['assignees.status'])
            ->where('status', '!=', 'completed')
            ->whereNotNull('due_at')
            ->where('due_at', '<', $now)
            ->whereHas('assignees.status', fn (Builder $statuses) => $statuses->where('progress', '!=', 'completed'))
            ->chunkById(100, function ($tasks) use ($notifications, &$overdue): void {
                foreach ($tasks as $task) {
                    $assignmentIds = $this->incompleteAssignmentIds($task->assignees);
                    $dueAt = $task->due_at->format('YmdHis');
                    $notifications->notifyTask(
                        $task,
                        'task.overdue',
                        'Tugas melewati tenggat',
                        'Tugas "'.$task->title.'" terlambat sejak '.$task->due_at->format('d M Y H:i').'.',
                        'task:'.$task->id.':overdue:'.$dueAt,
                        assignmentIds: $assignmentIds,
                    );
                    $overdue++;
                }
            });

        $this->info("Tugas mendekati tenggat: {$approaching}; tugas terlambat: {$overdue}.");

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, TaskAssignee>  $assignments
     * @return list<int>
     */
    private function incompleteAssignmentIds(Collection $assignments): array
    {
        return $assignments
            ->filter(fn (TaskAssignee $assignment): bool => $assignment->status?->progress !== 'completed')
            ->modelKeys();
    }
}
