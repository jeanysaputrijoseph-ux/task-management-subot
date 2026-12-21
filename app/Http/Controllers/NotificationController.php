<?php

namespace App\Http\Controllers;

use App\Models\CalendarEvent;
use App\Models\Task;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $notifications = $this->visibleNotifications($user)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return response()->json([
            'notifications' => $notifications->map(fn (UserNotification $notification): array => $this->notificationData($notification))->values(),
            'unread_count' => $this->visibleNotifications($user)->whereNull('read_at')->count(),
        ]);
    }

    public function markRead(Request $request, string $notification): JsonResponse
    {
        $user = $request->user();
        $record = $this->visibleNotifications($user)->whereKey($notification)->firstOrFail();
        $record->markAsRead();

        return response()->json([
            'notification' => $this->notificationData($record->fresh()),
            'unread_count' => $this->visibleNotifications($user)->whereNull('read_at')->count(),
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->visibleNotifications($user)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json([
            'unread_count' => $this->visibleNotifications($user)->whereNull('read_at')->count(),
        ]);
    }

    private function visibleNotifications(User $user): Builder
    {
        return $user->notifications()->getQuery()
            ->where(function (Builder $notifications) use ($user): void {
                $notifications->where(function (Builder $taskNotifications) use ($user): void {
                    $taskNotifications->whereNotNull('task_id')
                        ->whereIn('task_id', Task::query()->visibleTo($user)->select('tasks.id'));
                })->orWhere(function (Builder $scheduleNotifications) use ($user): void {
                    $scheduleNotifications->whereNotNull('calendar_event_id')
                        ->whereIn(
                            'calendar_event_id',
                            CalendarEvent::query()->visibleTo($user)->select('calendar_events.id'),
                        );
                });
            });
    }

    /**
     * @return array{id: string, type: string, title: string, description: string, task_id: ?int, task_title: string, calendar_event_id: ?int, schedule_title: string, sender: string, comment_id: ?int, preview: ?string, url: string, created_at: ?string, read_at: ?string}
     */
    private function notificationData(UserNotification $notification): array
    {
        $data = $notification->data;

        return [
            'id' => (string) $notification->id,
            'type' => $notification->type,
            'title' => (string) ($data['title'] ?? 'Notifikasi baru'),
            'description' => (string) ($data['description'] ?? ''),
            'task_id' => $notification->task_id === null ? null : (int) $notification->task_id,
            'task_title' => (string) ($data['task_title'] ?? ''),
            'calendar_event_id' => $notification->calendar_event_id === null
                ? null
                : (int) $notification->calendar_event_id,
            'schedule_title' => (string) ($data['schedule_title'] ?? ''),
            'sender' => (string) ($data['sender'] ?? ''),
            'comment_id' => isset($data['comment_id']) ? (int) $data['comment_id'] : null,
            'preview' => isset($data['preview']) ? (string) $data['preview'] : null,
            'url' => (string) ($data['url'] ?? (
                $notification->calendar_event_id !== null
                    ? route('schedule.index')
                    : route('tasks.index', ['task' => $notification->task_id])
            )),
            'created_at' => $notification->created_at?->toIso8601String(),
            'read_at' => $notification->read_at?->toIso8601String(),
        ];
    }
}
