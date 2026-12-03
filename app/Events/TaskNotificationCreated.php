<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TaskNotificationCreated implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  array{id: string, type: string, data: array<string, mixed>, created_at: string, read_at: ?string}  $notification
     */
    public function __construct(
        public readonly string $recipientId,
        public readonly array $notification,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('App.Models.User.'.$this->recipientId);
    }

    public function broadcastAs(): string
    {
        return 'task.notification.created';
    }

    /**
     * @return array{notification: array{id: string, type: string, data: array<string, mixed>, created_at: string, read_at: ?string}}
     */
    public function broadcastWith(): array
    {
        return ['notification' => $this->notification];
    }
}
