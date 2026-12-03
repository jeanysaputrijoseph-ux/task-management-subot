<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\User;

class BranchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || ($user->isBranchAdmin() && $user->branch_id !== null);
    }

    public function view(User $user, Branch $branch): bool
    {
        return $this->hasBranchAccess($user, $branch);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function update(User $user, Branch $branch): bool
    {
        return $this->hasBranchAccess($user, $branch);
    }

    public function delete(User $user, Branch $branch): bool
    {
        return false;
    }

    public function manageDivisions(User $user, Branch $branch): bool
    {
        return $this->hasBranchAccess($user, $branch);
    }

    private function hasBranchAccess(User $user, Branch $branch): bool
    {
        return $user->isSuperAdmin()
            || ($user->isBranchAdmin()
                && $user->branch_id !== null
                && (int) $user->branch_id === (int) $branch->id);
    }
}
