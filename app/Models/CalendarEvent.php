<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CalendarEvent extends Model
{
    public const EVENT_TYPES = ['meeting', 'briefing', 'training', 'agenda', 'personal'];

    public const EVENT_TYPE_LABELS = [
        'meeting' => 'Rapat',
        'briefing' => 'Briefing',
        'training' => 'Training',
        'agenda' => 'Agenda',
        'personal' => 'Pribadi',
    ];

    protected $fillable = [
        'created_by',
        'owner_id',
        'task_assignee_id',
        'branch_id',
        'is_all_branches',
        'source',
        'event_type',
        'visibility',
        'title',
        'description',
        'location',
        'meeting_url',
        'reminder_minutes',
        'reminder_at',
        'is_all_day',
        'starts_at',
        'ends_at',
        'start_date',
        'end_date',
        'timezone',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'reminder_minutes' => 'integer',
            'is_all_day' => 'boolean',
            'is_all_branches' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'start_date' => 'date',
            'end_date' => 'date',
            'cancelled_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id')->withTrashed();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'calendar_event_branch');
    }

    public function isScheduledForBranch(Branch|int $branch): bool
    {
        $branchId = $branch instanceof Branch ? (int) $branch->id : $branch;

        if ($this->is_all_branches || (int) $this->branch_id === $branchId) {
            return true;
        }

        $hasScheduledBranch = $this->relationLoaded('branches')
            ? $this->branches->contains(
                fn (Branch $scheduledBranch): bool => (int) $scheduledBranch->id === $branchId,
            )
            : $this->branches()->whereKey($branchId)->exists();

        if ($hasScheduledBranch) {
            return true;
        }

        if ($this->relationLoaded('taskAssignee')) {
            return (int) $this->taskAssignee?->branch_id === $branchId;
        }

        return $this->taskAssignee()->where('branch_id', $branchId)->exists();
    }

    public function taskAssignee(): BelongsTo
    {
        return $this->belongsTo(TaskAssignee::class);
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'calendar_event_user');
    }

    public function syncs(): HasMany
    {
        return $this->hasMany(CalendarEventSync::class);
    }

    public function scopeVisibleTo(Builder $query, User $viewer, ?Branch $branchContext = null): Builder
    {
        if ($viewer->isSuperAdmin()) {
            return $branchContext === null
                ? $query
                : $query->where(fn (Builder $events) => $this->constrainScheduledForBranch($events, (int) $branchContext->id));
        }

        if ($viewer->isBranchAdmin()) {
            $branchId = $branchContext?->id ?? $viewer->branch_id;

            if ($branchId === null) {
                return $query->where(fn (Builder $events) => $this->constrainInvolvedByUser($events, $viewer));
            }

            return $query->where(function (Builder $events) use ($viewer, $branchContext, $branchId): void {
                $events->where(fn (Builder $scheduled) => $this->constrainScheduledForBranch($scheduled, (int) $branchId))
                    ->orWhere(fn (Builder $involved) => $this->constrainInvolvedByBranch($involved, (int) $branchId));
                if ($branchContext === null) {
                    $events->orWhere(fn (Builder $involved) => $this->constrainInvolvedByUser($involved, $viewer));
                }
            });
        }

        return $query->where(fn (Builder $events) => $this->constrainInvolvedByUser($events, $viewer));
    }

    private function constrainScheduledForBranch(Builder $events, int $branchId): void
    {
        $events->where('branch_id', $branchId)
            ->orWhere('is_all_branches', true)
            ->orWhereHas('branches', fn (Builder $branches) => $branches->whereKey($branchId))
            ->orWhereHas('taskAssignee', fn (Builder $assignments) => $assignments->where('branch_id', $branchId));
    }

    private function constrainInvolvedByBranch(Builder $events, int $branchId): void
    {
        $events->where('visibility', 'shared')
            ->where(function (Builder $involved) use ($branchId): void {
                $involved->whereHas('participants', fn (Builder $participants) => $participants->where('users.branch_id', $branchId))
                    ->orWhereHas('creator', fn (Builder $creator) => $creator->where('branch_id', $branchId))
                    ->orWhereHas('owner', fn (Builder $owner) => $owner->where('branch_id', $branchId));
            });
    }

    private function constrainInvolvedByUser(Builder $events, User $viewer): void
    {
        $events->where(function (Builder $owned) use ($viewer): void {
            $owned->where('created_by', $viewer->id)
                ->orWhere('owner_id', $viewer->id);
        })->orWhere(function (Builder $shared) use ($viewer): void {
            $shared->where('visibility', 'shared')
                ->whereHas('participants', fn (Builder $participants) => $participants->whereKey($viewer->id));
        })->orWhereHas('taskAssignee', fn (Builder $assignments) => $assignments->where('user_id', $viewer->id));
    }
}
