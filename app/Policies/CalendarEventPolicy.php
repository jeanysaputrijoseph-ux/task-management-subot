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

        if ($calendarEvent->source === 'task') {
            if ((int) $calendarEvent->branch_id !== (int) $user->branch_id) {
                return false;
            }

            return $user->isBranchAdmin()
                ? (int) $calendarEvent->taskAssignee?->branch_id === (int) $user->branch_id
                : $this->isParticipant($user, $calendarEvent);
        }

        if ($calendarEvent->source === 'google'
            && $this->belongsToSameBranch($user, $calendarEvent)
            && $this->createdOrOwnedBy($user, $calendarEvent)) {
            return true;
        }

        if ($calendarEvent->source !== 'manual') {
            return false;
        }

        $isInOwnBranch = $user->branch_id !== null
            && $calendarEvent->branch_id !== null
            && (int) $calendarEvent->branch_id === (int) $user->branch_id;
        if ($user->isBranchAdmin() && $isInOwnBranch) {
            return true;
        }

        if ($isInOwnBranch && $this->createdOrOwnedBy($user, $calendarEvent)) {
            return true;
        }

        return $calendarEvent->visibility === 'shared'
            && $this->isParticipant($user, $calendarEvent);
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
                && $calendarEvent->branch_id !== null
                && (int) $calendarEvent->branch_id === (int) $user->branch_id
                && $calendarEvent->source === 'manual';
        }

        return $user->role === 'staff'
            && $calendarEvent->source === 'manual'
            && $user->branch_id !== null
            && $calendarEvent->branch_id !== null
            && (int) $calendarEvent->created_by === (int) $user->id
            && (int) $calendarEvent->owner_id === (int) $user->id
            && (int) $calendarEvent->branch_id === (int) $user->branch_id;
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

    private function belongsToSameBranch(User $user, CalendarEvent $event): bool
    {
        if ($user->branch_id === null || $event->branch_id === null) {
            return $user->branch_id === null && $event->branch_id === null;
        }

        return (int) $user->branch_id === (int) $event->branch_id;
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
