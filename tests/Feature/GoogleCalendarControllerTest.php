<?php

namespace Tests\Feature;

use App\Jobs\EnsureGoogleCalendarWatchChannel;
use App\Jobs\SyncGoogleCalendarAccount;
use App\Models\CalendarConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class GoogleCalendarControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_oauth_callback_connects_the_authenticated_users_google_account(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        config([
            'services.google_calendar.client_id' => 'client-id',
            'services.google_calendar.client_secret' => 'client-secret',
            'services.google_calendar.redirect_uri' => route('schedule.google.callback'),
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'test-access-token',
                'refresh_token' => 'test-refresh-token',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ]),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'google-account-42',
                'email' => 'calendar@example.com',
                'email_verified' => true,
            ]),
        ]);
        Queue::fake([SyncGoogleCalendarAccount::class, EnsureGoogleCalendarWatchChannel::class]);

        $connectResponse = $this->actingAs($user)->get(route('schedule.google.connect', ['return_to' => 'settings']));
        $connectResponse->assertRedirect();
        $state = session()->get('google_calendar_oauth_state');
        $this->assertIsString($state);
        $tabId = explode('.', $state, 2)[0];
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{32}\z/', $tabId);

        $this->withSession([
            'google_calendar_oauth_state' => $state,
            'google_calendar_oauth_user_id' => $user->id,
            'google_calendar_oauth_return_route' => 'settings.index',
        ])->get(route('schedule.google.callback', ['state' => $state, 'code' => 'authorization-code']))
            ->assertRedirect(route('settings.index', ['tab_id' => $tabId]));

        $connection = CalendarConnection::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame('calendar@example.com', $connection->email);
        $this->assertSame('test-access-token', $connection->access_token);
        $this->assertSame('test-refresh-token', $connection->refresh_token);
        $this->assertStringNotContainsString('test-access-token', json_encode($connection->toArray()));
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'calendar.google_connected',
        ]);
        Queue::assertPushed(SyncGoogleCalendarAccount::class, fn (SyncGoogleCalendarAccount $job): bool => $job->userId === $user->id);
        Queue::assertPushed(EnsureGoogleCalendarWatchChannel::class, fn (EnsureGoogleCalendarWatchChannel $job): bool => $job->userId === $user->id
            && $job->forceRenew);
    }

    public function test_oauth_callback_rejects_a_state_mismatch_without_connecting_an_account(): void
    {
        $user = User::factory()->create(['role' => 'staff']);

        $this->actingAs($user)->withSession([
            'google_calendar_oauth_state' => 'expected-state',
            'google_calendar_oauth_user_id' => $user->id,
        ])->get(route('schedule.google.callback', [
            'state' => 'attacker-state',
            'code' => 'authorization-code',
        ]))->assertForbidden();

        $this->assertDatabaseMissing('calendar_connections', ['user_id' => $user->id]);
    }

    public function test_oauth_callback_returns_to_schedule_when_connection_starts_there(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        config([
            'services.google_calendar.client_id' => 'client-id',
            'services.google_calendar.client_secret' => 'client-secret',
            'services.google_calendar.redirect_uri' => route('schedule.google.callback'),
        ]);

        $this->actingAs($user)->get(route('schedule.google.connect'))
            ->assertRedirect();
        $state = session()->get('google_calendar_oauth_state');
        $this->assertIsString($state);
        $tabId = explode('.', $state, 2)[0];

        $this->withSession([
            'google_calendar_oauth_state' => $state,
            'google_calendar_oauth_user_id' => $user->id,
            'google_calendar_oauth_return_route' => 'schedule.index',
        ])->get(route('schedule.google.callback', ['state' => $state, 'error' => 'access_denied']))
            ->assertRedirect(route('schedule.index', ['tab_id' => $tabId]));
    }

    public function test_disconnect_from_settings_revokes_only_the_current_users_connection(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        $otherUser = User::factory()->create(['role' => 'staff']);
        $connection = CalendarConnection::query()->create([
            'user_id' => $user->id,
            'google_id' => 'google-account-owned',
            'email' => 'owned-calendar@example.com',
            'access_token' => 'owned-access-token',
            'refresh_token' => 'owned-refresh-token',
        ]);
        $channel = $connection->watchChannels()->create([
            'channel_id' => 'owned-channel',
            'channel_token_hash' => hash('sha256', 'owned-channel-token'),
            'resource_id' => 'owned-resource',
            'status' => 'active',
            'expires_at' => now()->addDays(2),
        ]);
        CalendarConnection::query()->create([
            'user_id' => $otherUser->id,
            'google_id' => 'google-account-other',
            'email' => 'other-calendar@example.com',
            'access_token' => 'other-access-token',
            'refresh_token' => 'other-refresh-token',
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/calendar/v3/channels/stop' => Http::response([], 200),
            'https://oauth2.googleapis.com/revoke' => Http::response([], 200),
        ]);

        $this->actingAs($user)
            ->delete(route('schedule.google.disconnect'))
            ->assertRedirect(route('settings.index'));

        $this->assertDatabaseMissing('calendar_connections', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('google_calendar_watch_channels', ['id' => $channel->id]);
        $this->assertDatabaseHas('calendar_connections', ['user_id' => $otherUser->id]);
        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === 'https://oauth2.googleapis.com/revoke'
            && $request['token'] === 'owned-refresh-token');
        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === 'https://www.googleapis.com/calendar/v3/channels/stop'
            && $request['id'] === 'owned-channel'
            && $request['resourceId'] === 'owned-resource');
    }

    public function test_sync_from_settings_queues_the_account_sync_and_returns_to_settings(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        CalendarConnection::query()->create([
            'user_id' => $user->id,
            'google_id' => 'google-account-owned',
            'email' => 'owned-calendar@example.com',
            'access_token' => 'owned-access-token',
            'refresh_token' => 'owned-refresh-token',
        ]);
        Queue::fake([SyncGoogleCalendarAccount::class]);

        $this->actingAs($user)
            ->post(route('schedule.google.sync'), ['return_to' => 'settings'])
            ->assertRedirect(route('settings.index'));

        Queue::assertPushed(SyncGoogleCalendarAccount::class, fn (SyncGoogleCalendarAccount $job): bool => $job->userId === $user->id);
    }

    public function test_webhook_ignores_initial_and_duplicate_messages_and_queues_changed_events_once(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        $connection = CalendarConnection::query()->create([
            'user_id' => $user->id,
            'google_id' => 'google-account-owned',
            'email' => 'owned-calendar@example.com',
            'access_token' => 'owned-access-token',
            'refresh_token' => 'owned-refresh-token',
        ]);
        $connection->watchChannels()->create([
            'channel_id' => 'channel-id-1',
            'channel_token_hash' => hash('sha256', 'valid-channel-token'),
            'resource_id' => 'resource-id-1',
            'status' => 'active',
            'expires_at' => now()->addDays(2),
        ]);
        Queue::fake([SyncGoogleCalendarAccount::class]);
        $headers = [
            'X-Goog-Channel-ID' => 'channel-id-1',
            'X-Goog-Channel-Token' => 'valid-channel-token',
            'X-Goog-Resource-ID' => 'resource-id-1',
            'X-Goog-Resource-State' => 'sync',
            'X-Goog-Message-Number' => '1',
        ];

        $this->postJson(route('schedule.google.webhook'), [], $headers)->assertNoContent();
        $headers['X-Goog-Resource-State'] = 'exists';
        $headers['X-Goog-Message-Number'] = '2';
        $this->postJson(route('schedule.google.webhook'), [], $headers)->assertNoContent();
        $this->postJson(route('schedule.google.webhook'), [], $headers)->assertNoContent();

        Queue::assertPushed(SyncGoogleCalendarAccount::class, 1);
        $this->assertDatabaseHas('google_calendar_watch_channels', [
            'channel_id' => 'channel-id-1',
            'last_message_number' => 2,
        ]);
    }

    public function test_webhook_rejects_an_invalid_channel_token(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        $connection = CalendarConnection::query()->create([
            'user_id' => $user->id,
            'google_id' => 'google-account-owned',
            'email' => 'owned-calendar@example.com',
            'access_token' => 'owned-access-token',
        ]);
        $connection->watchChannels()->create([
            'channel_id' => 'channel-id-2',
            'channel_token_hash' => hash('sha256', 'valid-channel-token'),
            'resource_id' => 'resource-id-2',
            'status' => 'active',
            'expires_at' => now()->addDays(2),
        ]);
        Queue::fake([SyncGoogleCalendarAccount::class]);

        $this->postJson(route('schedule.google.webhook'), [], [
            'X-Goog-Channel-ID' => 'channel-id-2',
            'X-Goog-Channel-Token' => 'invalid-token',
            'X-Goog-Resource-ID' => 'resource-id-2',
            'X-Goog-Resource-State' => 'exists',
            'X-Goog-Message-Number' => '1',
        ])->assertNotFound();

        Queue::assertNothingPushed();
        $this->assertDatabaseHas('google_calendar_watch_channels', [
            'channel_id' => 'channel-id-2',
            'last_message_number' => null,
        ]);
    }
}
