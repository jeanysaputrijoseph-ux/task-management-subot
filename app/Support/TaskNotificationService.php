<?php

namespace App\Support;

use App\Events\TaskNotificationCreated;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class TaskNotificationService
{
    /**
     * @param  list<int>|null  $assignmentIds
     */
    public function notifyTask(
        Task $task,
        string $type,
        string $title,
        string $description,
        string $eventKey,
        ?User $actor = null,
        ?TaskComment $comment = null,
        ?array $assignmentIds = null,
    ): void {
        $assignments = $task->assignees()
            ->when($assignmentIds !== null, fn (Builder $query) => $query->whereKey($assignmentIds))
            ->get(['id', 'user_id', 'branch_id']);
        $assigneeIds = $assignments->pluck('user_id')->all();
        $branchIds = $assignments->pluck('branch_id')->filter()->unique()->values()->all();

        $recipients = User::query()
            ->where('is_active', true)
            ->where(function (Builder $query) use ($assigneeIds, $branchIds): void {
                $query->where('role', 'super_admin')
                    ->when($branchIds !== [], fn (Builder $query) => $query->orWhere(
                        fn (Builder $branchAdmins) => $branchAdmins->where('role', 'branch_admin')
                            ->whereIn('branch_id', $branchIds),
                    ))
                    ->when($assigneeIds !== [], fn (Builder $query) => $query->orWhereIn('id', $assigneeIds));
            })
            ->get();

        $notificationData = [
            'kind' => $type,
            'title' => $title,
            'description' => $description,
            'sender' => $actor?->name ?? 'Sistem',
            'task_id' => $task->id,
            'task_title' => $task->title,
            'comment_id' => $comment?->id,
            'preview' => $comment ? Str::limit(trim($comment->body), 120) : null,
            'url' => route('tasks.index', array_filter([
                'task' => $task->id,
                'comment' => $comment?->id,
            ], fn (mixed $value): bool => $value !== null)),
        ];

        foreach ($recipients as $recipient) {
            if ($actor?->is($recipient)) {
                continue;
            }

            $notification = $recipient->notifications()->firstOrCreate(
                ['event_key' => $eventKey],
                [
                    'id' => (string) Str::uuid(),
                    'type' => $type,
                    'task_id' => $task->id,
                    'data' => $notificationData,
                    'read_at' => null,
                ],
            );

            if (! $notification->wasRecentlyCreated) {
                continue;
            }

            $this->broadcast($recipient, $notification);
        }
    }

    private function broadcast(User $recipient, UserNotification $notification): void
    {
        event(new TaskNotificationCreated(
            (string) $recipient->id,
            [
                'id' => (string) $notification->id,
                'type' => $notification->type,
                'data' => $notification->data,
                'created_at' => $notification->created_at->toIso8601String(),
                'read_at' => $notification->read_at?->toIso8601String(),
            ],
        ));
    }
}
