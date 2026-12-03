<?php

namespace App\Jobs;

use App\Services\CalendarEventService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncTaskCalendar implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $assignmentId) {}

    public function handle(CalendarEventService $events): void
    {
        $events->syncTaskAssignment($this->assignmentId);
    }
}
