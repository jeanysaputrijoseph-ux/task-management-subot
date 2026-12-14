<?php

namespace Tests\Feature;

use App\Models\CalendarEvent;
use App\Models\Task;
use App\Models\TaskAssignee;
use App\Models\TaskStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class CalendarEventPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_manage_events_created_by_any_role(): void
    {
        $branch = $this->createTestBranch('Bandung');
        $division = $this->createTestDivision($branch, 'Operasional');
        $staff = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
        $creator = User::factory()->create([
            'role' => 'branch_admin',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
        $event = $this->createEvent($creator, $staff, $branch->id, 'private');
        $superAdmin = User::factory()->create(['role' => 'super_admin']);

        $this->assertTrue(Gate::forUser($superAdmin)->allows('view', $event));
        $this->assertTrue(Gate::forUser($superAdmin)->allows('update', $event));
        $this->assertTrue(Gate::forUser($superAdmin)->allows('delete', $event));
    }

    public function test_branch_admin_can_manage_manual_events_in_their_branch_but_not_other_branches(): void
    {
        $branch = $this->createTestBranch('Tasikmalaya');
        $otherBranch = $this->createTestBranch('Garut');
        $division = $this->createTestDivision($branch, 'Operasional');
        $otherDivision = $this->createTestDivision($otherBranch, 'Operasional');
        $branchAdmin = User::factory()->create([
            'role' => 'branch_admin',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
        $staff = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
        $otherStaff = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $otherBranch->id,
            'division_id' => $otherDivision->id,
        ]);
        $peerAdmin = User::factory()->create([
            'role' => 'branch_admin',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
        $staffEvent = $this->createEvent($staff, $staff, $branch->id, 'private');
        $peerAdminEvent = $this->createEvent($peerAdmin, $peerAdmin, $branch->id, 'private');
        $otherBranchEvent = $this->createEvent($otherStaff, $otherStaff, $otherBranch->id, 'private');
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        $superAdminEvent = $this->createEvent($superAdmin, $staff, $branch->id, 'shared');
        $crossBranchSharedEvent = $this->createEvent($superAdmin, $branchAdmin, $otherBranch->id, 'shared');

        $this->assertTrue(Gate::forUser($branchAdmin)->allows('view', $staffEvent));
        $this->assertTrue(Gate::forUser($branchAdmin)->allows('update', $staffEvent));
        $this->assertTrue(Gate::forUser($branchAdmin)->allows('update', $peerAdminEvent));
        $this->assertTrue(Gate::forUser($branchAdmin)->allows('delete', $peerAdminEvent));
        $this->assertFalse(Gate::forUser($branchAdmin)->allows('view', $otherBranchEvent));
        $this->assertFalse(Gate::forUser($branchAdmin)->allows('update', $otherBranchEvent));
        $this->assertTrue(Gate::forUser($branchAdmin)->allows('view', $superAdminEvent));
        $this->assertTrue(Gate::forUser($branchAdmin)->allows('update', $superAdminEvent));
        $this->assertTrue(Gate::forUser($branchAdmin)->allows('delete', $superAdminEvent));
        $this->assertTrue(Gate::forUser($branchAdmin)->allows('view', $crossBranchSharedEvent));
        $this->assertFalse(Gate::forUser($branchAdmin)->allows('update', $crossBranchSharedEvent));
        $this->assertFalse(Gate::forUser($branchAdmin)->allows('delete', $crossBranchSharedEvent));
    }

    public function test_branch_admin_can_view_shared_events_involving_members_of_their_branch(): void
    {
        $branch = $this->createTestBranch('Tasikmalaya');
        $otherBranch = $this->createTestBranch('Garut');
        $branchAdmin = User::factory()->create(['role' => 'branch_admin', 'branch_id' => $branch->id]);
        $branchMember = User::factory()->create(['role' => 'staff', 'branch_id' => $branch->id]);
        $otherMember = User::factory()->create(['role' => 'staff', 'branch_id' => $otherBranch->id]);
        $involvingBranchMember = $this->createEvent($otherMember, $otherMember, $otherBranch->id, 'shared');
        $involvingBranchMember->participants()->attach($branchMember);
        $unrelatedEvent = $this->createEvent($otherMember, $otherMember, $otherBranch->id, 'shared');

        $this->assertTrue(Gate::forUser($branchAdmin)->allows('view', $involvingBranchMember));
        $this->assertFalse(Gate::forUser($branchAdmin)->allows('view', $unrelatedEvent));
    }

    public function test_staff_can_manage_only_their_own_event_and_can_view_shared_events_for_them(): void
    {
        $branch = $this->createTestBranch('Cimahi');
        $division = $this->createTestDivision($branch, 'Layanan');
        $staff = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
        $otherStaff = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
        $ownEvent = $this->createEvent($staff, $staff, $branch->id, 'private');
        $googleEvent = $this->createEvent($staff, $staff, $branch->id, 'private');
        $googleEvent->update(['source' => 'google']);
        $otherPrivateEvent = $this->createEvent($otherStaff, $otherStaff, $branch->id, 'private');
        $sharedEvent = $this->createEvent($otherStaff, $staff, $branch->id, 'shared');
        $otherBranch = $this->createTestBranch('Garut');
        $crossBranchEvent = $this->createEvent($otherStaff, $staff, $otherBranch->id, 'shared');

        $this->assertTrue(Gate::forUser($staff)->allows('view', $ownEvent));
        $this->assertTrue(Gate::forUser($staff)->allows('update', $ownEvent));
        $this->assertTrue(Gate::forUser($staff)->allows('delete', $ownEvent));
        $this->assertTrue(Gate::forUser($staff)->allows('view', $googleEvent));
        $this->assertFalse(Gate::forUser($staff)->allows('update', $googleEvent));
        $this->assertFalse(Gate::forUser($staff)->allows('delete', $googleEvent));
        $this->assertTrue(Gate::forUser($staff)->allows('updateFromGoogle', $googleEvent));
        $this->assertFalse(Gate::forUser($staff)->allows('view', $otherPrivateEvent));
        $this->assertTrue(Gate::forUser($staff)->allows('view', $sharedEvent));
        $this->assertFalse(Gate::forUser($staff)->allows('update', $sharedEvent));
        $this->assertFalse(Gate::forUser($staff)->allows('delete', $sharedEvent));
        $this->assertTrue(Gate::forUser($staff)->allows('view', $crossBranchEvent));
        $this->assertFalse(Gate::forUser($staff)->allows('update', $crossBranchEvent));
        $this->assertFalse(Gate::forUser($staff)->allows('delete', $crossBranchEvent));
    }

    public function test_staff_without_a_branch_can_view_and_sync_their_own_google_event(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $googleEvent = CalendarEvent::query()->create([
            'created_by' => $staff->id,
            'owner_id' => $staff->id,
            'source' => 'google',
            'visibility' => 'private',
            'title' => 'Agenda Google pribadi',
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHour(),
            'timezone' => 'Asia/Jakarta',
        ]);

        $this->assertTrue(Gate::forUser($staff)->allows('view', $googleEvent));
        $this->assertTrue(Gate::forUser($staff)->allows('updateFromGoogle', $googleEvent));
    }

    public function test_branch_admin_can_update_but_cannot_delete_active_task_events_in_their_branch(): void
    {
        $branch = $this->createTestBranch('Sumedang');
        $division = $this->createTestDivision($branch, 'Teknis');
        $admin = User::factory()->create([
            'role' => 'branch_admin',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
        $staff = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
        $status = TaskStatus::query()->where('progress', 'todo')->firstOrFail();
        $task = Task::query()->create([
            'title' => 'Perbarui stok',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'assignee_id' => $staff->id,
            'created_by' => $admin->id,
            'due_at' => now()->addDay(),
            'priority' => 'low',
            'status' => 'todo',
        ]);
        $assignment = TaskAssignee::query()->create([
            'task_id' => $task->id,
            'user_id' => $staff->id,
            'task_status_id' => $status->id,
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'deadline_at' => now()->addDay(),
            'lifecycle_status' => 'active',
        ]);
        $event = CalendarEvent::query()
            ->where('task_assignee_id', $assignment->id)
            ->firstOrFail();

        $this->assertTrue(Gate::forUser($admin)->allows('update', $event));
        $this->assertFalse(Gate::forUser($admin)->allows('delete', $event));
    }

    private function createEvent(User $creator, User $owner, int $branchId, string $visibility): CalendarEvent
    {
        $event = CalendarEvent::query()->create([
            'created_by' => $creator->id,
            'owner_id' => $owner->id,
            'branch_id' => $branchId,
            'source' => 'manual',
            'visibility' => $visibility,
            'title' => 'Agenda internal',
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHour(),
            'timezone' => 'Asia/Jakarta',
        ]);
        $event->participants()->attach($owner);

        return $event;
    }
}
