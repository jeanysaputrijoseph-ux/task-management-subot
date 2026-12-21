<?php

namespace App\Services;

use App\Events\TaskNotificationCreated;
use App\Models\CalendarEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class CalendarEventReminderService
{
    public function sendDueReminders(): int
    {
        $windowStart = now()->startOfMinute()->subMinutes(5);
        $windowEnd = now()->startOfMinute()->addMinute();
        $latestStart = $windowEnd->copy()->addMinutes(40320);
        $allDayStart = $windowStart->copy()->subDay()->toDateString();
        $allDayEnd = $windowEnd->copy()->addDay()->toDateString();
        $created = 0;

        CalendarEvent::query()
            ->whereNull('cancelled_at')
            ->where('source', '!=', 'task')
            ->where(function (Builder $events) use ($windowStart, $latestStart, $allDayStart, $allDayEnd): void {
                $events->where(function (Builder $timed) use ($windowStart, $latestStart): void {
                    $timed->where('is_all_day', false)
                        ->whereNotNull('reminder_minutes')
                        ->whereBetween('starts_at', [$windowStart, $latestStart]);
                })->orWhere(function (Builder $allDay) use ($allDayStart, $allDayEnd): void {
                    $allDay->where('is_all_day', true)
                        ->whereNotNull('start_date')
                        ->whereBetween('start_date', [$allDayStart, $allDayEnd]);
                });
            })
            ->with('participants')
            ->chunkById(100, function (Collection $events) use ($windowStart, $windowEnd, &$created): void {
                foreach ($events as $event) {
                    $dueAt = $this->reminderTime($event);
                    if ($dueAt === null || $dueAt->lt($windowStart) || $dueAt->gte($windowEnd)) {
                        continue;
                    }

                    $eventKey = 'schedule:reminder:'.$event->id.':'.$this->occurrenceKey($event);
                    $notificationData = [
                        'kind' => 'schedule.reminder',
                        'title' => 'Pengingat jadwal',
                        'description' => $event->is_all_day
                            ? 'Jadwal "'.$event->title.'" berlangsung hari ini.'
                            : 'Jadwal "'.$event->title.'" dimulai pada '.$dueAt->copy()
                                ->addMinutes((int) $event->reminder_minutes)
                                ->locale('id')
                                ->translatedFormat('d M Y H:i').'.',
                        'sender' => 'Sistem',
                        'calendar_event_id' => $event->id,
                        'schedule_title' => $event->title,
                        'url' => route('schedule.index'),
                    ];

                    foreach ($event->participants as $participant) {
                        if (! $participant instanceof User || ! $participant->is_active) {
                            continue;
                        }

                        $notification = $participant->notifications()->firstOrCreate(
                            ['event_key' => $eventKey],
                            [
                                'id' => (string) Str::uuid(),
                                'type' => 'schedule.reminder',
                                'task_id' => null,
                                'calendar_event_id' => $event->id,
                                'data' => $notificationData,
                                'read_at' => null,
                            ],
                        );

                        if (! $notification->wasRecentlyCreated) {
                            continue;
                        }

                        $created++;
                        event(new TaskNotificationCreated(
                            (string) $participant->id,
                            [
                                'id' => (string) $notification->id,
                                'type' => $notification->type,
                                'data' => $notification->data,
                                'created_at' => $notification->created_at->toIso8601String(),
                                'read_at' => $notification->read_at?->toIso8601String(),
                            ],
                        ));
                    }
                }
            });

        return $created;
    }

    private function reminderTime(CalendarEvent $event): ?Carbon
    {
        if ($event->is_all_day) {
            $time = substr((string) ($event->reminder_at ?? '09:00'), 0, 8);

            return Carbon::parse($event->start_date->toDateString().' '.$time, $event->timezone)
                ->setTimezone(config('app.timezone'));
        }

        if ($event->starts_at === null || $event->reminder_minutes === null) {
            return null;
        }

        return $event->starts_at->copy()->subMinutes($event->reminder_minutes);
    }

    private function occurrenceKey(CalendarEvent $event): string
    {
        return $event->is_all_day
            ? $event->start_date->format('Ymd')
            : $event->starts_at->format('YmdHis');
    }
}
