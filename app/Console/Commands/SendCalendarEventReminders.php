<?php

namespace App\Console\Commands;

use App\Services\CalendarEventReminderService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('calendar:notify-reminders')]
#[Description('Create idempotent in-app reminders for upcoming schedule events')]
class SendCalendarEventReminders extends Command
{
    public function handle(CalendarEventReminderService $reminders): int
    {
        $created = $reminders->sendDueReminders();

        $this->info("Pengingat jadwal dibuat: {$created}.");

        return self::SUCCESS;
    }
}
