<?php

namespace App\Policies;

use App\Models\CalendarEvent;
use App\Models\User;

class CalendarEventPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, CalendarEvent $calendarEvent): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->isBranchAdmin()) {
            if ($user->branch_id !== null && $calendarEvent->isScheduledForBranch((int) $user->branch_id)) {
                return true;
            }

            if ($this->createdOrOwnedBy($user, $calendarEvent)
                || $this->isTaskAssignee($user, $calendarEvent)) {
                return true;
            }

            if ($calendarEvent->visibility !== 'shared') {
                return false;
            }

            return $this->isParticipant($user, $calendarEvent)
                || ($user->branch_id !== null
                    && $this->hasBranchInvolvement($calendarEvent, (int) $user->branch_id));
        }

        return $this->createdOrOwnedBy($user, $calendarEvent)
            || $this->isTaskAssignee($user, $calendarEvent)
            || ($calendarEvent->visibility === 'shared'
                && $this->isParticipant($user, $calendarEvent));
    }

    public function create(User $user): bool
    {
        return $user->is_active;
    }

    public function update(User $user, CalendarEvent $calendarEvent): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($calendarEvent->source === 'task') {
            return $user->isBranchAdmin()
                && (int) $calendarEvent->taskAssignee?->branch_id === (int) $user->branch_id
                && $calendarEvent->taskAssignee?->lifecycle_status === 'active'
                && $calendarEvent->taskAssignee?->status?->progress !== 'completed';
        }

        if ($user->isBranchAdmin()) {
            return $user->branch_id !== null
                && $calendarEvent->isScheduledForBranch((int) $user->branch_id)
                && $calendarEvent->source === 'manual';
        }

        return $user->role === 'staff'
            && $calendarEvent->source === 'manual'
            && $user->branch_id !== null
            && $calendarEvent->branch_id !== null
            && (int) $calendarEvent->created_by === (int) $user->id
            && (int) $calendarEvent->owner_id === (int) $user->id
            && $calendarEvent->isScheduledForBranch((int) $user->branch_id);
    }

    public function updateFromGoogle(User $user, CalendarEvent $calendarEvent): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($calendarEvent->source === 'google') {
            return ($user->isBranchAdmin() || $user->role === 'staff')
                && (int) $calendarEvent->owner_id === (int) $user->id
                && $this->belongsToSameBranch($user, $calendarEvent);
        }

        return $this->update($user, $calendarEvent);
    }

    public function delete(User $user, CalendarEvent $calendarEvent): bool
    {
        return $calendarEvent->source !== 'task' && $this->update($user, $calendarEvent);
    }

    private function createdOrOwnedBy(User $user, CalendarEvent $event): bool
    {
        return (int) $event->created_by === (int) $user->id
            || (int) $event->owner_id === (int) $user->id;
    }

    private function isTaskAssignee(User $user, CalendarEvent $event): bool
    {
        if ($event->relationLoaded('taskAssignee')) {
            return (int) $event->taskAssignee?->user_id === (int) $user->id;
        }

        return $event->taskAssignee()->where('user_id', $user->id)->exists();
    }

    private function hasBranchInvolvement(CalendarEvent $event, int $branchId): bool
    {
        if ($event->relationLoaded('participants')) {
            if ($event->participants->contains(
                fn (User $participant): bool => (int) $participant->branch_id === $branchId,
            )) {
                return true;
            }
        } elseif ($event->participants()->where('users.branch_id', $branchId)->exists()) {
            return true;
        }

        if ($event->relationLoaded('creator')) {
            if ((int) $event->creator?->branch_id === $branchId) {
                return true;
            }
        } elseif ($event->creator()->where('branch_id', $branchId)->exists()) {
            return true;
        }

        if ($event->relationLoaded('owner')) {
            return (int) $event->owner?->branch_id === $branchId;
        }

        return $event->owner()->where('branch_id', $branchId)->exists();
    }

    private function belongsToSameBranch(User $user, CalendarEvent $event): bool
    {
        if ($user->branch_id === null) {
            return $event->branch_id === null && ! $event->is_all_branches;
        }

        return $event->isScheduledForBranch((int) $user->branch_id);
    }

    private function isParticipant(User $user, CalendarEvent $event): bool
    {
        if ($event->relationLoaded('participants')) {
            return $event->participants->contains(
                fn (User $participant): bool => (int) $participant->id === (int) $user->id,
            );
        }

        return $event->participants()->whereKey($user->id)->exists();
    }
}
