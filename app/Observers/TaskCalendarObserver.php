<?php

namespace App\Observers;

use App\Jobs\SyncTaskCalendar;
use App\Models\Task;

class TaskCalendarObserver
{
    public function created(Task $task): void
    {
        $this->dispatchForTask($task);
    }

    public function updated(Task $task): void
    {
        if ($task->wasChanged(['title', 'description'])) {
            $this->dispatchForTask($task);
        }
    }

    public function deleted(Task $task): void
    {
        $this->dispatchForTask($task);
    }

    public function restored(Task $task): void
    {
        $this->dispatchForTask($task);
    }

    private function dispatchForTask(Task $task): void
    {
        $task->assignees()
            ->where('lifecycle_status', 'active')
            ->pluck('id')
            ->each(static fn (int|string $id) => SyncTaskCalendar::dispatch((int) $id)->afterCommit());
    }
}
