<?php

namespace Tests\Feature;

use App\Events\TaskNotificationCreated;
use App\Models\CalendarEvent;
use App\Models\User;
use App\Services\CalendarEventReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class CalendarEventReminderTest extends TestCase
{
    use RefreshDatabase;

    public function test_due_reminder_is_created_once_and_cancelled_events_are_ignored(): void
    {
        $this->travelTo(now()->setTime(8, 0));
        $participant = User::factory()->create(['role' => 'staff']);
        $event = $this->createTimedEvent($participant, 'Pengingat satu kali', false);
        $cancelledEvent = $this->createTimedEvent($participant, 'Jadwal dibatalkan', true);
        $taskEvent = $this->createTimedEvent($participant, 'Pengingat tenggat tugas', false, 'task');
        Event::fake([TaskNotificationCreated::class]);

        $reminders = app(CalendarEventReminderService::class);
        $firstRun = $reminders->sendDueReminders();
        $secondRun = $reminders->sendDueReminders();

        $this->assertSame(1, $firstRun);
        $this->assertSame(0, $secondRun);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $participant->id,
            'calendar_event_id' => $event->id,
            'type' => 'schedule.reminder',
        ]);
        $this->assertDatabaseMissing('notifications', [
            'notifiable_id' => $participant->id,
            'calendar_event_id' => $cancelledEvent->id,
        ]);
        $this->assertDatabaseMissing('notifications', [
            'notifiable_id' => $participant->id,
            'calendar_event_id' => $taskEvent->id,
        ]);
        Event::assertDispatched(TaskNotificationCreated::class, 1);
    }

    public function test_all_day_reminder_uses_its_configured_time(): void
    {
        $this->travelTo(now()->setTime(9, 0));
        $participant = User::factory()->create(['role' => 'staff']);
        $eventDate = now()->toDateString();
        $event = CalendarEvent::query()->create([
            'created_by' => $participant->id,
            'owner_id' => $participant->id,
            'source' => 'manual',
            'event_type' => 'agenda',
            'visibility' => 'private',
            'title' => 'Agenda satu hari',
            'is_all_day' => true,
            'start_date' => $eventDate,
            'end_date' => now()->addDay()->toDateString(),
            'reminder_at' => '09:00:00',
            'timezone' => config('app.timezone'),
        ]);
        $event->participants()->attach($participant);
        Event::fake([TaskNotificationCreated::class]);

        $created = app(CalendarEventReminderService::class)->sendDueReminders();

        $this->assertSame(1, $created);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $participant->id,
            'calendar_event_id' => $event->id,
            'type' => 'schedule.reminder',
        ]);
    }

    private function createTimedEvent(
        User $participant,
        string $title,
        bool $cancelled,
        string $source = 'manual',
    ): CalendarEvent {
        $event = CalendarEvent::query()->create([
            'created_by' => $participant->id,
            'owner_id' => $participant->id,
            'source' => $source,
            'event_type' => 'meeting',
            'visibility' => 'private',
            'title' => $title,
            'reminder_minutes' => 30,
            'starts_at' => now()->addMinutes(30),
            'ends_at' => now()->addMinutes(90),
            'timezone' => config('app.timezone'),
            'cancelled_at' => $cancelled ? now() : null,
        ]);
        $event->participants()->attach($participant);

        return $event;
    }
}
