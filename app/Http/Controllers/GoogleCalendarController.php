<?php

namespace App\Http\Controllers;

use App\Jobs\EnsureGoogleCalendarWatchChannel;
use App\Jobs\SyncGoogleCalendarAccount;
use App\Models\ActivityLog;
use App\Models\CalendarConnection;
use App\Models\GoogleCalendarWatchChannel;
use App\Services\GoogleCalendarClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class GoogleCalendarController extends Controller
{
    public function connect(Request $request, GoogleCalendarClient $client): RedirectResponse
    {
        $returnRoute = $request->query('return_to') === 'settings' ? 'settings.index' : 'schedule.index';

        if (! $client->isConfigured()) {
            return redirect()->route($returnRoute)
                ->withErrors(['google_calendar' => 'Google Calendar belum dikonfigurasi untuk aplikasi ini.']);
        }

        $tabId = $request->attributes->get('tab_session_id');
        abort_unless(is_string($tabId), 400);

        $state = $tabId.'.'.bin2hex(random_bytes(32));
        $request->session()->put([
            'google_calendar_oauth_state' => $state,
            'google_calendar_oauth_user_id' => $request->user()->id,
            'google_calendar_oauth_return_route' => $returnRoute,
        ]);

        return redirect()->away($client->authorizationUrl($state));
    }

    public function callback(Request $request, GoogleCalendarClient $client): RedirectResponse
    {
        $expectedState = $request->session()->pull('google_calendar_oauth_state');
        $expectedUserId = $request->session()->pull('google_calendar_oauth_user_id');
        $returnRoute = $request->session()->pull('google_calendar_oauth_return_route', 'schedule.index');
        if (! in_array($returnRoute, ['schedule.index', 'settings.index'], true)) {
            $returnRoute = 'schedule.index';
        }
        $receivedState = $request->query('state');

        abort_unless(
            is_string($expectedState)
                && is_string($receivedState)
                && hash_equals($expectedState, $receivedState)
                && (int) $expectedUserId === (int) $request->user()->id,
            403,
        );

        if ($request->filled('error')) {
            return redirect()->route($returnRoute)
                ->withErrors(['google_calendar' => 'Google Calendar tidak memberikan izin akses.']);
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'max:2048'],
        ]);

        try {
            $tokens = $client->exchangeCode($data['code']);
            $profile = $client->userInfo($tokens['access_token']);
            if (! is_string($profile['sub'] ?? null)
                || ! is_string($profile['email'] ?? null)
                || ($profile['email_verified'] ?? false) !== true) {
                throw new RuntimeException('Google tidak mengembalikan identitas akun yang terverifikasi.');
            }
        } catch (ConnectionException|RequestException|RuntimeException $exception) {
            Log::warning('Google Calendar account authorization failed.', [
                'user_id' => $request->user()->id,
                'exception' => $exception::class,
            ]);

            return redirect()->route($returnRoute)
                ->withErrors(['google_calendar' => 'Koneksi Google Calendar gagal. Silakan coba kembali.']);
        }

        DB::transaction(function () use ($request, $profile, $tokens): void {
            $connection = CalendarConnection::query()->where('user_id', $request->user()->id)->first();
            CalendarConnection::query()->updateOrCreate(
                ['user_id' => $request->user()->id],
                [
                    'google_id' => $profile['sub'],
                    'email' => $profile['email'],
                    'access_token' => $tokens['access_token'],
                    'refresh_token' => $tokens['refresh_token'] ?? $connection?->refresh_token,
                    'expires_at' => isset($tokens['expires_in'])
                        ? now()->addSeconds((int) $tokens['expires_in'])
                        : null,
                    'last_sync_error' => null,
                ],
            );
            ActivityLog::query()->create([
                'user_id' => $request->user()->id,
                'branch_id' => $request->user()->branch_id,
                'object_type' => 'calendar_connection',
                'object_id' => $request->user()->id,
                'action' => 'calendar.google_connected',
                'description' => 'calendar.google_connected',
            ]);

            SyncGoogleCalendarAccount::dispatch((int) $request->user()->id)->afterCommit();
            EnsureGoogleCalendarWatchChannel::dispatch((int) $request->user()->id, true)->afterCommit();
        }, attempts: 3);

        return redirect()->route($returnRoute)
            ->with('status', 'Google Calendar berhasil dihubungkan dan sinkronisasi dimulai.');
    }

    public function disconnect(Request $request, GoogleCalendarClient $client): RedirectResponse
    {
        $connection = CalendarConnection::query()->where('user_id', $request->user()->id)->first();
        if ($connection === null) {
            return redirect()->route('settings.index');
        }

        foreach ($connection->watchChannels()->where('status', 'active')->get() as $channel) {
            if (! is_string($channel->resource_id) || $channel->resource_id === '') {
                $channel->delete();

                continue;
            }

            try {
                $client->stopChannel($connection->access_token, $channel->channel_id, $channel->resource_id);
                $channel->delete();
            } catch (ConnectionException|RequestException $exception) {
                Log::warning('Google Calendar webhook channel could not be stopped during disconnect.', [
                    'user_id' => $request->user()->id,
                    'channel_id' => $channel->channel_id,
                    'exception' => $exception::class,
                ]);
                $channel->delete();
            }
        }

        try {
            $client->revokeAccessToken($connection->refresh_token ?: $connection->access_token);
        } catch (ConnectionException|RequestException $exception) {
            Log::warning('Google Calendar token revocation failed.', [
                'user_id' => $request->user()->id,
                'exception' => $exception::class,
            ]);

            return redirect()->route('settings.index')
                ->withErrors(['google_calendar' => 'Akun belum dapat diputus karena Google tidak merespons.']);
        }

        DB::transaction(function () use ($request, $connection): void {
            ActivityLog::query()->create([
                'user_id' => $request->user()->id,
                'branch_id' => $request->user()->branch_id,
                'object_type' => 'calendar_connection',
                'object_id' => $request->user()->id,
                'action' => 'calendar.google_disconnected',
                'description' => 'calendar.google_disconnected',
            ]);
            $connection->delete();
        }, attempts: 3);

        return redirect()->route('settings.index')
            ->with('status', 'Google Calendar berhasil diputuskan.');
    }

    public function sync(Request $request): RedirectResponse
    {
        $returnRoute = $request->input('return_to') === 'settings' ? 'settings.index' : 'schedule.index';

        abort_unless(
            CalendarConnection::query()->where('user_id', $request->user()->id)->exists(),
            409,
        );

        SyncGoogleCalendarAccount::dispatch((int) $request->user()->id);

        return redirect()->route($returnRoute)
            ->with('status', 'Sinkronisasi Google Calendar dimulai.');
    }

    public function webhook(Request $request): Response
    {
        $channelId = $request->header('X-Goog-Channel-ID');
        $channelToken = $request->header('X-Goog-Channel-Token');
        $resourceId = $request->header('X-Goog-Resource-ID');
        $resourceState = $request->header('X-Goog-Resource-State');
        $messageNumber = filter_var(
            $request->header('X-Goog-Message-Number'),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );

        if (! is_string($channelId)
            || ! is_string($channelToken)
            || ! is_string($resourceId)
            || $resourceId === ''
            || ! is_int($messageNumber)) {
            return response('', 404);
        }

        $channel = GoogleCalendarWatchChannel::query()
            ->with('connection')
            ->where('channel_id', $channelId)
            ->whereIn('status', ['pending', 'active'])
            ->first();

        if ($channel === null
            || ! hash_equals($channel->channel_token_hash, hash('sha256', $channelToken))) {
            return response('', 404);
        }

        if ($channel->expires_at?->isPast()
            || ($channel->resource_id !== null && ! hash_equals($channel->resource_id, $resourceId))
            || ! in_array($resourceState, ['sync', 'exists', 'not_exists'], true)) {
            return response()->noContent();
        }

        $updates = [
            'last_message_number' => $messageNumber,
            'updated_at' => now(),
        ];
        if ($channel->resource_id === null) {
            $updates['resource_id'] = $resourceId;
        }

        $accepted = GoogleCalendarWatchChannel::query()
            ->whereKey($channel->id)
            ->where(function ($query) use ($messageNumber): void {
                $query->whereNull('last_message_number')
                    ->orWhere('last_message_number', '<', $messageNumber);
            })
            ->update($updates);

        if ($accepted === 0 || $resourceState === 'sync') {
            return response()->noContent();
        }

        if ($channel->connection !== null) {
            SyncGoogleCalendarAccount::dispatch((int) $channel->connection->user_id);
        }

        return response()->noContent();
    }
}
