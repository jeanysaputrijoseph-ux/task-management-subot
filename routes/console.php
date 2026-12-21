<?php

use App\Jobs\EnsureGoogleCalendarWatchChannel;
use App\Jobs\SyncGoogleCalendarAccount;
use App\Models\CalendarConnection;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('tasks:notify-deadlines')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->onOneServer();

Schedule::command('calendar:notify-reminders')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->onOneServer();

Schedule::call(function (): void {
    $webhookAddress = config('services.google_calendar.webhook_uri') ?: route('schedule.google.webhook');
    if (parse_url($webhookAddress, PHP_URL_SCHEME) !== 'https') {
        return;
    }

    CalendarConnection::query()
        ->whereDoesntHave('watchChannels', fn ($query) => $query
            ->where('status', 'active')
            ->where('expires_at', '>', now()->addDay()))
        ->pluck('user_id')
        ->each(static fn (int|string $userId) => EnsureGoogleCalendarWatchChannel::dispatch((int) $userId));
})
    ->name('google-calendar-watch-renewal')
    ->everySixHours()
    ->withoutOverlapping(10)
    ->onOneServer();

Schedule::call(function (): void {
    CalendarConnection::query()
        ->pluck('user_id')
        ->each(static fn (int|string $userId) => SyncGoogleCalendarAccount::dispatch((int) $userId));
})
    ->name('google-calendar-poll')
    ->everyFiveMinutes()
    ->withoutOverlapping(10)
    ->onOneServer();
