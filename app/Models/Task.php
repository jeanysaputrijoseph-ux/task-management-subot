<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Task extends Model
{
    use HasFactory, SoftDeletes;

    protected $attributes = [
        'priority' => 'low',
    ];

    protected $fillable = [
        'title',
        'description',
        'attachment_url',
        'branch_id',
        'division_id',
        'assignee_id',
        'created_by',
        'due_at',
        'priority',
        'status',
        'personal',
    ];

    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'personal' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class);
    }

    public function assignees(): HasMany
    {
        return $this->hasMany(TaskAssignee::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TaskAttachment::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        if ($user->isBranchAdmin()) {
            return $query->whereHas('assignees', fn (Builder $assignments) => $assignments->where('branch_id', $user->branch_id ?? 0));
        }

        return $query->whereHas('assignees', fn (Builder $assignments) => $assignments->where('user_id', $user->id));
    }

    public function refreshAggregateStatus(): void
    {
        $progress = $this->assignees()
            ->where('lifecycle_status', 'active')
            ->with('status')
            ->get()
            ->pluck('status.progress');

        if ($progress->isEmpty()) {
            return;
        }

        $aggregate = $progress->every(fn (?string $value): bool => $value === 'completed')
            ? 'completed'
            : ($progress->contains('in_progress') || $progress->contains('completed') ? 'in_progress' : 'todo');

        $this->update(['status' => $aggregate]);
    }
}
