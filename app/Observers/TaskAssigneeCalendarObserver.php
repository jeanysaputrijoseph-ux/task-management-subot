<?php

namespace App\Observers;

use App\Jobs\SyncTaskCalendar;
use App\Models\TaskAssignee;

class TaskAssigneeCalendarObserver
{
    public function created(TaskAssignee $taskAssignee): void
    {
        SyncTaskCalendar::dispatch($taskAssignee->id)->afterCommit();
    }

    public function updated(TaskAssignee $taskAssignee): void
    {
        if ($taskAssignee->wasChanged([
            'user_id',
            'branch_id',
            'deadline_at',
            'lifecycle_status',
            'task_status_id',
        ])) {
            SyncTaskCalendar::dispatch($taskAssignee->id)->afterCommit();
        }
    }
}
