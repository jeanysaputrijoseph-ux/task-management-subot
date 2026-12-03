<?php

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

Schedule::call(function (): void {
    CalendarConnection::query()
        ->pluck('user_id')
        ->each(static fn (int|string $userId) => SyncGoogleCalendarAccount::dispatch((int) $userId));
})
    ->name('google-calendar-poll')
    ->everyFiveMinutes()
    ->withoutOverlapping(10)
    ->onOneServer();
