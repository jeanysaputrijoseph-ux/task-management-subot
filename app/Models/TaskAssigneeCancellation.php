<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskAssigneeCancellation extends Model
{
    protected $fillable = ['task_assignee_id', 'cancelled_by', 'reason', 'cancelled_at'];

    protected function casts(): array
    {
        return ['cancelled_at' => 'datetime'];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(TaskAssignee::class, 'task_assignee_id');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by')->withTrashed();
    }
}
