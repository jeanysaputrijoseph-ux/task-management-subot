<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    protected $fillable = [
        'user_id',
        'actor_role',
        'task_id',
        'branch_id',
        'object_type',
        'object_id',
        'action',
        'description',
        'old_values',
        'new_values',
        'result',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ActivityLog $activity): void {
            if ($activity->actor_role === null && $activity->user_id !== null) {
                $actor = User::query()->withTrashed()->find($activity->user_id);
                $activity->actor_role = $actor?->role;
            }
            if ($activity->object_type === null) {
                $activity->object_type = match (true) {
                    $activity->task_id !== null => 'task',
                    str_starts_with((string) $activity->action, 'branch.') => 'branch',
                    str_starts_with((string) $activity->action, 'user.') => 'user',
                    str_starts_with((string) $activity->action, 'status.') || str_starts_with((string) $activity->action, 'task.status') => 'task_status',
                    str_starts_with((string) $activity->action, 'division.') => 'division',
                    default => null,
                };
            }
            if ($activity->object_id === null) {
                $activity->object_id = $activity->task_id
                    ?? $activity->metadata['object_id']
                    ?? (str_starts_with((string) $activity->action, 'branch.') ? $activity->branch_id : null);
            }
            $activity->result = $activity->result ?? 'success';
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
