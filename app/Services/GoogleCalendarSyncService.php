<?php

namespace App\Services;

use App\Jobs\SyncCalendarEvent;
use App\Models\ActivityLog;
use App\Models\CalendarConnection;
use App\Models\CalendarEvent;
use App\Models\CalendarEventSync;
use App\Models\User;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

class GoogleCalendarSyncService
{
    public function __construct(
        private readonly GoogleCalendarClient $client,
        private readonly CalendarEventService $events,
        private readonly TaskAssignmentWorkflowService $taskAssignments,
    ) {}

    public function syncEvent(int $eventId, int $userId): void
    {
        $event = CalendarEvent::query()
            ->with(['participants', 'taskAssignee.status'])
            ->find($eventId);
        $connection = CalendarConnection::query()->where('user_id', $userId)->first();

        if ($event === null || $connection === null) {
            return;
        }

        $isParticipant = $event->participants->contains('id', $userId);
        $sync = $this->findSync($event, $userId);
        if (! $isParticipant && $sync === null) {
            return;
        }

        $accessToken = $this->accessToken($connection);

        if ($event->cancelled_at !== null || ! $isParticipant) {
            if ($sync !== null) {
                $this->client->deleteEvent($accessToken, $sync->google_event_id, $sync->etag);
                $sync->update([
                    'sync_status' => 'deleted',
                    'etag' => null,
                    'last_synced_at' => now(),
                    'last_sync_error' => null,
                ]);
            }

            return;
        }

        $sync ??= $this->createSync($event, $userId);
        $remote = $this->client->getEvent($accessToken, $sync->google_event_id);

        if ($remote === null) {
            if ($sync->last_synced_at !== null) {
                $this->advanceSyncGeneration($sync);
            }

            $remote = $this->client->insertEvent(
                $accessToken,
                $this->toGoogleEvent($event, $sync->google_event_id),
            );
            $this->markSynced($connection, $sync, $remote);

            return;
        }

        if (($remote['status'] ?? null) === 'cancelled') {
            $this->replaceCancelledRemoteEvent($connection, $sync);

            return;
        }

        $remoteChanged = $sync->etag !== null
            && isset($remote['etag'])
            && $sync->etag !== $remote['etag'];
        $localChanged = $sync->last_synced_at === null
            || $event->updated_at?->greaterThan($sync->last_synced_at)
            || ! $remoteChanged;

        if ($this->eventMatchesGoogle($event, $sync->google_event_id, $remote)) {
            $this->markSynced($connection, $sync, $remote);

            return;
        }

        if ($remoteChanged && ! $localChanged) {
            if ($this->applyAndMarkRemoteChange($connection, $event, $sync, $remote)) {
                return;
            }

            $this->recordRejectedChange($connection->user, $event, 'calendar_event.google_change_rejected');
        } elseif ($remoteChanged && $localChanged) {
            $this->recordRejectedChange($connection->user, $event, 'calendar_event.sync_conflict_local_wins');
        } elseif (! $localChanged) {
            $this->markSynced($connection, $sync, $remote);

            return;
        }

        $updated = $this->client->patchEvent(
            $accessToken,
            $sync->google_event_id,
            $this->toGoogleEvent($event->fresh(), $sync->google_event_id, false),
            $remote['etag'] ?? null,
        );
        $this->markSynced($connection, $sync, $updated);
    }

    public function syncAccount(CalendarConnection $connection): void
    {
        $connection = $connection->fresh() ?? CalendarConnection::query()
            ->where('user_id', $connection->user_id)
            ->firstOrFail();
        $accessToken = $this->accessToken($connection);
        $syncToken = $connection->sync_token;

        try {
            do {
                $parameters = [
                    'maxResults' => 2500,
                    'singleEvents' => 'true',
                    'showDeleted' => 'true',
                ];
                if ($syncToken !== null) {
                    $parameters['syncToken'] = $syncToken;
                }
                if (isset($pageToken)) {
                    $parameters['pageToken'] = $pageToken;
                }

                $page = $this->client->listEvents($accessToken, $parameters);
                foreach ($page['items'] ?? [] as $remote) {
                    if (is_array($remote) && is_string($remote['id'] ?? null)) {
                        $this->syncRemoteEvent($connection, $remote);
                    }
                }

                $pageToken = $page['nextPageToken'] ?? null;
                $nextSyncToken = $page['nextSyncToken'] ?? null;
            } while ($pageToken !== null);
        } catch (RequestException $exception) {
            if ($syncToken === null || $exception->response->status() !== 410) {
                throw $exception;
            }

            $connection->update(['sync_token' => null]);
            $this->syncAccount($connection->fresh());

            return;
        }

        if (! is_string($nextSyncToken ?? null)) {
            throw new RuntimeException('Google Calendar tidak mengembalikan token sinkronisasi.');
        }

        $connection->update([
            'sync_token' => $nextSyncToken,
            'last_synced_at' => now(),
            'last_sync_error' => null,
        ]);

        $this->dispatchLocalChangesToGoogle((int) $connection->user_id);
    }

    private function dispatchLocalChangesToGoogle(int $userId): void
    {
        CalendarEvent::query()
            ->where(function ($query) use ($userId): void {
                $query->whereHas('participants', fn ($participants) => $participants->whereKey($userId))
                    ->orWhereHas('syncs', fn ($syncs) => $syncs->where('user_id', $userId));
            })
            ->with([
                'participants' => fn ($participants) => $participants->whereKey($userId),
                'syncs' => fn ($syncs) => $syncs->where('user_id', $userId),
            ])
            ->chunkById(100, function ($events) use ($userId): void {
                foreach ($events as $event) {
                    $isParticipant = $event->participants->isNotEmpty();
                    $sync = $event->syncs->first();

                    if ($event->cancelled_at !== null) {
                        if ($sync !== null && $sync->sync_status !== 'deleted') {
                            SyncCalendarEvent::dispatch((int) $event->id, $userId)->afterCommit();
                        }

                        continue;
                    }

                    if (! $isParticipant) {
                        if ($sync !== null && $sync->sync_status !== 'deleted') {
                            SyncCalendarEvent::dispatch((int) $event->id, $userId)->afterCommit();
                        }

                        continue;
                    }

                    if ($sync !== null
                        && $sync->sync_status === 'synced'
                        && $sync->last_synced_at !== null
                        && $event->updated_at?->lessThanOrEqualTo($sync->last_synced_at)) {
                        continue;
                    }

                    SyncCalendarEvent::dispatch((int) $event->id, $userId)->afterCommit();
                }
            });
    }

    private function syncRemoteEvent(CalendarConnection $connection, array $remote): void
    {
        $user = $connection->user;
        if (! $user instanceof User) {
            return;
        }

        $sync = CalendarEventSync::query()
            ->where('user_id', $user->id)
            ->where('google_event_key', hash('sha256', $remote['id']))
            ->with('event')
            ->first();

        if (($remote['status'] ?? null) === 'cancelled') {
            if ($sync !== null && $sync->event !== null) {
                $this->handleRemoteCancellation($user, $sync, $remote);
            }

            return;
        }

        if ($sync === null) {
            $event = $this->importEvent($user, $remote);
            $sync = $event->syncs()->create([
                'user_id' => $user->id,
                'google_event_id' => $remote['id'],
                'google_event_key' => hash('sha256', $remote['id']),
                'etag' => $remote['etag'] ?? null,
                'sync_status' => 'synced',
                'google_updated_at' => $this->googleUpdatedAt($remote),
                'last_synced_at' => now(),
            ]);

            return;
        }

        $event = $sync->event;
        if ($event === null) {
            return;
        }

        $remoteChanged = $sync->etag !== null
            && isset($remote['etag'])
            && $sync->etag !== $remote['etag'];
        $localChanged = $sync->last_synced_at === null
            || $event->updated_at?->greaterThan($sync->last_synced_at);

        if ($this->eventMatchesGoogle($event, $sync->google_event_id, $remote)) {
            $this->markSynced($connection, $sync, $remote);

            return;
        }

        if (! $remoteChanged) {
            if (! $localChanged) {
                $this->markSynced($connection, $sync, $remote);
            }

            return;
        }

        if ($localChanged) {
            $this->queueEventSync($event, $user->id);

            return;
        }

        if (! $this->applyAndMarkRemoteChange($connection, $event, $sync, $remote)) {
            $this->queueEventSync($event, $user->id);
        }
    }

    private function handleRemoteCancellation(
        User $user,
        CalendarEventSync $sync,
        array $remote,
    ): void {
        $event = $sync->event;
        if ($event === null) {
            return;
        }

        if (Gate::forUser($user)->allows('delete', $event)) {
            $this->events->cancelFromGoogle($user, $event, (int) $user->id);
            $sync->update([
                'sync_status' => 'synced',
                'etag' => $remote['etag'] ?? $sync->etag,
                'google_updated_at' => $this->googleUpdatedAt($remote),
                'last_synced_at' => now(),
                'last_sync_error' => null,
            ]);

            return;
        }

        $this->recordRejectedChange($user, $event, 'calendar_event.google_delete_rejected');
        $sync->update([
            'generation' => $sync->generation + 1,
            'google_event_id' => $this->stableGoogleEventId(
                (int) $event->id,
                (int) $user->id,
                $sync->generation + 1,
            ),
            'google_event_key' => $this->stableGoogleEventKey(
                (int) $event->id,
                (int) $user->id,
                $sync->generation + 1,
            ),
            'etag' => null,
            'sync_status' => 'pending',
            'last_synced_at' => null,
        ]);
        $this->queueEventSync($event, $user->id);
    }

    private function applyRemoteChange(
        CalendarConnection $connection,
        CalendarEvent $event,
        CalendarEventSync $sync,
        array $remote,
    ): bool {
        $user = $connection->user;
        if (! $user instanceof User) {
            return false;
        }

        if ($event->source === 'task') {
            if (Gate::forUser($user)->denies('update', $event)) {
                return false;
            }

            $values = $this->fromGoogleEvent($remote, $event->timezone);
            $assignment = $event->taskAssignee;
            if ($assignment === null || $values['ends_at'] === null && ! $values['is_all_day']) {
                return false;
            }

            $deadline = $values['is_all_day']
                ? Carbon::parse($values['start_date'], $event->timezone)->startOfDay()
                : Carbon::parse($values['ends_at']);
            $this->taskAssignments->updateDeadline($assignment, $deadline, $user);

            return true;
        }

        if (Gate::forUser($user)->denies('updateFromGoogle', $event)) {
            return false;
        }

        $values = $this->fromGoogleEvent($remote, $event->timezone);
        $this->events->applyGoogleUpdate($user, $event, $values, (int) $user->id);

        return true;
    }

    private function applyAndMarkRemoteChange(
        CalendarConnection $connection,
        CalendarEvent $event,
        CalendarEventSync $sync,
        array $remote,
    ): bool {
        return DB::transaction(function () use ($connection, $event, $sync, $remote): bool {
            if (! $this->applyRemoteChange($connection, $event, $sync, $remote)) {
                return false;
            }

            $this->markSynced($connection, $sync, $remote);

            return true;
        }, attempts: 3);
    }

    private function importEvent(User $user, array $remote): CalendarEvent
    {
        $values = $this->fromGoogleEvent($remote, config('app.timezone'));

        return DB::transaction(function () use ($user, $values): CalendarEvent {
            $event = CalendarEvent::query()->create([
                ...$values,
                'created_by' => $user->id,
                'owner_id' => $user->id,
                'branch_id' => $user->branch_id,
                'source' => 'google',
                'visibility' => 'private',
                'cancelled_at' => null,
            ]);
            $event->participants()->sync([$user->id]);
            ActivityLog::query()->create([
                'user_id' => $user->id,
                'branch_id' => $user->branch_id,
                'object_type' => 'calendar_event',
                'object_id' => $event->id,
                'action' => 'calendar_event.google_imported',
                'description' => 'calendar_event.google_imported',
            ]);

            return $event;
        }, attempts: 3);
    }

    /**
     * @return array<string, mixed>
     */
    private function fromGoogleEvent(array $remote, string $fallbackTimezone): array
    {
        $start = $remote['start'] ?? [];
        $end = $remote['end'] ?? [];
        $timezone = $start['timeZone'] ?? $fallbackTimezone;
        $isAllDay = is_string($start['date'] ?? null);

        if ($isAllDay) {
            $startDate = Carbon::parse($start['date'])->toDateString();
            $exclusiveEndDate = Carbon::parse($end['date'] ?? $startDate)->toDateString();
            $reminder = $remote['reminders']['overrides'][0]['minutes'] ?? null;

            return [
                'title' => mb_substr((string) ($remote['summary'] ?? 'Acara Google Calendar'), 0, 255),
                'event_type' => $this->eventType($remote),
                'description' => $remote['description'] ?? null,
                'meeting_url' => $this->meetingUrl($remote),
                'reminder_minutes' => $reminder === null ? null : (int) $reminder,
                'is_all_day' => true,
                'starts_at' => null,
                'ends_at' => null,
                'start_date' => $startDate,
                'end_date' => Carbon::parse($exclusiveEndDate)->subDay()->toDateString(),
                'timezone' => $timezone,
            ];
        }

        $reminder = $remote['reminders']['overrides'][0]['minutes'] ?? null;

        return [
            'title' => mb_substr((string) ($remote['summary'] ?? 'Acara Google Calendar'), 0, 255),
            'event_type' => $this->eventType($remote),
            'description' => $remote['description'] ?? null,
            'meeting_url' => $this->meetingUrl($remote),
            'reminder_minutes' => $reminder === null ? null : (int) $reminder,
            'is_all_day' => false,
            'starts_at' => Carbon::parse($start['dateTime'])->setTimezone(config('app.timezone')),
            'ends_at' => Carbon::parse($end['dateTime'])->setTimezone(config('app.timezone')),
            'start_date' => null,
            'end_date' => null,
            'timezone' => $timezone,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function toGoogleEvent(
        CalendarEvent $event,
        string $googleEventId,
        bool $includeId = true,
    ): array {
        $start = $event->is_all_day
            ? ['date' => $event->start_date?->toDateString()]
            : [
                'dateTime' => $event->starts_at?->copy()->setTimezone($event->timezone)->toIso8601String(),
                'timeZone' => $event->timezone,
            ];
        $end = $event->is_all_day
            ? ['date' => $event->end_date?->copy()->addDay()->toDateString()]
            : [
                'dateTime' => $event->ends_at?->copy()->setTimezone($event->timezone)->toIso8601String(),
                'timeZone' => $event->timezone,
            ];

        $googleEvent = [
            'summary' => $event->title,
            'description' => $event->description,
            'location' => $event->meeting_url,
            'start' => $start,
            'end' => $end,
        ];
        if ($event->source !== 'google') {
            $googleEvent['extendedProperties'] = [
                'private' => [
                    'sukarobot_event_type' => $event->event_type,
                ],
            ];
        }
        if ($event->source !== 'google') {
            $googleEvent['visibility'] = $event->visibility === 'private' ? 'private' : 'default';
        }
        if ($includeId) {
            $googleEvent['id'] = $googleEventId;
        }
        $googleEvent['reminders'] = $event->reminder_minutes === null
            ? ['useDefault' => true]
            : [
                'useDefault' => false,
                'overrides' => [
                    ['method' => 'popup', 'minutes' => $event->reminder_minutes],
                ],
            ];

        return $googleEvent;
    }

    /**
     * @param  array<string, mixed>  $remote
     */
    private function eventType(array $remote): string
    {
        $eventType = $remote['extendedProperties']['private']['sukarobot_event_type'] ?? null;

        return is_string($eventType) && in_array($eventType, CalendarEvent::EVENT_TYPES, true)
            ? $eventType
            : 'agenda';
    }

    private function meetingUrl(array $remote): ?string
    {
        $location = $remote['location'] ?? null;
        if (! is_string($location) || filter_var($location, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $scheme = strtolower((string) parse_url($location, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) ? $location : null;
    }

    private function eventMatchesGoogle(CalendarEvent $event, string $eventId, array $remote): bool
    {
        $local = $this->toGoogleEvent($event, $eventId, false);
        $remoteStart = $remote['start'] ?? [];
        $remoteEnd = $remote['end'] ?? [];
        $remoteReminders = $remote['reminders'] ?? ['useDefault' => true];

        if (($remote['summary'] ?? null) !== $local['summary']
            || ($remote['description'] ?? null) !== $local['description']
            || $this->meetingUrl($remote) !== $local['location']
            || (isset($local['visibility']) && ($remote['visibility'] ?? 'default') !== $local['visibility'])
            || ($event->source !== 'google'
                && ($remote['extendedProperties']['private']['sukarobot_event_type'] ?? null) !== $event->event_type)
            || ! $this->sameGoogleDate($local['start'], $remoteStart)
            || ! $this->sameGoogleDate($local['end'], $remoteEnd)
            || ! $this->sameGoogleReminders($local['reminders'], $remoteReminders)) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, string>  $local
     * @param  array<string, mixed>  $remote
     */
    private function sameGoogleDate(array $local, array $remote): bool
    {
        if (isset($local['date'])) {
            return ($remote['date'] ?? null) === $local['date'];
        }

        if (! is_string($local['dateTime'] ?? null) || ! is_string($remote['dateTime'] ?? null)) {
            return false;
        }

        return Carbon::parse($local['dateTime'])->equalTo(Carbon::parse($remote['dateTime']))
            && ($remote['timeZone'] ?? null) === ($local['timeZone'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $local
     * @param  array<string, mixed>  $remote
     */
    private function sameGoogleReminders(array $local, array $remote): bool
    {
        if ((bool) ($local['useDefault'] ?? false) !== (bool) ($remote['useDefault'] ?? false)) {
            return false;
        }

        if ($local['useDefault'] ?? false) {
            return true;
        }

        $normalize = static function (array $reminders): array {
            $overrides = array_map(
                static fn (array $override): string => ($override['method'] ?? '').':'.($override['minutes'] ?? ''),
                $reminders['overrides'] ?? [],
            );
            sort($overrides);

            return $overrides;
        };

        return $normalize($local) === $normalize($remote);
    }

    private function accessToken(CalendarConnection $connection): string
    {
        if ($connection->expires_at === null || $connection->expires_at->gt(now()->addMinutes(2))) {
            return $connection->access_token;
        }

        if (! filled($connection->refresh_token)) {
            throw new RuntimeException('Koneksi Google Calendar telah kedaluwarsa dan tidak dapat diperbarui.');
        }

        try {
            $tokens = $this->client->refreshAccessToken($connection->refresh_token);
        } catch (RequestException $exception) {
            if ($exception->response->status() === 400
                && $exception->response->json('error') === 'invalid_grant') {
                $connection->update([
                    'last_sync_error' => 'Koneksi Google Calendar perlu dihubungkan kembali.',
                ]);

                throw new RuntimeException(
                    'Koneksi Google Calendar perlu dihubungkan kembali.',
                    previous: $exception,
                );
            }

            throw $exception;
        }

        $connection->update([
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'] ?? $connection->refresh_token,
            'expires_at' => isset($tokens['expires_in']) ? now()->addSeconds((int) $tokens['expires_in']) : null,
            'last_sync_error' => null,
        ]);

        return $tokens['access_token'];
    }

    private function findSync(CalendarEvent $event, int $userId): ?CalendarEventSync
    {
        return CalendarEventSync::query()
            ->where('calendar_event_id', $event->id)
            ->where('user_id', $userId)
            ->first();
    }

    private function createSync(CalendarEvent $event, int $userId): CalendarEventSync
    {
        $googleEventId = $this->stableGoogleEventId((int) $event->id, $userId, 1);

        return CalendarEventSync::query()->firstOrCreate(
            [
                'calendar_event_id' => $event->id,
                'user_id' => $userId,
            ],
            [
                'google_event_id' => $googleEventId,
                'google_event_key' => hash('sha256', $googleEventId),
                'generation' => 1,
                'sync_status' => 'pending',
            ],
        );
    }

    private function markSynced(
        ?CalendarConnection $connection,
        CalendarEventSync $sync,
        array $remote,
    ): void {
        $sync->update([
            'etag' => $remote['etag'] ?? $sync->etag,
            'google_updated_at' => $this->googleUpdatedAt($remote),
            'sync_status' => 'synced',
            'last_synced_at' => now(),
            'last_sync_error' => null,
        ]);
        $connection?->update([
            'last_synced_at' => now(),
            'last_sync_error' => null,
        ]);
    }

    private function replaceCancelledRemoteEvent(
        CalendarConnection $connection,
        CalendarEventSync $sync,
    ): void {
        $this->advanceSyncGeneration($sync);
        $googleEventId = $sync->google_event_id;
        $event = $sync->event;
        if ($event !== null) {
            $remote = $this->client->insertEvent(
                $this->accessToken($connection),
                $this->toGoogleEvent($event, $googleEventId),
            );
            $this->markSynced($connection, $sync, $remote);
        }
    }

    private function advanceSyncGeneration(CalendarEventSync $sync): void
    {
        $generation = $sync->generation + 1;
        $googleEventId = $this->stableGoogleEventId(
            (int) $sync->calendar_event_id,
            (int) $sync->user_id,
            $generation,
        );
        $sync->update([
            'generation' => $generation,
            'google_event_id' => $googleEventId,
            'google_event_key' => hash('sha256', $googleEventId),
            'etag' => null,
            'sync_status' => 'pending',
            'last_synced_at' => null,
            'last_sync_error' => null,
        ]);
    }

    private function recordRejectedChange(User $user, CalendarEvent $event, string $action): void
    {
        ActivityLog::query()->create([
            'user_id' => $user->id,
            'branch_id' => $event->branch_id,
            'object_type' => 'calendar_event',
            'object_id' => $event->id,
            'action' => $action,
            'description' => $action,
            'result' => 'denied',
        ]);
    }

    private function queueEventSync(CalendarEvent $event, int $userId): void
    {
        SyncCalendarEvent::dispatch((int) $event->id, $userId)->afterCommit();
    }

    private function googleUpdatedAt(array $remote): ?Carbon
    {
        return isset($remote['updated']) ? Carbon::parse($remote['updated']) : null;
    }

    private function stableGoogleEventId(int $eventId, int $userId, int $generation): string
    {
        return 'sr'.substr(hash('sha256', "{$eventId}:{$userId}:{$generation}"), 0, 40);
    }

    private function stableGoogleEventKey(int $eventId, int $userId, int $generation): string
    {
        return hash('sha256', $this->stableGoogleEventId($eventId, $userId, $generation));
    }
}
