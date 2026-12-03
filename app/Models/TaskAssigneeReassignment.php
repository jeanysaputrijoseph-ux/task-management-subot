<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskAssigneeReassignment extends Model
{
    protected $fillable = [
        'task_assignee_id',
        'new_task_assignee_id',
        'previous_assignee_id',
        'new_assignee_id',
        'changed_by',
        'changed_at',
    ];

    protected function casts(): array
    {
        return ['changed_at' => 'datetime'];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(TaskAssignee::class, 'task_assignee_id');
    }

    public function newAssignment(): BelongsTo
    {
        return $this->belongsTo(TaskAssignee::class, 'new_task_assignee_id');
    }

    public function previousAssignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'previous_assignee_id')->withTrashed();
    }

    public function newAssignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'new_assignee_id')->withTrashed();
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by')->withTrashed();
    }
}
