<?php

namespace App\Http\Controllers;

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
            ->whereNotNull('task_id')
            ->whereIn('task_id', Task::query()->visibleTo($user)->select('tasks.id'));
    }

    /**
     * @return array{id: string, type: string, title: string, description: string, task_id: int, task_title: string, sender: string, comment_id: ?int, preview: ?string, url: string, created_at: ?string, read_at: ?string}
     */
    private function notificationData(UserNotification $notification): array
    {
        $data = $notification->data;

        return [
            'id' => (string) $notification->id,
            'type' => $notification->type,
            'title' => (string) ($data['title'] ?? 'Notifikasi baru'),
            'description' => (string) ($data['description'] ?? ''),
            'task_id' => (int) $notification->task_id,
            'task_title' => (string) ($data['task_title'] ?? ''),
            'sender' => (string) ($data['sender'] ?? ''),
            'comment_id' => isset($data['comment_id']) ? (int) $data['comment_id'] : null,
            'preview' => isset($data['preview']) ? (string) $data['preview'] : null,
            'url' => (string) ($data['url'] ?? route('tasks.index', ['task' => $notification->task_id])),
            'created_at' => $notification->created_at?->toIso8601String(),
            'read_at' => $notification->read_at?->toIso8601String(),
        ];
    }
}
