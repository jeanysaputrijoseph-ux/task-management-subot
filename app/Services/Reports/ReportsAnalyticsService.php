<?php

namespace App\Services\Reports;

use App\Models\Branch;
use App\Models\TaskAssignee;
use App\Models\TaskAssigneeCancellation;
use App\Models\TaskAssigneeDeadlineHistory;
use App\Models\TaskAssigneeStatusHistory;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator as LengthAwarePaginatorInstance;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReportsAnalyticsService
{
    private const WORKFLOW_CATEGORIES = [
        'todo' => ['label' => 'Belum Dimulai', 'color' => '#f0a43a'],
        'in_progress' => ['label' => 'Sedang Dikerjakan', 'color' => '#2e8bc0'],
        'completed' => ['label' => 'Selesai', 'color' => '#138575'],
    ];

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function build(User $user, array $filters): array
    {
        $period = $this->resolvePeriod($filters);
        $comparisonPeriod = $this->resolveComparisonPeriod($filters, $period);
        $baseAssignments = $this->baseAssignments($user, $filters);
        $trackingStartedAt = $this->trackingStartedAt();
        $historyAvailable = $trackingStartedAt === null
            || $period['start']->greaterThanOrEqualTo($trackingStartedAt);
        $stateAtPeriodEndAvailable = $trackingStartedAt === null
            || $period['end']->greaterThanOrEqualTo($trackingStartedAt);
        $summary = $this->summary($baseAssignments, $period, $historyAvailable, $stateAtPeriodEndAvailable);
        $trend = $this->trend($user, $filters, $period, $historyAvailable);
        $distribution = $this->statusDistribution($baseAssignments, $period, $stateAtPeriodEndAvailable);
        $branchPerformance = $this->branchPerformance(
            $user,
            $filters,
            $baseAssignments,
            $period,
            $stateAtPeriodEndAvailable,
            $historyAvailable,
        );
        $employeePerformance = $this->employeePerformance(
            $user,
            $filters,
            $baseAssignments,
            $period,
            $stateAtPeriodEndAvailable,
            $historyAvailable,
        );
        $assignments = $this->detailedAssignments($filters, $baseAssignments, $period);
        $comparison = $this->comparison(
            $baseAssignments,
            $period,
            $comparisonPeriod,
            $historyAvailable,
            $stateAtPeriodEndAvailable,
        );
        $reassignmentTargets = $this->reassignmentTargets($user);

        return [
            'period' => $period,
            'comparisonPeriod' => $comparisonPeriod,
            'summary' => $summary,
            'comparison' => $comparison,
            'trend' => $trend,
            'distribution' => $distribution['categories'],
            'distributionAvailable' => $distribution['available'],
            'distributionTotal' => $distribution['total'],
            'distributionStyle' => $this->distributionStyle($distribution['categories']),
            'branchPerformance' => $branchPerformance,
            'employeePerformance' => $employeePerformance,
            'assignments' => $assignments,
            'reassignmentTargets' => $reassignmentTargets,
            'historyTrackingStartedAt' => $trackingStartedAt,
            'historyAvailable' => $historyAvailable,
            'stateAtPeriodEndAvailable' => $stateAtPeriodEndAvailable,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{start: Carbon, end: Carbon}
     */
    public function resolvePeriod(array $filters): array
    {
        $now = now();

        [$start, $end] = match ($filters['period'] ?? 'this_month') {
            'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'this_week' => [$now->copy()->startOfWeek(), $now->copy()->endOfDay()],
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            'this_quarter' => [$now->copy()->startOfQuarter(), $now->copy()->endOfDay()],
            'last_quarter' => [$now->copy()->subQuarter()->startOfQuarter(), $now->copy()->subQuarter()->endOfQuarter()],
            'this_year' => [$now->copy()->startOfYear(), $now->copy()->endOfDay()],
            'last_year' => [$now->copy()->subYear()->startOfYear(), $now->copy()->subYear()->endOfYear()],
            'custom' => [
                Carbon::parse($filters['start'])->startOfDay(),
                Carbon::parse($filters['end'])->endOfDay(),
            ],
            default => [$now->copy()->startOfMonth(), $now->copy()->endOfDay()],
        };

        return ['start' => $start, 'end' => $end];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{start: Carbon, end: Carbon}  $period
     * @return array{start: Carbon, end: Carbon}
     */
    private function resolveComparisonPeriod(array $filters, array $period): array
    {
        $now = now();
        $previousEnd = $period['start']->copy()->subDay()->endOfDay();

        [$start, $end] = match ($filters['period'] ?? 'this_month') {
            'today' => [
                $period['start']->copy()->subDay()->startOfDay(),
                $period['start']->copy()->subDay()->endOfDay(),
            ],
            'this_week' => [
                $period['start']->copy()->subWeek()->startOfWeek(),
                $period['start']->copy()->subWeek()->addDays($now->dayOfWeekIso - 1)->endOfDay(),
            ],
            'last_month' => [
                $period['start']->copy()->subMonthNoOverflow()->startOfMonth(),
                $period['start']->copy()->subMonthNoOverflow()->endOfMonth(),
            ],
            'this_quarter' => [
                $period['start']->copy()->subQuarter()->startOfQuarter(),
                $period['start']->copy()->subQuarter()->addDays((int) $period['start']->diffInDays($period['end']))->endOfDay(),
            ],
            'last_quarter' => [
                $period['start']->copy()->subQuarter()->startOfQuarter(),
                $period['start']->copy()->subQuarter()->endOfQuarter(),
            ],
            'this_year' => [
                $period['start']->copy()->subYear()->startOfYear(),
                $period['start']->copy()->subYear()->addDays((int) $period['start']->diffInDays($period['end']))->endOfDay(),
            ],
            'last_year' => [
                $period['start']->copy()->subYear()->startOfYear(),
                $period['start']->copy()->subYear()->endOfYear(),
            ],
            'custom' => [
                $period['start']->copy()->subDays($period['start']->diffInDays($period['end']) + 1)->startOfDay(),
                $previousEnd,
            ],
            default => [
                $period['start']->copy()->subMonthNoOverflow()->startOfMonth(),
                $period['start']->copy()->subMonthNoOverflow()->day(min($now->day, $period['start']->copy()->subMonthNoOverflow()->daysInMonth))->endOfDay(),
            ],
        };

        return ['start' => $start, 'end' => $end];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function baseAssignments(User $user, array $filters): Builder
    {
        return TaskAssignee::query()
            ->whereNotNull('task_assignees.user_id')
            ->whereNotNull('task_assignees.branch_id')
            ->whereHas('task', fn (Builder $tasks): Builder => $tasks->where('personal', false))
            ->when($user->isBranchAdmin(), fn (Builder $query): Builder => $query->where('task_assignees.branch_id', $user->branch_id ?? 0))
            ->when(isset($filters['branch']), fn (Builder $query): Builder => $query->where('task_assignees.branch_id', $filters['branch']))
            ->when(isset($filters['division']), fn (Builder $query): Builder => $query->where('task_assignees.division_id', $filters['division']));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function detailedExportQuery(User $user, array $filters): Builder
    {
        $period = $this->resolvePeriod($filters);
        $query = $this->detailedAssignmentBuilder($filters, $this->baseAssignments($user, $filters), $period);

        return $query->reorder()->orderBy('task_assignees.id');
    }

    /**
     * @param  array{start: Carbon, end: Carbon}  $period
     * @return array<string, int|float|null>
     */
    private function summary(
        Builder $baseAssignments,
        array $period,
        bool $historyAvailable,
        bool $stateAtPeriodEndAvailable,
    ): array {
        $cohort = (clone $baseAssignments)->whereBetween('task_assignees.created_at', [$period['start'], $period['end']]);
        $totalAssignments = (clone $cohort)->count();
        $state = $this->periodStateQuery(clone $cohort, $period['end']);
        $stateRows = DB::query()->fromSub($state, 'period_assignments');
        $eligibleCohort = (clone $stateRows)
            ->whereNull('cancelled_by_period_end')
            ->where('assignment_ended_by_period_end', false)
            ->count();
        $activeCohort = (clone $stateRows)->where('assignment_ended_by_period_end', false);
        $completedCohort = $stateAtPeriodEndAvailable
            ? (clone $activeCohort)->where('workflow_at_period_end', 'completed')->count()
            : null;

        $completionHistory = $this->completedHistoryQuery($baseAssignments, $period['start'], $period['end']);
        $completedInPeriod = $historyAvailable
            ? (clone $completionHistory)->distinct()->count('task_assignee_id')
            : null;
        $knownCompletedInPeriod = $historyAvailable
            ? (clone $completionHistory)->whereNotNull('deadline_at')->distinct()->count('task_assignee_id')
            : null;
        $onTimeCompletedInPeriod = $historyAvailable
            ? (clone $completionHistory)
                ->whereNotNull('deadline_at')
                ->whereColumn('changed_at', '<=', 'deadline_at')
                ->distinct()
                ->count('task_assignee_id')
            : null;
        $cancelledInPeriod = $historyAvailable
            ? $this->cancellationQuery($baseAssignments, $period['start'], $period['end'])->distinct()->count('task_assignee_id')
            : null;
        $becameOverdue = $historyAvailable
            ? array_sum($this->becameOverdueByDate($baseAssignments, $period['start'], $period['end']))
            : null;
        $overdueAtPeriodEnd = $stateAtPeriodEndAvailable
            ? $this->countOverdueAt(
                (clone $baseAssignments)->where('task_assignees.created_at', '<=', $period['end']),
                $period['end'],
            )
            : null;

        $currentOverdue = (clone $baseAssignments)
            ->where('task_assignees.lifecycle_status', 'active')
            ->whereNotNull('task_assignees.deadline_at')
            ->where('task_assignees.deadline_at', '<', now())
            ->whereHas('status', fn (Builder $statuses): Builder => $statuses->where('progress', '!=', 'completed'))
            ->count();

        return [
            'total_assignments' => $totalAssignments,
            'completed_assignments' => $completedInPeriod,
            'in_progress_assignments' => $stateAtPeriodEndAvailable
                ? (clone $activeCohort)->where('workflow_at_period_end', 'in_progress')->count()
                : null,
            'not_started_assignments' => $stateAtPeriodEndAvailable
                ? (clone $activeCohort)->where('workflow_at_period_end', 'todo')->count()
                : null,
            'current_overdue' => $currentOverdue,
            'cancelled_assignments' => $cancelledInPeriod,
            'completion_rate' => $stateAtPeriodEndAvailable && $eligibleCohort > 0
                ? round($completedCohort / $eligibleCohort * 100, 1)
                : null,
            'on_time_completion_rate' => $completedInPeriod > 0 && $knownCompletedInPeriod === $completedInPeriod
                ? round($onTimeCompletedInPeriod / $completedInPeriod * 100, 1)
                : null,
            'became_overdue' => $becameOverdue,
            'overdue_at_period_end' => $overdueAtPeriodEnd,
        ];
    }

    private function trackingStartedAt(): ?Carbon
    {
        $startedAt = DB::table('reporting_metadata')->where('id', 1)->value('history_tracking_started_at');

        return $startedAt ? Carbon::parse($startedAt) : null;
    }

    private function completedHistoryQuery(Builder $baseAssignments, Carbon $start, Carbon $end): Builder
    {
        return TaskAssigneeStatusHistory::query()
            ->whereIn('task_assignee_id', (clone $baseAssignments)->select('task_assignees.id'))
            ->whereBetween('changed_at', [$start, $end])
            ->where('new_workflow_category', 'completed')
            ->where(fn (Builder $histories): Builder => $histories
                ->whereNull('previous_workflow_category')
                ->orWhere('previous_workflow_category', '!=', 'completed'));
    }

    private function cancellationQuery(Builder $baseAssignments, Carbon $start, Carbon $end): Builder
    {
        return TaskAssigneeCancellation::query()
            ->whereIn('task_assignee_id', (clone $baseAssignments)->select('task_assignees.id'))
            ->whereBetween('cancelled_at', [$start, $end]);
    }

    private function countOverdueAt(Builder $assignments, Carbon $at): int
    {
        $state = $this->periodStateQuery($assignments, $at);

        return DB::query()
            ->fromSub($state, 'period_assignments')
            ->where('assignment_ended_by_period_end', false)
            ->whereNotNull('deadline_at_at_period_end')
            ->where('deadline_at_at_period_end', '<', $at)
            ->where('workflow_at_period_end', '!=', 'completed')
            ->count();
    }

    private function periodStateQuery(Builder $assignments, Carbon $at): QueryBuilder
    {
        $assignments->select('task_assignees.*')
            ->selectSub(
                TaskAssigneeStatusHistory::query()
                    ->select('new_workflow_category')
                    ->whereColumn('task_assignee_id', 'task_assignees.id')
                    ->where('changed_at', '<=', $at)
                    ->orderByDesc('changed_at')
                    ->orderByDesc('id')
                    ->limit(1),
                'history_workflow_at_period_end',
            )
            ->selectSub(
                TaskAssigneeStatusHistory::query()
                    ->select('changed_at')
                    ->whereColumn('task_assignee_id', 'task_assignees.id')
                    ->where('new_workflow_category', 'completed')
                    ->where(fn (Builder $history): Builder => $history
                        ->whereNull('previous_workflow_category')
                        ->orWhere('previous_workflow_category', '!=', 'completed'))
                    ->where('changed_at', '<=', $at)
                    ->orderByDesc('changed_at')
                    ->orderByDesc('id')
                    ->limit(1),
                'completion_at_at_period_end',
            )
            ->selectSub(
                TaskAssigneeStatusHistory::query()
                    ->select('deadline_at')
                    ->whereColumn('task_assignee_id', 'task_assignees.id')
                    ->where('new_workflow_category', 'completed')
                    ->where(fn (Builder $history): Builder => $history
                        ->whereNull('previous_workflow_category')
                        ->orWhere('previous_workflow_category', '!=', 'completed'))
                    ->where('changed_at', '<=', $at)
                    ->orderByDesc('changed_at')
                    ->orderByDesc('id')
                    ->limit(1),
                'completion_deadline_at_at_period_end',
            )
            ->selectSub(
                TaskAssigneeDeadlineHistory::query()
                    ->select('new_deadline_at')
                    ->whereColumn('task_assignee_id', 'task_assignees.id')
                    ->where('changed_at', '<=', $at)
                    ->orderByDesc('changed_at')
                    ->orderByDesc('id')
                    ->limit(1),
                'history_deadline_at_period_end',
            )
            ->selectSub(
                TaskAssigneeStatusHistory::query()
                    ->select('new_task_status_id')
                    ->whereColumn('task_assignee_id', 'task_assignees.id')
                    ->where('changed_at', '<=', $at)
                    ->orderByDesc('changed_at')
                    ->orderByDesc('id')
                    ->limit(1),
                'history_status_id_at_period_end',
            )
            ->selectSub(
                TaskAssigneeCancellation::query()
                    ->select('id')
                    ->whereColumn('task_assignee_id', 'task_assignees.id')
                    ->where('cancelled_at', '<=', $at)
                    ->orderByDesc('cancelled_at')
                    ->orderByDesc('id')
                    ->limit(1),
                'cancelled_by_period_end',
            )
            ->selectRaw(
                'CASE WHEN task_assignees.lifecycle_ended_at IS NOT NULL AND task_assignees.lifecycle_ended_at <= ? THEN 1 ELSE 0 END AS assignment_ended_by_period_end',
                [$at],
            );

        return DB::query()
            ->fromSub($assignments->toBase(), 'period_assignments_source')
            ->select('period_assignments_source.*')
            ->selectRaw(
                'COALESCE(period_assignments_source.history_workflow_at_period_end, period_assignments_source.baseline_workflow_category) AS workflow_at_period_end',
            )
            ->selectRaw(
                'COALESCE(period_assignments_source.history_deadline_at_period_end, period_assignments_source.baseline_deadline_at) AS deadline_at_at_period_end',
            )
            ->selectRaw(
                'COALESCE(period_assignments_source.history_status_id_at_period_end, period_assignments_source.baseline_task_status_id) AS status_id_at_period_end',
            );
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{start: Carbon, end: Carbon}  $period
     * @return array{granularity: string, points: list<array<string, int|string|null>>, history_available: bool}
     */
    private function trend(User $user, array $filters, array $period, bool $historyAvailable): array
    {
        $granularity = $filters['trend'] ?? 'weekly';
        $buckets = [];
        $cursor = $period['start']->copy();

        while ($cursor->lessThanOrEqualTo($period['end'])) {
            $bucketStart = match ($granularity) {
                'daily' => $cursor->copy()->startOfDay(),
                'monthly' => $cursor->copy()->startOfMonth(),
                default => $cursor->copy()->startOfWeek(),
            };
            $key = $bucketStart->toDateString();
            $buckets[$key] ??= [
                'start' => $bucketStart,
                'created' => 0,
                'completed' => 0,
                'became_overdue' => 0,
            ];
            $cursor = match ($granularity) {
                'daily' => $bucketStart->copy()->addDay(),
                'monthly' => $bucketStart->copy()->addMonth(),
                default => $bucketStart->copy()->addWeek(),
            };
        }

        $createdByDate = (clone $this->baseAssignments($user, $filters))
            ->whereBetween('task_assignees.created_at', [$period['start'], $period['end']])
            ->selectRaw('DATE(task_assignees.created_at) AS event_date, COUNT(*) AS aggregate')
            ->groupBy('event_date')
            ->pluck('aggregate', 'event_date');

        foreach ($createdByDate as $date => $count) {
            $bucket = $this->bucketForDate($buckets, Carbon::parse($date), $granularity);
            if ($bucket !== null) {
                $buckets[$bucket]['created'] += (int) $count;
            }
        }

        $completedByDate = collect();
        $overdueByDate = [];
        if ($historyAvailable) {
            $completedByDate = $this->completedHistoryQuery(
                $this->baseAssignments($user, $filters),
                $period['start'],
                $period['end'],
            )
                ->selectRaw('DATE(changed_at) AS event_date, COUNT(DISTINCT task_assignee_id) AS aggregate')
                ->groupBy('event_date')
                ->pluck('aggregate', 'event_date');
            $overdueByDate = $this->becameOverdueByDate(
                $this->baseAssignments($user, $filters),
                $period['start'],
                $period['end'],
            );
        }

        foreach ($completedByDate as $date => $count) {
            $bucket = $this->bucketForDate($buckets, Carbon::parse($date), $granularity);
            if ($bucket !== null) {
                $buckets[$bucket]['completed'] += (int) $count;
            }
        }

        foreach ($overdueByDate as $date => $count) {
            $bucket = $this->bucketForDate($buckets, Carbon::parse($date), $granularity);
            if ($bucket !== null) {
                $buckets[$bucket]['became_overdue'] += $count;
            }
        }

        $maximum = max(1, ...array_values(array_map(
            fn (array $bucket): int => max($bucket['created'], $bucket['completed'], $bucket['became_overdue']),
            $buckets,
        )));
        $points = [];
        foreach ($buckets as $bucket) {
            $points[] = [
                'label' => match ($granularity) {
                    'daily' => $bucket['start']->locale('id')->translatedFormat('d M'),
                    'monthly' => $bucket['start']->locale('id')->translatedFormat('M Y'),
                    default => $bucket['start']->locale('id')->translatedFormat('d M'),
                },
                'created' => $bucket['created'],
                'completed' => $historyAvailable ? $bucket['completed'] : null,
                'became_overdue' => $historyAvailable ? $bucket['became_overdue'] : null,
                'created_height' => $bucket['created'] > 0 ? (int) round($bucket['created'] / $maximum * 100) : 0,
                'completed_height' => $historyAvailable
                    ? ($bucket['completed'] > 0 ? (int) round($bucket['completed'] / $maximum * 100) : 0)
                    : null,
                'overdue_height' => $historyAvailable
                    ? ($bucket['became_overdue'] > 0 ? (int) round($bucket['became_overdue'] / $maximum * 100) : 0)
                    : null,
            ];
        }

        return [
            'granularity' => $granularity,
            'points' => $points,
            'history_available' => $historyAvailable,
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $buckets
     */
    private function bucketForDate(array $buckets, Carbon $date, string $granularity): ?string
    {
        $start = match ($granularity) {
            'daily' => $date->copy()->startOfDay(),
            'monthly' => $date->copy()->startOfMonth(),
            default => $date->copy()->startOfWeek(),
        };
        $key = $start->toDateString();

        return array_key_exists($key, $buckets) ? $key : null;
    }

    /**
     * @param  array{start: Carbon, end: Carbon}  $period
     * @return array{available: bool, total: int, categories: list<array{key: string, label: string, count: int, percentage: float, color: string}>}
     */
    private function statusDistribution(Builder $baseAssignments, array $period, bool $available): array
    {
        $counts = $available
            ? DB::query()
                ->fromSub($this->periodStateQuery(
                    (clone $baseAssignments)->whereBetween('task_assignees.created_at', [$period['start'], $period['end']]),
                    $period['end'],
                ), 'period_assignments')
                ->whereNull('cancelled_by_period_end')
                ->where('assignment_ended_by_period_end', false)
                ->select('workflow_at_period_end')
                ->selectRaw('COUNT(*) AS aggregate')
                ->groupBy('workflow_at_period_end')
                ->pluck('aggregate', 'workflow_at_period_end')
            : collect();
        $total = (int) $counts->sum();
        $categories = collect(self::WORKFLOW_CATEGORIES)
            ->map(function (array $category, string $key) use ($counts, $total): array {
                $count = (int) $counts->get($key, 0);

                return [
                    'key' => $key,
                    'label' => $category['label'],
                    'count' => $count,
                    'percentage' => $total > 0 ? round($count / $total * 100, 1) : 0.0,
                    'color' => $category['color'],
                ];
            })
            ->values()
            ->all();

        return [
            'available' => $available,
            'total' => $total,
            'categories' => $categories,
        ];
    }

    /**
     * @param  list<array{key: string, label: string, count: int, percentage: float, color: string}>  $distribution
     */
    private function distributionStyle(array $distribution): string
    {
        $segments = [];
        $offset = 0.0;

        foreach ($distribution as $category) {
            if ($category['percentage'] <= 0) {
                continue;
            }

            $end = min(100, $offset + $category['percentage']);
            $segments[] = $category['color'].' '.$offset.'% '.$end.'%';
            $offset = $end;
        }

        return $segments === []
            ? 'conic-gradient(#e9efed 0% 100%)'
            : 'conic-gradient(from -90deg, '.implode(', ', $segments).')';
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{start: Carbon, end: Carbon}  $period
     * @return Collection<int, array<string, int|float|null|string>>
     */
    private function branchPerformance(
        User $user,
        array $filters,
        Builder $baseAssignments,
        array $period,
        bool $stateAvailable,
        bool $historyAvailable,
    ): LengthAwarePaginator {
        $groups = DB::query()
            ->fromSub($this->groupedPerformance(clone $baseAssignments, $period, 'branch', $stateAvailable), 'performance')
            ->leftJoinSub(
                $this->completionMetricsQuery($user, $filters, $period, 'branch_id'),
                'completion_metrics',
                fn (JoinClause $join): JoinClause => $join->on('performance.group_id', '=', 'completion_metrics.group_id'),
            )
            ->select('performance.*')
            ->addSelect(
                'completion_metrics.completed_assignments AS completed_in_period',
                'completion_metrics.known_completed_assignments',
                'completion_metrics.on_time_assignments',
            )
            ->get()
            ->keyBy('group_id');
        $cancellations = $historyAvailable
            ? $this->cancellationCounts($user, $filters, $period, 'branch_id')
            : collect();
        $currentOverdue = $this->currentOverdueCounts($user, $filters, 'branch_id');
        $branches = Branch::query()
            ->where(fn (Builder $query): Builder => $query->where('is_active', true)->orWhereHas('taskAssignments'))
            ->when($user->isBranchAdmin(), fn (Builder $query): Builder => $query->whereKey($user->branch_id ?? 0))
            ->when(isset($filters['branch']), fn (Builder $query): Builder => $query->whereKey($filters['branch']))
            ->when(isset($filters['division']), fn (Builder $query): Builder => $query->whereHas(
                'taskAssignments',
                fn (Builder $assignments): Builder => $assignments->where('division_id', $filters['division']),
            ))
            ->orderBy('name')
            ->get(['id', 'name']);

        $performance = $branches->map(function (Branch $branch) use ($groups, $cancellations, $currentOverdue, $stateAvailable, $historyAvailable): array {
            $metrics = $groups->get($branch->id);
            $total = (int) ($metrics->total_assignments ?? 0);
            $completed = $historyAvailable ? (int) ($metrics->completed_in_period ?? 0) : null;
            $eligible = (int) ($metrics->eligible_assignments ?? 0);
            $knownCompleted = (int) ($metrics->known_completed_assignments ?? 0);
            $cohortCompleted = (int) ($metrics->completed_at_period_end_assignments ?? 0);

            return [
                'id' => $branch->id,
                'name' => $branch->name,
                'total' => $total,
                'completed' => $completed,
                'in_progress' => $stateAvailable ? (int) ($metrics->in_progress_assignments ?? 0) : null,
                'not_started' => $stateAvailable ? (int) ($metrics->not_started_assignments ?? 0) : null,
                'overdue' => $stateAvailable ? (int) ($metrics->overdue_assignments ?? 0) : null,
                'current_overdue' => (int) $currentOverdue->get($branch->id, 0),
                'cancelled' => $historyAvailable ? (int) $cancellations->get($branch->id, 0) : null,
                'completion_rate' => $stateAvailable && $eligible > 0
                    ? round($cohortCompleted / $eligible * 100, 1)
                    : null,
                'on_time_rate' => $historyAvailable && $completed > 0 && $knownCompleted === $completed
                    ? round((int) $metrics->on_time_assignments / $completed * 100, 1)
                    : null,
            ];
        });

        $perPage = (int) ($filters['branch_per_page'] ?? 6);
        $currentPage = (int) ($filters['branch_page'] ?? 1);

        return (new LengthAwarePaginatorInstance(
            $performance->forPage($currentPage, $perPage)->values(),
            $performance->count(),
            $perPage,
            $currentPage,
            [
                'path' => LengthAwarePaginatorInstance::resolveCurrentPath(),
                'pageName' => 'branch_page',
            ],
        ))->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{start: Carbon, end: Carbon}  $period
     */
    private function employeePerformance(
        User $user,
        array $filters,
        Builder $baseAssignments,
        array $period,
        bool $stateAvailable,
        bool $historyAvailable,
    ): LengthAwarePaginator {
        $query = DB::query()
            ->fromSub($this->groupedPerformance(
                $this->applyEmployeeSearch(clone $baseAssignments, $filters['employee_q'] ?? null),
                $period,
                'employee',
                $stateAvailable,
            ), 'performance')
            ->leftJoinSub(
                $this->completionMetricsQuery($user, $filters, $period, 'user_id'),
                'completion_metrics',
                fn (JoinClause $join): JoinClause => $join->on('performance.group_id', '=', 'completion_metrics.group_id'),
            )
            ->select('performance.*')
            ->addSelect(
                'completion_metrics.completed_assignments AS completed_in_period',
                'completion_metrics.known_completed_assignments',
                'completion_metrics.on_time_assignments',
            );
        $sort = [
            'name' => 'employee_name',
            'total' => 'total_assignments',
            'completed' => 'completed_in_period',
            'in_progress' => 'in_progress_assignments',
            'not_started' => 'not_started_assignments',
            'overdue' => 'overdue_assignments',
        ][$filters['employee_sort'] ?? 'name'];
        $query->orderBy($sort, $filters['employee_direction'] ?? 'asc')
            ->orderBy('performance.group_id');

        $employees = $query
            ->paginate((int) ($filters['employee_per_page'] ?? 6), ['*'], 'employee_page')
            ->withQueryString();
        $cancellations = $historyAvailable
            ? $this->cancellationCounts($user, $filters, $period, 'user_id')
            : collect();
        $currentOverdue = $this->currentOverdueCounts($user, $filters, 'user_id');
        $employees->getCollection()->transform(function (object $employee) use ($cancellations, $currentOverdue, $stateAvailable, $historyAvailable): array {
            $total = (int) $employee->total_assignments;
            $completed = $historyAvailable ? (int) ($employee->completed_in_period ?? 0) : null;
            $eligible = (int) $employee->eligible_assignments;
            $knownCompleted = (int) $employee->known_completed_assignments;
            $cohortCompleted = (int) $employee->completed_at_period_end_assignments;

            return [
                'id' => (int) $employee->group_id,
                'name' => $employee->employee_name ?? 'Pengguna dihapus',
                'branch' => $employee->branch_name ?? 'Cabang tidak tersedia',
                'division' => $employee->division_name ?? 'Divisi tidak tersedia',
                'total' => $total,
                'completed' => $completed,
                'in_progress' => $stateAvailable ? (int) $employee->in_progress_assignments : null,
                'not_started' => $stateAvailable ? (int) $employee->not_started_assignments : null,
                'overdue' => $stateAvailable ? (int) $employee->overdue_assignments : null,
                'current_overdue' => (int) $currentOverdue->get($employee->group_id, 0),
                'cancelled' => $historyAvailable ? (int) $cancellations->get($employee->group_id, 0) : null,
                'completion_rate' => $stateAvailable && $eligible > 0
                    ? round($cohortCompleted / $eligible * 100, 1)
                    : null,
                'on_time_rate' => $historyAvailable && $completed > 0 && $knownCompleted === $completed
                    ? round((int) $employee->on_time_assignments / $completed * 100, 1)
                    : null,
            ];
        });

        return $employees;
    }

    /**
     * @param  array{start: Carbon, end: Carbon}  $period
     */
    private function groupedPerformance(
        Builder $baseAssignments,
        array $period,
        string $groupBy,
        bool $stateAvailable,
    ): QueryBuilder {
        $state = $this->periodStateQuery(
            $baseAssignments->whereBetween('task_assignees.created_at', [$period['start'], $period['end']]),
            $period['end'],
        );
        $groupColumn = $groupBy === 'branch' ? 'branch_id' : 'user_id';
        $query = DB::query()
            ->fromSub($state, 'period_assignments')
            ->leftJoin('users', 'users.id', '=', 'period_assignments.user_id')
            ->leftJoin('branches', 'branches.id', '=', 'period_assignments.branch_id')
            ->leftJoin('divisions', 'divisions.id', '=', 'period_assignments.division_id')
            ->select("period_assignments.{$groupColumn} AS group_id")
            ->selectRaw('COUNT(*) AS total_assignments')
            ->selectRaw(
                'SUM(CASE WHEN period_assignments.cancelled_by_period_end IS NULL AND period_assignments.assignment_ended_by_period_end = 0 THEN 1 ELSE 0 END) AS eligible_assignments',
            )
            ->selectRaw($stateAvailable
                ? "SUM(CASE WHEN period_assignments.assignment_ended_by_period_end = 0 AND period_assignments.workflow_at_period_end = 'completed' THEN 1 ELSE 0 END) AS completed_at_period_end_assignments"
                : '0 AS completed_at_period_end_assignments')
            ->selectRaw($stateAvailable
                ? "SUM(CASE WHEN period_assignments.assignment_ended_by_period_end = 0 AND period_assignments.workflow_at_period_end = 'in_progress' THEN 1 ELSE 0 END) AS in_progress_assignments"
                : '0 AS in_progress_assignments')
            ->selectRaw($stateAvailable
                ? "SUM(CASE WHEN period_assignments.assignment_ended_by_period_end = 0 AND period_assignments.workflow_at_period_end = 'todo' THEN 1 ELSE 0 END) AS not_started_assignments"
                : '0 AS not_started_assignments')
            ->selectRaw($stateAvailable
                ? "SUM(CASE WHEN period_assignments.assignment_ended_by_period_end = 0 AND period_assignments.workflow_at_period_end <> 'completed' AND period_assignments.deadline_at_at_period_end IS NOT NULL AND period_assignments.deadline_at_at_period_end < ? THEN 1 ELSE 0 END) AS overdue_assignments"
                : '0 AS overdue_assignments', $stateAvailable ? [$period['end']] : [])
            ->groupBy("period_assignments.{$groupColumn}");

        if ($groupBy === 'employee') {
            $query->addSelect('users.name AS employee_name', 'branches.name AS branch_name', 'divisions.name AS division_name')
                ->groupBy('users.name', 'branches.name', 'divisions.name');
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{start: Carbon, end: Carbon}  $period
     */
    private function completionMetricsQuery(
        User $user,
        array $filters,
        array $period,
        string $groupColumn,
    ): QueryBuilder {
        return DB::table('task_assignees')
            ->join('task_assignee_status_histories as histories', 'histories.task_assignee_id', '=', 'task_assignees.id')
            ->join('tasks', 'tasks.id', '=', 'task_assignees.task_id')
            ->whereIn('task_assignees.id', (clone $this->baseAssignments($user, $filters))->select('task_assignees.id'))
            ->whereBetween('histories.changed_at', [$period['start'], $period['end']])
            ->where('histories.new_workflow_category', 'completed')
            ->where(fn (QueryBuilder $query): QueryBuilder => $query
                ->whereNull('histories.previous_workflow_category')
                ->orWhere('histories.previous_workflow_category', '!=', 'completed'))
            ->selectRaw("task_assignees.{$groupColumn} AS group_id")
            ->selectRaw('COUNT(DISTINCT task_assignees.id) AS completed_assignments')
            ->selectRaw(
                'COUNT(DISTINCT CASE WHEN histories.deadline_at IS NOT NULL THEN task_assignees.id END) AS known_completed_assignments',
            )
            ->selectRaw(
                'COUNT(DISTINCT CASE WHEN histories.deadline_at IS NOT NULL AND histories.changed_at <= histories.deadline_at THEN task_assignees.id END) AS on_time_assignments',
            )
            ->groupBy("task_assignees.{$groupColumn}");
    }

    private function applyEmployeeSearch(Builder $query, ?string $search): Builder
    {
        if (filled($search)) {
            $pattern = '%'.trim($search).'%';
            $query->whereHas('user', fn (Builder $users): Builder => $users
                ->where('name', 'like', $pattern)
                ->orWhere('username', 'like', $pattern));
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{start: Carbon, end: Carbon}  $period
     * @return Collection<int, int>
     */
    private function cancellationCounts(User $user, array $filters, array $period, string $groupColumn): Collection
    {
        $query = DB::table('task_assignee_cancellations as cancellations')
            ->join('task_assignees as assignments', 'assignments.id', '=', 'cancellations.task_assignee_id')
            ->join('tasks', 'tasks.id', '=', 'assignments.task_id')
            ->where('tasks.personal', false)
            ->whereNull('tasks.deleted_at')
            ->whereBetween('cancellations.cancelled_at', [$period['start'], $period['end']])
            ->when($user->isBranchAdmin(), fn (QueryBuilder $query): QueryBuilder => $query->where('assignments.branch_id', $user->branch_id ?? 0))
            ->when(isset($filters['branch']), fn (QueryBuilder $query): QueryBuilder => $query->where('assignments.branch_id', $filters['branch']))
            ->when(isset($filters['division']), fn (QueryBuilder $query): QueryBuilder => $query->where('assignments.division_id', $filters['division']))
            ->select("assignments.{$groupColumn}")
            ->selectRaw('COUNT(DISTINCT cancellations.task_assignee_id) AS aggregate')
            ->groupBy("assignments.{$groupColumn}");

        return $query->pluck('aggregate', $groupColumn);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, int>
     */
    private function currentOverdueCounts(User $user, array $filters, string $groupColumn): Collection
    {
        return (clone $this->baseAssignments($user, $filters))
            ->where('task_assignees.lifecycle_status', 'active')
            ->whereNotNull('task_assignees.deadline_at')
            ->where('task_assignees.deadline_at', '<', now())
            ->whereHas('status', fn (Builder $statuses): Builder => $statuses->where('progress', '!=', 'completed'))
            ->select("task_assignees.{$groupColumn}")
            ->selectRaw('COUNT(*) AS aggregate')
            ->groupBy("task_assignees.{$groupColumn}")
            ->pluck('aggregate', $groupColumn);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{start: Carbon, end: Carbon}  $period
     */
    private function detailedAssignments(
        array $filters,
        Builder $baseAssignments,
        array $period,
    ): LengthAwarePaginator {
        return $this->detailedAssignmentBuilder($filters, clone $baseAssignments, $period)
            ->paginate((int) ($filters['assignment_per_page'] ?? 6), ['task_assignees.*'], 'assignment_page')
            ->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{start: Carbon, end: Carbon}  $period
     */
    private function detailedAssignmentBuilder(
        array $filters,
        Builder $baseAssignments,
        array $period,
    ): Builder {
        return $baseAssignments
            ->when(
                ! isset($filters['task_id']),
                fn (Builder $query): Builder => $query->whereBetween('task_assignees.created_at', [$period['start'], $period['end']]),
            )
            ->when(isset($filters['task_id']), fn (Builder $query): Builder => $query->where('task_assignees.task_id', $filters['task_id']))
            ->when(filled($filters['task_q'] ?? null), function (Builder $query) use ($filters): void {
                $pattern = '%'.trim($filters['task_q']).'%';
                $query->whereHas('task', fn (Builder $tasks): Builder => $tasks->where('title', 'like', $pattern));
            })
            ->when(filled($filters['task_employee'] ?? null), function (Builder $query) use ($filters): void {
                $pattern = '%'.trim($filters['task_employee']).'%';
                $query->whereHas('user', fn (Builder $users): Builder => $users
                    ->where('name', 'like', $pattern)
                    ->orWhere('username', 'like', $pattern));
            })
            ->when(isset($filters['task_status']), fn (Builder $query): Builder => $query->whereHas(
                'status',
                fn (Builder $statuses): Builder => $statuses->where('slug', $filters['task_status']),
            ))
            ->when(isset($filters['task_priority']), fn (Builder $query): Builder => $query->whereHas(
                'task',
                fn (Builder $tasks): Builder => $tasks->where('priority', $filters['task_priority']),
            ))
            ->when(($filters['task_overdue'] ?? null) === 'yes', function (Builder $query): void {
                $query->where('task_assignees.lifecycle_status', 'active')
                    ->whereNotNull('task_assignees.deadline_at')
                    ->where('task_assignees.deadline_at', '<', now())
                    ->whereHas('status', fn (Builder $statuses): Builder => $statuses->where('progress', '!=', 'completed'));
            })
            ->when(($filters['task_overdue'] ?? null) === 'no', function (Builder $query): void {
                $query->where(function (Builder $notOverdue): void {
                    $notOverdue->where('task_assignees.lifecycle_status', '!=', 'active')
                        ->orWhereNull('task_assignees.deadline_at')
                        ->orWhere('task_assignees.deadline_at', '>=', now())
                        ->orWhereHas('status', fn (Builder $statuses): Builder => $statuses->where('progress', 'completed'));
                });
            })
            ->with([
                'task.creator',
                'user',
                'branch',
                'division',
                'status',
                'cancellations.cancelledBy',
                'reassignments.newAssignee',
            ])
            ->orderByDesc('task_assignees.created_at')
            ->orderByDesc('task_assignees.id');
    }

    /**
     * @return Collection<int, User>
     */
    private function reassignmentTargets(User $user): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->whereIn('role', $user->isSuperAdmin() ? ['staff', 'branch_admin'] : ['staff'])
            ->whereNotNull('branch_id')
            ->whereNotNull('division_id')
            ->whereHas('branch', fn (Builder $branches): Builder => $branches->where('is_active', true))
            ->whereHas('division', fn (Builder $divisions): Builder => $divisions
                ->where('is_active', true)
                ->whereColumn('divisions.branch_id', 'users.branch_id'))
            ->when($user->isBranchAdmin(), fn (Builder $query): Builder => $query->where('branch_id', $user->branch_id ?? 0))
            ->with(['branch:id,name', 'division:id,name'])
            ->select(['id', 'name', 'branch_id', 'division_id'])
            ->orderBy('name')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{start: Carbon, end: Carbon}  $period
     * @return array<string, mixed>
     */
    private function comparison(
        Builder $baseAssignments,
        array $period,
        array $comparisonPeriod,
        bool $historyAvailable,
        bool $stateAvailable,
    ): array {
        $trackingStartedAt = $this->trackingStartedAt();
        $comparisonHistoryAvailable = $trackingStartedAt === null
            || $comparisonPeriod['start']->greaterThanOrEqualTo($trackingStartedAt);
        $comparisonStateAvailable = $trackingStartedAt === null
            || $comparisonPeriod['end']->greaterThanOrEqualTo($trackingStartedAt);
        $current = $this->comparisonMetrics($baseAssignments, $period, $historyAvailable, $stateAvailable);
        $previous = $this->comparisonMetrics(
            $baseAssignments,
            $comparisonPeriod,
            $comparisonHistoryAvailable,
            $comparisonStateAvailable,
        );

        return [
            'assignments_created' => $this->compareValues($current['assignments_created'], $previous['assignments_created']),
            'completed' => $this->compareValues($current['completed'], $previous['completed']),
            'completion_rate' => $this->compareValues($current['completion_rate'], $previous['completion_rate'], true),
        ];
    }

    /**
     * @param  array{start: Carbon, end: Carbon}  $period
     * @return array{assignments_created: int, completed: int|null, completion_rate: float|null}
     */
    private function comparisonMetrics(
        Builder $baseAssignments,
        array $period,
        bool $historyAvailable,
        bool $stateAvailable,
    ): array {
        $cohort = (clone $baseAssignments)->whereBetween('task_assignees.created_at', [$period['start'], $period['end']]);
        $created = (clone $cohort)->count();
        $completed = $historyAvailable
            ? (clone $this->completedHistoryQuery($baseAssignments, $period['start'], $period['end']))
                ->distinct()
                ->count('task_assignee_id')
            : null;
        $rate = null;

        if ($stateAvailable) {
            $state = DB::query()->fromSub($this->periodStateQuery(clone $cohort, $period['end']), 'period_assignments');
            $eligible = (clone $state)
                ->whereNull('cancelled_by_period_end')
                ->where('assignment_ended_by_period_end', false)
                ->count();
            $completedCohort = (clone $state)
                ->whereNull('cancelled_by_period_end')
                ->where('assignment_ended_by_period_end', false)
                ->where('workflow_at_period_end', 'completed')
                ->count();

            if ($eligible > 0) {
                $rate = round($completedCohort / $eligible * 100, 1);
            }
        }

        return [
            'assignments_created' => $created,
            'completed' => $completed,
            'completion_rate' => $rate,
        ];
    }

    /**
     * @return array{current: int|float|null, previous: int|float|null, absolute_change: int|float|null, percentage_change: float|null, percentage_points: float|null}
     */
    private function compareValues(int|float|null $current, int|float|null $previous, bool $isRate = false): array
    {
        $change = $current !== null && $previous !== null ? round($current - $previous, 1) : null;

        return [
            'current' => $current,
            'previous' => $previous,
            'absolute_change' => $change,
            'percentage_change' => $change !== null && $previous !== 0
                ? round($change / $previous * 100, 1)
                : null,
            'percentage_points' => $isRate ? $change : null,
        ];
    }

    /**
     * @return array<string, int>
     */
    private function becameOverdueByDate(Builder $baseAssignments, Carbon $start, Carbon $end): array
    {
        $counts = [];
        (clone $baseAssignments)
            ->whereNotNull('history_tracking_started_at')
            ->where('history_tracking_started_at', '<=', $end)
            ->where('task_assignees.created_at', '<=', $end)
            ->with([
                'statusHistories' => fn (HasMany $histories): HasMany => $histories
                    ->where('changed_at', '<=', $end)
                    ->orderBy('changed_at')
                    ->orderBy('id'),
                'deadlineHistories' => fn (HasMany $histories): HasMany => $histories
                    ->where('changed_at', '<=', $end)
                    ->orderBy('changed_at')
                    ->orderBy('id'),
            ])
            ->chunkById(200, function (Collection $assignments) use ($start, $end, &$counts): void {
                foreach ($assignments as $assignment) {
                    $eventAt = $this->firstOverdueAt($assignment, $end);
                    if ($eventAt && $eventAt->betweenIncluded($start, $end)) {
                        $date = $eventAt->toDateString();
                        $counts[$date] = ($counts[$date] ?? 0) + 1;
                    }
                }
            });

        return $counts;
    }

    private function firstOverdueAt(TaskAssignee $assignment, Carbon $end): ?Carbon
    {
        $trackingStartedAt = $assignment->history_tracking_started_at;
        if (! $trackingStartedAt) {
            return null;
        }

        $baselineDeadline = $assignment->baseline_deadline_at;
        $baselineCategory = $assignment->baseline_workflow_category;
        $deadlineVersions = [[
            'effective_at' => $trackingStartedAt,
            'deadline_at' => $baselineDeadline,
            'initial' => true,
        ]];

        foreach ($assignment->deadlineHistories as $history) {
            if ($history->changed_at->lessThan($trackingStartedAt)) {
                continue;
            }

            if ($history->previous_deadline_at === null
                && $baselineDeadline?->equalTo($history->new_deadline_at)
                && $history->changed_at->equalTo($trackingStartedAt)) {
                continue;
            }

            $deadlineVersions[] = [
                'effective_at' => $history->changed_at,
                'deadline_at' => $history->new_deadline_at,
                'initial' => false,
            ];
        }

        $candidates = [];
        foreach ($deadlineVersions as $index => $version) {
            $deadline = $version['deadline_at'];
            if (! $deadline) {
                continue;
            }

            $effectiveAt = $version['effective_at'];
            if ($index === 0 && $deadline->lessThan($trackingStartedAt)) {
                continue;
            }

            $candidate = $deadline->greaterThanOrEqualTo($effectiveAt)
                ? $deadline->copy()->addSecond()
                : ($version['initial'] ? null : $effectiveAt->copy());
            if (! $candidate || $candidate->greaterThan($end)) {
                continue;
            }

            $nextVersion = $deadlineVersions[$index + 1] ?? null;
            if ($nextVersion && $candidate->greaterThanOrEqualTo($nextVersion['effective_at'])) {
                continue;
            }

            $candidates[] = $candidate;
        }

        foreach ($assignment->statusHistories as $history) {
            if ($history->changed_at->lessThan($trackingStartedAt)
                || $history->previous_workflow_category !== 'completed'
                || $history->new_workflow_category === 'completed') {
                continue;
            }

            $deadlineAtTransition = $this->deadlineAt($deadlineVersions, $history->changed_at);
            if ($deadlineAtTransition && $deadlineAtTransition->lessThan($history->changed_at)) {
                $candidates[] = $history->changed_at->copy();
            }
        }

        usort($candidates, fn (Carbon $left, Carbon $right): int => $left->getTimestamp() <=> $right->getTimestamp());
        $initiallyOverdue = $baselineDeadline
            && $baselineDeadline->lessThan($trackingStartedAt)
            && $baselineCategory !== 'completed';

        foreach ($candidates as $candidate) {
            if ($initiallyOverdue) {
                return null;
            }

            if ($assignment->lifecycle_ended_at?->lessThanOrEqualTo($candidate)) {
                return null;
            }

            if ($this->workflowAt($assignment, $candidate) === 'completed') {
                continue;
            }

            return $candidate;
        }

        return null;
    }

    /**
     * @param  list<array{effective_at: Carbon, deadline_at: Carbon|null, initial: bool}>  $deadlineVersions
     */
    private function deadlineAt(array $deadlineVersions, Carbon $at): ?Carbon
    {
        $effectiveDeadline = null;
        foreach ($deadlineVersions as $version) {
            if ($version['effective_at']->greaterThan($at)) {
                break;
            }

            $effectiveDeadline = $version['deadline_at'];
        }

        return $effectiveDeadline;
    }

    private function workflowAt(TaskAssignee $assignment, Carbon $at): ?string
    {
        $category = $assignment->baseline_workflow_category;
        foreach ($assignment->statusHistories as $history) {
            if ($history->changed_at->greaterThan($at)) {
                break;
            }

            $category = $history->new_workflow_category;
        }

        return $category;
    }
}
