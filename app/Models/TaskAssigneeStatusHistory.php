<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskAssigneeStatusHistory extends Model
{
    protected $fillable = [
        'task_assignee_id',
        'previous_task_status_id',
        'new_task_status_id',
        'previous_status_name',
        'new_status_name',
        'previous_workflow_category',
        'new_workflow_category',
        'deadline_at',
        'changed_by',
        'changed_at',
    ];

    protected function casts(): array
    {
        return [
            'deadline_at' => 'datetime',
            'changed_at' => 'datetime',
        ];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(TaskAssignee::class, 'task_assignee_id');
    }

    public function previousStatus(): BelongsTo
    {
        return $this->belongsTo(TaskStatus::class, 'previous_task_status_id');
    }

    public function newStatus(): BelongsTo
    {
        return $this->belongsTo(TaskStatus::class, 'new_task_status_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by')->withTrashed();
    }
}
