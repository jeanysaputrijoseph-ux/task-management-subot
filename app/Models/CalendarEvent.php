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
        'personal' => 'Personal',
    ];

    protected $fillable = [
        'created_by',
        'owner_id',
        'task_assignee_id',
        'branch_id',
        'source',
        'event_type',
        'visibility',
        'title',
        'description',
        'meeting_url',
        'reminder_minutes',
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
        if ($branchContext !== null) {
            return $query->where('branch_id', $branchContext->id);
        }

        if ($viewer->isSuperAdmin()) {
            return $query;
        }

        return $query->where(function (Builder $events) use ($viewer): void {
            $events->where('branch_id', $viewer->branch_id)
                ->orWhere('created_by', $viewer->id)
                ->orWhere('owner_id', $viewer->id)
                ->orWhereHas('participants', fn (Builder $participants) => $participants->whereKey($viewer->id));
        });
    }
}
