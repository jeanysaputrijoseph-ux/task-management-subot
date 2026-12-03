<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaskAssignee extends Model
{
    protected $fillable = [
        'task_id',
        'user_id',
        'task_status_id',
        'branch_id',
        'division_id',
        'deadline_at',
        'completed_at',
        'completion_deadline_at',
        'lifecycle_status',
        'lifecycle_ended_at',
        'history_tracking_started_at',
        'baseline_task_status_id',
        'baseline_workflow_category',
        'baseline_deadline_at',
    ];

    protected function casts(): array
    {
        return [
            'deadline_at' => 'datetime',
            'completed_at' => 'datetime',
            'completion_deadline_at' => 'datetime',
            'lifecycle_ended_at' => 'datetime',
            'history_tracking_started_at' => 'datetime',
            'baseline_deadline_at' => 'datetime',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(TaskStatus::class, 'task_status_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(TaskAssigneeStatusHistory::class)->orderBy('changed_at')->orderBy('id');
    }

    public function deadlineHistories(): HasMany
    {
        return $this->hasMany(TaskAssigneeDeadlineHistory::class)->orderBy('changed_at')->orderBy('id');
    }

    public function reassignments(): HasMany
    {
        return $this->hasMany(TaskAssigneeReassignment::class)->orderBy('changed_at')->orderBy('id');
    }

    public function cancellations(): HasMany
    {
        return $this->hasMany(TaskAssigneeCancellation::class)->orderBy('cancelled_at')->orderBy('id');
    }
}
