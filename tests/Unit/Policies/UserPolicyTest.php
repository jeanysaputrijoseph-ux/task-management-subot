<?php

namespace Tests\Unit\Policies;

use App\Models\User;
use App\Policies\UserPolicy;
use PHPUnit\Framework\TestCase;

class UserPolicyTest extends TestCase
{
    public function test_super_admin_can_manage_users_across_branches_but_not_their_own_critical_actions(): void
    {
        $policy = new UserPolicy;
        $superAdmin = $this->user(1, 'super_admin');
        $branchAdmin = $this->user(2, 'branch_admin', 10);
        $employee = $this->user(3, 'staff', 10);

        $this->assertTrue($policy->viewAny($superAdmin));
        $this->assertTrue($policy->create($superAdmin));
        $this->assertTrue($policy->view($superAdmin, $branchAdmin));
        $this->assertTrue($policy->update($superAdmin, $employee));
        $this->assertTrue($policy->toggleStatus($superAdmin, $employee));
        $this->assertTrue($policy->delete($superAdmin, $employee));
        $this->assertFalse($policy->toggleStatus($superAdmin, $superAdmin));
        $this->assertFalse($policy->delete($superAdmin, $superAdmin));
    }

    public function test_branch_admin_can_manage_only_karyawan_in_own_branch(): void
    {
        $policy = new UserPolicy;
        $branchAdmin = $this->user(1, 'branch_admin', 10);
        $ownEmployee = $this->user(2, 'staff', 10);
        $otherEmployee = $this->user(3, 'staff', 20);
        $otherBranchAdmin = $this->user(4, 'branch_admin', 10);
        $superAdmin = $this->user(5, 'super_admin');

        $this->assertTrue($policy->viewAny($branchAdmin));
        $this->assertTrue($policy->create($branchAdmin));
        $this->assertTrue($policy->view($branchAdmin, $ownEmployee));
        $this->assertTrue($policy->update($branchAdmin, $ownEmployee));
        $this->assertTrue($policy->toggleStatus($branchAdmin, $ownEmployee));
        $this->assertFalse($policy->view($branchAdmin, $otherEmployee));
        $this->assertFalse($policy->view($branchAdmin, $otherBranchAdmin));
        $this->assertFalse($policy->view($branchAdmin, $superAdmin));
        $this->assertFalse($policy->delete($branchAdmin, $ownEmployee));
    }

    public function test_karyawan_cannot_view_or_manage_users(): void
    {
        $policy = new UserPolicy;
        $employee = $this->user(1, 'staff', 10);
        $otherEmployee = $this->user(2, 'staff', 10);

        $this->assertFalse($policy->viewAny($employee));
        $this->assertFalse($policy->create($employee));
        $this->assertFalse($policy->view($employee, $otherEmployee));
        $this->assertFalse($policy->update($employee, $otherEmployee));
        $this->assertFalse($policy->toggleStatus($employee, $otherEmployee));
        $this->assertFalse($policy->delete($employee, $otherEmployee));
    }

    private function user(int $id, string $role, ?int $branchId = null): User
    {
        $user = new User(['role' => $role, 'branch_id' => $branchId]);
        $user->setAttribute('id', $id);

        return $user;
    }
}
