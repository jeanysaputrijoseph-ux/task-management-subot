<?php

namespace Tests\Feature;

use App\Jobs\SyncCalendarEvent;
use App\Models\CalendarConnection;
use App\Models\CalendarEvent;
use App\Models\CalendarEventSync;
use App\Models\User;
use App\Services\GoogleCalendarSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class CalendarSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_revoked_google_refresh_token_marks_the_connection_for_reconnection(): void
    {
        $user = User::factory()->create(['role' => 'super_admin']);
        $connection = CalendarConnection::query()->create([
            'user_id' => $user->id,
            'google_id' => 'google-account-revoked',
            'email' => 'revoked@example.com',
            'access_token' => 'expired-access-token',
            'refresh_token' => 'revoked-refresh-token',
            'expires_at' => now()->subMinute(),
        ]);
        $event = CalendarEvent::query()->create([
            'created_by' => $user->id,
            'owner_id' => $user->id,
            'source' => 'manual',
            'visibility' => 'private',
            'title' => 'Jadwal dengan token dicabut',
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHour(),
            'timezone' => 'Asia/Jakarta',
        ]);
        $event->participants()->attach($user);
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'error' => 'invalid_grant',
                'error_description' => 'Token has been expired or revoked.',
            ], 400),
        ]);

        try {
            app(GoogleCalendarSyncService::class)->syncEvent($event->id, $user->id);
            $this->fail('Sinkronisasi harus gagal ketika refresh token telah dicabut.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Koneksi Google Calendar perlu dihubungkan kembali.',
                $exception->getMessage(),
            );
        }

        $this->assertSame(
            'Koneksi Google Calendar perlu dihubungkan kembali.',
            $connection->fresh()->last_sync_error,
        );
    }

    public function test_creating_a_schedule_for_a_connected_user_syncs_it_to_google_calendar(): void
    {
        $user = User::factory()->create(['role' => 'super_admin']);
        CalendarConnection::query()->create([
            'user_id' => $user->id,
            'google_id' => 'google-account-47',
            'email' => 'connected@example.com',
            'access_token' => 'access-token',
            'refresh_token' => 'refresh-token',
            'expires_at' => now()->addHour(),
        ]);
        $startsAt = now()->addDay()->setTime(14, 30);
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/calendar/v3/calendars/primary/events*' => function (Request $request) {
                if ($request->method() === 'GET') {
                    return Http::response(['error' => ['message' => 'Not found']], 404);
                }

                if ($request->method() === 'POST') {
                    return Http::response([
                        'id' => $request->data()['id'],
                        'etag' => '"etag-stable"',
                        'updated' => now()->toIso8601String(),
                    ]);
                }

                return Http::response([], 405);
            },
        ]);
        Queue::fake([SyncCalendarEvent::class]);

        $response = $this->actingAs($user)->postJson(route('schedule.events.store'), [
            'title' => 'Jadwal terhubung Google',
            'event_type' => 'meeting',
            'visibility' => 'private',
            'is_all_day' => false,
            'starts_at' => $startsAt->format('Y-m-d\TH:i'),
            'ends_at' => $startsAt->copy()->addHour()->format('Y-m-d\TH:i'),
            'timezone' => 'Asia/Jakarta',
        ]);

        $response->assertCreated()
            ->assertJsonPath('event.sync_status', 'pending');

        $event = CalendarEvent::query()->where('title', 'Jadwal terhubung Google')->firstOrFail();
        $this->assertModelExists($event);
        Queue::assertPushed(SyncCalendarEvent::class, fn (SyncCalendarEvent $job): bool => $job->eventId === $event->id
            && $job->userId === $user->id);

        (new SyncCalendarEvent((int) $event->id, (int) $user->id))->handle(app(GoogleCalendarSyncService::class));

        $this->assertDatabaseHas('calendar_event_syncs', [
            'calendar_event_id' => $event->id,
            'user_id' => $user->id,
            'sync_status' => 'synced',
        ]);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://www.googleapis.com/calendar/v3/calendars/primary/events'
            && $request->data()['summary'] === 'Jadwal terhubung Google'
            && $request->data()['extendedProperties']['private']['sukarobot_event_type'] === 'meeting');
    }

    public function test_shared_schedule_is_synced_to_each_connected_participant(): void
    {
        $branch = $this->createTestBranch('Pangandaran');
        $otherBranch = $this->createTestBranch('Garut');
        $division = $this->createTestDivision($branch, 'Operasional');
        $otherDivision = $this->createTestDivision($otherBranch, 'Operasional');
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
        $otherBranchStaff = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $otherBranch->id,
            'division_id' => $otherDivision->id,
        ]);
        foreach ([$admin, $staff, $otherBranchStaff] as $user) {
            CalendarConnection::query()->create([
                'user_id' => $user->id,
                'google_id' => 'google-account-'.$user->id,
                'email' => 'user-'.$user->id.'@example.com',
                'access_token' => 'access-token-'.$user->id,
                'refresh_token' => 'refresh-token-'.$user->id,
                'expires_at' => now()->addHour(),
            ]);
        }
        $postedEvents = [];
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/calendar/v3/calendars/primary/events*' => function (Request $request) use (&$postedEvents) {
                if ($request->method() === 'GET') {
                    return Http::response(['error' => ['message' => 'Not found']], 404);
                }

                if ($request->method() === 'POST') {
                    $postedEvents[] = $request->data();

                    return Http::response([
                        'id' => $request->data()['id'],
                        'etag' => '"etag-shared"',
                        'updated' => now()->toIso8601String(),
                    ]);
                }

                return Http::response([], 405);
            },
        ]);
        Queue::fake([SyncCalendarEvent::class]);
        $startsAt = now()->addDay()->setTime(11, 0);

        $response = $this->actingAs($admin)->postJson(route('schedule.events.store'), [
            'title' => 'Briefing semua peserta',
            'event_type' => 'briefing',
            'is_all_day' => false,
            'starts_at' => $startsAt->format('Y-m-d\TH:i'),
            'ends_at' => $startsAt->copy()->addHour()->format('Y-m-d\TH:i'),
            'timezone' => 'Asia/Jakarta',
            'participant_ids' => [$staff->id, $otherBranchStaff->id],
        ])->assertCreated()
            ->assertJsonPath('event.visibility', 'shared');

        $eventId = (int) $response->json('event.id');
        foreach ([$admin, $staff, $otherBranchStaff] as $user) {
            Queue::assertPushed(SyncCalendarEvent::class, fn (SyncCalendarEvent $job): bool => $job->eventId === $eventId
                && $job->userId === $user->id);
            (new SyncCalendarEvent($eventId, (int) $user->id))->handle(app(GoogleCalendarSyncService::class));
            $this->assertDatabaseHas('calendar_event_syncs', [
                'calendar_event_id' => $eventId,
                'user_id' => $user->id,
                'sync_status' => 'synced',
            ]);
        }

        $this->assertCount(3, $postedEvents);
        $this->assertSame(
            ['briefing', 'briefing', 'briefing'],
            array_map(
                static fn (array $event): string => $event['extendedProperties']['private']['sukarobot_event_type'],
                $postedEvents,
            ),
        );
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->data()['summary'] === 'Briefing semua peserta'
            && $request->data()['extendedProperties']['private']['sukarobot_event_type'] === 'briefing');
    }

    public function test_repeated_sync_uses_one_google_event_and_persists_its_mapping(): void
    {
        $user = User::factory()->create(['role' => 'super_admin']);
        CalendarConnection::query()->create([
            'user_id' => $user->id,
            'google_id' => 'google-account-42',
            'email' => 'calendar@example.com',
            'access_token' => 'access-token',
            'refresh_token' => 'refresh-token',
            'expires_at' => now()->addHour(),
        ]);
        $event = CalendarEvent::query()->create([
            'created_by' => $user->id,
            'owner_id' => $user->id,
            'source' => 'manual',
            'visibility' => 'private',
            'title' => 'Rapat Dewan',
            'description' => 'Agenda kuartal',
            'meeting_url' => 'https://meet.google.com/abc-defg-hij',
            'reminder_minutes' => 10,
            'starts_at' => now()->addDay()->setTime(14, 30),
            'ends_at' => now()->addDay()->setTime(15, 30),
            'timezone' => 'Asia/Jakarta',
        ]);
        $event->participants()->attach($user);
        $insertCount = 0;
        $patchCount = 0;
        $storedGoogleEvent = null;
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/calendar/v3/calendars/primary/events*' => function (Request $request) use (&$insertCount, &$patchCount, &$storedGoogleEvent) {
                if ($request->method() === 'GET') {
                    if ($storedGoogleEvent === null) {
                        return Http::response(['error' => ['message' => 'Not found']], 404);
                    }

                    $path = parse_url($request->url(), PHP_URL_PATH);

                    return Http::response(array_merge($storedGoogleEvent ?? [], [
                        'id' => basename((string) $path),
                        'etag' => '"etag-stable"',
                        'updated' => now()->toIso8601String(),
                    ]));
                }

                if ($request->method() === 'POST') {
                    $insertCount++;
                    $storedGoogleEvent = $request->data();

                    return Http::response([
                        'id' => $request->data()['id'],
                        'etag' => '"etag-stable"',
                        'updated' => now()->toIso8601String(),
                    ]);
                }

                if ($request->method() === 'PATCH') {
                    $patchCount++;

                    return Http::response([
                        'id' => 'stable-calendar-event',
                        'etag' => '"etag-stable"',
                        'updated' => now()->toIso8601String(),
                    ]);
                }

                return Http::response([], 405);
            },
        ]);
        $job = new SyncCalendarEvent($event->id, $user->id);

        $job->handle(app(GoogleCalendarSyncService::class));
        $job->handle(app(GoogleCalendarSyncService::class));

        $this->assertSame(1, $insertCount);
        $this->assertSame(0, $patchCount);
        $this->assertSame(1, CalendarEventSync::query()->where('calendar_event_id', $event->id)->where('user_id', $user->id)->count());
        $this->assertSame('synced', CalendarEventSync::query()->where('calendar_event_id', $event->id)->value('sync_status'));
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://www.googleapis.com/calendar/v3/calendars/primary/events');
    }

    public function test_local_event_type_metadata_is_patched_even_when_timestamps_match_the_last_sync(): void
    {
        $user = User::factory()->create(['role' => 'super_admin']);
        $connection = CalendarConnection::query()->create([
            'user_id' => $user->id,
            'google_id' => 'google-account-48',
            'email' => 'type-change@example.com',
            'access_token' => 'access-token',
            'refresh_token' => 'refresh-token',
            'expires_at' => now()->addHour(),
        ]);
        $startsAt = now()->addDay()->setTime(14, 30);
        $event = CalendarEvent::query()->create([
            'created_by' => $user->id,
            'owner_id' => $user->id,
            'source' => 'manual',
            'event_type' => 'meeting',
            'visibility' => 'private',
            'title' => 'Jenis acara berubah',
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addHour(),
            'timezone' => 'Asia/Jakarta',
        ]);
        $event->participants()->attach($user);
        CalendarEventSync::query()->create([
            'calendar_event_id' => $event->id,
            'user_id' => $user->id,
            'google_event_id' => 'event-type-change',
            'google_event_key' => hash('sha256', 'event-type-change'),
            'etag' => '"same-etag"',
            'sync_status' => 'synced',
            'last_synced_at' => $event->updated_at,
        ]);
        $patches = [];
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/calendar/v3/calendars/primary/events*' => function (Request $request) use (&$patches, $startsAt) {
                if ($request->method() === 'GET') {
                    return Http::response([
                        'id' => 'event-type-change',
                        'etag' => '"same-etag"',
                        'updated' => now()->toIso8601String(),
                        'summary' => 'Jenis acara berubah',
                        'description' => null,
                        'location' => null,
                        'start' => ['dateTime' => $startsAt->toIso8601String(), 'timeZone' => 'Asia/Jakarta'],
                        'end' => ['dateTime' => $startsAt->copy()->addHour()->toIso8601String(), 'timeZone' => 'Asia/Jakarta'],
                        'visibility' => 'private',
                        'reminders' => ['useDefault' => true],
                        'extendedProperties' => ['private' => ['sukarobot_event_type' => 'agenda']],
                    ]);
                }

                if ($request->method() === 'PATCH') {
                    $patches[] = $request->data();

                    return Http::response(['id' => 'event-type-change', 'etag' => '"new-etag"']);
                }

                return Http::response([], 405);
            },
        ]);

        (new SyncCalendarEvent((int) $event->id, (int) $user->id))->handle(app(GoogleCalendarSyncService::class));

        $this->assertCount(1, $patches);
        $this->assertSame('meeting', $patches[0]['extendedProperties']['private']['sukarobot_event_type']);
        $this->assertSame('synced', $event->syncs()->where('user_id', $user->id)->value('sync_status'));
    }

    public function test_google_all_day_events_are_imported_once_with_an_incremental_sync_token(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        $connection = CalendarConnection::query()->create([
            'user_id' => $user->id,
            'google_id' => 'google-account-43',
            'email' => 'staff@example.com',
            'access_token' => 'access-token',
            'refresh_token' => 'refresh-token',
            'expires_at' => now()->addHour(),
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/calendar/v3/calendars/primary/events*' => function (Request $request) {
                if (str_contains($request->url(), 'syncToken=')) {
                    return Http::response([
                        'items' => [],
                        'nextSyncToken' => 'sync-token-2',
                    ]);
                }

                return Http::response([
                    'items' => [[
                        'id' => 'external-event-1',
                        'etag' => '"etag-1"',
                        'updated' => now()->toIso8601String(),
                        'status' => 'confirmed',
                        'summary' => 'Pelatihan cabang',
                        'description' => 'Materi internal',
                        'start' => ['date' => '2026-12-01'],
                        'end' => ['date' => '2026-12-02'],
                        'reminders' => ['useDefault' => false, 'overrides' => [['method' => 'popup', 'minutes' => 30]]],
                    ]],
                    'nextSyncToken' => 'sync-token-1',
                ]);
            },
        ]);

        $service = app(GoogleCalendarSyncService::class);
        $service->syncAccount($connection);
        $service->syncAccount($connection->fresh());

        $event = CalendarEvent::query()->where('source', 'google')->where('title', 'Pelatihan cabang')->firstOrFail();
        $this->assertModelExists($event);
        $this->assertTrue($event->is_all_day);
        $this->assertSame('2026-12-01', $event->start_date?->format('Y-m-d'));
        $this->assertSame('2026-12-01', $event->end_date?->format('Y-m-d'));
        $this->assertSame(30, $event->reminder_minutes);
        $this->assertSame('sync-token-2', $connection->fresh()->sync_token);
        $this->assertSame(1, CalendarEventSync::query()->where('user_id', $user->id)->count());
        $this->assertSame(1, CalendarEvent::query()->where('source', 'google')->where('title', 'Pelatihan cabang')->count());
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'syncToken=sync-token-1'));
    }

    public function test_google_changes_to_an_owned_event_update_the_sukarobot_event(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        $connection = CalendarConnection::query()->create([
            'user_id' => $user->id,
            'google_id' => 'google-account-44',
            'email' => 'editor@example.com',
            'access_token' => 'access-token',
            'refresh_token' => 'refresh-token',
            'expires_at' => now()->addHour(),
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/calendar/v3/calendars/primary/events*' => function (Request $request) {
                if (str_contains($request->url(), 'syncToken=sync-token-1')) {
                    return Http::response([
                        'items' => [[
                            'id' => 'google-owned-event',
                            'etag' => '"etag-2"',
                            'updated' => now()->addMinute()->toIso8601String(),
                            'status' => 'confirmed',
                            'summary' => 'Agenda diperbarui',
                            'description' => 'Catatan dari Google',
                            'location' => 'https://meet.google.com/xyz-abcd-efg',
                            'start' => ['dateTime' => '2026-12-02T10:00:00+07:00', 'timeZone' => 'Asia/Jakarta'],
                            'end' => ['dateTime' => '2026-12-02T11:00:00+07:00', 'timeZone' => 'Asia/Jakarta'],
                            'reminders' => ['useDefault' => false, 'overrides' => [['method' => 'popup', 'minutes' => 20]]],
                        ]],
                        'nextSyncToken' => 'sync-token-2',
                    ]);
                }

                return Http::response([
                    'items' => [[
                        'id' => 'google-owned-event',
                        'etag' => '"etag-1"',
                        'updated' => now()->subMinute()->toIso8601String(),
                        'status' => 'confirmed',
                        'summary' => 'Agenda awal',
                        'description' => 'Catatan awal',
                        'location' => 'https://meet.google.com/xyz-abcd-efg',
                        'start' => ['dateTime' => '2026-12-02T09:00:00+07:00', 'timeZone' => 'Asia/Jakarta'],
                        'end' => ['dateTime' => '2026-12-02T10:00:00+07:00', 'timeZone' => 'Asia/Jakarta'],
                        'reminders' => ['useDefault' => false, 'overrides' => [['method' => 'popup', 'minutes' => 10]]],
                    ]],
                    'nextSyncToken' => 'sync-token-1',
                ]);
            },
        ]);

        $sync = app(GoogleCalendarSyncService::class);
        $sync->syncAccount($connection);
        $sync->syncAccount($connection->fresh());

        $event = CalendarEvent::query()->where('source', 'google')->where('title', 'Agenda diperbarui')->firstOrFail();
        $this->assertSame('Catatan dari Google', $event->description);
        $this->assertSame('2026-12-02 10:00:00', $event->starts_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-02 11:00:00', $event->ends_at?->format('Y-m-d H:i:s'));
        $this->assertSame(20, $event->reminder_minutes);
        $this->assertSame('https://meet.google.com/xyz-abcd-efg', $event->meeting_url);
        $this->assertSame('sync-token-2', $connection->fresh()->sync_token);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'calendar.google_event_updated',
            'object_type' => 'calendar_event',
            'object_id' => $event->id,
        ]);
    }

    public function test_local_edit_is_queued_when_google_returns_the_same_etag(): void
    {
        $user = User::factory()->create(['role' => 'super_admin']);
        $connection = CalendarConnection::query()->create([
            'user_id' => $user->id,
            'google_id' => 'google-account-46',
            'email' => 'local-editor@example.com',
            'access_token' => 'access-token',
            'refresh_token' => 'refresh-token',
            'expires_at' => now()->addHour(),
            'sync_token' => 'sync-token-old',
        ]);
        $start = now()->addDay()->setTime(10, 0);
        $event = CalendarEvent::query()->create([
            'created_by' => $user->id,
            'owner_id' => $user->id,
            'source' => 'manual',
            'visibility' => 'private',
            'title' => 'Perubahan lokal',
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHour(),
            'timezone' => 'Asia/Jakarta',
        ]);
        $event->participants()->attach($user);
        CalendarEventSync::query()->create([
            'calendar_event_id' => $event->id,
            'user_id' => $user->id,
            'google_event_id' => 'local-edit-event',
            'google_event_key' => hash('sha256', 'local-edit-event'),
            'etag' => '"etag-unchanged"',
            'sync_status' => 'synced',
            'last_synced_at' => now()->subHour(),
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::response([
                'items' => [[
                    'id' => 'local-edit-event',
                    'etag' => '"etag-unchanged"',
                    'updated' => now()->toIso8601String(),
                    'status' => 'confirmed',
                    'summary' => 'Nilai lama di Google',
                    'start' => ['dateTime' => $start->toIso8601String(), 'timeZone' => 'Asia/Jakarta'],
                    'end' => ['dateTime' => $start->copy()->addHour()->toIso8601String(), 'timeZone' => 'Asia/Jakarta'],
                    'visibility' => 'private',
                    'reminders' => ['useDefault' => true],
                ]],
                'nextSyncToken' => 'sync-token-new',
            ]),
        ]);
        Queue::fake([SyncCalendarEvent::class]);

        app(GoogleCalendarSyncService::class)->syncAccount($connection);

        Queue::assertPushed(SyncCalendarEvent::class, fn (SyncCalendarEvent $job): bool => $job->eventId === $event->id
            && $job->userId === $user->id);
        $this->assertSame('Perubahan lokal', $event->fresh()->title);
    }

    public function test_google_changes_by_an_unauthorized_participant_are_rejected_and_restored(): void
    {
        $branch = $this->createTestBranch('Sukabumi');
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
        $connection = CalendarConnection::query()->create([
            'user_id' => $staff->id,
            'google_id' => 'google-account-45',
            'email' => 'participant@example.com',
            'access_token' => 'access-token',
            'refresh_token' => 'refresh-token',
            'expires_at' => now()->addHour(),
            'sync_token' => 'sync-token-old',
        ]);
        $start = now()->addDay()->setTime(10, 0);
        $event = CalendarEvent::query()->create([
            'created_by' => $admin->id,
            'owner_id' => $admin->id,
            'branch_id' => $branch->id,
            'source' => 'manual',
            'visibility' => 'shared',
            'title' => 'Agenda cabang',
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHour(),
            'timezone' => 'Asia/Jakarta',
        ]);
        $event->participants()->sync([$admin->id, $staff->id]);
        $event->forceFill(['updated_at' => now()->subHours(2)])->saveQuietly();
        CalendarEventSync::query()->create([
            'calendar_event_id' => $event->id,
            'user_id' => $staff->id,
            'google_event_id' => 'shared-google-event',
            'google_event_key' => hash('sha256', 'shared-google-event'),
            'etag' => '"etag-old"',
            'sync_status' => 'synced',
            'last_synced_at' => now()->subHour(),
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/calendar/v3/calendars/primary/events*' => function (Request $request) use ($start) {
                if ($request->method() === 'GET' && str_contains($request->url(), 'syncToken=sync-token-old')) {
                    return Http::response([
                        'items' => [[
                            'id' => 'shared-google-event',
                            'etag' => '"etag-new"',
                            'updated' => now()->toIso8601String(),
                            'status' => 'confirmed',
                            'summary' => 'Perubahan tidak berizin',
                            'start' => ['dateTime' => $start->toIso8601String(), 'timeZone' => 'Asia/Jakarta'],
                            'end' => ['dateTime' => $start->copy()->addHour()->toIso8601String(), 'timeZone' => 'Asia/Jakarta'],
                            'reminders' => ['useDefault' => true],
                        ]],
                        'nextSyncToken' => 'sync-token-new',
                    ]);
                }

                if ($request->method() === 'GET') {
                    return Http::response([
                        'id' => 'shared-google-event',
                        'etag' => '"etag-new"',
                        'updated' => now()->toIso8601String(),
                        'status' => 'confirmed',
                        'summary' => 'Perubahan tidak berizin',
                        'start' => ['dateTime' => $start->toIso8601String(), 'timeZone' => 'Asia/Jakarta'],
                        'end' => ['dateTime' => $start->copy()->addHour()->toIso8601String(), 'timeZone' => 'Asia/Jakarta'],
                        'reminders' => ['useDefault' => true],
                    ]);
                }

                if ($request->method() === 'PATCH') {
                    return Http::response([
                        'id' => 'shared-google-event',
                        'etag' => '"etag-restored"',
                        'updated' => now()->addSecond()->toIso8601String(),
                        'status' => 'confirmed',
                        'summary' => $request->data()['summary'],
                        'description' => $request->data()['description'],
                        'location' => $request->data()['location'],
                        'visibility' => $request->data()['visibility'],
                        'start' => $request->data()['start'],
                        'end' => $request->data()['end'],
                        'reminders' => $request->data()['reminders'],
                    ]);
                }

                return Http::response([], 405);
            },
        ]);
        Queue::fake([SyncCalendarEvent::class]);

        $sync = app(GoogleCalendarSyncService::class);
        $sync->syncAccount($connection);
        Queue::assertPushed(SyncCalendarEvent::class, fn (SyncCalendarEvent $job): bool => $job->eventId === $event->id
            && $job->userId === $staff->id);

        (new SyncCalendarEvent($event->id, $staff->id))->handle($sync);

        $this->assertSame('Agenda cabang', $event->fresh()->title);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $staff->id,
            'action' => 'calendar_event.google_change_rejected',
            'result' => 'denied',
            'object_type' => 'calendar_event',
            'object_id' => $event->id,
        ]);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'PATCH'
            && $request->data()['summary'] === 'Agenda cabang'
            && ! array_key_exists('id', $request->data()));
    }

    public function test_webhook_channel_is_renewed_before_expiration_and_the_old_channel_is_stopped(): void
    {
        $this->travelTo(now());
        config(['services.google_calendar.webhook_uri' => 'https://app.example.test/schedule/google/webhook']);
        $user = User::factory()->create(['role' => 'staff']);
        $connection = CalendarConnection::query()->create([
            'user_id' => $user->id,
            'google_id' => 'google-account-renewal',
            'email' => 'renewal@example.com',
            'access_token' => 'active-access-token',
            'refresh_token' => 'active-refresh-token',
            'expires_at' => now()->addHour(),
        ]);
        $oldChannel = $connection->watchChannels()->create([
            'channel_id' => 'old-channel',
            'channel_token_hash' => hash('sha256', 'old-token'),
            'resource_id' => 'old-resource',
            'status' => 'active',
            'expires_at' => now()->addHours(12),
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/calendar/v3/calendars/primary/events/watch' => function (Request $request) {
                return Http::response([
                    'id' => $request->data()['id'],
                    'resourceId' => 'new-resource',
                    'expiration' => now()->addDays(6)->getTimestamp() * 1000,
                ]);
            },
            'https://www.googleapis.com/calendar/v3/channels/stop' => Http::response([], 200),
        ]);

        app(GoogleCalendarSyncService::class)->ensureWatchChannel($connection);

        $this->assertDatabaseMissing('google_calendar_watch_channels', ['id' => $oldChannel->id]);
        $this->assertDatabaseHas('google_calendar_watch_channels', [
            'calendar_connection_id' => $connection->id,
            'resource_id' => 'new-resource',
            'status' => 'active',
        ]);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://www.googleapis.com/calendar/v3/calendars/primary/events/watch'
            && $request->data()['address'] === 'https://app.example.test/schedule/google/webhook');
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://www.googleapis.com/calendar/v3/channels/stop'
            && $request->data()['id'] === 'old-channel'
            && $request->data()['resourceId'] === 'old-resource');
    }

    public function test_google_change_wins_when_its_timestamp_is_newer_than_the_local_change(): void
    {
        $this->travelTo(now()->setTime(8, 0));
        $user = User::factory()->create(['role' => 'super_admin']);
        $connection = CalendarConnection::query()->create([
            'user_id' => $user->id,
            'google_id' => 'google-account-timestamp',
            'email' => 'timestamp@example.com',
            'access_token' => 'active-access-token',
            'expires_at' => now()->addHour(),
        ]);
        $start = now()->addDay();
        $event = CalendarEvent::query()->create([
            'created_by' => $user->id,
            'owner_id' => $user->id,
            'source' => 'manual',
            'event_type' => 'meeting',
            'visibility' => 'private',
            'title' => 'Judul lokal yang lebih lama',
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHour(),
            'timezone' => 'Asia/Jakarta',
        ]);
        $event->participants()->attach($user);
        $event->forceFill(['updated_at' => now()->subMinute()])->saveQuietly();
        CalendarEventSync::query()->create([
            'calendar_event_id' => $event->id,
            'user_id' => $user->id,
            'google_event_id' => 'timestamp-google-event',
            'google_event_key' => hash('sha256', 'timestamp-google-event'),
            'etag' => '"etag-old"',
            'google_updated_at' => now()->subHour(),
            'last_synced_at' => now()->subHour(),
            'sync_status' => 'synced',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/calendar/v3/calendars/primary/events/timestamp-google-event' => Http::response([
                'id' => 'timestamp-google-event',
                'etag' => '"etag-new"',
                'updated' => now()->toIso8601String(),
                'status' => 'confirmed',
                'summary' => 'Judul Google yang lebih baru',
                'start' => ['dateTime' => $start->toIso8601String(), 'timeZone' => 'Asia/Jakarta'],
                'end' => ['dateTime' => $start->copy()->addHour()->toIso8601String(), 'timeZone' => 'Asia/Jakarta'],
                'visibility' => 'private',
                'extendedProperties' => ['private' => ['sukarobot_event_type' => 'meeting']],
                'reminders' => ['useDefault' => true],
            ]),
        ]);

        app(GoogleCalendarSyncService::class)->syncEvent((int) $event->id, (int) $user->id);

        $this->assertSame('Judul Google yang lebih baru', $event->fresh()->title);
        $this->assertDatabaseHas('calendar_event_syncs', [
            'calendar_event_id' => $event->id,
            'sync_status' => 'synced',
        ]);
    }

    public function test_google_change_without_a_comparable_timestamp_is_logged_without_overwriting_local_data(): void
    {
        $this->travelTo(now()->setTime(8, 0));
        $user = User::factory()->create(['role' => 'super_admin']);
        CalendarConnection::query()->create([
            'user_id' => $user->id,
            'google_id' => 'google-account-conflict',
            'email' => 'conflict@example.com',
            'access_token' => 'active-access-token',
            'expires_at' => now()->addHour(),
        ]);
        $start = now()->addDay();
        $event = CalendarEvent::query()->create([
            'created_by' => $user->id,
            'owner_id' => $user->id,
            'source' => 'manual',
            'event_type' => 'meeting',
            'visibility' => 'private',
            'title' => 'Judul lokal harus dipertahankan',
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHour(),
            'timezone' => 'Asia/Jakarta',
        ]);
        $event->participants()->attach($user);
        $event->forceFill(['updated_at' => now()->subMinute()])->saveQuietly();
        CalendarEventSync::query()->create([
            'calendar_event_id' => $event->id,
            'user_id' => $user->id,
            'google_event_id' => 'conflict-google-event',
            'google_event_key' => hash('sha256', 'conflict-google-event'),
            'etag' => '"etag-old"',
            'last_synced_at' => now()->subHour(),
            'sync_status' => 'synced',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/calendar/v3/calendars/primary/events/conflict-google-event' => Http::response([
                'id' => 'conflict-google-event',
                'etag' => '"etag-new"',
                'status' => 'confirmed',
                'summary' => 'Perubahan Google tanpa timestamp',
                'start' => ['dateTime' => $start->toIso8601String(), 'timeZone' => 'Asia/Jakarta'],
                'end' => ['dateTime' => $start->copy()->addHour()->toIso8601String(), 'timeZone' => 'Asia/Jakarta'],
                'visibility' => 'private',
                'extendedProperties' => ['private' => ['sukarobot_event_type' => 'meeting']],
                'reminders' => ['useDefault' => true],
            ]),
        ]);

        app(GoogleCalendarSyncService::class)->syncEvent((int) $event->id, (int) $user->id);

        $this->assertSame('Judul lokal harus dipertahankan', $event->fresh()->title);
        $this->assertDatabaseHas('calendar_event_syncs', [
            'calendar_event_id' => $event->id,
            'sync_status' => 'conflict',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'calendar_event.sync_conflict',
            'object_id' => $event->id,
            'result' => 'conflict',
        ]);
    }
}
