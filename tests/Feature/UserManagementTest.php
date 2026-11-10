<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Division;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_sees_users_across_branches_and_scoped_database_summaries(): void
    {
        $superAdmin = User::factory()->create(['name' => 'Global Admin', 'role' => 'super_admin']);
        [$tasikmalaya, $operations] = $this->createOrganization('Tasikmalaya', 'Operations');
        [$bogor, $support] = $this->createOrganization('Bogor', 'Support');
        $this->createStaff('tasik', $tasikmalaya, $operations, ['name' => 'Tasik Employee']);
        $this->createStaff('bogor', $bogor, $support, [
            'name' => 'Bogor Employee',
            'is_active' => false,
        ]);

        $this->actingAs($superAdmin)->get(route('users.index'))
            ->assertOk()
            ->assertSee('User Management')
            ->assertSee('Tasik Employee')
            ->assertSee('Bogor Employee')
            ->assertViewHas('metrics', fn (array $metrics): bool => $metrics === [
                'total' => 3,
                'active' => 2,
                'inactive' => 1,
                'roles' => 2,
            ]);
    }

    public function test_branch_admin_only_sees_and_opens_employee_accounts_in_own_branch(): void
    {
        [$ownBranch, $ownDivision] = $this->createOrganization('Tasikmalaya', 'Operations');
        [$otherBranch, $otherDivision] = $this->createOrganization('Bogor', 'Support');
        $branchAdmin = User::factory()->create([
            'name' => 'Tasik Admin',
            'role' => 'branch_admin',
            'branch_id' => $ownBranch->id,
        ]);
        $ownEmployee = $this->createStaff('own-employee', $ownBranch, $ownDivision, ['name' => 'Visible Employee']);
        $otherEmployee = $this->createStaff('other-employee', $otherBranch, $otherDivision, ['name' => 'Hidden Employee']);
        User::factory()->create([
            'name' => 'Branch Peer Admin',
            'role' => 'branch_admin',
            'branch_id' => $ownBranch->id,
        ]);
        User::factory()->create(['name' => 'Global Super Admin', 'role' => 'super_admin']);

        $this->actingAs($branchAdmin)->get(route('users.index'))
            ->assertOk()
            ->assertSee('Visible Employee')
            ->assertDontSee('Hidden Employee')
            ->assertDontSee('Branch Peer Admin')
            ->assertDontSee('Global Super Admin')
            ->assertViewHas('metrics', fn (array $metrics): bool => $metrics['total'] === 1);

        $this->get(route('users.show', $otherEmployee))->assertNotFound();
        $this->get(route('users.show', $ownEmployee))->assertOk()->assertSee('Visible Employee');
    }

    public function test_karyawan_cannot_access_user_management_or_create_users(): void
    {
        $employee = User::factory()->create(['role' => 'staff']);

        $this->actingAs($employee)->get(route('users.index'))->assertForbidden();
        $this->post(route('users.store'), [])->assertForbidden();
    }

    public function test_super_admin_can_create_users_with_hashed_password_and_activity_record(): void
    {
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        [$branch, $division] = $this->createOrganization();
        $payload = $this->userPayload('new-employee', $branch, $division);

        $this->actingAs($superAdmin)->post(route('users.store'), $payload)
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('status');

        $user = User::query()->where('username', $payload['username'])->firstOrFail();
        $this->assertSame('staff', $user->role);
        $this->assertSame($branch->id, $user->branch_id);
        $this->assertSame($division->id, $user->division_id);
        $this->assertTrue(Hash::check($payload['password'], $user->password));
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $superAdmin->id,
            'action' => 'user.created',
        ]);
    }

    public function test_super_admin_can_create_a_branch_admin_account(): void
    {
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        [$branch, $division] = $this->createOrganization();
        $payload = $this->userPayload('new-branch-admin', $branch, $division, [
            'role' => 'branch_admin',
        ]);

        $this->actingAs($superAdmin)->post(route('users.store'), $payload)
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'username' => $payload['username'],
            'role' => 'branch_admin',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
    }

    public function test_user_creation_creates_a_division_when_it_is_not_in_the_catalog(): void
    {
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        [$branch, $division] = $this->createOrganization();
        $payload = $this->userPayload('new-division-user', $branch, $division, [
            'division' => 'Customer Success',
        ]);

        $this->actingAs($superAdmin)->post(route('users.store'), $payload)
            ->assertRedirect(route('users.index'));

        $createdDivision = Division::query()->where('name', 'Customer Success')->firstOrFail();
        $this->assertDatabaseHas('users', [
            'username' => $payload['username'],
            'division_id' => $createdDivision->id,
        ]);
    }

    public function test_branch_admin_can_create_employees_only_in_own_branch(): void
    {
        [$ownBranch, $ownDivision] = $this->createOrganization('Tasikmalaya', 'Operations');
        [$otherBranch, $otherDivision] = $this->createOrganization('Bogor', 'Support');
        $branchAdmin = User::factory()->create([
            'role' => 'branch_admin',
            'branch_id' => $ownBranch->id,
        ]);
        $payload = $this->userPayload('branch-employee', $ownBranch, $ownDivision);

        $this->actingAs($branchAdmin)->post(route('users.store'), $payload)
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'username' => 'branch-employee',
            'role' => 'staff',
            'branch_id' => $ownBranch->id,
        ]);

        $payload['username'] = 'wrong-branch-employee';
        $payload['email'] = 'wrong-branch@example.test';
        $payload['branch_id'] = $otherBranch->id;
        $payload['division'] = $otherDivision->name;

        $this->post(route('users.store'), $payload)->assertSessionHasErrors('branch_id');
        $this->assertDatabaseMissing('users', ['username' => 'wrong-branch-employee']);

        $payload['username'] = 'unauthorized-branch-admin';
        $payload['email'] = 'unauthorized-admin@example.test';
        $payload['branch_id'] = $ownBranch->id;
        $payload['division'] = $ownDivision->name;
        $payload['role'] = 'branch_admin';

        $this->post(route('users.store'), $payload)->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['username' => 'unauthorized-branch-admin']);
    }

    public function test_duplicate_usernames_are_rejected(): void
    {
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        [$branch, $division] = $this->createOrganization();
        User::factory()->create(['username' => 'taken-name']);
        $payload = $this->userPayload('taken-name', $branch, $division);

        $this->actingAs($superAdmin)->post(route('users.store'), $payload)
            ->assertSessionHasErrors('username');

        $this->assertDatabaseMissing('users', ['email' => $payload['email']]);
    }

    public function test_duplicate_emails_are_rejected(): void
    {
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        [$branch, $division] = $this->createOrganization();
        User::factory()->create(['email' => 'taken@example.test']);
        $payload = $this->userPayload('unique-name', $branch, $division, [
            'email' => 'taken@example.test',
        ]);

        $this->actingAs($superAdmin)->post(route('users.store'), $payload)
            ->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('users', ['username' => $payload['username']]);
    }

    public function test_user_profile_updates_preserve_existing_password_when_password_is_blank(): void
    {
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        [$branch, $division] = $this->createOrganization();
        $user = $this->createStaff('update-me', $branch, $division, ['name' => 'Before Update']);
        $passwordHash = $user->password;

        $this->actingAs($superAdmin)->put(route('users.update', $user), [
            'name' => 'After Update',
            'username' => $user->username,
            'email' => $user->email,
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division' => $division->name,
            'password' => '',
            'password_confirmation' => '',
        ])->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'After Update',
        ]);
        $this->assertSame($passwordHash, $user->fresh()->password);
    }

    public function test_branch_admin_can_edit_employee_in_own_branch_but_cannot_change_role_or_branch(): void
    {
        [$ownBranch, $ownDivision] = $this->createOrganization('Tasikmalaya', 'Operations');
        [$otherBranch, $otherDivision] = $this->createOrganization('Bogor', 'Support');
        $branchAdmin = User::factory()->create([
            'role' => 'branch_admin',
            'branch_id' => $ownBranch->id,
        ]);
        $employee = $this->createStaff('editable-staff', $ownBranch, $ownDivision, ['name' => 'Old Name']);
        $remoteEmployee = $this->createStaff('remote-staff', $otherBranch, $otherDivision);

        $this->actingAs($branchAdmin)->put(route('users.update', $employee), [
            'name' => 'Updated Name',
            'username' => $employee->username,
            'email' => $employee->email,
            'role' => 'staff',
            'branch_id' => $ownBranch->id,
            'division' => $ownDivision->name,
            'password' => '',
            'password_confirmation' => '',
        ])->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', ['id' => $employee->id, 'name' => 'Updated Name']);

        $this->put(route('users.update', $employee), [
            'name' => 'Unauthorized Change',
            'username' => $employee->username,
            'email' => $employee->email,
            'role' => 'branch_admin',
            'branch_id' => $otherBranch->id,
            'division' => $otherDivision->name,
            'password' => '',
            'password_confirmation' => '',
        ])->assertSessionHasErrors(['role', 'branch_id']);

        $this->assertDatabaseMissing('users', ['id' => $employee->id, 'name' => 'Unauthorized Change']);
        $this->put(route('users.update', $remoteEmployee), [])->assertNotFound();
    }

    public function test_search_and_filters_can_be_combined_and_search_all_identity_fields(): void
    {
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        [$branch, $division] = $this->createOrganization();
        [$otherBranch, $otherDivision] = $this->createOrganization('Bogor', 'Support');
        $selectedUser = $this->createStaff('robot.operator', $branch, $division, [
            'name' => 'Operator One',
            'email' => 'operator@example.test',
        ]);
        $this->createStaff('inactive-operator', $branch, $division, [
            'name' => 'Inactive Operator',
            'is_active' => false,
        ]);
        $this->createStaff('remote-operator', $otherBranch, $otherDivision, [
            'name' => 'Remote Operator',
        ]);

        $query = [
            'role' => 'staff',
            'branch' => $branch->id,
            'division' => $division->id,
            'status' => 'active',
        ];

        foreach (['Operator One', 'robot.operator', 'operator@example.test'] as $search) {
            $this->actingAs($superAdmin)->get(route('users.index', $query + ['q' => $search]))
                ->assertOk()
                ->assertSee('Operator One')
                ->assertDontSee('Inactive Operator')
                ->assertDontSee('Remote Operator');
        }

        $this->assertModelExists($selectedUser);
    }

    public function test_user_list_paginates_with_stable_page_contents(): void
    {
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        [$branch, $division] = $this->createOrganization();

        for ($index = 1; $index <= 12; $index++) {
            $this->createStaff('page-user-'.$index, $branch, $division, [
                'name' => sprintf('Page User %02d', $index),
            ]);
        }

        $this->actingAs($superAdmin)->get(route('users.index', ['per_page' => 10]))
            ->assertOk()
            ->assertViewHas('users', fn ($users): bool => $users->total() === 13 && $users->count() === 10)
            ->assertSee('Page User 01');

        $this->get(route('users.index', ['per_page' => 10, 'page' => 2]))
            ->assertOk()
            ->assertViewHas('users', fn ($users): bool => $users->total() === 13 && $users->count() === 3)
            ->assertSee('Page User 12');
    }

    public function test_user_status_can_be_changed_and_current_super_admin_cannot_disable_themselves(): void
    {
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        [$branch, $division] = $this->createOrganization();
        $employee = $this->createStaff('status-user', $branch, $division);

        $this->actingAs($superAdmin)->patch(route('users.status', $employee))
            ->assertRedirect(route('users.index'));
        $this->assertDatabaseHas('users', ['id' => $employee->id, 'is_active' => false]);

        $this->patch(route('users.status', $employee))
            ->assertRedirect(route('users.index'));
        $this->assertDatabaseHas('users', ['id' => $employee->id, 'is_active' => true]);

        $this->patch(route('users.status', $superAdmin))->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $superAdmin->id, 'is_active' => true]);
    }

    public function test_super_admin_can_soft_delete_users_without_losing_task_and_comment_ownership(): void
    {
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        [$branch, $division] = $this->createOrganization();
        $employee = $this->createStaff('delete-me', $branch, $division);
        $task = Task::query()->create([
            'title' => 'Historical task',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'assignee_id' => $employee->id,
            'created_by' => $employee->id,
        ]);
        $comment = TaskComment::query()->create([
            'task_id' => $task->id,
            'user_id' => $employee->id,
            'body' => 'Historical comment',
        ]);

        $this->actingAs($superAdmin)->delete(route('users.destroy', $employee))
            ->assertRedirect(route('users.index'));

        $this->assertSoftDeleted($employee);
        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'assignee_id' => $employee->id,
            'created_by' => $employee->id,
        ]);
        $this->assertDatabaseHas('task_comments', [
            'id' => $comment->id,
            'user_id' => $employee->id,
        ]);
        $this->assertSame($employee->id, $task->fresh()->creator->id);
        $this->assertSame($employee->id, $comment->fresh()->author->id);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $superAdmin->id,
            'action' => 'user.deleted',
        ]);
    }

    public function test_super_admin_cannot_delete_their_own_account(): void
    {
        $superAdmin = User::factory()->create(['role' => 'super_admin']);

        $this->actingAs($superAdmin)->delete(route('users.destroy', $superAdmin))->assertForbidden();
        $this->assertModelExists($superAdmin);
    }

    public function test_inactive_accounts_cannot_log_in_or_continue_using_authenticated_pages(): void
    {
        $inactiveUser = User::factory()->create([
            'email' => 'inactive@example.test',
            'password' => 'correct-password',
            'is_active' => false,
        ]);

        $this->post(route('login.store'), [
            'email' => $inactiveUser->email,
            'password' => 'correct-password',
        ])->assertSessionHasErrors('email');

        $this->actingAs($inactiveUser)->get(route('tasks.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
    }

    public function test_user_names_are_html_escaped_in_the_management_page(): void
    {
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        [$branch, $division] = $this->createOrganization();
        $this->createStaff('unsafe-user', $branch, $division, [
            'name' => '<script>alert(1)</script>',
        ]);

        $this->actingAs($superAdmin)->get(route('users.index'))
            ->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    /**
     * @return array{Branch, Division}
     */
    private function createOrganization(string $branchName = 'Tasikmalaya', string $divisionName = 'Operations'): array
    {
        $branch = Branch::query()->create(['name' => $branchName]);
        $division = Division::query()->create(['name' => $divisionName]);

        return [$branch, $division];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createStaff(string $username, Branch $branch, Division $division, array $overrides = []): User
    {
        return User::factory()->create(array_replace([
            'name' => 'Employee '.$username,
            'username' => $username,
            'email' => $username.'@example.test',
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function userPayload(string $username, Branch $branch, Division $division, array $overrides = []): array
    {
        return array_replace([
            'name' => 'New '.$username,
            'username' => $username,
            'email' => $username.'@example.test',
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division' => $division->name,
            'password' => 'secure-password-123',
            'password_confirmation' => 'secure-password-123',
        ], $overrides);
    }
}
