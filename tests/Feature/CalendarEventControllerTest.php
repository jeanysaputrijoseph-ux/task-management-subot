<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\CalendarConnection;
use App\Models\CalendarEvent;
use App\Models\Task;
use App\Models\TaskAssignee;
use App\Models\TaskStatus;
use App\Models\User;
use App\Services\TaskAssignmentWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CalendarEventControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_schedule_page_displays_calendar_and_google_calendar_controls(): void
    {
        $user = User::factory()->create(['role' => 'super_admin']);

        $this->actingAs($user)
            ->get(route('schedule.index'))
            ->assertOk()
            ->assertSee('Jadwal')
            ->assertSee('Buat Jadwal')
            ->assertSee('Peserta (opsional)')
            ->assertSee('Cari nama atau nama pengguna')
            ->assertSee('15 menit')
            ->assertSee('30 menit')
            ->assertSee('1 jam')
            ->assertSee('Jenis Jadwal')
            ->assertSee('Tenggat Tugas')
            ->assertSee('Filter lainnya')
            ->assertSee('Status Sinkronisasi Google Calendar')
            ->assertSee('Pembuat Jadwal')
            ->assertSee('Tanggal mulai')
            ->assertSee('Tanggal akhir')
            ->assertSeeInOrder([
                '<span>Lokasi</span>',
                'name="location"',
                '<span>Tautan rapat</span>',
                'name="meeting_url"',
            ], false)
            ->assertSee('maxlength="255"', false)
            ->assertSee('placeholder="Contoh: Jl. A. Yani No. 283, Kota Sukabumi."', false)
            ->assertSee('Atur Ulang Filter')
            ->assertSee('data-select-all-branches-label', false)
            ->assertSee('Pilih semua')
            ->assertSee('name="branch_ids[]"', false)
            ->assertSee('schedule-participant-filter-search', false)
            ->assertSee('Cari peserta atau nama pengguna')
            ->assertSee('role="combobox"', false)
            ->assertSee('aria-expanded="false"', false)
            ->assertDontSee('<details class="schedule-multi-select" id="schedule-participant-filter">', false)
            ->assertSee('schedule-creator-filter-search', false)
            ->assertSee('schedule-more-filter-count', false)
            ->assertSee('schedule-active-filters', false)
            ->assertSee('schedule-empty-state', false)
            ->assertSeeInOrder([
                'data-view="month"',
                'data-view="week"',
                'data-view="day"',
                'data-view="agenda"',
            ], false)
            ->assertSee('schedule-calendar__weekdays', false)
            ->assertSee('schedule-calendar__grid', false)
            ->assertSee('schedule-agenda', false)
            ->assertSee('Agenda tanggal terpilih')
            ->assertSee('Agenda Hari Ini')
            ->assertSee('Jadwal Minggu Ini')
            ->assertSee('Tenggat Hari Ini')
            ->assertSee('Semua sumber')
            ->assertSee('Status jadwal')
            ->assertSeeInOrder([
                '<h1 id="schedule-title">Jadwal</h1>',
                '<p class="welcome-card__meta schedule-header__description">',
                '<span class="material-symbols-outlined" aria-hidden="true">calendar_month</span>',
            ], false)
            ->assertDontSee('welcome-card__divider', false)
            ->assertSee('schedule-connection__badge is-disconnected', false)
            ->assertSee('calendar_month', false)
            ->assertSee('google-calendar-connect-button', false)
            ->assertSee('Hubungkan');
    }

    public function test_schedule_page_shows_connected_google_calendar_details(): void
    {
        $user = User::factory()->create(['role' => 'super_admin']);
        CalendarConnection::query()->create([
            'user_id' => $user->id,
            'google_id' => 'google-account-connected',
            'email' => 'calendar@example.com',
            'access_token' => 'access-token',
            'refresh_token' => 'refresh-token',
        ]);

        $this->actingAs($user)
            ->get(route('schedule.index'))
            ->assertOk()
            ->assertSee('schedule-connection__badge is-connected', false)
            ->assertSee('Terhubung')
            ->assertSee('calendar@example.com')
            ->assertSee('Belum pernah disinkronkan')
            ->assertSee('Kelola Google Calendar di Pengaturan')
            ->assertDontSee('google-calendar-connect-button', false);
    }

    public function test_schedule_filters_support_status_source_and_search_together(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 09:00:00'));

        $admin = User::factory()->create(['role' => 'super_admin']);
        $start = now()->addDay()->setTime(10, 0);
        $manualEvent = CalendarEvent::query()->create([
            'created_by' => $admin->id,
            'owner_id' => $admin->id,
            'source' => 'manual',
            'event_type' => 'meeting',
            'visibility' => 'private',
            'title' => 'Prioritas cabang',
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHour(),
            'timezone' => 'Asia/Jakarta',
        ]);
        CalendarEvent::query()->create([
            'created_by' => $admin->id,
            'owner_id' => $admin->id,
            'source' => 'google',
            'event_type' => 'meeting',
            'visibility' => 'private',
            'title' => 'Prioritas Google',
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHour(),
            'timezone' => 'Asia/Jakarta',
        ]);
        CalendarEvent::query()->create([
            'created_by' => $admin->id,
            'owner_id' => $admin->id,
            'source' => 'manual',
            'event_type' => 'meeting',
            'visibility' => 'private',
            'title' => 'Prioritas dibatalkan',
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHour(),
            'timezone' => 'Asia/Jakarta',
            'cancelled_at' => now(),
        ]);

        $this->actingAs($admin)
            ->getJson(route('schedule.events.index', [
                'start' => $start->toDateString(),
                'end' => $start->toDateString(),
                'source' => 'manual',
                'q' => 'Prioritas',
                'schedule_status' => 'scheduled',
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $manualEvent->id);

        $this->getJson(route('schedule.events.index', [
            'start' => $start->toDateString(),
            'end' => $start->toDateString(),
            'source' => 'google',
            'q' => 'Prioritas',
        ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.source', 'google');

        $this->getJson(route('schedule.events.index', [
            'start' => $start->toDateString(),
            'end' => $start->toDateString(),
            'schedule_status' => 'cancelled',
        ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Prioritas dibatalkan');
    }

    public function test_schedule_rejects_non_web_meeting_urls(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $start = now()->addDay()->setTime(10, 0);

        $this->actingAs($admin)
            ->postJson(route('schedule.events.store'), [
                'title' => 'Jadwal dengan URL tidak aman',
                'event_type' => 'meeting',
                'meeting_url' => 'javascript:alert(1)',
                'is_all_day' => false,
                'starts_at' => $start->format('Y-m-d\TH:i'),
                'ends_at' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
                'timezone' => 'Asia/Jakarta',
                'participant_ids' => [],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['meeting_url']);

        $this->assertDatabaseMissing('calendar_events', [
            'title' => 'Jadwal dengan URL tidak aman',
        ]);
    }

    public function test_schedule_location_is_saved_and_returned_when_created_and_listed(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 09:00:00'));

        $admin = User::factory()->create(['role' => 'super_admin']);
        $startsAt = now()->addDay()->setTime(10, 0);
        $location = 'Jl. A. Yani No. 283, Kota Sukabumi';
        $response = $this->actingAs($admin)->postJson(route('schedule.events.store'), [
            'title' => 'Rapat berlokasi',
            'event_type' => 'meeting',
            'location' => $location,
            'is_all_day' => false,
            'starts_at' => $startsAt->format('Y-m-d\TH:i'),
            'ends_at' => $startsAt->copy()->addHour()->format('Y-m-d\TH:i'),
            'timezone' => 'Asia/Jakarta',
            'participant_ids' => [],
        ])
            ->assertCreated()
            ->assertJsonPath('event.location', $location);
        $event = CalendarEvent::query()->findOrFail($response->json('event.id'));

        $this->assertSame($location, $event->location);
        $this->assertDatabaseHas('calendar_events', [
            'id' => $event->id,
            'location' => $location,
        ]);

        $this->getJson(route('schedule.events.index', [
            'start' => $startsAt->toDateString(),
            'end' => $startsAt->toDateString(),
        ]))
            ->assertOk()
            ->assertJsonPath('data.0.location', $location);
    }

    public function test_schedule_can_be_created_without_a_location(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $startsAt = now()->addDay()->setTime(10, 0);

        $response = $this->actingAs($admin)->postJson(route('schedule.events.store'), [
            'title' => 'Rapat tanpa lokasi',
            'event_type' => 'meeting',
            'is_all_day' => false,
            'starts_at' => $startsAt->format('Y-m-d\TH:i'),
            'ends_at' => $startsAt->copy()->addHour()->format('Y-m-d\TH:i'),
            'timezone' => 'Asia/Jakarta',
            'participant_ids' => [],
        ])
            ->assertCreated()
            ->assertJsonPath('event.location', null);

        $this->assertDatabaseHas('calendar_events', [
            'id' => $response->json('event.id'),
            'location' => null,
        ]);
    }

    public function test_schedule_location_can_be_updated_and_cleared(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 09:00:00'));

        $admin = User::factory()->create(['role' => 'super_admin']);
        $startsAt = now()->addDay()->setTime(10, 0);
        $payload = [
            'title' => 'Rapat yang dapat diubah',
            'event_type' => 'meeting',
            'location' => 'Lokasi lama',
            'is_all_day' => false,
            'starts_at' => $startsAt->format('Y-m-d\TH:i'),
            'ends_at' => $startsAt->copy()->addHour()->format('Y-m-d\TH:i'),
            'timezone' => 'Asia/Jakarta',
            'participant_ids' => [],
        ];
        $created = $this->actingAs($admin)
            ->postJson(route('schedule.events.store'), $payload)
            ->assertCreated();
        $event = CalendarEvent::query()->findOrFail($created->json('event.id'));

        $this->putJson(route('schedule.events.update', $event), array_replace($payload, [
            'location' => 'Lokasi baru',
        ]))
            ->assertOk()
            ->assertJsonPath('event.location', 'Lokasi baru');
        $this->assertDatabaseHas('calendar_events', [
            'id' => $event->id,
            'location' => 'Lokasi baru',
        ]);

        $this->putJson(route('schedule.events.update', $event), array_replace($payload, [
            'location' => null,
        ]))
            ->assertOk()
            ->assertJsonPath('event.location', null);
        $this->assertDatabaseHas('calendar_events', [
            'id' => $event->id,
            'location' => null,
        ]);
    }

    public function test_schedule_rejects_a_location_longer_than_255_characters(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $startsAt = now()->addDay()->setTime(10, 0);

        $this->actingAs($admin)
            ->postJson(route('schedule.events.store'), [
                'title' => 'Lokasi terlalu panjang',
                'event_type' => 'meeting',
                'location' => str_repeat('a', 256),
                'is_all_day' => false,
                'starts_at' => $startsAt->format('Y-m-d\TH:i'),
                'ends_at' => $startsAt->copy()->addHour()->format('Y-m-d\TH:i'),
                'timezone' => 'Asia/Jakarta',
                'participant_ids' => [],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['location']);

        $this->assertDatabaseMissing('calendar_events', [
            'title' => 'Lokasi terlalu panjang',
        ]);
    }

    public function test_schedule_filters_combine_with_participants_and_date_range(): void
    {
        $branch = $this->createTestBranch('Bandung');
        $otherBranch = $this->createTestBranch('Garut');
        $admin = User::factory()->create(['role' => 'super_admin']);
        $creator = User::factory()->create(['name' => 'Nina Pembuat', 'role' => 'staff', 'branch_id' => $branch->id]);
        $otherCreator = User::factory()->create(['name' => 'Rina Pembuat', 'role' => 'staff', 'branch_id' => $branch->id]);
        $participant = User::factory()->create(['name' => 'Alya Peserta', 'role' => 'staff', 'branch_id' => $branch->id]);
        $secondParticipant = User::factory()->create(['name' => 'Budi Peserta', 'role' => 'staff', 'branch_id' => $branch->id]);
        $otherBranchParticipant = User::factory()->create(['role' => 'staff', 'branch_id' => $otherBranch->id]);

        $createEvent = function (
            string $title,
            User $eventCreator,
            User $eventParticipant,
            Carbon $startsAt,
            string $eventType = 'meeting',
            ?int $eventBranchId = null,
        ) use ($branch): CalendarEvent {
            $event = CalendarEvent::query()->create([
                'created_by' => $eventCreator->id,
                'owner_id' => $eventCreator->id,
                'branch_id' => $eventBranchId ?? $branch->id,
                'source' => 'manual',
                'event_type' => $eventType,
                'visibility' => 'shared',
                'title' => $title,
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->copy()->addHour(),
                'timezone' => 'Asia/Jakarta',
            ]);
            $event->participants()->attach($eventParticipant);

            return $event;
        };

        $matchingStart = now()->addDays(2)->setTime(10, 0);
        $createEvent('Jadwal cocok', $creator, $participant, $matchingStart);
        $createEvent('Peserta kedua cocok', $creator, $secondParticipant, $matchingStart);
        $createEvent('Pembuat berbeda', $otherCreator, $participant, $matchingStart);
        $createEvent('Jenis berbeda', $creator, $participant, $matchingStart, 'briefing');
        $createEvent('Di luar tanggal', $creator, $participant, now()->addDays(5)->setTime(10, 0));
        $createEvent('Cabang berbeda', $creator, $otherBranchParticipant, $matchingStart, 'meeting', $otherBranch->id);

        $this->actingAs($admin)
            ->getJson(route('schedule.events.index', [
                'start' => now()->subMonth()->toDateString(),
                'end' => now()->addMonth()->toDateString(),
                'range_start' => now()->addDay()->toDateString(),
                'range_end' => now()->addDays(3)->toDateString(),
                'event_type' => 'meeting',
                'creator_id' => $creator->id,
                'participant_ids' => [$participant->id, $secondParticipant->id],
                'branch_id' => $branch->id,
            ]))
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_schedule_events_are_visible_in_each_selected_branch(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 09:00:00'));

        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        $firstBranch = $this->createTestBranch('Bandung');
        $secondBranch = $this->createTestBranch('Garut');
        $firstBranchAdmin = User::factory()->create(['role' => 'branch_admin', 'branch_id' => $firstBranch->id]);
        $secondBranchAdmin = User::factory()->create(['role' => 'branch_admin', 'branch_id' => $secondBranch->id]);
        $startsAt = now()->addDay()->setTime(10, 0);
        $created = $this->actingAs($superAdmin)->postJson(route('schedule.events.store'), [
            'title' => 'Jadwal lintas cabang',
            'event_type' => 'meeting',
            'is_all_day' => false,
            'starts_at' => $startsAt->format('Y-m-d\TH:i'),
            'ends_at' => $startsAt->copy()->addHour()->format('Y-m-d\TH:i'),
            'timezone' => 'Asia/Jakarta',
            'participant_ids' => [],
            'branch_ids' => [$firstBranch->id, $secondBranch->id],
            'is_all_branches' => false,
        ])
            ->assertCreated()
            ->assertJsonPath('event.is_all_branches', false);
        $actualBranchIds = $created->json('event.branch_ids');
        $expectedBranchIds = [$firstBranch->id, $secondBranch->id];
        sort($actualBranchIds);
        sort($expectedBranchIds);
        $this->assertSame($expectedBranchIds, $actualBranchIds);
        $eventId = $created->json('event.id');
        $event = CalendarEvent::query()->findOrFail($eventId);

        $this->assertDatabaseHas('calendar_event_branch', [
            'calendar_event_id' => $event->id,
            'branch_id' => $firstBranch->id,
        ]);
        $this->assertDatabaseHas('calendar_event_branch', [
            'calendar_event_id' => $event->id,
            'branch_id' => $secondBranch->id,
        ]);

        $this->actingAs($firstBranchAdmin)
            ->getJson(route('schedule.events.index', [
                'branch_context_id' => $firstBranch->id,
                'start' => $startsAt->toDateString(),
                'end' => $startsAt->toDateString(),
            ]))
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Jadwal lintas cabang');

        $this->actingAs($secondBranchAdmin)
            ->getJson(route('schedule.events.index', [
                'branch_context_id' => $secondBranch->id,
                'start' => $startsAt->toDateString(),
                'end' => $startsAt->toDateString(),
            ]))
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Jadwal lintas cabang');
    }

    public function test_updating_schedule_replaces_its_selected_branches(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 09:00:00'));

        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        $firstBranch = $this->createTestBranch('Bandung');
        $secondBranch = $this->createTestBranch('Garut');
        $startsAt = now()->addDay()->setTime(10, 0);
        $payload = [
            'title' => 'Jadwal lintas cabang',
            'event_type' => 'meeting',
            'is_all_day' => false,
            'starts_at' => $startsAt->format('Y-m-d\TH:i'),
            'ends_at' => $startsAt->copy()->addHour()->format('Y-m-d\TH:i'),
            'timezone' => 'Asia/Jakarta',
            'participant_ids' => [],
            'branch_ids' => [$firstBranch->id, $secondBranch->id],
            'is_all_branches' => false,
        ];
        $created = $this->actingAs($superAdmin)
            ->postJson(route('schedule.events.store'), $payload)
            ->assertCreated();
        $event = CalendarEvent::query()->findOrFail($created->json('event.id'));

        $this->actingAs($superAdmin)
            ->putJson(route('schedule.events.update', $event), array_replace($payload, [
                'branch_ids' => [$secondBranch->id],
            ]))
            ->assertOk()
            ->assertJsonPath('event.branch_ids', [$secondBranch->id]);

        $this->assertDatabaseMissing('calendar_event_branch', [
            'calendar_event_id' => $event->id,
            'branch_id' => $firstBranch->id,
        ]);
        $this->assertDatabaseHas('calendar_event_branch', [
            'calendar_event_id' => $event->id,
            'branch_id' => $secondBranch->id,
        ]);
    }

    public function test_schedule_events_assigned_to_all_branches_are_visible_in_branch_contexts(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 09:00:00'));

        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        $firstBranch = $this->createTestBranch('Bandung');
        $secondBranch = $this->createTestBranch('Garut');
        $firstBranchAdmin = User::factory()->create(['role' => 'branch_admin', 'branch_id' => $firstBranch->id]);
        $secondBranchAdmin = User::factory()->create(['role' => 'branch_admin', 'branch_id' => $secondBranch->id]);
        $startsAt = now()->addDay()->setTime(10, 0);

        $created = $this->actingAs($superAdmin)->postJson(route('schedule.events.store'), [
            'title' => 'Jadwal semua cabang',
            'event_type' => 'meeting',
            'is_all_day' => false,
            'starts_at' => $startsAt->format('Y-m-d\TH:i'),
            'ends_at' => $startsAt->copy()->addHour()->format('Y-m-d\TH:i'),
            'timezone' => 'Asia/Jakarta',
            'participant_ids' => [],
            'branch_ids' => [$firstBranch->id],
            'is_all_branches' => true,
        ])->assertCreated()
            ->assertJsonPath('event.is_all_branches', true)
            ->assertJsonPath('event.branch_id', null)
            ->assertJsonPath('event.branch_ids', []);
        $event = CalendarEvent::query()->findOrFail($created->json('event.id'));
        $futureBranch = $this->createTestBranch('Jakarta');
        $futureBranchAdmin = User::factory()->create([
            'role' => 'branch_admin',
            'branch_id' => $futureBranch->id,
        ]);

        $this->assertSame(0, $event->branches()->count());

        $this->actingAs($firstBranchAdmin)
            ->getJson(route('schedule.events.index', [
                'branch_context_id' => $firstBranch->id,
                'start' => $startsAt->toDateString(),
                'end' => $startsAt->toDateString(),
            ]))
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Jadwal semua cabang');

        $this->actingAs($secondBranchAdmin)
            ->getJson(route('schedule.events.index', [
                'branch_context_id' => $secondBranch->id,
                'start' => $startsAt->toDateString(),
                'end' => $startsAt->toDateString(),
            ]))
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Jadwal semua cabang');

        $this->actingAs($futureBranchAdmin)
            ->getJson(route('schedule.events.index', [
                'branch_context_id' => $futureBranch->id,
                'start' => $startsAt->toDateString(),
                'end' => $startsAt->toDateString(),
            ]))
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Jadwal semua cabang');
    }

    public function test_schedule_type_filter_returns_each_event_type_and_task_deadline(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $start = now()->addDay()->setTime(10, 0);
        $filterTypes = [
            'meeting' => 'Rapat',
            'briefing' => 'Briefing',
            'training' => 'Training',
            'agenda' => 'Agenda',
            'personal' => 'Personal',
            'task_deadline' => 'Deadline Task',
        ];
        foreach ($filterTypes as $filterType => $title) {
            CalendarEvent::query()->create([
                'created_by' => $filterType === 'task_deadline' ? null : $admin->id,
                'owner_id' => $admin->id,
                'source' => $filterType === 'task_deadline' ? 'task' : 'manual',
                'event_type' => $filterType === 'task_deadline' ? 'agenda' : $filterType,
                'visibility' => 'private',
                'title' => $title,
                'starts_at' => $start,
                'ends_at' => $start->copy()->addHour(),
                'timezone' => 'Asia/Jakarta',
            ]);
        }

        foreach ($filterTypes as $filterType => $title) {
            $this->actingAs($admin)
                ->getJson(route('schedule.events.index', [
                    'start' => $start->toDateString(),
                    'end' => $start->toDateString(),
                    'event_type' => $filterType,
                ]))
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.title', $title);
        }

        $this->getJson(route('schedule.events.index', [
            'start' => $start->toDateString(),
            'end' => $start->toDateString(),
            'event_type' => 'unsupported',
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['event_type']);
    }

    public function test_branch_admin_can_filter_by_a_creator_within_their_visible_schedule_scope(): void
    {
        $branch = $this->createTestBranch('Bandung');
        $otherBranch = $this->createTestBranch('Garut');
        $admin = User::factory()->create(['role' => 'branch_admin', 'branch_id' => $branch->id]);
        $creator = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $branch->id,
            'name' => 'Pembuat Bandung',
            'username' => 'pembuat-bandung',
        ]);
        $otherCreator = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $otherBranch->id,
            'name' => 'Pembuat Garut',
            'username' => 'pembuat-garut',
        ]);
        $start = now()->addDay()->setTime(10, 0);
        foreach ([
            [$creator, $branch, 'Jadwal cabang sendiri'],
            [$otherCreator, $otherBranch, 'Jadwal cabang lain'],
        ] as [$eventCreator, $eventBranch, $title]) {
            CalendarEvent::query()->create([
                'created_by' => $eventCreator->id,
                'owner_id' => $eventCreator->id,
                'branch_id' => $eventBranch->id,
                'source' => 'manual',
                'event_type' => 'meeting',
                'visibility' => 'private',
                'title' => $title,
                'starts_at' => $start,
                'ends_at' => $start->copy()->addHour(),
                'timezone' => 'Asia/Jakarta',
            ]);
        }

        $this->actingAs($admin)
            ->getJson(route('schedule.creators.index', ['q' => 'pembuat-bandung']))
            ->assertOk()
            ->assertJsonPath('data.0.id', $creator->id);

        $this->getJson(route('schedule.creators.index', ['q' => 'pembuat-garut']))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson(route('schedule.events.index', [
            'start' => $start->toDateString(),
            'end' => $start->toDateString(),
            'creator_id' => $creator->id,
        ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Jadwal cabang sendiri');

        $this->getJson(route('schedule.events.index', [
            'start' => $start->toDateString(),
            'end' => $start->toDateString(),
            'creator_id' => $otherCreator->id,
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['creator_id']);

        $this->getJson(route('schedule.events.index', [
            'start' => $start->toDateString(),
            'end' => $start->toDateString(),
            'branch_id' => $otherBranch->id,
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['branch_id']);

        $staff = User::factory()->create(['role' => 'staff', 'branch_id' => $branch->id]);
        $this->actingAs($staff)
            ->getJson(route('schedule.creators.index'))
            ->assertForbidden();
    }

    public function test_branch_admin_can_filter_for_a_creator_of_a_cross_branch_shared_event(): void
    {
        $branch = $this->createTestBranch('Bandung');
        $otherBranch = $this->createTestBranch('Garut');
        $admin = User::factory()->create(['role' => 'branch_admin', 'branch_id' => $branch->id]);
        $creator = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $otherBranch->id,
            'name' => 'Pembuat Bersama',
            'username' => 'pembuat-bersama',
        ]);
        $start = now()->addDay()->setTime(10, 0);
        $event = CalendarEvent::query()->create([
            'created_by' => $creator->id,
            'owner_id' => $creator->id,
            'branch_id' => $otherBranch->id,
            'source' => 'manual',
            'event_type' => 'meeting',
            'visibility' => 'shared',
            'title' => 'Rapat lintas cabang',
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHour(),
            'timezone' => 'Asia/Jakarta',
        ]);
        $event->participants()->attach([$admin->id, $creator->id]);

        $this->actingAs($admin)
            ->getJson(route('schedule.creators.index', ['q' => 'pembuat-bersama']))
            ->assertOk()
            ->assertJsonPath('data.0.id', $creator->id);

        $this->getJson(route('schedule.events.index', [
            'start' => $start->toDateString(),
            'end' => $start->toDateString(),
            'creator_id' => $creator->id,
        ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $event->id)
            ->assertJsonPath('data.0.branch_id', $otherBranch->id)
            ->assertJsonPath('data.0.can_update', false);
    }

    public function test_super_admin_can_filter_across_branches_without_filtering_by_default(): void
    {
        $branch = $this->createTestBranch('Cimahi');
        $otherBranch = $this->createTestBranch('Sumedang');
        $admin = User::factory()->create(['role' => 'super_admin']);
        $start = now()->addDay()->setTime(11, 0);
        foreach ([
            [$branch, 'Jadwal Cimahi'],
            [$otherBranch, 'Jadwal Sumedang'],
        ] as [$eventBranch, $title]) {
            CalendarEvent::query()->create([
                'created_by' => $admin->id,
                'owner_id' => $admin->id,
                'branch_id' => $eventBranch->id,
                'source' => 'manual',
                'event_type' => 'agenda',
                'visibility' => 'private',
                'title' => $title,
                'starts_at' => $start,
                'ends_at' => $start->copy()->addHour(),
                'timezone' => 'Asia/Jakarta',
            ]);
        }

        $this->actingAs($admin)
            ->getJson(route('schedule.events.index', [
                'start' => $start->toDateString(),
                'end' => $start->toDateString(),
            ]))
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson(route('schedule.events.index', [
            'start' => $start->toDateString(),
            'end' => $start->toDateString(),
            'branch_id' => $branch->id,
        ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Jadwal Cimahi');
    }

    public function test_employee_filters_do_not_expand_their_schedule_permissions(): void
    {
        $branch = $this->createTestBranch('Subang');
        $otherBranch = $this->createTestBranch('Cirebon');
        $staff = User::factory()->create(['role' => 'staff', 'branch_id' => $branch->id]);
        $sameBranchOther = User::factory()->create(['role' => 'staff', 'branch_id' => $branch->id]);
        $otherBranchUser = User::factory()->create(['role' => 'staff', 'branch_id' => $otherBranch->id]);
        $start = now()->addDay()->setTime(9, 0);
        $ownEvent = CalendarEvent::query()->create([
            'created_by' => $staff->id,
            'owner_id' => $staff->id,
            'branch_id' => $branch->id,
            'source' => 'manual',
            'event_type' => 'meeting',
            'visibility' => 'private',
            'title' => 'Jadwal milik karyawan',
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHour(),
            'timezone' => 'Asia/Jakarta',
        ]);
        $ownEvent->participants()->attach($staff);
        foreach ([
            [$sameBranchOther, $branch, 'Jadwal privat rekan'],
            [$otherBranchUser, $otherBranch, 'Jadwal cabang lain'],
        ] as [$owner, $eventBranch, $title]) {
            $event = CalendarEvent::query()->create([
                'created_by' => $owner->id,
                'owner_id' => $owner->id,
                'branch_id' => $eventBranch->id,
                'source' => 'manual',
                'event_type' => 'meeting',
                'visibility' => 'private',
                'title' => $title,
                'starts_at' => $start,
                'ends_at' => $start->copy()->addHour(),
                'timezone' => 'Asia/Jakarta',
            ]);
            $event->participants()->attach($owner);
        }

        $this->actingAs($staff)
            ->getJson(route('schedule.events.index', [
                'start' => $start->toDateString(),
                'end' => $start->toDateString(),
                'event_type' => 'meeting',
                'participant_ids' => [$staff->id],
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Jadwal milik karyawan');

        $this->getJson(route('schedule.events.index', [
            'start' => $start->toDateString(),
            'end' => $start->toDateString(),
            'creator_id' => $sameBranchOther->id,
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['creator_id']);

        $this->getJson(route('schedule.events.index', [
            'start' => $start->toDateString(),
            'end' => $start->toDateString(),
            'branch_id' => $otherBranch->id,
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['branch_id']);

        $this->getJson(route('schedule.events.index', [
            'start' => $start->toDateString(),
            'end' => $start->toDateString(),
            'participant_ids' => [$otherBranchUser->id],
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['participant_ids']);
    }

    public function test_schedule_list_shows_events_for_each_role_only_by_branch_or_involvement(): void
    {
        $branch = $this->createTestBranch('Bandung');
        $otherBranch = $this->createTestBranch('Garut');
        $branchAdmin = User::factory()->create(['role' => 'branch_admin', 'branch_id' => $branch->id]);
        $branchMember = User::factory()->create(['role' => 'staff', 'branch_id' => $branch->id]);
        $branchPeer = User::factory()->create(['role' => 'staff', 'branch_id' => $branch->id]);
        $otherBranchMember = User::factory()->create(['role' => 'staff', 'branch_id' => $otherBranch->id]);
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        $start = now()->addDay()->setTime(10, 0);
        $createEvent = function (
            string $title,
            User $owner,
            int $branchId,
            string $visibility,
            array $participantIds = [],
        ) use ($start): CalendarEvent {
            $event = CalendarEvent::query()->create([
                'created_by' => $owner->id,
                'owner_id' => $owner->id,
                'branch_id' => $branchId,
                'source' => 'manual',
                'event_type' => 'meeting',
                'visibility' => $visibility,
                'title' => $title,
                'starts_at' => $start,
                'ends_at' => $start->copy()->addHour(),
                'timezone' => 'Asia/Jakarta',
            ]);
            $event->participants()->sync(array_values(array_unique([$owner->id, ...$participantIds])));

            return $event;
        };
        $createEvent('Jadwal privat cabang sendiri', $branchPeer, $branch->id, 'private');
        $createEvent('Jadwal bersama anggota cabang', $otherBranchMember, $otherBranch->id, 'shared', [$branchMember->id]);
        $createEvent('Jadwal pribadi anggota di cabang lain', $branchMember, $otherBranch->id, 'private');
        $createEvent('Jadwal cabang lain tanpa keterlibatan', $otherBranchMember, $otherBranch->id, 'shared');
        $date = $start->toDateString();

        $this->actingAs($branchAdmin)
            ->getJson(route('schedule.events.index', ['start' => $date, 'end' => $date]))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['title' => 'Jadwal privat cabang sendiri'])
            ->assertJsonFragment(['title' => 'Jadwal bersama anggota cabang'])
            ->assertJsonMissing(['title' => 'Jadwal pribadi anggota di cabang lain'])
            ->assertJsonMissing(['title' => 'Jadwal cabang lain tanpa keterlibatan']);

        $this->getJson(route('schedule.events.index', [
            'branch_context_id' => $branch->id,
            'start' => $date,
            'end' => $date,
        ]))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['title' => 'Jadwal bersama anggota cabang']);

        $this->actingAs($branchMember)
            ->getJson(route('schedule.events.index', ['start' => $date, 'end' => $date]))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['title' => 'Jadwal bersama anggota cabang'])
            ->assertJsonFragment(['title' => 'Jadwal pribadi anggota di cabang lain'])
            ->assertJsonMissing(['title' => 'Jadwal privat cabang sendiri'])
            ->assertJsonMissing(['title' => 'Jadwal cabang lain tanpa keterlibatan']);

        $this->actingAs($superAdmin)
            ->getJson(route('schedule.events.index', ['start' => $date, 'end' => $date]))
            ->assertOk()
            ->assertJsonCount(4, 'data');
    }

    public function test_sync_status_filter_uses_the_viewers_connection_and_event_sync_state(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        CalendarConnection::query()->create([
            'user_id' => $admin->id,
            'google_id' => 'google-filter-account',
            'email' => 'filter@example.com',
            'access_token' => 'access-token',
            'refresh_token' => 'refresh-token',
        ]);
        $start = now()->addDay()->setTime(13, 0);
        foreach (['Tersinkron' => 'synced', 'Gagal' => 'failed', 'Menunggu' => 'pending', 'Belum ada status' => null] as $title => $status) {
            $event = CalendarEvent::query()->create([
                'created_by' => $admin->id,
                'owner_id' => $admin->id,
                'source' => 'manual',
                'event_type' => 'meeting',
                'visibility' => 'private',
                'title' => $title,
                'starts_at' => $start,
                'ends_at' => $start->copy()->addHour(),
                'timezone' => 'Asia/Jakarta',
            ]);
            if ($status !== null) {
                $event->syncs()->create([
                    'user_id' => $admin->id,
                    'google_event_id' => 'google-'.$status,
                    'google_event_key' => hash('sha256', $title),
                    'sync_status' => $status,
                ]);
            }
        }

        $this->actingAs($admin)
            ->getJson(route('schedule.events.index', [
                'start' => $start->toDateString(),
                'end' => $start->toDateString(),
                'sync_status' => 'synced',
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Tersinkron');

        $this->getJson(route('schedule.events.index', [
            'start' => $start->toDateString(),
            'end' => $start->toDateString(),
            'sync_status' => 'failed',
        ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Gagal');

        $this->getJson(route('schedule.events.index', [
            'start' => $start->toDateString(),
            'end' => $start->toDateString(),
            'sync_status' => 'pending',
        ]))
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson(route('schedule.events.index', [
            'start' => $start->toDateString(),
            'end' => $start->toDateString(),
            'sync_status' => 'not_connected',
        ]))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $unconnectedAdmin = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($unconnectedAdmin)
            ->getJson(route('schedule.events.index', [
                'start' => $start->toDateString(),
                'end' => $start->toDateString(),
                'sync_status' => 'not_connected',
            ]))
            ->assertOk()
            ->assertJsonCount(4, 'data');

        $this->assertDatabaseCount('calendar_events', 4);
    }

    public function test_schedule_date_range_rejects_an_end_date_before_the_start_date(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);

        $this->actingAs($admin)
            ->getJson(route('schedule.events.index', [
                'start' => now()->toDateString(),
                'end' => now()->addDay()->toDateString(),
                'range_start' => now()->addDays(2)->toDateString(),
                'range_end' => now()->addDay()->toDateString(),
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('range_end');
    }

    public function test_schedule_date_range_matches_all_day_events_that_overlap_the_selected_dates(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $today = now()->toDateString();
        CalendarEvent::query()->create([
            'created_by' => $admin->id,
            'owner_id' => $admin->id,
            'source' => 'manual',
            'event_type' => 'training',
            'visibility' => 'private',
            'title' => 'Pelatihan sepanjang hari',
            'is_all_day' => true,
            'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'timezone' => 'Asia/Jakarta',
        ]);

        $this->actingAs($admin)
            ->getJson(route('schedule.events.index', [
                'start' => $today,
                'end' => $today,
                'range_start' => $today,
                'range_end' => $today,
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Pelatihan sepanjang hari')
            ->assertJsonPath('data.0.status', 'scheduled');
    }

    public function test_schedule_date_range_includes_timed_events_that_cross_its_boundaries(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $rangeStart = now()->addDays(3)->startOfDay();
        CalendarEvent::query()->create([
            'created_by' => $admin->id,
            'owner_id' => $admin->id,
            'source' => 'manual',
            'event_type' => 'meeting',
            'visibility' => 'private',
            'title' => 'Rapat melewati tengah malam',
            'starts_at' => $rangeStart->copy()->subMinutes(20),
            'ends_at' => $rangeStart->copy()->addMinutes(20),
            'timezone' => 'Asia/Jakarta',
        ]);
        CalendarEvent::query()->create([
            'created_by' => $admin->id,
            'owner_id' => $admin->id,
            'source' => 'manual',
            'event_type' => 'meeting',
            'visibility' => 'private',
            'title' => 'Rapat sudah berakhir',
            'starts_at' => $rangeStart->copy()->subHours(2),
            'ends_at' => $rangeStart->copy()->subHour(),
            'timezone' => 'Asia/Jakarta',
        ]);

        $this->actingAs($admin)
            ->getJson(route('schedule.events.index', [
                'start' => $rangeStart->toDateString(),
                'end' => $rangeStart->toDateString(),
                'range_start' => $rangeStart->toDateString(),
                'range_end' => $rangeStart->toDateString(),
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Rapat melewati tengah malam');
    }

    public function test_branch_admin_participant_search_is_paginated_across_branches(): void
    {
        $branch = $this->createTestBranch('Soreang');
        $otherBranch = $this->createTestBranch('Cileunyi');
        $division = $this->createTestDivision($branch, 'Operasional');
        $otherDivision = $this->createTestDivision($otherBranch, 'Operasional');
        $admin = User::factory()->create([
            'role' => 'branch_admin',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'name' => 'Filter Include Current',
            'username' => 'filter-include-current',
        ]);
        User::factory()->count(21)->create([
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
        $otherBranchUser = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $otherBranch->id,
            'division_id' => $otherDivision->id,
            'name' => 'Target di cabang lain',
            'username' => 'other-branch-target',
        ]);
        User::factory()->create([
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'name' => 'Target nonaktif',
            'username' => 'inactive-target',
            'is_active' => false,
        ]);

        $firstPage = $this->actingAs($admin)
            ->getJson(route('schedule.participants.index'))
            ->assertOk()
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2);

        $this->assertCount(20, $firstPage->json('data'));
        $this->assertNotContains($admin->id, array_column($firstPage->json('data'), 'id'));

        $secondPage = $this->getJson(route('schedule.participants.index', ['page' => 2]))
            ->assertOk();
        $this->assertCount(2, $secondPage->json('data'));
        $participantIds = array_merge(
            array_column($firstPage->json('data'), 'id'),
            array_column($secondPage->json('data'), 'id'),
        );
        $this->assertCount(22, $participantIds);
        $this->assertContains($otherBranchUser->id, $participantIds);

        $this->getJson(route('schedule.participants.index', ['q' => 'other-branch-target']))
            ->assertOk()
            ->assertJsonPath('data.0.id', $otherBranchUser->id);
        $this->getJson(route('schedule.participants.index', ['q' => 'Cileunyi']))
            ->assertOk()
            ->assertJsonPath('data.0.id', $otherBranchUser->id);
        $this->getJson(route('schedule.participants.index', ['q' => 'inactive-target']))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $staff = User::factory()->create(['role' => 'staff', 'branch_id' => $branch->id]);
        $this->actingAs($staff)
            ->getJson(route('schedule.participants.index', ['q' => 'other-branch-target']))
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->getJson(route('schedule.participants.index', ['q' => 'Cileunyi']))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($superAdmin)
            ->getJson(route('schedule.participants.index', ['q' => 'other-branch-target']))
            ->assertOk()
            ->assertJsonPath('data.0.id', $otherBranchUser->id);

        $this->actingAs($admin)
            ->getJson(route('schedule.participants.index', [
                'q' => 'filter-include-current',
                'include_current' => '1',
            ]))
            ->assertOk()
            ->assertJsonPath('data.0.id', $admin->id);
    }

    public function test_staff_can_invite_and_filter_a_super_admin_participant(): void
    {
        $branch = $this->createTestBranch('Bandung');
        $staff = User::factory()->create(['role' => 'staff', 'branch_id' => $branch->id]);
        $superAdmin = User::factory()->create([
            'role' => 'super_admin',
            'name' => 'Super Admin Undangan',
            'username' => 'schedule-superadmin-invite',
        ]);
        $start = now()->addDay()->setTime(14, 0);

        $this->actingAs($staff)
            ->getJson(route('schedule.participants.index', ['q' => 'schedule-superadmin-invite']))
            ->assertOk()
            ->assertJsonPath('data.0.id', $superAdmin->id);

        $created = $this->postJson(route('schedule.events.store'), [
            'title' => 'Jadwal bersama Super Admin',
            'event_type' => 'meeting',
            'is_all_day' => false,
            'starts_at' => $start->format('Y-m-d\TH:i'),
            'ends_at' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
            'timezone' => 'Asia/Jakarta',
            'participant_ids' => [$superAdmin->id],
        ])
            ->assertCreated()
            ->assertJsonPath('event.title', 'Jadwal bersama Super Admin');

        $eventId = $created->json('event.id');
        $this->assertDatabaseHas('calendar_event_user', [
            'calendar_event_id' => $eventId,
            'user_id' => $superAdmin->id,
        ]);

        $this->getJson(route('schedule.events.index', [
            'start' => $start->toDateString(),
            'end' => $start->toDateString(),
            'participant_ids' => [$superAdmin->id],
        ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $eventId);
    }

    public function test_branch_admin_creates_shared_event_for_users_in_their_branch(): void
    {
        $branch = $this->createTestBranch('Cirebon');
        $division = $this->createTestDivision($branch, 'Operasional');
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
        $start = now()->addDay()->setTime(14, 30);

        $response = $this->actingAs($admin)->postJson(route('schedule.events.store'), [
            'title' => 'Rapat evaluasi',
            'event_type' => 'meeting',
            'description' => 'Evaluasi target bulanan',
            'meeting_url' => 'https://meet.google.com/abc-defg-hij',
            'visibility' => 'shared',
            'is_all_day' => false,
            'starts_at' => $start->format('Y-m-d\TH:i'),
            'ends_at' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
            'timezone' => 'Asia/Jakarta',
            'reminder_minutes' => 10,
            'participant_ids' => [$staff->id],
        ]);

        $response->assertCreated()
            ->assertJsonPath('event.title', 'Rapat evaluasi')
            ->assertJsonPath('event.sync_status', 'not_connected')
            ->assertJsonPath('event.meeting_url', 'https://meet.google.com/abc-defg-hij');

        $event = CalendarEvent::query()->where('title', 'Rapat evaluasi')->firstOrFail();
        $this->assertModelExists($event);
        $this->assertSame(
            [$admin->id, $staff->id],
            $event->participants()->orderBy('users.id')->pluck('users.id')->map(fn ($id): int => (int) $id)->all(),
        );
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'calendar.event_created',
            'object_type' => 'calendar_event',
            'object_id' => $event->id,
            'user_id' => $admin->id,
        ]);
        $this->assertSame('shared', $event->visibility);
    }

    public function test_event_with_end_before_start_is_rejected_without_persisting(): void
    {
        $user = User::factory()->create(['role' => 'super_admin']);
        $start = now()->addDay()->setTime(16, 0);

        $this->actingAs($user)->postJson(route('schedule.events.store'), [
            'title' => 'Waktu tidak valid',
            'event_type' => 'agenda',
            'visibility' => 'private',
            'is_all_day' => false,
            'starts_at' => $start->format('Y-m-d\TH:i'),
            'ends_at' => $start->copy()->subHour()->format('Y-m-d\TH:i'),
            'timezone' => 'Asia/Jakarta',
            'participant_ids' => [],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['ends_at']);

        $this->assertDatabaseMissing('calendar_events', ['title' => 'Waktu tidak valid']);
    }

    public function test_manual_all_day_schedule_persists_its_inclusive_date_range(): void
    {
        $user = User::factory()->create(['role' => 'super_admin']);

        $response = $this->actingAs($user)->postJson(route('schedule.events.store'), [
            'title' => 'Pelatihan sepanjang hari',
            'event_type' => 'training',
            'is_all_day' => true,
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'timezone' => 'Asia/Jakarta',
            'participant_ids' => [],
        ])->assertCreated()
            ->assertJsonPath('event.is_all_day', true)
            ->assertJsonPath('event.start_date', '2026-12-10')
            ->assertJsonPath('event.end_date', '2026-12-12')
            ->assertJsonPath('event.visibility', 'private')
            ->assertJsonPath('event.event_type', 'training');

        $this->assertModelExists(CalendarEvent::query()->findOrFail($response->json('event.id')));
    }

    public function test_schedule_rejects_an_unsupported_event_type_without_persisting(): void
    {
        $user = User::factory()->create(['role' => 'super_admin']);
        $start = now()->addDay()->setTime(16, 0);

        $this->actingAs($user)->postJson(route('schedule.events.store'), [
            'title' => 'Jenis tidak valid',
            'event_type' => 'unsupported',
            'is_all_day' => false,
            'starts_at' => $start->format('Y-m-d\TH:i'),
            'ends_at' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
            'timezone' => 'Asia/Jakarta',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['event_type']);

        $this->assertDatabaseMissing('calendar_events', ['title' => 'Jenis tidak valid']);
    }

    public function test_branch_admin_can_create_an_event_for_a_user_in_another_branch(): void
    {
        $branch = $this->createTestBranch('Garut');
        $otherBranch = $this->createTestBranch('Bandung');
        $division = $this->createTestDivision($branch, 'Operasional');
        $otherDivision = $this->createTestDivision($otherBranch, 'Operasional');
        $admin = User::factory()->create([
            'role' => 'branch_admin',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
        $otherStaff = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $otherBranch->id,
            'division_id' => $otherDivision->id,
        ]);
        $start = now()->addDay()->setTime(10, 0);

        $response = $this->actingAs($admin)->postJson(route('schedule.events.store'), [
            'title' => 'Lintas cabang',
            'event_type' => 'agenda',
            'visibility' => 'shared',
            'is_all_day' => false,
            'starts_at' => $start->format('Y-m-d\TH:i'),
            'ends_at' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
            'timezone' => 'Asia/Jakarta',
            'participant_ids' => [$otherStaff->id],
        ])->assertCreated()
            ->assertJsonPath('event.visibility', 'shared')
            ->assertJsonPath('event.branch_id', $branch->id)
            ->assertJsonPath('event.branch', $branch->name);

        $event = CalendarEvent::query()->where('title', 'Lintas cabang')->firstOrFail();
        $this->assertModelExists($event);
        $this->assertSame(
            [$admin->id, $otherStaff->id],
            $event->participants()->orderBy('users.id')->pluck('users.id')->map(fn ($id): int => (int) $id)->all(),
        );

        $this->actingAs($otherStaff)
            ->getJson(route('schedule.events.index', [
                'start' => $start->toDateString(),
                'end' => $start->toDateString(),
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.branch_id', $branch->id)
            ->assertJsonPath('data.0.branch', $branch->name)
            ->assertJsonPath('data.0.can_update', false)
            ->assertJsonPath('data.0.can_delete', false);

        $this->putJson(route('schedule.events.update', $event), [
            'title' => 'Percobaan perubahan peserta',
            'event_type' => 'agenda',
            'is_all_day' => false,
            'starts_at' => $start->format('Y-m-d\TH:i'),
            'ends_at' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
            'timezone' => 'Asia/Jakarta',
        ])->assertForbidden();

        $this->assertDatabaseHas('calendar_events', [
            'id' => $event->id,
            'title' => 'Lintas cabang',
            'cancelled_at' => null,
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $otherStaff->id,
            'branch_id' => $branch->id,
            'object_type' => 'calendar_event',
            'object_id' => $event->id,
            'action' => 'calendar.event_access_denied',
            'result' => 'denied',
        ]);
    }

    public function test_branch_calendar_context_scopes_events_and_overrides_submitted_branch_id(): void
    {
        $branch = $this->createTestBranch('Tasikmalaya');
        $otherBranch = $this->createTestBranch('Sukabumi');
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        $start = now()->addDay()->setTime(10, 0);

        foreach ([
            [$branch, 'Jadwal Tasikmalaya'],
            [$otherBranch, 'Jadwal Sukabumi'],
        ] as [$eventBranch, $title]) {
            CalendarEvent::query()->create([
                'created_by' => $superAdmin->id,
                'owner_id' => $superAdmin->id,
                'branch_id' => $eventBranch->id,
                'source' => 'manual',
                'event_type' => 'meeting',
                'visibility' => 'private',
                'title' => $title,
                'starts_at' => $start,
                'ends_at' => $start->copy()->addHour(),
                'timezone' => 'Asia/Jakarta',
            ]);
        }

        $contextualStoreUrl = route('schedule.events.store', [
            'branch_context_id' => $branch->id,
        ]);
        $eventPayload = [
            'title' => 'Jadwal dibuat dari tab Tasikmalaya',
            'event_type' => 'agenda',
            'is_all_day' => false,
            'starts_at' => $start->format('Y-m-d\TH:i'),
            'ends_at' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
            'timezone' => 'Asia/Jakarta',
        ];

        $this->actingAs($superAdmin)->postJson($contextualStoreUrl, [
            ...$eventPayload,
            'branch_id' => $otherBranch->id,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['branch_id']);

        $this->assertDatabaseMissing('calendar_events', [
            'title' => 'Jadwal dibuat dari tab Tasikmalaya',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $superAdmin->id,
            'branch_id' => $branch->id,
            'action' => 'calendar.event_access_denied',
            'result' => 'denied',
        ]);

        $this->postJson($contextualStoreUrl, $eventPayload)->assertCreated()
            ->assertJsonPath('event.branch_id', $branch->id)
            ->assertJsonPath('event.branch', $branch->name);

        $this->getJson(route('schedule.events.index', [
            'branch_context_id' => $branch->id,
            'start' => $start->toDateString(),
            'end' => $start->toDateString(),
        ]))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonMissing(['title' => 'Jadwal Sukabumi']);
    }

    public function test_branch_admin_cannot_select_another_branch_calendar_and_the_denial_is_audited(): void
    {
        $branch = $this->createTestBranch('Cianjur');
        $otherBranch = $this->createTestBranch('Garut');
        $admin = User::factory()->create(['role' => 'branch_admin', 'branch_id' => $branch->id]);

        $this->actingAs($admin)
            ->getJson(route('schedule.events.index', ['branch_context_id' => $otherBranch->id]))
            ->assertForbidden();

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'branch_id' => $otherBranch->id,
            'action' => 'calendar.event_access_denied',
            'result' => 'denied',
        ]);
    }

    public function test_branch_calendar_context_hides_events_from_other_branches(): void
    {
        $branch = $this->createTestBranch('Purwakarta');
        $otherBranch = $this->createTestBranch('Indramayu');
        $admin = User::factory()->create(['role' => 'branch_admin', 'branch_id' => $branch->id]);
        $otherCreator = User::factory()->create(['role' => 'staff', 'branch_id' => $otherBranch->id]);
        $start = now()->addDay()->setTime(12, 0);
        $event = CalendarEvent::query()->create([
            'created_by' => $otherCreator->id,
            'owner_id' => $otherCreator->id,
            'branch_id' => $otherBranch->id,
            'source' => 'manual',
            'event_type' => 'meeting',
            'visibility' => 'private',
            'title' => 'Rahasia cabang lain',
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHour(),
            'timezone' => 'Asia/Jakarta',
        ]);

        $this->actingAs($admin)
            ->putJson(route('schedule.events.update', [
                'calendarEvent' => $event,
                'branch_context_id' => $branch->id,
            ]), [
                'title' => 'Percobaan ubah jadwal',
                'event_type' => 'meeting',
                'is_all_day' => false,
                'starts_at' => $start->format('Y-m-d\TH:i'),
                'ends_at' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
                'timezone' => 'Asia/Jakarta',
            ])->assertNotFound();

        $this->assertDatabaseHas('calendar_events', [
            'id' => $event->id,
            'title' => 'Rahasia cabang lain',
            'cancelled_at' => null,
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'branch_id' => $otherBranch->id,
            'object_type' => 'calendar_event',
            'object_id' => $event->id,
            'action' => 'calendar.event_access_denied',
            'result' => 'denied',
        ]);
    }

    public function test_staff_can_create_a_shared_event_without_becoming_its_other_participants_owner(): void
    {
        $branch = $this->createTestBranch('Subang');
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
        $start = now()->addDay()->setTime(9, 0);

        $response = $this->actingAs($staff)->postJson(route('schedule.events.store'), [
            'title' => 'Agenda bersama',
            'event_type' => 'personal',
            'is_all_day' => false,
            'starts_at' => $start->format('Y-m-d\TH:i'),
            'ends_at' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
            'timezone' => 'Asia/Jakarta',
            'participant_ids' => [$otherStaff->id],
        ]);

        $response->assertCreated()
            ->assertJsonPath('event.visibility', 'shared');
        $event = CalendarEvent::query()->where('title', 'Agenda bersama')->firstOrFail();
        $this->assertSame((int) $staff->id, (int) $event->owner_id);
        $this->assertSame(
            [$staff->id, $otherStaff->id],
            $event->participants()->orderBy('users.id')->pluck('users.id')->map(fn ($id): int => (int) $id)->all(),
        );
    }

    public function test_updating_participants_changes_visibility_and_audits_the_participant_change(): void
    {
        $branch = $this->createTestBranch('Ciamis');
        $division = $this->createTestDivision($branch, 'Administrasi');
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
        $start = now()->addDay()->setTime(9, 0);
        $created = $this->actingAs($admin)->postJson(route('schedule.events.store'), [
            'title' => 'Rapat cabang',
            'event_type' => 'meeting',
            'is_all_day' => false,
            'starts_at' => $start->format('Y-m-d\TH:i'),
            'ends_at' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
            'timezone' => 'Asia/Jakarta',
            'participant_ids' => [$staff->id],
        ])->assertCreated();
        $eventId = $created->json('event.id');

        $this->putJson(route('schedule.events.update', $eventId), [
            'title' => 'Rapat cabang diperbarui',
            'event_type' => 'briefing',
            'is_all_day' => false,
            'starts_at' => $start->format('Y-m-d\TH:i'),
            'ends_at' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
            'timezone' => 'Asia/Jakarta',
            'participant_ids' => [],
        ])->assertOk()
            ->assertJsonPath('event.visibility', 'private')
            ->assertJsonPath('event.event_type', 'briefing');

        $event = CalendarEvent::query()->findOrFail($eventId);
        $this->assertSame([$admin->id], $event->participants()->pluck('users.id')->map(fn ($id): int => (int) $id)->all());
        $activity = ActivityLog::query()->where([
            'action' => 'calendar.event_updated',
            'object_type' => 'calendar_event',
            'object_id' => $event->id,
        ])->firstOrFail();
        $this->assertSame([$admin->id, $staff->id], $activity->old_values['participant_ids']);
        $this->assertSame([$admin->id], $activity->new_values['participant_ids']);
        $this->assertSame('meeting', $activity->old_values['event_type']);
        $this->assertSame('briefing', $activity->new_values['event_type']);
    }

    public function test_calendar_event_list_does_not_expose_private_events_from_other_branches(): void
    {
        $branch = $this->createTestBranch('Bogor');
        $otherBranch = $this->createTestBranch('Depok');
        $division = $this->createTestDivision($branch, 'Operasional');
        $otherDivision = $this->createTestDivision($otherBranch, 'Operasional');
        $owner = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
        $outsider = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $otherBranch->id,
            'division_id' => $otherDivision->id,
        ]);
        $event = CalendarEvent::query()->create([
            'created_by' => $owner->id,
            'owner_id' => $owner->id,
            'branch_id' => $branch->id,
            'source' => 'manual',
            'visibility' => 'private',
            'title' => 'Agenda rahasia',
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHour(),
            'timezone' => 'Asia/Jakarta',
        ]);
        $event->participants()->attach($owner);
        $date = now()->addDay()->format('Y-m-d');

        $this->actingAs($outsider)
            ->getJson(route('schedule.events.index', ['start' => $date, 'end' => $date]))
            ->assertOk()
            ->assertJsonMissing(['title' => 'Agenda rahasia']);
    }

    public function test_task_event_cannot_be_deleted_through_the_calendar(): void
    {
        $branch = $this->createTestBranch('Majalengka');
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
        $event = $this->createTaskEvent($admin, $staff, $branch->id, $division->id);

        $this->actingAs($admin)
            ->deleteJson(route('schedule.events.destroy', $event))
            ->assertForbidden();

        $this->assertDatabaseHas('calendar_events', [
            'id' => $event->id,
            'cancelled_at' => null,
        ]);
    }

    public function test_task_assignment_deadline_updates_its_all_day_event_without_deleting_the_task(): void
    {
        $branch = $this->createTestBranch('Cianjur');
        $division = $this->createTestDivision($branch, 'Operasional');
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
            'title' => 'Audit persediaan',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'assignee_id' => $staff->id,
            'created_by' => $admin->id,
            'due_at' => Carbon::parse('2026-12-15 00:00:00'),
            'priority' => 'low',
            'status' => 'todo',
        ]);
        $assignment = TaskAssignee::query()->create([
            'task_id' => $task->id,
            'user_id' => $staff->id,
            'task_status_id' => $status->id,
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'deadline_at' => Carbon::parse('2026-12-15 00:00:00'),
            'lifecycle_status' => 'active',
        ]);
        $event = CalendarEvent::query()->where('task_assignee_id', $assignment->id)->firstOrFail();

        $this->assertTrue($event->is_all_day);
        $this->assertSame('2026-12-15', $event->start_date?->toDateString());
        $this->assertSame('2026-12-15', $event->end_date?->toDateString());
        $this->actingAs($admin)
            ->getJson(route('schedule.events.index', [
                'start' => $event->start_date->toDateString(),
                'end' => $event->end_date->toDateString(),
            ]))
            ->assertOk()
            ->assertJsonPath('data.0.task_id', $task->id);

        $newDeadline = Carbon::parse('2026-12-16 15:00:00');
        $workflow = app(TaskAssignmentWorkflowService::class);
        $workflow->updateDeadline($assignment, $newDeadline, $admin);
        $event->refresh();

        $this->assertFalse($event->is_all_day);
        $this->assertSame($newDeadline->copy()->subMinutes(30)->toDateTimeString(), $event->starts_at?->toDateTimeString());
        $this->assertSame($newDeadline->toDateTimeString(), $event->ends_at?->toDateTimeString());

        $workflow->cancel($assignment, 'Assignment tidak lagi diperlukan.', $admin);
        $event->refresh();

        $this->assertNotNull($event->cancelled_at);
        $this->assertModelExists($task);
    }

    private function createTaskEvent(User $creator, User $assignee, int $branchId, int $divisionId): CalendarEvent
    {
        $status = TaskStatus::query()->where('progress', 'todo')->firstOrFail();
        $task = Task::query()->create([
            'title' => 'Tugas kalender',
            'branch_id' => $branchId,
            'division_id' => $divisionId,
            'assignee_id' => $assignee->id,
            'created_by' => $creator->id,
            'due_at' => now()->addDay(),
            'priority' => 'low',
            'status' => 'todo',
        ]);
        $assignment = TaskAssignee::query()->create([
            'task_id' => $task->id,
            'user_id' => $assignee->id,
            'task_status_id' => $status->id,
            'branch_id' => $branchId,
            'division_id' => $divisionId,
            'deadline_at' => now()->addDay(),
            'lifecycle_status' => 'active',
        ]);
        $generatedEvent = CalendarEvent::query()
            ->where('task_assignee_id', $assignment->id)
            ->first();
        if ($generatedEvent !== null) {
            return $generatedEvent;
        }

        $event = CalendarEvent::query()->create([
            'created_by' => $creator->id,
            'owner_id' => $assignee->id,
            'task_assignee_id' => $assignment->id,
            'branch_id' => $branchId,
            'source' => 'task',
            'visibility' => 'shared',
            'title' => $task->title,
            'starts_at' => now()->addDay()->subMinutes(30),
            'ends_at' => now()->addDay(),
            'timezone' => 'Asia/Jakarta',
        ]);
        $event->participants()->attach($assignee);

        return $event;
    }
}
