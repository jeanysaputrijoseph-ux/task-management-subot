<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CalendarConnection;
use App\Models\CalendarEvent;
use App\Models\User;
use App\Services\CalendarEventService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CalendarEventController extends Controller
{
    public function index(Request $request, CalendarEventService $events): JsonResponse
    {
        $user = $request->user();
        $branchContext = $this->branchContext($request, $events, 'view_schedule_events');
        $canFilterCreator = $user->isSuperAdmin() || $user->isBranchAdmin();
        $dates = $request->validate([
            'start' => ['nullable', 'date_format:Y-m-d'],
            'end' => ['nullable', 'date_format:Y-m-d'],
            'event_type' => ['nullable', Rule::in([...CalendarEvent::EVENT_TYPES, 'task_deadline'])],
            'schedule_status' => ['nullable', Rule::in(['active', 'scheduled', 'completed', 'cancelled', 'all'])],
            'source' => ['nullable', Rule::in(['manual', 'task', 'google'])],
            'q' => ['nullable', 'string', 'max:100'],
            'sync_status' => ['nullable', Rule::in(['synced', 'pending', 'failed', 'not_connected'])],
            'branch_id' => $user->isSuperAdmin() && $branchContext === null
                ? ['nullable', 'integer', Rule::exists('branches', 'id')]
                : ['prohibited'],
            'creator_id' => $canFilterCreator
                ? ['nullable', 'integer', Rule::exists('users', 'id')]
                : ['prohibited'],
            'participant_ids' => ['nullable', 'array', 'max:100'],
            'participant_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('users', 'id')->where('is_active', true),
            ],
            'range_start' => ['nullable', 'date_format:Y-m-d'],
            'range_end' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $participantIds = $dates['participant_ids'] ?? [];
        if (! $user->isSuperAdmin() && ! $user->isBranchAdmin() && $participantIds !== []) {
            $hasParticipantOutsideBranch = User::query()
                ->whereIn('id', $participantIds)
                ->where('role', '!=', 'super_admin')
                ->where(function (Builder $participants) use ($user): void {
                    if ($user->branch_id === null) {
                        $participants->whereNull('branch_id');

                        return;
                    }

                    $participants->whereNull('branch_id')
                        ->orWhere('branch_id', '!=', $user->branch_id);
                })
                ->exists();
            if ($hasParticipantOutsideBranch) {
                $events->recordAccessDenied($user, $branchContext, null, 'filter_by_external_participant');
                throw ValidationException::withMessages([
                    'participant_ids' => 'Peserta harus berada di cabang Anda.',
                ]);
            }
        }
        if ($user->isBranchAdmin() && isset($dates['creator_id'])) {
            $creatorHasVisibleEvents = CalendarEvent::query()
                ->visibleTo($user, $branchContext)
                ->where('created_by', $dates['creator_id'])
                ->exists();
            if (! $creatorHasVisibleEvents) {
                throw ValidationException::withMessages([
                    'creator_id' => 'Pembuat jadwal tidak tersedia dalam cakupan Anda.',
                ]);
            }
        }
        if ($user->isSuperAdmin() && $branchContext !== null && isset($dates['creator_id'])) {
            $creatorHasBranchEvents = CalendarEvent::query()
                ->visibleTo($user, $branchContext)
                ->where('created_by', $dates['creator_id'])
                ->exists();
            if (! $creatorHasBranchEvents) {
                throw ValidationException::withMessages([
                    'creator_id' => 'Pembuat jadwal tidak tersedia dalam cabang ini.',
                ]);
            }
        }

        $start = Carbon::parse($dates['start'] ?? now()->startOfMonth()->toDateString())->startOfDay();
        $end = Carbon::parse($dates['end'] ?? now()->endOfMonth()->toDateString())->endOfDay();
        if ($end->lt($start)) {
            throw ValidationException::withMessages([
                'end' => 'Tanggal akhir harus sama dengan atau setelah tanggal mulai.',
            ]);
        }
        if (isset($dates['range_start'], $dates['range_end']) && $dates['range_end'] < $dates['range_start']) {
            throw ValidationException::withMessages([
                'range_end' => 'Tanggal akhir harus sama dengan atau setelah tanggal mulai.',
            ]);
        }

        $isConnected = CalendarConnection::query()->where('user_id', $user->id)->exists();
        $query = CalendarEvent::query()
            ->with(['creator', 'owner', 'branch', 'branches', 'participants', 'taskAssignee.task', 'syncs'])
            ->visibleTo($user, $branchContext)
            ->when(isset($dates['source']), fn (Builder $events): Builder => $events->where('source', $dates['source']))
            ->when(
                filled($dates['q'] ?? null),
                fn (Builder $events): Builder => $events->where('title', 'like', '%'.trim($dates['q']).'%'),
            )
            ->where(function ($query) use ($start, $end): void {
                $query->where(function ($allDay) use ($start, $end): void {
                    $allDay->where('is_all_day', true)
                        ->whereDate('start_date', '<=', $end->toDateString())
                        ->whereDate('end_date', '>=', $start->toDateString());
                })->orWhere(function ($timed) use ($start, $end): void {
                    $timed->where('is_all_day', false)
                        ->where('starts_at', '<=', $end)
                        ->where('ends_at', '>=', $start);
                });
            });

        if (isset($dates['range_start'])) {
            $rangeStart = Carbon::parse($dates['range_start'])->startOfDay();
            $query->where(function (Builder $events) use ($rangeStart): void {
                $events->where(function (Builder $allDay) use ($rangeStart): void {
                    $allDay->where('is_all_day', true)
                        ->whereDate('end_date', '>=', $rangeStart->toDateString());
                })->orWhere(function (Builder $timed) use ($rangeStart): void {
                    $timed->where('is_all_day', false)
                        ->where('ends_at', '>=', $rangeStart);
                });
            });
        }
        if (isset($dates['range_end'])) {
            $rangeEnd = Carbon::parse($dates['range_end'])->endOfDay();
            $query->where(function (Builder $events) use ($rangeEnd): void {
                $events->where(function (Builder $allDay) use ($rangeEnd): void {
                    $allDay->where('is_all_day', true)
                        ->whereDate('start_date', '<=', $rangeEnd->toDateString());
                })->orWhere(function (Builder $timed) use ($rangeEnd): void {
                    $timed->where('is_all_day', false)
                        ->where('starts_at', '<=', $rangeEnd);
                });
            });
        }

        if ($user->isSuperAdmin() && $branchContext === null && isset($dates['branch_id'])) {
            $query->where(function ($branchScope) use ($dates): void {
                $branchScope->where('branch_id', $dates['branch_id'])
                    ->orWhere('is_all_branches', true)
                    ->orWhereHas('branches', fn ($branches) => $branches->whereKey($dates['branch_id']))
                    ->orWhereHas('participants', fn ($participants) => $participants->where('users.branch_id', $dates['branch_id']));
            });
        }

        if (isset($dates['event_type'])) {
            if ($dates['event_type'] === 'task_deadline') {
                $query->where('source', 'task');
            } else {
                $query->where('event_type', $dates['event_type'])
                    ->where('source', '!=', 'task');
            }
        }
        if ($participantIds !== []) {
            $query->whereHas('participants', fn ($participants) => $participants->whereIn('users.id', $participantIds));
        }
        if (isset($dates['creator_id'])) {
            $query->where('created_by', $dates['creator_id']);
        }
        if (isset($dates['sync_status'])) {
            $this->constrainBySyncStatus($query, $dates['sync_status'], $user, $isConnected);
        }
        $events = $query
            ->orderByRaw('CASE WHEN is_all_day = 1 THEN start_date ELSE DATE(starts_at) END')
            ->orderBy('starts_at')
            ->get()
            ->filter(fn (CalendarEvent $event): bool => $user->can('view', $event))
            ->filter(function (CalendarEvent $event) use ($dates): bool {
                $status = $dates['schedule_status'] ?? 'active';

                return match ($status) {
                    'all' => true,
                    'active' => $event->cancelled_at === null,
                    default => $this->scheduleStatus($event) === $status,
                };
            })
            ->values()
            ->map(fn (CalendarEvent $event): array => $this->resource($event, $user, $isConnected));

        return response()->json(['data' => $events]);
    }

    public function store(Request $request, CalendarEventService $events): JsonResponse
    {
        $branchContext = $this->branchContext($request, $events, 'create_schedule_event');
        Gate::authorize('create', CalendarEvent::class);
        $data = $this->validateEvent($request, $branchContext, $events);
        $participantIds = $this->participantIds($request->user(), $data, $events, $branchContext);
        $attributes = $this->attributes($data);
        if ($branchContext !== null) {
            $attributes['branch_ids'] = [(int) $branchContext->id];
            $attributes['is_all_branches'] = false;
            $attributes['branch_id'] = (int) $branchContext->id;
        }
        $event = $events->create(
            $request->user(),
            $attributes,
            $participantIds,
        );
        $hasConflict = $events->hasTimeConflict($request->user(), $event);

        return response()->json([
            'event' => $this->resource(
                $event,
                $request->user(),
                CalendarConnection::query()->where('user_id', $request->user()->id)->exists(),
            ),
            'warning' => $hasConflict
                ? 'Jadwal tersimpan, tetapi waktunya bertabrakan dengan kegiatan lain yang dapat Anda lihat.'
                : null,
        ], 201);
    }

    public function update(
        Request $request,
        CalendarEvent $calendarEvent,
        CalendarEventService $events,
    ): JsonResponse {
        $branchContext = $this->branchContext($request, $events, 'update_schedule_event');
        $this->ensureEventInBranchContext($request->user(), $branchContext, $calendarEvent, $events, 'update_schedule_event');
        $this->authorizeEvent($request->user(), 'update', $calendarEvent, $events, 'update_schedule_event');
        abort_if($calendarEvent->source === 'task', 403);

        $data = $this->validateEvent($request, $branchContext, $events);
        $participantIds = $this->participantIds(
            $request->user(),
            $data,
            $events,
            $branchContext,
            $calendarEvent->participants()->pluck('users.id')->map(static fn (int|string $id): int => (int) $id)->all(),
        );
        $attributes = $this->attributes($data);
        $event = $events->update(
            $request->user(),
            $calendarEvent,
            $attributes,
            $participantIds,
        );
        $hasConflict = $events->hasTimeConflict($request->user(), $event);

        return response()->json([
            'event' => $this->resource(
                $event,
                $request->user(),
                CalendarConnection::query()->where('user_id', $request->user()->id)->exists(),
            ),
            'warning' => $hasConflict
                ? 'Jadwal tersimpan, tetapi waktunya bertabrakan dengan kegiatan lain yang dapat Anda lihat.'
                : null,
        ]);
    }

    public function destroy(
        Request $request,
        CalendarEvent $calendarEvent,
        CalendarEventService $events,
    ): JsonResponse {
        $branchContext = $this->branchContext($request, $events, 'delete_schedule_event');
        $this->ensureEventInBranchContext($request->user(), $branchContext, $calendarEvent, $events, 'delete_schedule_event');
        $this->authorizeEvent($request->user(), 'delete', $calendarEvent, $events, 'delete_schedule_event');
        $events->cancel($request->user(), $calendarEvent);

        return response()->json(['status' => 'deleted']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateEvent(Request $request, ?Branch $branchContext, CalendarEventService $events): array
    {
        $allDay = filter_var($request->input('is_all_day'), FILTER_VALIDATE_BOOLEAN);
        $canAssignBranch = $request->user()->isSuperAdmin() && $branchContext === null;
        if (! $canAssignBranch && ($request->exists('branch_id') || $request->exists('branch_ids') || $request->exists('is_all_branches'))) {
            $events->recordAccessDenied($request->user(), $branchContext, null, 'set_schedule_branch_id');
        }

        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'event_type' => ['required', Rule::in(CalendarEvent::EVENT_TYPES)],
            'description' => ['nullable', 'string', 'max:20000'],
            'location' => ['nullable', 'string', 'max:255'],
            'meeting_url' => ['nullable', 'url:http,https', 'max:2048'],
            'is_all_day' => ['required', 'boolean'],
            'starts_at' => ['nullable', Rule::requiredIf(! $allDay), 'date'],
            'ends_at' => ['nullable', Rule::requiredIf(! $allDay), 'date', 'after:starts_at'],
            'start_date' => ['nullable', Rule::requiredIf($allDay), 'date'],
            'end_date' => ['nullable', Rule::requiredIf($allDay), 'date', 'after_or_equal:start_date'],
            'timezone' => ['required', 'timezone'],
            'reminder_minutes' => ['nullable', 'integer', 'min:0', 'max:40320'],
            'reminder_at' => ['nullable', 'date_format:H:i'],
            'participant_ids' => ['nullable', 'array'],
            'participant_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('users', 'id')->where('is_active', true),
            ],
            'branch_ids' => $canAssignBranch
                ? ['nullable', 'array']
                : ['prohibited'],
            'branch_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('branches', 'id'),
            ],
            'is_all_branches' => $canAssignBranch
                ? ['nullable', 'boolean']
                : ['prohibited'],
            'branch_id' => $canAssignBranch
                ? ['nullable', 'integer', Rule::exists('branches', 'id')]
                : ['prohibited'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, int>|null  $existingParticipantIds
     * @return array<int, int>
     */
    private function participantIds(
        User $actor,
        array $data,
        CalendarEventService $events,
        ?Branch $branchContext,
        ?array $existingParticipantIds = null,
    ): array {
        $participantIds = array_values(array_unique(array_map(
            'intval',
            $data['participant_ids'] ?? $existingParticipantIds ?? [],
        )));

        if (! $actor->isSuperAdmin()) {
            $participantsQuery = User::query()
                ->whereIn('id', $participantIds)
                ->where(function ($query) use ($actor): void {
                    if ($actor->isBranchAdmin()) {
                        $query->whereNull('branch_id');

                        return;
                    }

                    $query->where('role', '!=', 'super_admin')
                        ->where(function ($branch) use ($actor): void {
                            $branch->whereNull('branch_id')
                                ->orWhere('branch_id', '!=', $actor->branch_id);
                        });
                });
            if ($participantsQuery->exists()) {
                $events->recordAccessDenied($actor, $branchContext, null, 'invite_unauthorized_participant');
                throw ValidationException::withMessages([
                    'participant_ids' => $actor->isBranchAdmin()
                        ? 'Peserta harus terdaftar pada cabang.'
                        : 'Peserta harus berada di cabang Anda atau merupakan Super Admin.',
                ]);
            }
        }

        return $participantIds;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $isAllDay = (bool) $data['is_all_day'];
        $timezone = $data['timezone'];

        $attributes = [
            'title' => $data['title'],
            'event_type' => $data['event_type'],
            'description' => $data['description'] ?? null,
            'location' => $data['location'] ?? null,
            'meeting_url' => $data['meeting_url'] ?? null,
            'reminder_minutes' => isset($data['reminder_minutes']) ? (int) $data['reminder_minutes'] : null,
            'reminder_at' => $isAllDay ? ($data['reminder_at'] ?? '09:00') : null,
            'is_all_day' => $isAllDay,
            'starts_at' => $isAllDay
                ? null
                : Carbon::parse($data['starts_at'], $timezone)->setTimezone(config('app.timezone')),
            'ends_at' => $isAllDay
                ? null
                : Carbon::parse($data['ends_at'], $timezone)->setTimezone(config('app.timezone')),
            'start_date' => $isAllDay ? Carbon::parse($data['start_date'])->toDateString() : null,
            'end_date' => $isAllDay ? Carbon::parse($data['end_date'])->toDateString() : null,
            'timezone' => $timezone,
        ];

        $isAllBranches = (bool) ($data['is_all_branches'] ?? false);

        if (array_key_exists('branch_ids', $data)) {
            $attributes['branch_ids'] = $isAllBranches
                ? []
                : array_map('intval', $data['branch_ids'] ?? []);
            $attributes['branch_id'] = $isAllBranches ? null : ($attributes['branch_ids'][0] ?? null);
            $attributes['is_all_branches'] = $isAllBranches;
        } elseif (array_key_exists('branch_id', $data)) {
            $attributes['branch_ids'] = $isAllBranches || ! isset($data['branch_id'])
                ? []
                : [(int) $data['branch_id']];
            $attributes['branch_id'] = $isAllBranches ? null : ($data['branch_id'] ?? null);
            $attributes['is_all_branches'] = $isAllBranches;
        }

        return $attributes;
    }

    /**
     * @return array<string, mixed>
     */
    private function resource(CalendarEvent $event, User $viewer, bool $isConnected): array
    {
        $event->loadMissing(['creator', 'owner', 'branch', 'branches', 'participants.branch', 'participants.division', 'syncs']);
        $canViewAllParticipants = $viewer->isSuperAdmin()
            || ($viewer->isBranchAdmin()
                && $viewer->branch_id !== null
                && $event->isScheduledForBranch((int) $viewer->branch_id))
            || (int) $event->created_by === (int) $viewer->id
            || (int) $event->owner_id === (int) $viewer->id;

        $participants = $event->participants
            ->filter(fn (User $participant): bool => $canViewAllParticipants
                || ($viewer->branch_id !== null
                    && $participant->branch_id !== null
                    && (int) $participant->branch_id === (int) $viewer->branch_id)
                || $participant->isSuperAdmin()
                || (int) $participant->id === (int) $viewer->id)
            ->map(static fn (User $participant): array => [
                'id' => $participant->id,
                'name' => $participant->name,
                'username' => $participant->username,
                'role' => $participant->role,
                'branch' => $participant->branch?->name,
                'division' => $participant->division?->name,
            ])
            ->values();

        return [
            'id' => $event->id,
            'title' => $event->title,
            'description' => $event->description,
            'location' => $event->location,
            'meeting_url' => $event->meeting_url,
            'source' => $event->source,
            'status' => $this->scheduleStatus($event),
            'event_type' => $event->event_type,
            'visibility' => $event->visibility,
            'is_all_day' => $event->is_all_day,
            'starts_at' => $event->starts_at?->toIso8601String(),
            'ends_at' => $event->ends_at?->toIso8601String(),
            'start_date' => $event->start_date?->toDateString(),
            'end_date' => $event->end_date?->toDateString(),
            'timezone' => $event->timezone,
            'reminder_minutes' => $event->reminder_minutes,
            'reminder_at' => $event->is_all_day
                ? substr((string) ($event->reminder_at ?? '09:00'), 0, 5)
                : null,
            'created_by' => $event->creator?->name,
            'owner' => $event->owner?->name,
            'participants' => $participants,
            'branch_id' => $event->branch_id,
            'branch_ids' => $event->branches->pluck('id')->map(static fn (int|string $id): int => (int) $id)->all(),
            'is_all_branches' => $event->is_all_branches,
            'branches' => $event->branches->pluck('name')->values(),
            'branch' => $event->is_all_branches
                ? 'Semua cabang'
                : ($event->branches->isNotEmpty()
                    ? $event->branches->pluck('name')->implode(', ')
                    : $event->branch?->name),
            'task_assignee_id' => $event->task_assignee_id,
            'task_id' => $event->taskAssignee?->task?->id,
            'sync_status' => $this->syncStatus($event, $viewer, $isConnected),
            'can_update' => $event->cancelled_at === null
                && $viewer->can('update', $event)
                && $event->source !== 'task',
            'can_delete' => $event->cancelled_at === null && $viewer->can('delete', $event),
        ];
    }

    private function branchContext(
        Request $request,
        CalendarEventService $events,
        string $attemptedAction,
    ): ?Branch {
        $filters = $request->validate([
            'branch_context_id' => ['nullable', 'integer', Rule::exists('branches', 'id')],
        ]);

        if (! isset($filters['branch_context_id'])) {
            return null;
        }

        $branch = Branch::query()->findOrFail($filters['branch_context_id']);
        if (Gate::forUser($request->user())->allows('view', $branch)) {
            return $branch;
        }

        $events->recordAccessDenied($request->user(), $branch, null, $attemptedAction);
        Gate::authorize('view', $branch);

        return null;
    }

    private function ensureEventInBranchContext(
        User $actor,
        ?Branch $branchContext,
        CalendarEvent $event,
        CalendarEventService $events,
        string $attemptedAction,
    ): void {
        if ($branchContext === null || $event->isScheduledForBranch($branchContext)) {
            return;
        }

        $events->recordAccessDenied($actor, $branchContext, $event, $attemptedAction);
        abort(404);
    }

    private function authorizeEvent(
        User $actor,
        string $ability,
        CalendarEvent $event,
        CalendarEventService $events,
        string $attemptedAction,
    ): void {
        if (Gate::forUser($actor)->allows($ability, $event)) {
            return;
        }

        $events->recordAccessDenied($actor, null, $event, $attemptedAction);
        Gate::authorize($ability, $event);
    }

    private function constrainBySyncStatus(
        Builder $query,
        string $status,
        User $user,
        bool $isConnected,
    ): void {
        if (! $isConnected) {
            if ($status !== 'not_connected') {
                $query->whereRaw('1 = 0');
            }

            return;
        }

        if ($status === 'not_connected') {
            $query->whereRaw('1 = 0');

            return;
        }

        if ($status === 'pending') {
            $query->where(function (Builder $events) use ($user): void {
                $events->whereHas('syncs', fn (Builder $syncs) => $syncs
                    ->where('user_id', $user->id)
                    ->where('sync_status', 'pending'))
                    ->orWhereDoesntHave('syncs', fn (Builder $syncs) => $syncs->where('user_id', $user->id));
            });

            return;
        }

        $query->whereHas('syncs', fn (Builder $syncs) => $syncs
            ->where('user_id', $user->id)
            ->where('sync_status', $status));
    }

    private function scheduleStatus(CalendarEvent $event): string
    {
        if ($event->cancelled_at !== null) {
            return 'cancelled';
        }

        $hasEnded = $event->is_all_day
            ? $event->end_date?->lt(today()) ?? false
            : $event->ends_at?->lt(now()) ?? false;

        return $hasEnded ? 'completed' : 'scheduled';
    }

    private function syncStatus(CalendarEvent $event, User $viewer, bool $isConnected): string
    {
        if (! $isConnected) {
            return 'not_connected';
        }

        return $event->syncs->firstWhere('user_id', $viewer->id)?->sync_status ?? 'pending';
    }
}
