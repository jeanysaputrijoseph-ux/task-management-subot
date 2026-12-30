<?php

namespace App\Services;

use App\Jobs\SyncCalendarEvent;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\CalendarEvent;
use App\Models\TaskAssignee;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CalendarEventService
{
    public function hasTimeConflict(User $viewer, CalendarEvent $event): bool
    {
        $candidateInterval = $this->eventInterval($event);
        if ($candidateInterval === null) {
            return false;
        }

        return CalendarEvent::query()
            ->visibleTo($viewer)
            ->whereNull('cancelled_at')
            ->where('calendar_events.id', '!=', $event->id)
            ->get(['id', 'is_all_day', 'starts_at', 'ends_at', 'start_date', 'end_date', 'timezone'])
            ->contains(function (CalendarEvent $existing) use ($candidateInterval): bool {
                $existingInterval = $this->eventInterval($existing);
                if ($existingInterval === null) {
                    return false;
                }

                return $candidateInterval[0]->lt($existingInterval[1])
                    && $candidateInterval[1]->gt($existingInterval[0]);
            });
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int, int>  $participantIds
     */
    public function create(User $actor, array $attributes, array $participantIds): CalendarEvent
    {
        return DB::transaction(function () use ($actor, $attributes, $participantIds): CalendarEvent {
            $participantIds = array_values(array_unique([...$participantIds, (int) $actor->id]));
            $branchIds = $attributes['branch_ids']
                ?? (isset($attributes['branch_id'])
                    ? [(int) $attributes['branch_id']]
                    : ($actor->branch_id === null ? [] : [(int) $actor->branch_id]));
            unset($attributes['branch_ids']);
            $isAllBranches = (bool) ($attributes['is_all_branches'] ?? false);
            $event = CalendarEvent::query()->create([
                ...$attributes,
                'visibility' => array_diff($participantIds, [(int) $actor->id]) === [] ? 'private' : 'shared',
                'created_by' => $actor->id,
                'owner_id' => $actor->id,
                'branch_id' => $isAllBranches ? null : ($branchIds[0] ?? $actor->branch_id),
                'is_all_branches' => $isAllBranches,
                'source' => 'manual',
                'timezone' => $attributes['timezone'] ?? config('app.timezone'),
            ]);
            $event->branches()->sync($branchIds);
            $event->participants()->sync($participantIds);

            $this->recordActivity(
                $actor,
                $event,
                'calendar.event_created',
                null,
                null,
                $this->eventAuditValues($event),
            );
            $this->dispatchSync($event, $participantIds);

            return $event->load(['creator', 'owner', 'participants']);
        }, attempts: 3);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int, int>|null  $participantIds
     */
    public function update(
        User $actor,
        CalendarEvent $event,
        array $attributes,
        ?array $participantIds = null,
    ): CalendarEvent {
        return DB::transaction(function () use ($actor, $event, $attributes, $participantIds): CalendarEvent {
            $event = CalendarEvent::query()->lockForUpdate()->findOrFail($event->id);
            $userIds = $event->participants()->pluck('users.id')
                ->merge($event->syncs()->pluck('user_id'))
                ->unique()
                ->map(static fn (int|string $id): int => (int) $id)
                ->all();
            $oldValues = $this->eventAuditValues($event);

            if ($participantIds !== null) {
                $participantIds = array_values(array_unique([...$participantIds, (int) $event->owner_id]));
                $attributes['visibility'] = array_diff($participantIds, [(int) $event->owner_id]) === [] ? 'private' : 'shared';
            }

            $branchIds = null;
            if (array_key_exists('branch_ids', $attributes)) {
                $branchIds = array_values(array_unique(array_map('intval', $attributes['branch_ids'])));
                unset($attributes['branch_ids']);
            } elseif (array_key_exists('branch_id', $attributes)) {
                $branchIds = isset($attributes['branch_id']) ? [(int) $attributes['branch_id']] : [];
            }

            if (! $actor->isSuperAdmin()) {
                unset($attributes['branch_id']);
                unset($attributes['is_all_branches']);
                $branchIds = null;
            } elseif ($branchIds !== null || array_key_exists('is_all_branches', $attributes)) {
                $attributes['branch_id'] = ! ($attributes['is_all_branches'] ?? false)
                    ? ($branchIds[0] ?? null)
                    : null;
            }
            $event->update($attributes);

            if ($branchIds !== null) {
                $event->branches()->sync($branchIds);
            }

            if ($participantIds !== null) {
                $event->participants()->sync($participantIds);
                $userIds = array_values(array_unique([...$userIds, ...$participantIds]));
            }

            $this->recordActivity(
                $actor,
                $event,
                'calendar.event_updated',
                null,
                $oldValues,
                $this->eventAuditValues($event),
            );
            $event->syncs()->whereIn('user_id', $userIds)->update([
                'sync_status' => 'pending',
                'last_sync_error' => null,
            ]);
            $this->dispatchSync($event, $userIds);

            return $event->load(['creator', 'owner', 'participants']);
        }, attempts: 3);
    }

    public function cancel(User $actor, CalendarEvent $event): CalendarEvent
    {
        return DB::transaction(function () use ($actor, $event): CalendarEvent {
            $event = CalendarEvent::query()->lockForUpdate()->findOrFail($event->id);
            if ($event->cancelled_at !== null) {
                return $event;
            }

            $userIds = $event->participants()->pluck('users.id')
                ->merge($event->syncs()->pluck('user_id'))
                ->unique()
                ->map(static fn (int|string $id): int => (int) $id)
                ->all();

            $event->update(['cancelled_at' => now()]);
            $this->recordActivity($actor, $event, 'calendar.event_deleted');
            $event->syncs()->whereIn('user_id', $userIds)->update([
                'sync_status' => 'pending',
                'last_sync_error' => null,
            ]);
            $this->dispatchSync($event, $userIds);

            return $event;
        }, attempts: 3);
    }

    public function syncTaskAssignment(int $assignmentId): void
    {
        DB::transaction(function () use ($assignmentId): void {
            $assignment = TaskAssignee::query()
                ->with(['task', 'status', 'user'])
                ->find($assignmentId);

            if ($assignment === null) {
                return;
            }

            $event = CalendarEvent::query()
                ->where('task_assignee_id', $assignment->id)
                ->first();

            $isActive = $assignment->lifecycle_status === 'active'
                && $assignment->deadline_at !== null
                && $assignment->task !== null;

            if (! $isActive) {
                if ($event !== null && $event->cancelled_at === null) {
                    $this->cancelTaskEvent($event, $assignment);
                }

                return;
            }

            $deadline = $assignment->deadline_at;
            $isAllDay = $deadline->format('H:i:s') === '00:00:00';
            $branchAdminIds = User::query()
                ->where('role', 'branch_admin')
                ->where('branch_id', $assignment->branch_id)
                ->where('is_active', true)
                ->pluck('id')
                ->map(static fn (int|string $id): int => (int) $id)
                ->all();
            $participantIds = array_values(array_unique([
                (int) $assignment->user_id,
                ...$branchAdminIds,
            ]));

            $values = [
                'created_by' => null,
                'owner_id' => $assignment->user_id,
                'branch_id' => $assignment->branch_id,
                'source' => 'task',
                'visibility' => 'shared',
                'title' => $assignment->task?->title ?? 'Tenggat tugas',
                'description' => $assignment->task?->description,
                'is_all_day' => $isAllDay,
                'starts_at' => $isAllDay ? null : $deadline->copy()->subMinutes(30),
                'ends_at' => $isAllDay ? null : $deadline,
                'start_date' => $isAllDay ? $deadline->toDateString() : null,
                'end_date' => $isAllDay ? $deadline->toDateString() : null,
                'timezone' => config('app.timezone'),
                'cancelled_at' => null,
            ];

            if ($event === null) {
                $event = CalendarEvent::query()->create([
                    ...$values,
                    'task_assignee_id' => $assignment->id,
                ]);
                $this->recordActivity(null, $event, 'calendar.task_event_created', $assignment->task_id);
            } else {
                $event->update($values);
            }

            $event->participants()->sync($participantIds);
            $syncUserIds = $event->syncs()->pluck('user_id')->map(static fn (int|string $id): int => (int) $id)->all();
            $event->syncs()->whereIn('user_id', array_values(array_unique([...$participantIds, ...$syncUserIds])))->update([
                'sync_status' => 'pending',
                'last_sync_error' => null,
            ]);
            $this->dispatchSync($event, array_values(array_unique([...$participantIds, ...$syncUserIds])));
        }, attempts: 3);
    }

    /**
     * Apply a normalized event update received from Google Calendar.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function applyGoogleUpdate(
        User $actor,
        CalendarEvent $event,
        array $attributes,
        int $syncingUserId,
    ): CalendarEvent {
        return DB::transaction(function () use ($actor, $event, $attributes, $syncingUserId): CalendarEvent {
            $event = CalendarEvent::query()->lockForUpdate()->findOrFail($event->id);
            $oldValues = [
                'title' => $event->title,
                'starts_at' => $event->starts_at?->toIso8601String(),
                'ends_at' => $event->ends_at?->toIso8601String(),
            ];
            $event->update($attributes);
            $this->recordActivity($actor, $event, 'calendar.google_event_updated', null, $oldValues, [
                'title' => $event->title,
                'starts_at' => $event->starts_at?->toIso8601String(),
                'ends_at' => $event->ends_at?->toIso8601String(),
            ]);
            $participantIds = $event->participants()->pluck('users.id')
                ->map(static fn (int|string $id): int => (int) $id)
                ->filter(static fn (int $id): bool => $id !== $syncingUserId)
                ->all();
            $event->syncs()->where('user_id', '!=', $syncingUserId)->update([
                'sync_status' => 'pending',
                'last_sync_error' => null,
            ]);
            $this->dispatchSync($event, $participantIds);

            return $event;
        }, attempts: 3);
    }

    public function cancelFromGoogle(User $actor, CalendarEvent $event, int $syncingUserId): CalendarEvent
    {
        return DB::transaction(function () use ($actor, $event, $syncingUserId): CalendarEvent {
            $event = CalendarEvent::query()->lockForUpdate()->findOrFail($event->id);
            if ($event->cancelled_at !== null) {
                return $event;
            }

            $event->update(['cancelled_at' => now()]);
            $this->recordActivity($actor, $event, 'calendar.google_event_deleted');
            $participantIds = $event->participants()->pluck('users.id')
                ->map(static fn (int|string $id): int => (int) $id)
                ->filter(static fn (int $id): bool => $id !== $syncingUserId)
                ->all();
            $event->syncs()->where('user_id', '!=', $syncingUserId)->update([
                'sync_status' => 'pending',
                'last_sync_error' => null,
            ]);
            $this->dispatchSync($event, $participantIds);

            return $event;
        }, attempts: 3);
    }

    public function recordAccessDenied(
        User $actor,
        ?Branch $branch,
        ?CalendarEvent $event,
        string $attemptedAction,
    ): void {
        ActivityLog::query()->create([
            'user_id' => $actor->id,
            'branch_id' => $event?->branch_id ?? $branch?->id ?? $actor->branch_id,
            'object_type' => 'calendar_event',
            'object_id' => $event?->id,
            'action' => 'calendar.event_access_denied',
            'description' => 'calendar.event_access_denied',
            'result' => 'denied',
            'metadata' => [
                'attempted_action' => $attemptedAction,
                'requested_branch_id' => $branch?->id,
            ],
        ]);
    }

    private function cancelTaskEvent(CalendarEvent $event, TaskAssignee $assignment): void
    {
        $event->update(['cancelled_at' => now()]);
        $this->recordActivity(null, $event, 'calendar.task_event_cancelled', $assignment->task_id);
        $participantIds = $event->participants()->pluck('users.id')
            ->merge($event->syncs()->pluck('user_id'))
            ->unique()
            ->map(static fn (int|string $id): int => (int) $id)
            ->all();
        $event->syncs()->whereIn('user_id', $participantIds)->update([
            'sync_status' => 'pending',
            'last_sync_error' => null,
        ]);
        $this->dispatchSync($event, $participantIds);
    }

    /**
     * @param  array<int, int>  $userIds
     */
    private function dispatchSync(CalendarEvent $event, array $userIds): void
    {
        foreach (array_unique($userIds) as $userId) {
            SyncCalendarEvent::dispatch((int) $event->id, (int) $userId)->afterCommit();
        }
    }

    private function recordActivity(
        ?User $actor,
        CalendarEvent $event,
        string $action,
        ?int $taskId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
    ): void {
        ActivityLog::query()->create([
            'user_id' => $actor?->id,
            'task_id' => $taskId,
            'branch_id' => $event->branch_id,
            'object_type' => 'calendar_event',
            'object_id' => $event->id,
            'action' => $action,
            'description' => $action,
            'old_values' => $oldValues,
            'new_values' => $newValues,
        ]);
    }

    /**
     * @return array{Carbon, Carbon}|null
     */
    private function eventInterval(CalendarEvent $event): ?array
    {
        if ($event->is_all_day) {
            if ($event->start_date === null || $event->end_date === null) {
                return null;
            }

            return [
                Carbon::parse($event->start_date->toDateString(), $event->timezone)->startOfDay(),
                Carbon::parse($event->end_date->toDateString(), $event->timezone)->addDay()->startOfDay(),
            ];
        }

        if ($event->starts_at === null || $event->ends_at === null) {
            return null;
        }

        return [
            $event->starts_at->copy()->setTimezone($event->timezone),
            $event->ends_at->copy()->setTimezone($event->timezone),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function eventAuditValues(CalendarEvent $event): array
    {
        return [
            'title' => $event->title,
            'event_type' => $event->event_type,
            'description' => $event->description,
            'location' => $event->location,
            'meeting_url' => $event->meeting_url,
            'is_all_day' => $event->is_all_day,
            'starts_at' => $event->starts_at?->toIso8601String(),
            'ends_at' => $event->ends_at?->toIso8601String(),
            'start_date' => $event->start_date?->toDateString(),
            'end_date' => $event->end_date?->toDateString(),
            'timezone' => $event->timezone,
            'reminder_minutes' => $event->reminder_minutes,
            'reminder_at' => $event->is_all_day
                ? substr((string) ($event->reminder_at ?? '09:00'), 0, 5)
                : null,
            'visibility' => $event->visibility,
            'branch_id' => $event->branch_id,
            'branch_ids' => $event->branches()
                ->pluck('branches.id')
                ->map(static fn (int|string $id): int => (int) $id)
                ->all(),
            'is_all_branches' => $event->is_all_branches,
            'participant_ids' => $event->participants()
                ->pluck('users.id')
                ->map(static fn (int|string $id): int => (int) $id)
                ->all(),
        ];
    }
}
