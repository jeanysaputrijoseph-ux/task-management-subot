<?php

namespace App\Jobs;

use App\Models\CalendarConnection;
use App\Models\CalendarEventSync;
use App\Services\GoogleCalendarSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncCalendarEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * @var array<int, int>
     */
    public array $backoff = [30, 120, 300];

    public function __construct(
        public int $eventId,
        public int $userId,
    ) {}

    public function handle(GoogleCalendarSyncService $sync): void
    {
        $sync->syncEvent($this->eventId, $this->userId);
    }

    /**
     * @return array<int, WithoutOverlapping>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping("calendar-event:{$this->eventId}:{$this->userId}"))
                ->releaseAfter(30)
                ->expireAfter(180),
        ];
    }

    public function failed(Throwable $exception): void
    {
        $error = $exception->getMessage() ?: 'Sinkronisasi acara Google Calendar gagal.';

        CalendarEventSync::query()
            ->where('calendar_event_id', $this->eventId)
            ->where('user_id', $this->userId)
            ->update([
                'sync_status' => 'failed',
                'last_sync_error' => $error,
            ]);

        CalendarConnection::query()->where('user_id', $this->userId)->update([
            'last_sync_error' => $error,
        ]);

        Log::warning('Google Calendar event synchronization failed.', [
            'event_id' => $this->eventId,
            'user_id' => $this->userId,
            'exception' => $exception::class,
        ]);
    }
}
