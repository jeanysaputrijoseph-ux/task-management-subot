<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isSuperAdmin() || ($actor->isBranchAdmin() && $actor->branch_id !== null);
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->isSuperAdmin()
            || ($actor->isBranchAdmin()
                && $target->role === 'staff'
                && (string) $target->branch_id === (string) $actor->branch_id);
    }

    public function create(User $actor): bool
    {
        return $actor->isSuperAdmin() || ($actor->isBranchAdmin() && $actor->branch_id !== null);
    }

    public function update(User $actor, User $target): bool
    {
        return $this->view($actor, $target);
    }

    public function toggleStatus(User $actor, User $target): bool
    {
        return ! $actor->is($target) && $this->update($actor, $target);
    }

    public function delete(User $actor, User $target): bool
    {
        return $actor->isSuperAdmin() && ! $actor->is($target);
    }
}
