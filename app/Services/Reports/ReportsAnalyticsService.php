<?php

namespace App\Services\Reports;

use App\Models\Branch;
use App\Models\Division;
use App\Models\TaskAssignee;
use App\Models\TaskAssigneeCancellation;
use App\Models\TaskAssigneeDeadlineHistory;
use App\Models\TaskAssigneeStatusHistory;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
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
    public function build(User $user, array $filters, bool $forExport = false): array
    {
        $period = $this->resolvePeriod($filters);
        $comparisonPeriod = $this->resolveComparisonPeriod($filters, $period);
        $baseAssignments = $this->baseAssignments($user, $filters);
        $trackingStartedAt = $this->trackingStartedAt();
        $historyAvailable = $trackingStartedAt !== null
            && $period['start']->greaterThanOrEqualTo($trackingStartedAt);
        $stateAtPeriodEndAvailable = $historyAvailable;
        $summary = $this->summary($baseAssignments, $period, $historyAvailable);
        $trend = $this->trend($user, $filters, $period, $historyAvailable);
        $distribution = $this->statusDistribution($baseAssignments, $period, $stateAtPeriodEndAvailable);
        $branchComparison = $user->role === 'staff'
            ? collect()
            : $this->branchPerformance(
                $user,
                $filters,
                $baseAssignments,
                $period,
                $historyAvailable,
                $historyAvailable,
            );
        $branchPerformance = $forExport
            ? $branchComparison
            : $this->paginateBranchPerformance($branchComparison, $filters);
        $divisionPerformance = $user->role === 'staff'
            ? collect()
            : $this->divisionPerformance(
                $user,
                $filters,
                $baseAssignments,
                $period,
                $historyAvailable,
                $historyAvailable,
                ! $forExport,
            );
        $employeePerformance = $this->employeePerformance(
            $user,
            $filters,
            $baseAssignments,
            $period,
            $historyAvailable,
            $historyAvailable,
            ! $forExport,
        );
        $assignments = $historyAvailable
            ? $this->detailedAssignments($filters, $baseAssignments, $period)
            : new LengthAwarePaginatorInstance([], 0, (int) ($filters['assignment_per_page'] ?? 6), 1, [
                'path' => LengthAwarePaginatorInstance::resolveCurrentPath(),
                'pageName' => 'assignment_page',
            ]);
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
            'branchComparison' => $branchComparison,
            'divisionPerformance' => $divisionPerformance,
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
            ->when($user->role !== 'staff', fn (Builder $query): Builder => $query->whereNotNull('task_assignees.branch_id'))
            ->whereHas('task', fn (Builder $tasks): Builder => $tasks
                ->when($user->role !== 'staff', fn (Builder $query): Builder => $query->where('personal', false)))
            ->when($user->role === 'staff', fn (Builder $query): Builder => $query->where(function (Builder $assignments) use ($user): void {
                $assignments->where('task_assignees.user_id', $user->id)
                    ->orWhereHas('task', fn (Builder $tasks): Builder => $tasks->where('created_by', $user->id));
            }))
            ->when($user->isBranchAdmin(), fn (Builder $query): Builder => $query->where('task_assignees.branch_id', $user->branch_id ?? 0))
            ->when(isset($filters['branch']), fn (Builder $query): Builder => $query->where('task_assignees.branch_id', $filters['branch']))
            ->when(isset($filters['division']), fn (Builder $query): Builder => $query->where('task_assignees.division_id', $filters['division']))
            ->when(isset($filters['employee']), fn (Builder $query): Builder => $query->where('task_assignees.user_id', $filters['employee']));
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
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function buildExportData(User $user, array $filters): array
    {
        return $this->build($user, $filters, true);
    }

    /**
     * @param  array{start: Carbon, end: Carbon}  $period
     * @return array<string, int|float|null>
     */
    private function summary(
        Builder $baseAssignments,
        array $period,
        bool $historyAvailable,
    ): array {
        $cohort = $this->reportingCohort(clone $baseAssignments, $period);
        $currentOverdue = (clone $baseAssignments)
            ->where('task_assignees.lifecycle_status', 'active')
            ->whereNotNull('task_assignees.deadline_at')
            ->where('task_assignees.deadline_at', '<', now())
            ->whereHas('status', fn (Builder $statuses): Builder => $statuses->where('progress', '!=', 'completed'))
            ->count();

        if (! $historyAvailable) {
            return [
                'total_assignments' => null,
                'completed_assignments' => null,
                'in_progress_assignments' => null,
                'not_started_assignments' => null,
                'current_overdue' => $currentOverdue,
                'cancelled_assignments' => null,
                'completion_rate' => null,
                'on_time_completion_rate' => null,
                'became_overdue' => null,
                'overdue_at_period_end' => null,
            ];
        }

        $totalAssignments = (clone $cohort)->count();
        $state = $this->periodStateQuery(clone $cohort, $period['end']);
        $stateRows = DB::query()->fromSub($state, 'period_assignments');
        $eligibleCohort = (clone $stateRows)
            ->whereNull('cancelled_by_period_end')
            ->where('assignment_ended_by_period_end', false)
            ->count();
        $activeCohort = (clone $stateRows)
            ->whereNull('cancelled_by_period_end')
            ->where('assignment_ended_by_period_end', false);
        $completedCohort = (clone $activeCohort)
            ->where('workflow_at_period_end', 'completed')
            ->count();

        $knownCompleted = (clone $activeCohort)
            ->where('workflow_at_period_end', 'completed')
            ->whereNotNull('completion_at_at_period_end')
            ->whereNotNull('completion_deadline_at_at_period_end')
            ->count();
        $onTimeCompleted = (clone $activeCohort)
            ->where('workflow_at_period_end', 'completed')
            ->whereNotNull('completion_at_at_period_end')
            ->whereNotNull('completion_deadline_at_at_period_end')
            ->whereColumn('completion_at_at_period_end', '<=', 'completion_deadline_at_at_period_end')
            ->count();
        $cancelledInPeriod = $this->cancellationQuery($cohort, $period['start'], $period['end'])
            ->distinct()
            ->count('task_assignee_id');

        return [
            'total_assignments' => $totalAssignments,
            'completed_assignments' => $completedCohort,
            'in_progress_assignments' => (clone $activeCohort)->where('workflow_at_period_end', 'in_progress')->count(),
            'not_started_assignments' => (clone $activeCohort)->where('workflow_at_period_end', 'todo')->count(),
            'current_overdue' => $currentOverdue,
            'cancelled_assignments' => $cancelledInPeriod,
            'completion_rate' => $eligibleCohort > 0
                ? round($completedCohort / $eligibleCohort * 100, 1)
                : null,
            'on_time_completion_rate' => $completedCohort > 0 && $knownCompleted === $completedCohort
                ? round($onTimeCompleted / $completedCohort * 100, 1)
                : null,
            'became_overdue' => array_sum($this->becameOverdueByDate($cohort, $period['start'], $period['end'])),
            'overdue_at_period_end' => $this->countOverdueAt(clone $cohort, $period['end']),
        ];
    }

    /**
     * Includes assignments active at the period start and assignments created during the period.
     *
     * @param  array{start: Carbon, end: Carbon}  $period
     */
    private function reportingCohort(Builder $assignments, array $period): Builder
    {
        $activeCarryovers = (clone $assignments)
            ->where('task_assignees.created_at', '<', $period['start'])
            ->where(function (Builder $activeAtStart) use ($period): void {
                $activeAtStart
                    ->whereNull('task_assignees.lifecycle_ended_at')
                    ->orWhere('task_assignees.lifecycle_ended_at', '>', $period['start']);
            });
        $completedBeforePeriod = DB::query()
            ->fromSub($this->periodStateQuery($activeCarryovers, $period['start']), 'carryovers_at_start')
            ->where('workflow_at_period_end', 'completed')
            ->select('carryovers_at_start.id');

        return $assignments
            ->where('task_assignees.created_at', '<=', $period['end'])
            ->where(function (Builder $cohort) use ($period, $completedBeforePeriod): void {
                $cohort->whereBetween('task_assignees.created_at', [$period['start'], $period['end']])
                    ->orWhere(function (Builder $carryover) use ($period, $completedBeforePeriod): void {
                        $carryover
                            ->where('task_assignees.created_at', '<', $period['start'])
                            ->where(function (Builder $activeAtStart) use ($period): void {
                                $activeAtStart
                                    ->whereNull('task_assignees.lifecycle_ended_at')
                                    ->orWhere('task_assignees.lifecycle_ended_at', '>', $period['start']);
                            })
                            ->whereNotIn('task_assignees.id', $completedBeforePeriod);
                    });
            });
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
            ->whereNull('cancelled_by_period_end')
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

        $createdByDate = $historyAvailable
            ? (clone $this->baseAssignments($user, $filters))
                ->whereBetween('task_assignees.created_at', [$period['start'], $period['end']])
                ->selectRaw('DATE(task_assignees.created_at) AS event_date, COUNT(*) AS aggregate')
                ->groupBy('event_date')
                ->pluck('aggregate', 'event_date')
            : collect();

        foreach ($createdByDate as $date => $count) {
            $bucket = $this->bucketForDate($buckets, Carbon::parse($date), $granularity);
            if ($bucket !== null) {
                $buckets[$bucket]['created'] += (int) $count;
            }
        }

        $completedByDate = collect();
        $overdueByDate = [];
        if ($historyAvailable) {
            $periodAssignments = $this->reportingCohort(
                $this->baseAssignments($user, $filters),
                $period,
            );
            $completedByDate = $this->completedHistoryQuery(
                $periodAssignments,
                $period['start'],
                $period['end'],
            )
                ->selectRaw('DATE(changed_at) AS event_date, COUNT(DISTINCT task_assignee_id) AS aggregate')
                ->groupBy('event_date')
                ->pluck('aggregate', 'event_date');
            $overdueByDate = $this->becameOverdueByDate(
                $periodAssignments,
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
                'created' => $historyAvailable ? $bucket['created'] : null,
                'completed' => $historyAvailable ? $bucket['completed'] : null,
                'became_overdue' => $historyAvailable ? $bucket['became_overdue'] : null,
                'created_height' => $historyAvailable
                    ? ($bucket['created'] > 0 ? (int) round($bucket['created'] / $maximum * 100) : 0)
                    : null,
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
                    $this->reportingCohort(clone $baseAssignments, $period),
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
     * @param  Collection<int, array<string, int|float|null|string>>  $performance
     * @param  array<string, mixed>  $filters
     */
    private function paginateBranchPerformance(Collection $performance, array $filters): LengthAwarePaginator
    {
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
     * @return Collection<int, array<string, int|float|null|string>>
     */
    private function branchPerformance(
        User $user,
        array $filters,
        Builder $baseAssignments,
        array $period,
        bool $stateAvailable,
        bool $historyAvailable,
    ): Collection {
        $groups = DB::query()
            ->fromSub($this->groupedPerformance(clone $baseAssignments, $period, 'branch', $stateAvailable), 'performance')
            ->select('performance.*')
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
            $total = $stateAvailable ? (int) ($metrics->total_assignments ?? 0) : null;
            $completed = $stateAvailable ? (int) ($metrics->completed_at_period_end_assignments ?? 0) : null;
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
                'on_time_rate' => $stateAvailable && $completed > 0 && $knownCompleted === $completed
                    ? round((int) $metrics->on_time_assignments / $completed * 100, 1)
                    : null,
            ];
        });

        return $performance->values();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{start: Carbon, end: Carbon}  $period
     * @return LengthAwarePaginator|Collection<int, array<string, int|float|null|string>>
     */
    private function divisionPerformance(
        User $user,
        array $filters,
        Builder $baseAssignments,
        array $period,
        bool $stateAvailable,
        bool $historyAvailable,
        bool $paginate = true,
    ): LengthAwarePaginator|Collection {
        $groups = DB::query()
            ->fromSub($this->groupedPerformance(clone $baseAssignments, $period, 'division', $stateAvailable), 'performance')
            ->select('performance.*')
            ->get()
            ->keyBy('group_id');
        $cancellations = $historyAvailable
            ? $this->cancellationCounts($user, $filters, $period, 'division_id')
            : collect();
        $currentOverdue = $this->currentOverdueCounts($user, $filters, 'division_id');
        $divisions = Division::query()
            ->with('branch:id,name')
            ->where(fn (Builder $query): Builder => $query->where('is_active', true)->orWhereHas('assignees'))
            ->when($user->isBranchAdmin(), fn (Builder $query): Builder => $query->where('branch_id', $user->branch_id ?? 0))
            ->when(isset($filters['branch']), fn (Builder $query): Builder => $query->where('branch_id', $filters['branch']))
            ->when(isset($filters['division']), fn (Builder $query): Builder => $query->whereKey($filters['division']))
            ->orderBy('name')
            ->get(['id', 'name', 'branch_id']);

        $performance = $divisions->map(function (Division $division) use ($groups, $cancellations, $currentOverdue, $stateAvailable, $historyAvailable): array {
            $metrics = $groups->get($division->id);
            $total = $stateAvailable ? (int) ($metrics->total_assignments ?? 0) : null;
            $completed = $stateAvailable ? (int) ($metrics->completed_at_period_end_assignments ?? 0) : null;
            $eligible = (int) ($metrics->eligible_assignments ?? 0);
            $knownCompleted = (int) ($metrics->known_completed_assignments ?? 0);
            $cohortCompleted = (int) ($metrics->completed_at_period_end_assignments ?? 0);

            return [
                'id' => $division->id,
                'name' => $division->name,
                'branch' => $division->branch?->name ?? 'Cabang tidak tersedia',
                'total' => $total,
                'completed' => $completed,
                'in_progress' => $stateAvailable ? (int) ($metrics->in_progress_assignments ?? 0) : null,
                'not_started' => $stateAvailable ? (int) ($metrics->not_started_assignments ?? 0) : null,
                'overdue' => $stateAvailable ? (int) ($metrics->overdue_assignments ?? 0) : null,
                'current_overdue' => (int) $currentOverdue->get($division->id, 0),
                'cancelled' => $historyAvailable ? (int) $cancellations->get($division->id, 0) : null,
                'completion_rate' => $stateAvailable && $eligible > 0
                    ? round($cohortCompleted / $eligible * 100, 1)
                    : null,
                'on_time_rate' => $stateAvailable && $completed > 0 && $knownCompleted === $completed
                    ? round((int) $metrics->on_time_assignments / $completed * 100, 1)
                    : null,
            ];
        });

        $perPage = (int) ($filters['division_per_page'] ?? 6);
        $currentPage = (int) ($filters['division_page'] ?? 1);

        if (! $paginate) {
            return $performance->values();
        }

        return (new LengthAwarePaginatorInstance(
            $performance->forPage($currentPage, $perPage)->values(),
            $performance->count(),
            $perPage,
            $currentPage,
            [
                'path' => LengthAwarePaginatorInstance::resolveCurrentPath(),
                'pageName' => 'division_page',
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
        bool $paginate = true,
    ): LengthAwarePaginator|Collection {
        $performanceAssignments = clone $baseAssignments;
        if ($user->role === 'staff') {
            $performanceAssignments->where('task_assignees.user_id', $user->id);
        }

        $query = DB::query()
            ->fromSub($this->groupedPerformance(
                $this->applyEmployeeSearch($performanceAssignments, $filters['employee_q'] ?? null),
                $period,
                'employee',
                $stateAvailable,
            ), 'performance')
            ->select('performance.*');
        $sort = [
            'name' => 'employee_name',
            'total' => 'total_assignments',
            'completed' => 'completed_at_period_end_assignments',
            'in_progress' => 'in_progress_assignments',
            'not_started' => 'not_started_assignments',
            'overdue' => 'overdue_assignments',
        ][$filters['employee_sort'] ?? 'name'];
        $query->orderBy($sort, $filters['employee_direction'] ?? 'asc')
            ->orderBy('performance.group_id');

        $employees = $paginate
            ? $query->paginate((int) ($filters['employee_per_page'] ?? 6), ['*'], 'employee_page')->withQueryString()
            : collect($query->get());
        $cancellations = $historyAvailable
            ? $this->cancellationCounts($user, $filters, $period, 'user_id')
            : collect();
        $currentOverdue = $this->currentOverdueCounts($user, $filters, 'user_id');
        $employeeRows = $employees instanceof LengthAwarePaginator
            ? $employees->getCollection()
            : $employees;
        $employeeRows->transform(function (object $employee) use ($cancellations, $currentOverdue, $stateAvailable, $historyAvailable): array {
            $total = $stateAvailable ? (int) $employee->total_assignments : null;
            $completed = $stateAvailable ? (int) $employee->completed_at_period_end_assignments : null;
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
                'on_time_rate' => $stateAvailable && $completed > 0 && $knownCompleted === $completed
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
            $this->reportingCohort($baseAssignments, $period),
            $period['end'],
        );
        $groupColumn = match ($groupBy) {
            'branch' => 'branch_id',
            'division' => 'division_id',
            default => 'user_id',
        };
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
                ? "SUM(CASE WHEN period_assignments.cancelled_by_period_end IS NULL AND period_assignments.assignment_ended_by_period_end = 0 AND period_assignments.workflow_at_period_end = 'completed' THEN 1 ELSE 0 END) AS completed_at_period_end_assignments"
                : '0 AS completed_at_period_end_assignments')
            ->selectRaw($stateAvailable
                ? "SUM(CASE WHEN period_assignments.cancelled_by_period_end IS NULL AND period_assignments.assignment_ended_by_period_end = 0 AND period_assignments.workflow_at_period_end = 'completed' AND period_assignments.completion_at_at_period_end IS NOT NULL AND period_assignments.completion_deadline_at_at_period_end IS NOT NULL THEN 1 ELSE 0 END) AS known_completed_assignments"
                : '0 AS known_completed_assignments')
            ->selectRaw($stateAvailable
                ? "SUM(CASE WHEN period_assignments.cancelled_by_period_end IS NULL AND period_assignments.assignment_ended_by_period_end = 0 AND period_assignments.workflow_at_period_end = 'completed' AND period_assignments.completion_at_at_period_end IS NOT NULL AND period_assignments.completion_deadline_at_at_period_end IS NOT NULL AND period_assignments.completion_at_at_period_end <= period_assignments.completion_deadline_at_at_period_end THEN 1 ELSE 0 END) AS on_time_assignments"
                : '0 AS on_time_assignments')
            ->selectRaw($stateAvailable
                ? "SUM(CASE WHEN period_assignments.cancelled_by_period_end IS NULL AND period_assignments.assignment_ended_by_period_end = 0 AND period_assignments.workflow_at_period_end = 'in_progress' THEN 1 ELSE 0 END) AS in_progress_assignments"
                : '0 AS in_progress_assignments')
            ->selectRaw($stateAvailable
                ? "SUM(CASE WHEN period_assignments.cancelled_by_period_end IS NULL AND period_assignments.assignment_ended_by_period_end = 0 AND period_assignments.workflow_at_period_end = 'todo' THEN 1 ELSE 0 END) AS not_started_assignments"
                : '0 AS not_started_assignments')
            ->selectRaw($stateAvailable
                ? "SUM(CASE WHEN period_assignments.cancelled_by_period_end IS NULL AND period_assignments.assignment_ended_by_period_end = 0 AND period_assignments.workflow_at_period_end <> 'completed' AND period_assignments.deadline_at_at_period_end IS NOT NULL AND period_assignments.deadline_at_at_period_end < ? THEN 1 ELSE 0 END) AS overdue_assignments"
                : '0 AS overdue_assignments', $stateAvailable ? [$period['end']] : [])
            ->groupBy("period_assignments.{$groupColumn}");

        if ($groupBy === 'employee') {
            $query->addSelect('users.name AS employee_name', 'branches.name AS branch_name', 'divisions.name AS division_name')
                ->groupBy('users.name', 'branches.name', 'divisions.name');
        } elseif ($groupBy === 'division') {
            $query->addSelect('divisions.name AS division_name')
                ->groupBy('divisions.name');
        }

        return $query;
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
            ->whereNull('tasks.deleted_at')
            ->whereIn('assignments.id', $this->reportingCohort(
                $this->baseAssignments($user, $filters),
                $period,
            )->select('task_assignees.id'))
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
            ->when(! isset($filters['task_id']), fn (Builder $query): Builder => $this->reportingCohort($query, $period))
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
        if ($user->role === 'staff') {
            return collect();
        }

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
        $comparisonHistoryAvailable = $trackingStartedAt !== null
            && $comparisonPeriod['start']->greaterThanOrEqualTo($trackingStartedAt);
        $current = $this->comparisonMetrics($baseAssignments, $period, $historyAvailable, $stateAvailable);
        $previous = $this->comparisonMetrics(
            $baseAssignments,
            $comparisonPeriod,
            $comparisonHistoryAvailable,
            $comparisonHistoryAvailable,
        );

        return [
            'assignments_created' => $this->compareValues($current['assignments_created'], $previous['assignments_created']),
            'completed' => $this->compareValues($current['completed'], $previous['completed']),
            'completion_rate' => $this->compareValues($current['completion_rate'], $previous['completion_rate'], true),
        ];
    }

    /**
     * @param  array{start: Carbon, end: Carbon}  $period
     * @return array{assignments_created: int|null, completed: int|null, completion_rate: float|null}
     */
    private function comparisonMetrics(
        Builder $baseAssignments,
        array $period,
        bool $historyAvailable,
        bool $stateAvailable,
    ): array {
        if (! $historyAvailable || ! $stateAvailable) {
            return [
                'assignments_created' => null,
                'completed' => null,
                'completion_rate' => null,
            ];
        }

        $cohort = $this->reportingCohort(clone $baseAssignments, $period);
        $created = (clone $cohort)->count();
        $completed = null;
        $rate = null;

        if ($stateAvailable) {
            $state = DB::query()->fromSub($this->periodStateQuery(clone $cohort, $period['end']), 'period_assignments');
            $eligible = (clone $state)
                ->whereNull('cancelled_by_period_end')
                ->where('assignment_ended_by_period_end', false)
                ->count();
            $completed = (clone $state)
                ->whereNull('cancelled_by_period_end')
                ->where('assignment_ended_by_period_end', false)
                ->where('workflow_at_period_end', 'completed')
                ->count();

            if ($eligible > 0) {
                $rate = round($completed / $eligible * 100, 1);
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
