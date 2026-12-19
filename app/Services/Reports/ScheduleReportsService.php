<?php

namespace App\Services\Reports;

use App\Models\CalendarEvent;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ScheduleReportsService
{
    private const PAGE_SIZE_OPTIONS = [12, 24];

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{start: Carbon, end: Carbon}  $period
     * @return array<string, mixed>
     */
    public function build(User $user, array $filters, array $period): array
    {
        $events = $this->filteredEvents($user, $filters, $period);
        $statusCounts = [
            'scheduled' => $this->constrainStatus(clone $events, 'scheduled')->count(),
            'completed' => $this->constrainStatus(clone $events, 'completed')->count(),
            'cancelled' => $this->constrainStatus(clone $events, 'cancelled')->count(),
        ];
        $typeCounts = (clone $events)
            ->select('event_type')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('event_type')
            ->pluck('total', 'event_type');
        $sourceCounts = (clone $events)
            ->select('source')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('source')
            ->pluck('total', 'source');
        $eventIds = (clone $events)->select('calendar_events.id');
        $participants = DB::table('calendar_event_user')
            ->whereIn('calendar_event_id', $eventIds)
            ->count();

        return [
            'period' => $period,
            'summary' => [
                'total' => (clone $events)->count(),
                ...$statusCounts,
                'participants' => $participants,
                'manual' => (int) $sourceCounts->get('manual', 0),
                'google' => (int) $sourceCounts->get('google', 0),
            ],
            'typeBreakdown' => collect(CalendarEvent::EVENT_TYPES)
                ->map(fn (string $type): array => [
                    'key' => $type,
                    'label' => CalendarEvent::EVENT_TYPE_LABELS[$type],
                    'count' => (int) $typeCounts->get($type, 0),
                ])
                ->all(),
            'branchPerformance' => $this->branchPerformance($events),
            'divisionPerformance' => $this->divisionPerformance($events),
            'trend' => $this->trend($events, $period, $filters['trend'] ?? 'weekly'),
            'events' => $this->eventDetails($events, $filters),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{start: Carbon, end: Carbon}  $period
     */
    public function filteredEvents(User $user, array $filters, array $period): Builder
    {
        $query = CalendarEvent::query()
            ->visibleTo($user)
            ->where('source', '!=', 'task')
            ->where(function (Builder $events) use ($period): void {
                $events->where(function (Builder $allDay) use ($period): void {
                    $allDay->where('is_all_day', true)
                        ->whereDate('start_date', '<=', $period['end']->toDateString())
                        ->whereDate('end_date', '>=', $period['start']->toDateString());
                })->orWhere(function (Builder $timed) use ($period): void {
                    $timed->where('is_all_day', false)
                        ->where('starts_at', '<=', $period['end'])
                        ->where('ends_at', '>=', $period['start']);
                });
            })
            ->when(
                ! (bool) ($filters['include_personal'] ?? false),
                fn (Builder $events): Builder => $events
                    ->where('event_type', '!=', 'personal')
                    ->where('visibility', '!=', 'private'),
            )
            ->when(isset($filters['schedule_type']), fn (Builder $events): Builder => $events->where('event_type', $filters['schedule_type']))
            ->when(isset($filters['schedule_source']), fn (Builder $events): Builder => $events->where('source', $filters['schedule_source']))
            ->when(filled($filters['schedule_q'] ?? null), fn (Builder $events): Builder => $events
                ->where('title', 'like', '%'.trim($filters['schedule_q']).'%'))
            ->when(isset($filters['participant']), fn (Builder $events): Builder => $events
                ->whereHas('participants', fn (Builder $participants): Builder => $participants->whereKey($filters['participant'])))
            ->when(isset($filters['branch']), fn (Builder $events): Builder => $this->constrainBranch($events, (int) $filters['branch']));

        return isset($filters['schedule_status']) && $filters['schedule_status'] !== 'all'
            ? $this->constrainStatus($query, $filters['schedule_status'])
            : $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{start: Carbon, end: Carbon}  $period
     * @return Collection<int, array<string, mixed>>
     */
    public function exportRows(User $user, array $filters, array $period): Collection
    {
        return $this->filteredEvents($user, $filters, $period)
            ->with(['creator', 'owner', 'branch', 'branches', 'participants'])
            ->withCount('participants')
            ->orderByRaw('CASE WHEN is_all_day = 1 THEN start_date ELSE DATE(starts_at) END')
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get()
            ->map(fn (CalendarEvent $event): array => $this->presentEvent($event));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function eventDetails(Builder $events, array $filters): LengthAwarePaginator
    {
        $pageSize = (int) ($filters['schedule_per_page'] ?? self::PAGE_SIZE_OPTIONS[0]);
        if (! in_array($pageSize, self::PAGE_SIZE_OPTIONS, true)) {
            $pageSize = self::PAGE_SIZE_OPTIONS[0];
        }

        $paginator = $events
            ->with(['creator', 'owner', 'branch', 'branches', 'participants'])
            ->withCount('participants')
            ->orderByRaw('CASE WHEN is_all_day = 1 THEN start_date ELSE DATE(starts_at) END')
            ->orderBy('starts_at')
            ->orderBy('id')
            ->paginate($pageSize, ['calendar_events.*'], 'schedule_page')
            ->withQueryString();

        $paginator->getCollection()->transform(fn (CalendarEvent $event): array => $this->presentEvent($event));

        return $paginator;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentEvent(CalendarEvent $event): array
    {
        $status = $this->status($event);
        $branchNames = $event->branches->pluck('name')->filter()->unique()->values();
        if ($branchNames->isEmpty() && $event->branch !== null) {
            $branchNames->push($event->branch->name);
        } elseif ($branchNames->isEmpty() && $event->is_all_branches) {
            $branchNames->push('Semua cabang');
        }

        return [
            'id' => $event->id,
            'title' => $event->title,
            'description' => $event->description,
            'meeting_url' => $event->meeting_url,
            'event_type' => $event->event_type,
            'type_label' => CalendarEvent::EVENT_TYPE_LABELS[$event->event_type] ?? 'Jadwal',
            'source' => $event->source,
            'source_label' => $event->source === 'google' ? 'Google Calendar' : 'Manual',
            'status' => $status,
            'status_label' => [
                'scheduled' => 'Terjadwal',
                'completed' => 'Selesai',
                'cancelled' => 'Dibatalkan',
            ][$status],
            'is_all_day' => $event->is_all_day,
            'date_label' => $event->is_all_day
                ? $this->dateRange($event->start_date, $event->end_date)
                : $this->dateRange($event->starts_at, $event->ends_at),
            'time_label' => $event->is_all_day
                ? 'Sepanjang hari'
                : $event->starts_at?->locale('id')->translatedFormat('H:i')
                    .' – '.$event->ends_at?->locale('id')->translatedFormat('H:i'),
            'branch_label' => $branchNames->join(', '),
            'creator' => $event->creator?->name ?? 'Pengguna dihapus',
            'owner' => $event->owner?->name ?? 'Tidak tersedia',
            'participants_count' => (int) $event->participants_count,
            'participant_names' => $event->participants->pluck('name')->all(),
            'visibility' => $event->visibility,
        ];
    }

    private function dateRange(?Carbon $start, ?Carbon $end): string
    {
        if ($start === null || $end === null) {
            return 'Tanggal tidak tersedia';
        }

        $startLabel = $start->locale('id')->translatedFormat('d M Y');
        $endLabel = $end->locale('id')->translatedFormat('d M Y');

        return $startLabel === $endLabel ? $startLabel : $startLabel.' – '.$endLabel;
    }

    /**
     * @return Collection<int, array{id: int, name: string, total: int}>
     */
    private function branchPerformance(Builder $events): Collection
    {
        $primaryBranches = (clone $events)
            ->whereNotNull('calendar_events.branch_id')
            ->selectRaw('calendar_events.id AS event_id, calendar_events.branch_id');
        $additionalBranches = DB::table('calendar_event_branch')
            ->whereIn('calendar_event_id', (clone $events)->select('calendar_events.id'))
            ->selectRaw('calendar_event_id AS event_id, branch_id');
        $eventBranches = $primaryBranches->union($additionalBranches);

        return DB::query()
            ->fromSub($eventBranches, 'event_branches')
            ->join('branches', 'branches.id', '=', 'event_branches.branch_id')
            ->select('branches.id', 'branches.name')
            ->selectRaw('COUNT(DISTINCT event_branches.event_id) AS total')
            ->groupBy('branches.id', 'branches.name')
            ->orderByDesc('total')
            ->orderBy('branches.name')
            ->get()
            ->map(static fn (object $branch): array => [
                'id' => (int) $branch->id,
                'name' => $branch->name,
                'total' => (int) $branch->total,
            ]);
    }

    /**
     * @return Collection<int, array{id: int, name: string, total: int}>
     */
    private function divisionPerformance(Builder $events): Collection
    {
        $eventIds = (clone $events)->select('calendar_events.id');
        $creators = (clone $events)
            ->whereNotNull('calendar_events.created_by')
            ->selectRaw('calendar_events.id AS event_id, calendar_events.created_by AS user_id');
        $owners = (clone $events)
            ->whereNotNull('calendar_events.owner_id')
            ->selectRaw('calendar_events.id AS event_id, calendar_events.owner_id AS user_id');
        $participants = DB::table('calendar_event_user')
            ->whereIn('calendar_event_id', $eventIds)
            ->selectRaw('calendar_event_id AS event_id, user_id');
        $involvedUsers = $creators->union($owners)->union($participants);

        return DB::query()
            ->fromSub($involvedUsers, 'event_users')
            ->join('users', 'users.id', '=', 'event_users.user_id')
            ->join('divisions', 'divisions.id', '=', 'users.division_id')
            ->leftJoin('branches', 'branches.id', '=', 'divisions.branch_id')
            ->select('divisions.id', 'divisions.name', 'branches.name AS branch_name')
            ->selectRaw('COUNT(DISTINCT event_users.event_id) AS total')
            ->groupBy('divisions.id', 'divisions.name', 'branches.name')
            ->orderByDesc('total')
            ->orderBy('divisions.name')
            ->get()
            ->map(static fn (object $division): array => [
                'id' => (int) $division->id,
                'name' => $division->name,
                'branch' => $division->branch_name ?? 'Cabang tidak tersedia',
                'total' => (int) $division->total,
            ]);
    }

    /**
     * @param  array{start: Carbon, end: Carbon}  $period
     * @return array{granularity: string, points: list<array{label: string, total: int}>}
     */
    private function trend(Builder $events, array $period, string $granularity): array
    {
        $cursor = $period['start']->copy();
        $buckets = [];

        while ($cursor->lessThanOrEqualTo($period['end'])) {
            $bucketStart = match ($granularity) {
                'daily' => $cursor->copy()->startOfDay(),
                'monthly' => $cursor->copy()->startOfMonth(),
                default => $cursor->copy()->startOfWeek(),
            };
            $buckets[$bucketStart->toDateString()] = 0;
            $cursor = match ($granularity) {
                'daily' => $bucketStart->copy()->addDay(),
                'monthly' => $bucketStart->copy()->addMonth(),
                default => $bucketStart->copy()->addWeek(),
            };
        }

        $dateExpression = 'CASE WHEN calendar_events.is_all_day = 1 THEN calendar_events.start_date ELSE DATE(calendar_events.starts_at) END';
        $dates = (clone $events)
            ->selectRaw("{$dateExpression} AS event_date")
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('event_date')
            ->get();

        foreach ($dates as $date) {
            $eventDate = Carbon::parse($date->event_date);
            if ($eventDate->lessThan($period['start'])) {
                $eventDate = $period['start']->copy();
            }

            $bucketStart = match ($granularity) {
                'daily' => $eventDate->copy()->startOfDay(),
                'monthly' => $eventDate->copy()->startOfMonth(),
                default => $eventDate->copy()->startOfWeek(),
            };
            $key = $bucketStart->toDateString();
            if (array_key_exists($key, $buckets)) {
                $buckets[$key] += (int) $date->total;
            }
        }

        return [
            'granularity' => $granularity,
            'points' => collect($buckets)
                ->map(fn (int $total, string $date): array => [
                    'label' => Carbon::parse($date)->locale('id')->translatedFormat(
                        match ($granularity) {
                            'daily' => 'd M',
                            'monthly' => 'M Y',
                            default => 'd M',
                        },
                    ),
                    'total' => $total,
                ])
                ->values()
                ->all(),
        ];
    }

    private function constrainStatus(Builder $events, string $status): Builder
    {
        return match ($status) {
            'cancelled' => $events->whereNotNull('cancelled_at'),
            'completed' => $events
                ->whereNull('cancelled_at')
                ->where(fn (Builder $completed): Builder => $completed
                    ->where(fn (Builder $allDay): Builder => $allDay
                        ->where('is_all_day', true)
                        ->whereDate('end_date', '<', today()))
                    ->orWhere(fn (Builder $timed): Builder => $timed
                        ->where('is_all_day', false)
                        ->where('ends_at', '<', now()))),
            'scheduled' => $events
                ->whereNull('cancelled_at')
                ->where(fn (Builder $scheduled): Builder => $scheduled
                    ->where(fn (Builder $allDay): Builder => $allDay
                        ->where('is_all_day', true)
                        ->whereDate('end_date', '>=', today()))
                    ->orWhere(fn (Builder $timed): Builder => $timed
                        ->where('is_all_day', false)
                        ->where('ends_at', '>=', now()))),
            default => $events,
        };
    }

    private function status(CalendarEvent $event): string
    {
        if ($event->cancelled_at !== null) {
            return 'cancelled';
        }

        $hasEnded = $event->is_all_day
            ? $event->end_date?->lt(today()) ?? false
            : $event->ends_at?->lt(now()) ?? false;

        return $hasEnded ? 'completed' : 'scheduled';
    }

    private function constrainBranch(Builder $events, int $branchId): Builder
    {
        return $events->where(function (Builder $scope) use ($branchId): void {
            $scope->where('calendar_events.branch_id', $branchId)
                ->orWhere('calendar_events.is_all_branches', true)
                ->orWhereHas('branches', fn (Builder $branches): Builder => $branches->whereKey($branchId))
                ->orWhereHas('participants', fn (Builder $participants): Builder => $participants->where('users.branch_id', $branchId));
        });
    }
}
