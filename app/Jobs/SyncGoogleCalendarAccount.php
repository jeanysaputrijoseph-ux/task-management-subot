<?php

namespace App\Jobs;

use App\Models\CalendarConnection;
use App\Services\GoogleCalendarSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncGoogleCalendarAccount implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * @var array<int, int>
     */
    public array $backoff = [60, 300, 900];

    public function __construct(public int $userId) {}

    public function handle(GoogleCalendarSyncService $sync): void
    {
        $connection = CalendarConnection::query()->where('user_id', $this->userId)->first();
        if ($connection !== null) {
            $sync->syncAccount($connection);
        }
    }

    /**
     * @return array<int, WithoutOverlapping>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping("google-calendar-account:{$this->userId}"))
                ->releaseAfter(60)
                ->expireAfter(900),
        ];
    }

    public function failed(Throwable $exception): void
    {
        $error = $exception->getMessage() ?: 'Sinkronisasi akun Google Calendar gagal.';

        CalendarConnection::query()->where('user_id', $this->userId)->update([
            'last_sync_error' => $error,
        ]);

        Log::warning('Google Calendar account synchronization failed.', [
            'user_id' => $this->userId,
            'exception' => $exception::class,
        ]);
    }
}
