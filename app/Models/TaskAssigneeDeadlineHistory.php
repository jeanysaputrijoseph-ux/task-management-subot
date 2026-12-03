<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskAssigneeDeadlineHistory extends Model
{
    protected $fillable = [
        'task_assignee_id',
        'previous_deadline_at',
        'new_deadline_at',
        'changed_by',
        'changed_at',
    ];

    protected function casts(): array
    {
        return [
            'previous_deadline_at' => 'datetime',
            'new_deadline_at' => 'datetime',
            'changed_at' => 'datetime',
        ];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(TaskAssignee::class, 'task_assignee_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by')->withTrashed();
    }
}
