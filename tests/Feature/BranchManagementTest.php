<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\CalendarConnection;
use App\Models\CalendarEvent;
use App\Models\Division;
use App\Models\Task;
use App\Models\TaskStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BranchManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_create_update_and_deactivate_a_branch(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($admin)->get(route('branches.create'))
            ->assertOk()
            ->assertSee('Tambah Cabang');

        $this->post(route('branches.store'), [
            'name' => 'Jakarta Selatan',
            'code' => 'JKT-SEL',
            'address' => 'Jl. Merdeka 10',
            'phone' => '0215550101',
            'email' => 'jakarta@example.test',
            'description' => 'Cabang selatan.',
            'is_active' => '1',
        ])->assertRedirect();

        $branch = Branch::query()->where('code', 'JKT-SEL')->firstOrFail();
        $this->assertDatabaseHas('branches', [
            'id' => $branch->id,
            'name' => 'Jakarta Selatan',
            'code' => 'JKT-SEL',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'branch_id' => $branch->id,
            'action' => 'branch.created',
        ]);

        $dashboardFilters = [
            'q' => 'Jakarta',
            'status' => 'active',
            'sort' => 'code',
            'direction' => 'desc',
            'per_page' => 20,
            'page' => 1,
        ];
        $this->actingAs($admin)->get(route('branches.index', $dashboardFilters))
            ->assertOk()
            ->assertSee('<a class="button button--slate" href="'.route('branches.show', $branch).'" aria-label="Detail cabang Jakarta Selatan">Detail</a>', false)
            ->assertSee('href="'.route('branches.edit', ['branch' => $branch] + $dashboardFilters + ['return_to_dashboard' => 1]).'"', false)
            ->assertDontSee('data-action="view-branch-details"', false)
            ->assertSee('data-branch-status-confirm', false)
            ->assertSee('id="branch-status-confirm-dialog"', false);

        $this->get(route('branches.edit', ['branch' => $branch] + $dashboardFilters))
            ->assertRedirect(route('branches.show', ['branch' => $branch] + $dashboardFilters + ['edit' => '1']));

        $this->get(route('branches.show', ['branch' => $branch] + $dashboardFilters + [
            'edit' => '1',
            'return_to_dashboard' => '1',
        ]))
            ->assertOk()
            ->assertSee('id="edit-branch-dialog"', false)
            ->assertSee('data-open-on-load="true"', false)
            ->assertSee(route('branches.update', $branch), false)
            ->assertSee('href="'.route('branches.index', $dashboardFilters).'"', false);

        $this->put(route('branches.update', ['branch' => $branch] + $dashboardFilters), [
            'name' => 'Jakarta Selatan Baru',
            'code' => 'JKT-SEL-2',
            'address' => 'Jl. Merdeka 12',
            'phone' => '0215550102',
            'email' => 'jakarta-baru@example.test',
            'description' => 'Cabang diperbarui.',
            'is_active' => '1',
        ])->assertRedirect(route('branches.index', $dashboardFilters));
        $this->assertDatabaseHas('branches', [
            'id' => $branch->id,
            'name' => 'Jakarta Selatan Baru',
            'code' => 'JKT-SEL-2',
            'address' => 'Jl. Merdeka 12',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'branch_id' => $branch->id,
            'action' => 'branch.updated',
        ]);

        $this->from(route('branches.show', $branch))
            ->patch(route('branches.status', $branch))
            ->assertRedirect(route('branches.show', $branch));
        $this->assertDatabaseHas('branches', ['id' => $branch->id, 'is_active' => false]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'branch_id' => $branch->id,
            'action' => 'branch.status_updated',
        ]);
    }

    public function test_navigation_branches_are_ordered_by_code_when_new_branches_are_added(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $sukabumi = Branch::query()->create(['name' => 'Sukabumi', 'code' => 'BR-000003']);
        $bogor = Branch::query()->create(['name' => 'Bogor', 'code' => 'BR-000002']);
        $tasikmalaya = Branch::query()->create(['name' => 'Tasikmalaya', 'code' => 'BR-000001']);

        $response = $this->actingAs($admin)->get(route('branches.index'));
        $response->assertOk();
        $response->assertSee('class="navigation__branch-heading">Manajemen Cabang</strong>', false);
        $this->assertSame(
            1,
            preg_match('/<details class="navigation__branch-menu".*?<\/details>/s', $response->getContent(), $matches),
        );
        $branchUrls = [
            route('branches.show', $tasikmalaya),
            route('branches.show', $bogor),
            route('branches.show', $sukabumi),
        ];
        foreach ($branchUrls as $branchUrl) {
            $this->assertStringContainsString($branchUrl, $matches[0]);
        }

        $branchPositions = array_map(
            fn (string $url): int|false => strpos($matches[0], $url),
            $branchUrls,
        );
        $sortedBranchPositions = $branchPositions;
        sort($sortedBranchPositions);
        $this->assertSame($sortedBranchPositions, $branchPositions);
    }

    public function test_staff_cannot_access_branch_management(): void
    {
        $branch = $this->createTestBranch('Bandung');
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($staff)
            ->get(route('branches.index'))
            ->assertForbidden();

        $this->get(route('branches.show', $branch))
            ->assertForbidden();

        $this->post(route('branches.divisions.store', $branch), [
            'name' => 'Operasional',
        ])->assertForbidden();

        $this->assertDatabaseCount('divisions', 0);
    }

    public function test_branch_admin_dashboard_and_navigation_are_limited_to_own_branch(): void
    {
        $ownBranch = $this->createTestBranch('Bandung');
        $otherBranch = $this->createTestBranch('Bogor');
        $ownDivision = $this->createTestDivision($ownBranch, 'Operasional');
        $otherDivision = $this->createTestDivision($otherBranch, 'Administrasi');
        $branchAdmin = User::factory()->create([
            'role' => 'branch_admin',
            'branch_id' => $ownBranch->id,
            'division_id' => $ownDivision->id,
        ]);
        $ownEmployee = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $ownBranch->id,
            'division_id' => $ownDivision->id,
        ]);
        $otherEmployee = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $otherBranch->id,
            'division_id' => $otherDivision->id,
        ]);
        Task::query()->create([
            'title' => 'Tugas cabang Bandung',
            'branch_id' => $ownBranch->id,
            'division_id' => $ownDivision->id,
            'assignee_id' => $ownEmployee->id,
            'created_by' => $branchAdmin->id,
            'due_at' => now()->addDay(),
            'priority' => 'high',
            'status' => 'todo',
            'personal' => false,
        ]);
        Task::query()->create([
            'title' => 'Tugas cabang Bogor',
            'branch_id' => $otherBranch->id,
            'division_id' => $otherDivision->id,
            'assignee_id' => $otherEmployee->id,
            'created_by' => $branchAdmin->id,
            'due_at' => now()->addDay(),
            'priority' => 'high',
            'status' => 'todo',
            'personal' => false,
        ]);

        $response = $this->actingAs($branchAdmin)->get(route('branches.index'));

        $response->assertOk()
            ->assertSee('Organisasi')
            ->assertSee('<span class="navigation__text">Cabang '.$ownBranch->name.'</span>', false)
            ->assertSee('Dasbor Cabang')
            ->assertSee($ownBranch->name)
            ->assertDontSee($otherBranch->name)
            ->assertSee('href="'.route('branches.show', $ownBranch).'"', false)
            ->assertDontSee('href="'.route('branches.show', $otherBranch).'"', false)
            ->assertDontSee('navigation__branch-menu', false)
            ->assertDontSee('navigation__branch-submenu', false)
            ->assertDontSee('navigation__branch-heading">Manajemen Cabang', false)
            ->assertDontSee('Tambah Cabang')
            ->assertViewHas('metrics', fn (array $metrics): bool => $metrics === [
                'total' => 1,
                'active' => 1,
                'members' => 2,
                'divisions' => 1,
                'tasks' => 1,
                'overdue' => 0,
            ])
            ->assertViewHas('taskOverview', fn (array $summary): bool => $summary['total'] === 1
                && $summary['todo'] === 1
                && $summary['overdue'] === 0)
            ->assertViewHas('branchPerformance', fn ($branches): bool => $branches->count() === 1
                && $branches->first()->id === $ownBranch->id);
    }

    public function test_branch_admin_can_manage_own_branch_but_not_another_branch(): void
    {
        $ownBranch = $this->createTestBranch('Bandung');
        $otherBranch = $this->createTestBranch('Bogor');
        $branchAdmin = User::factory()->create([
            'role' => 'branch_admin',
            'branch_id' => $ownBranch->id,
        ]);

        $this->actingAs($branchAdmin)
            ->get(route('branches.show', $ownBranch))
            ->assertOk()
            ->assertSee('data-branch-status-confirm', false)
            ->assertSee('id="branch-status-confirm-dialog"', false);

        $this->get(route('branches.show', $otherBranch))
            ->assertForbidden();

        $this->get(route('branches.create'))
            ->assertForbidden();

        $this->put(route('branches.update', $ownBranch), [
            'name' => 'Bandung Utama',
            'code' => $ownBranch->code,
            'address' => 'Jalan Utama',
        ])->assertRedirect(route('branches.index'));

        $this->assertDatabaseHas('branches', [
            'id' => $ownBranch->id,
            'name' => 'Bandung Utama',
            'address' => 'Jalan Utama',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $branchAdmin->id,
            'branch_id' => $ownBranch->id,
            'action' => 'branch.updated',
        ]);

        $this->put(route('branches.update', $otherBranch), [
            'name' => 'Bogor Terubah',
            'code' => $otherBranch->code,
        ])->assertForbidden();

        $this->assertDatabaseHas('branches', [
            'id' => $otherBranch->id,
            'name' => 'Bogor',
        ]);

        $this->post(route('branches.divisions.store', $ownBranch), [
            'name' => 'Operasional',
        ])->assertRedirect(route('branches.show', ['branch' => $ownBranch, 'tab' => 'divisions']));

        $this->assertDatabaseHas('divisions', [
            'branch_id' => $ownBranch->id,
            'name' => 'Operasional',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $branchAdmin->id,
            'branch_id' => $ownBranch->id,
            'action' => 'division.created',
        ]);

        $this->post(route('branches.divisions.store', $otherBranch), [
            'name' => 'Administrasi',
        ])->assertForbidden();
        $this->assertDatabaseMissing('divisions', [
            'branch_id' => $otherBranch->id,
            'name' => 'Administrasi',
        ]);

        $this->patch(route('branches.status', $ownBranch))
            ->assertRedirect();

        $this->assertDatabaseHas('branches', [
            'id' => $ownBranch->id,
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $branchAdmin->id,
            'branch_id' => $ownBranch->id,
            'action' => 'branch.status_updated',
        ]);

        $this->patch(route('branches.status', $otherBranch))
            ->assertForbidden();
        $this->assertDatabaseHas('branches', [
            'id' => $otherBranch->id,
            'is_active' => true,
        ]);
    }

    public function test_branch_schedule_reuses_calendar_ui_with_a_locked_branch_context(): void
    {
        $branch = $this->createTestBranch('Tasikmalaya');
        $superAdmin = User::factory()->create(['role' => 'super_admin']);

        $this->actingAs($superAdmin)
            ->get(route('branches.schedule', $branch))
            ->assertOk()
            ->assertSee('Jadwal Cabang')
            ->assertSee('Jadwal yang diselenggarakan oleh cabang Tasikmalaya.')
            ->assertSee('data-branch-context-id="'.$branch->id.'"', false)
            ->assertSee('href="'.route('branches.schedule', $branch).'" aria-current="page"', false)
            ->assertDontSee('id="schedule-branch-filter"', false)
            ->assertDontSee('name="branch_id"', false)
            ->assertSee('data-view="month"', false)
            ->assertSee('data-view="week"', false)
            ->assertSee('data-view="day"', false)
            ->assertSee('data-view="agenda"', false);
    }

    public function test_branch_schedule_shows_actual_overview_metrics_without_google_connection_controls(): void
    {
        $this->travelTo(now()->startOfMonth()->addDays(3)->setTime(12, 0));
        $now = now();
        $branch = $this->createTestBranch('Bogor');
        $otherBranch = $this->createTestBranch('Sukabumi');
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        $firstParticipant = User::factory()->create(['role' => 'staff', 'branch_id' => $branch->id]);
        $secondParticipant = User::factory()->create(['role' => 'staff', 'branch_id' => $branch->id]);
        $otherParticipant = User::factory()->create(['role' => 'staff', 'branch_id' => $otherBranch->id]);
        CalendarConnection::query()->create([
            'user_id' => $superAdmin->id,
            'google_id' => 'branch-calendar-google-account',
            'email' => 'super-admin@example.test',
            'access_token' => 'access-token',
            'refresh_token' => 'refresh-token',
        ]);
        $createEvent = function (
            string $title,
            Branch $eventBranch,
            User $participant,
            array $schedule,
            ?string $cancelledAt = null,
        ) use ($superAdmin): CalendarEvent {
            $event = CalendarEvent::query()->create([
                'created_by' => $superAdmin->id,
                'owner_id' => $superAdmin->id,
                'branch_id' => $eventBranch->id,
                'source' => 'manual',
                'event_type' => 'meeting',
                'visibility' => 'shared',
                'title' => $title,
                'timezone' => 'Asia/Jakarta',
                'cancelled_at' => $cancelledAt,
                ...$schedule,
            ]);
            $event->participants()->attach($participant);

            return $event;
        };
        $createEvent('Jadwal mendatang', $branch, $firstParticipant, [
            'is_all_day' => false,
            'starts_at' => $now->copy()->addDay(),
            'ends_at' => $now->copy()->addDay()->addHour(),
        ]);
        $createEvent('Jadwal sehari penuh', $branch, $secondParticipant, [
            'is_all_day' => true,
            'start_date' => $now->copy()->addDays(2)->toDateString(),
            'end_date' => $now->copy()->addDays(2)->toDateString(),
        ]);
        $createEvent('Jadwal lampau', $branch, $firstParticipant, [
            'is_all_day' => false,
            'starts_at' => $now->copy()->subMonth()->endOfMonth()->setTime(10, 0),
            'ends_at' => $now->copy()->subMonth()->endOfMonth()->setTime(11, 0),
        ]);
        $createEvent('Jadwal dibatalkan', $branch, $otherParticipant, [
            'is_all_day' => false,
            'starts_at' => $now->copy()->addDays(3),
            'ends_at' => $now->copy()->addDays(3)->addHour(),
        ], $now->toDateTimeString());
        $createEvent('Jadwal cabang lain', $otherBranch, $otherParticipant, [
            'is_all_day' => false,
            'starts_at' => $now->copy()->addDays(3),
            'ends_at' => $now->copy()->addDays(3)->addHour(),
        ]);

        $response = $this->actingAs($superAdmin)->get(route('branches.schedule', $branch));

        $response->assertOk()
            ->assertSee('Jadwal Cabang')
            ->assertSee('Jadwal yang diselenggarakan oleh cabang Bogor.')
            ->assertSeeInOrder([
                '<span>Total Jadwal</span>',
                '<span class="metric-card__value">3</span>',
                '<span>Jadwal Belum Selesai</span>',
                '<span class="metric-card__value">2</span>',
                '<span>Jadwal Bulan Ini</span>',
                '<span class="metric-card__value">2</span>',
                '<span>Peserta Terlibat</span>',
                '<span class="metric-card__value">2</span>',
            ], false)
            ->assertSee('aria-current="page"', false)
            ->assertDontSee('Hubungkan Google Calendar')
            ->assertDontSee('google-calendar-connect-button', false)
            ->assertDontSee('schedule-connection', false)
            ->assertDontSee('Sinkronkan')
            ->assertViewHas('branchScheduleMetrics', fn (array $metrics): bool => $metrics === [
                'total' => 3,
                'upcoming' => 2,
                'this_month' => 2,
                'participants' => 2,
            ]);
    }

    public function test_staff_and_branch_admins_cannot_open_an_unauthorized_branch_schedule(): void
    {
        $branch = $this->createTestBranch('Cimahi');
        $otherBranch = $this->createTestBranch('Garut');
        $staff = User::factory()->create(['role' => 'staff', 'branch_id' => $branch->id]);
        $branchAdmin = User::factory()->create(['role' => 'branch_admin', 'branch_id' => $branch->id]);

        $this->actingAs($staff)
            ->get(route('branches.schedule', $branch))
            ->assertForbidden();

        $this->actingAs($branchAdmin)
            ->get(route('branches.schedule', $otherBranch))
            ->assertForbidden();

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $staff->id,
            'branch_id' => $branch->id,
            'action' => 'calendar.event_access_denied',
            'result' => 'denied',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $branchAdmin->id,
            'branch_id' => $otherBranch->id,
            'action' => 'calendar.event_access_denied',
            'result' => 'denied',
        ]);
    }

    public function test_active_branch_names_must_be_unique_and_invalid_data_is_not_saved(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $this->createTestBranch('Jakarta');

        $this->actingAs($admin)
            ->from(route('branches.create'))
            ->post(route('branches.store'), [
                'name' => 'Jakarta',
                'code' => 'JKT-NEW',
                'is_active' => '1',
            ])
            ->assertRedirect(route('branches.create'))
            ->assertSessionHasErrors(['name']);

        $this->assertDatabaseCount('branches', 1);
        $this->assertSame(0, ActivityLog::query()->where('action', 'branch.created')->count());
    }

    public function test_inactive_branch_cannot_be_reactivated_while_its_name_is_in_use(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $this->createTestBranch('Jakarta');
        $inactiveBranch = Branch::query()->create([
            'name' => 'Jakarta',
            'code' => 'JKT-OLD',
            'is_active' => false,
        ]);

        $this->actingAs($admin)
            ->from(route('branches.show', $inactiveBranch))
            ->patch(route('branches.status', $inactiveBranch))
            ->assertRedirect(route('branches.show', $inactiveBranch))
            ->assertSessionHasErrors(['name']);

        $this->assertDatabaseHas('branches', ['id' => $inactiveBranch->id, 'is_active' => false]);
        $this->assertSame(0, ActivityLog::query()->where('action', 'branch.status_updated')->count());
    }

    public function test_division_names_are_scoped_to_their_branch_and_nested_routes_are_scoped(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $firstBranch = $this->createTestBranch('Jakarta');
        $secondBranch = $this->createTestBranch('Bandung');
        $firstDivision = $this->createTestDivision($firstBranch, 'Operasional');

        $this->actingAs($admin)
            ->post(route('branches.divisions.store', $secondBranch), [
                'name' => 'Operasional',
                'description' => 'Operasional Bandung.',
                'is_active' => '1',
            ])
            ->assertRedirect(route('branches.show', ['branch' => $secondBranch, 'tab' => 'divisions']));

        $secondDivision = Division::query()
            ->where('branch_id', $secondBranch->id)
            ->where('name', 'Operasional')
            ->firstOrFail();
        $this->assertDatabaseHas('divisions', [
            'id' => $secondDivision->id,
            'branch_id' => $secondBranch->id,
            'name' => 'Operasional',
        ]);

        $this->from(route('branches.show', ['branch' => $firstBranch, 'tab' => 'divisions']))
            ->post(route('branches.divisions.store', $firstBranch), [
                'name' => 'Operasional',
            ])
            ->assertSessionHasErrors(['name']);

        $this->get(route('branches.divisions.edit', [
            'branch' => $firstBranch,
            'division' => $secondDivision,
        ]))->assertNotFound();

        $this->assertSame($firstBranch->id, $firstDivision->fresh()->branch_id);
        $this->assertDatabaseCount('divisions', 2);
    }

    public function test_branch_detail_tabs_show_members_divisions_and_audit_activity(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $branch = $this->createTestBranch('Surabaya');
        $division = $this->createTestDivision($branch, 'Teknik');
        User::factory()->create([
            'name' => 'Dina Teknisi',
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
        $this->actingAs($admin);

        $this->get(route('branches.show', $branch))
            ->assertOk()
            ->assertSee('Informasi Cabang')
            ->assertSee('Ringkasan Tugas');

        $this->get(route('branches.show', ['branch' => $branch, 'tab' => 'members']))
            ->assertOk()
            ->assertSee('Dina Teknisi')
            ->assertSee('Administrator Cabang')
            ->assertSee('Teknik');

        $this->get(route('branches.show', ['branch' => $branch, 'tab' => 'divisions']))
            ->assertOk()
            ->assertSee('Tambah Divisi')
            ->assertSee('Teknik');

        $this->post(route('branches.divisions.store', $branch), [
            'name' => 'Administrasi',
        ])->assertRedirect(route('branches.show', ['branch' => $branch, 'tab' => 'divisions']));
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'branch_id' => $branch->id,
            'action' => 'division.created',
        ]);

        $this->get(route('branches.show', ['branch' => $branch, 'tab' => 'activities']))
            ->assertOk()
            ->assertSee('Aktivitas Cabang')
            ->assertSee('Membuat divisi Administrasi pada cabang Surabaya');
    }

    public function test_branch_list_renders_page_size_and_numbered_pagination_controls(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        foreach (range(1, 11) as $number) {
            $this->createTestBranch('Cabang '.str_pad((string) $number, 2, '0', STR_PAD_LEFT));
        }

        $response = $this->actingAs($admin)->get(route('branches.index'));

        $response->assertOk()
            ->assertSee('Baris per halaman')
            ->assertSee('1–10 dari 11 cabang')
            ->assertSee('aria-label="Halaman 2"', false)
            ->assertSee('aria-current="page"', false)
            ->assertSee('branches-page-size', false)
            ->assertSee('name="per_page" value="10"', false)
            ->assertDontSee('Terapkan');
    }

    public function test_branch_dashboard_uses_real_metrics_and_lists_inactive_branches_in_navigation(): void
    {
        $this->travelTo(now()->startOfDay());
        $admin = User::factory()->create(['role' => 'super_admin']);
        $inactiveBranch = $this->createTestBranch('Bogor');
        $inactiveBranch->update(['is_active' => false]);

        $this->actingAs($admin)->post(route('branches.store'), [
            'name' => 'Sukabumi',
            'code' => 'SKB-001',
            'is_active' => '1',
        ])->assertRedirect();

        $branch = Branch::query()->where('code', 'SKB-001')->firstOrFail();
        $division = $this->createTestDivision($branch, 'Operasional');
        $branchAdmin = User::factory()->create([
            'role' => 'branch_admin',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
        $employee = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
        $task = Task::query()->create([
            'title' => 'Tugas cabang terlambat',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'assignee_id' => $employee->id,
            'created_by' => $admin->id,
            'due_at' => now()->subDay(),
            'priority' => 'high',
            'status' => 'todo',
            'personal' => false,
        ]);
        $task->assignees()->create([
            'user_id' => $employee->id,
            'task_status_id' => TaskStatus::query()->where('slug', 'todo')->value('id'),
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);

        $response = $this->get(route('branches.index'));

        $response->assertOk()
            ->assertSee('Sukabumi')
            ->assertSee('Bogor')
            ->assertSee('Nonaktif')
            ->assertDontSee('Division Management')
            ->assertViewHas('metrics', fn (array $metrics): bool => $metrics === [
                'total' => 2,
                'active' => 1,
                'members' => 2,
                'divisions' => 1,
                'tasks' => 1,
                'overdue' => 1,
            ])
            ->assertViewHas('taskOverview', fn (array $summary): bool => $summary === [
                'total' => 1,
                'todo' => 0,
                'in_progress' => 0,
                'completed' => 0,
                'overdue' => 1,
            ])
            ->assertViewHas(
                'branchPerformance',
                fn ($branches): bool => $branches->firstWhere('id', $branch->id)?->tasks_count === 1
                    && $branches->firstWhere('id', $branch->id)?->overdue_tasks_count === 1,
            );
    }

    public function test_branch_task_tab_uses_assignee_branch_snapshots_for_cross_branch_tasks(): void
    {
        $this->travelTo(now()->startOfDay());
        $admin = User::factory()->create(['role' => 'super_admin']);
        $sourceBranch = $this->createTestBranch('Sukabumi');
        $recipientBranch = $this->createTestBranch('Bogor');
        $sourceDivision = $this->createTestDivision($sourceBranch, 'Operasional');
        $recipientDivision = $this->createTestDivision($recipientBranch, 'Operasional');
        $sourceEmployee = User::factory()->create([
            'name' => 'Karyawan Sukabumi',
            'role' => 'staff',
            'branch_id' => $sourceBranch->id,
            'division_id' => $sourceDivision->id,
        ]);
        $recipient = User::factory()->create([
            'name' => 'Karyawan Bogor',
            'role' => 'staff',
            'branch_id' => $recipientBranch->id,
            'division_id' => $recipientDivision->id,
        ]);
        $task = Task::query()->create([
            'title' => 'Peluncuran lintas cabang',
            'description' => 'Koordinasikan kegiatan lintas wilayah.',
            'branch_id' => $sourceBranch->id,
            'division_id' => $sourceDivision->id,
            'assignee_id' => $sourceEmployee->id,
            'created_by' => $admin->id,
            'due_at' => now()->subHour(),
            'priority' => 'high',
            'status' => 'in_progress',
            'personal' => false,
        ]);
        $task->assignees()->createMany([
            [
                'user_id' => $sourceEmployee->id,
                'task_status_id' => TaskStatus::query()->where('slug', 'in_progress')->value('id'),
                'branch_id' => $sourceBranch->id,
                'division_id' => $sourceDivision->id,
            ],
            [
                'user_id' => $recipient->id,
                'task_status_id' => TaskStatus::query()->where('slug', 'todo')->value('id'),
                'branch_id' => $recipientBranch->id,
                'division_id' => $recipientDivision->id,
            ],
        ]);

        $response = $this->actingAs($admin)->get(route('branches.show', [
            'branch' => $recipientBranch,
            'tab' => 'tasks',
            'task_q' => 'Peluncuran',
            'task_status' => 'overdue',
            'task_division' => $recipientDivision->id,
            'task_priority' => 'high',
            'task_deadline' => 'overdue',
        ]));

        $response->assertOk()
            ->assertSee('Peluncuran lintas cabang')
            ->assertSee($admin->name)
            ->assertSee('Karyawan Bogor')
            ->assertSee('Karyawan Sukabumi')
            ->assertSee('Operasional')
            ->assertSee('Terlambat')
            ->assertSee(route('tasks.index', ['task' => $task->id]))
            ->assertViewHas('tasks', fn ($tasks): bool => $tasks->total() === 1)
            ->assertViewHas('taskStats', fn (array $stats): bool => $stats['total'] === 1 && $stats['overdue'] === 1);
    }

    public function test_inactive_branch_retains_history_but_cannot_add_divisions(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $branch = $this->createTestBranch('Tasikmalaya');
        $division = $this->createTestDivision($branch, 'Historis');
        $division->update(['is_active' => false]);
        $branch->update(['is_active' => false]);

        $this->actingAs($admin)
            ->get(route('branches.show', ['branch' => $branch, 'tab' => 'divisions']))
            ->assertOk()
            ->assertSee('Nonaktif')
            ->assertSee('Historis')
            ->assertSee('Cabang nonaktif')
            ->assertDontSee('Tambah Divisi');

        $this->get(route('branches.divisions.create', $branch))->assertForbidden();
        $this->patch(route('branches.divisions.status', ['branch' => $branch, 'division' => $division]))
            ->assertForbidden();
        $this->post(route('branches.divisions.store', $branch), [
            'name' => 'Administrasi',
        ])->assertForbidden();

        $this->assertDatabaseHas('divisions', [
            'id' => $division->id,
            'branch_id' => $branch->id,
            'is_active' => false,
        ]);
        $this->assertDatabaseCount('divisions', 1);
    }

    public function test_branch_members_filters_apply_role_division_and_account_status(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $branch = $this->createTestBranch('Sukabumi');
        $targetDivision = $this->createTestDivision($branch, 'Operasional');
        $otherDivision = $this->createTestDivision($branch, 'Administrasi');
        $matchingMember = User::factory()->create([
            'name' => 'Anggota Aktif',
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division_id' => $targetDivision->id,
            'is_active' => true,
        ]);
        User::factory()->create([
            'name' => 'Anggota Nonaktif',
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division_id' => $otherDivision->id,
            'is_active' => false,
        ]);

        $response = $this->actingAs($admin)->get(route('branches.show', [
            'branch' => $branch,
            'tab' => 'members',
            'member_role' => 'staff',
            'member_status' => 'active',
            'member_division' => $targetDivision->id,
        ]));

        $response->assertOk()
            ->assertSee($matchingMember->name)
            ->assertDontSee('Anggota Nonaktif')
            ->assertViewHas('members', fn ($members): bool => $members->total() === 1);
    }
}
