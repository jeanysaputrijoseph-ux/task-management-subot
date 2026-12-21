<?php

namespace App\Jobs;

use App\Models\CalendarConnection;
use App\Services\GoogleCalendarSyncService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;

class EnsureGoogleCalendarWatchChannel implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * @var array<int, int>
     */
    public array $backoff = [60, 300, 900];

    public int $uniqueFor = 900;

    public function __construct(public int $userId, public bool $forceRenew = false) {}

    public function handle(GoogleCalendarSyncService $sync): void
    {
        $connection = CalendarConnection::query()->where('user_id', $this->userId)->first();
        if ($connection !== null) {
            $sync->ensureWatchChannel($connection, $this->forceRenew);
        }
    }

    public function uniqueId(): string
    {
        return (string) $this->userId.($this->forceRenew ? ':force' : '');
    }

    /**
     * @return array<int, WithoutOverlapping>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping("google-calendar-watch:{$this->userId}"))
                ->releaseAfter(60)
                ->expireAfter(900),
        ];
    }

    public function failed(Throwable $exception): void
    {
        CalendarConnection::query()->where('user_id', $this->userId)->update([
            'last_sync_error' => 'Pendaftaran webhook Google Calendar gagal. Sinkronisasi polling tetap berjalan.',
        ]);

        Log::warning('Google Calendar webhook channel registration failed.', [
            'user_id' => $this->userId,
            'exception' => $exception::class,
        ]);
    }
}
