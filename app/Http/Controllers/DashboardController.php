<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Task;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $filters = $request->validate([
            'period' => ['nullable', Rule::in(['today', '7days', 'month', 'custom'])],
            'start' => ['nullable', 'date', 'required_if:period,custom'],
            'end' => ['nullable', 'date', 'after_or_equal:start', 'required_if:period,custom'],
            'branch' => ['nullable', 'integer', 'exists:branches,id'],
            'division' => ['nullable', 'integer', 'exists:divisions,id'],
        ]);
        $filters['period'] ??= '7days';

        $tasks = $this->applyAccessScope($this->applyFilters(Task::query(), $filters), $user);
        $now = now();
        $metrics = [
            'total' => (clone $tasks)->count(),
            'completed' => (clone $tasks)->where('status', 'completed')->count(),
            'in_progress' => (clone $tasks)->where('status', 'in_progress')
                ->where(fn (Builder $query) => $query->whereNull('due_at')->orWhere('due_at', '>=', $now))
                ->count(),
            'overdue' => (clone $tasks)->where('status', 'in_progress')->whereNotNull('due_at')
                ->where('due_at', '<', $now)->count(),
        ];

        $branchQuery = Branch::query()
            ->where('is_active', true)
            ->withCount([
                'tasks as total_tasks' => fn (Builder $query) => $this->applyAccessScope($this->applyFilters($query, $filters), $user),
                'tasks as completed_tasks' => fn (Builder $query) => $this->applyAccessScope($this->applyFilters($query, $filters), $user)->where('status', 'completed'),
                'tasks as in_progress_tasks' => fn (Builder $query) => $this->applyAccessScope($this->applyFilters($query, $filters), $user)
                    ->where('status', 'in_progress')
                    ->where(fn (Builder $query) => $query->whereNull('due_at')->orWhere('due_at', '>=', $now)),
                'tasks as overdue_tasks' => fn (Builder $query) => $this->applyAccessScope($this->applyFilters($query, $filters), $user)
                    ->where('status', 'in_progress')->whereNotNull('due_at')->where('due_at', '<', $now),
            ])
            ->orderBy('name');

        if ($user->role === 'branch_admin') {
            $branchQuery->whereKey($user->branch_id ?? 0);
        } elseif ($user->role === 'staff') {
            $branchQuery->whereHas('tasks', fn (Builder $query) => $query->where('assignee_id', $user->id));
        }

        $branches = $branchQuery->get();

        $overdueTasks = (clone $tasks)->with(['branch', 'division', 'assignee'])
            ->where('status', 'in_progress')->whereNotNull('due_at')->where('due_at', '<', $now)
            ->orderBy('due_at')->limit(5)->get();
        $upcomingTasks = (clone $tasks)->with(['branch', 'division', 'assignee'])
            ->where('status', 'in_progress')->whereNotNull('due_at')
            ->whereBetween('due_at', [$now, $now->copy()->addHours(48)])
            ->orderBy('due_at')->limit(5)->get();
        $recentTasks = (clone $tasks)->with(['branch', 'division', 'assignee'])
            ->latest()->limit(5)->get();
        $visibleUsers = User::query();
        if ($user->role === 'branch_admin') {
            $visibleUsers->where('branch_id', $user->branch_id ?? 0);
        } elseif (! $user->isSuperAdmin()) {
            $visibleUsers->whereKey($user->id);
        }
        $users = (clone $visibleUsers)->with('branch')->latest()->limit(8)->get();
        $userCountsByRole = (clone $visibleUsers)->selectRaw('role, COUNT(*) as aggregate')
            ->groupBy('role')->pluck('aggregate', 'role');
        $visibleDivisions = Division::query()->whereHas('tasks', fn (Builder $query) => $this->applyAccessScope($query, $user))
            ->orderBy('name')->get();
        $assignees = (clone $visibleUsers)->select(['id', 'name', 'email'])->orderBy('name')->get();
        $activities = ActivityLog::query()->with(['user', 'task'])
            ->when(! $user->isSuperAdmin(), function (Builder $query) use ($user): void {
                $query->where(function (Builder $query) use ($user): void {
                    $query->where('user_id', $user->id)
                        ->orWhereHas('task', fn (Builder $tasks) => $this->applyAccessScope($tasks, $user));
                });
            })
            ->latest()->limit(5)->get();
        $visibleBranchCount = $branches->count();

        return view('dashboard.index', [
            'branches' => $branches,
            'divisions' => $visibleDivisions,
            'overdueTasks' => $overdueTasks,
            'upcomingTasks' => $upcomingTasks,
            'recentTasks' => $recentTasks,
            'users' => $users,
            'assignees' => $assignees,
            'activities' => $activities,
            'metrics' => $metrics,
            'filters' => $filters,
            'dashboard' => [
                'dateLabel' => now()->locale('id')->translatedFormat('l, d F Y'),
                'usersCount' => (clone $visibleUsers)->count(),
                'staffCount' => (int) $userCountsByRole->get('staff', 0),
                'branchAdminCount' => (int) $userCountsByRole->get('branch_admin', 0),
                'superAdminCount' => (int) $userCountsByRole->get('super_admin', 0),
                'activeBranchesCount' => $visibleBranchCount,
                'divisionsCount' => $visibleDivisions->count(),
                'personalTasksCount' => (clone $tasks)->where('personal', true)->count(),
            ],
        ]);
    }

    private function applyFilters(Builder $query, array $filters): Builder
    {
        $now = now();

        match ($filters['period']) {
            'today' => $query->whereBetween('created_at', [$now->copy()->startOfDay(), $now->copy()->endOfDay()]),
            'month' => $query->whereBetween('created_at', [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()]),
            'custom' => $query->whereBetween('created_at', [
                Carbon::parse($filters['start'])->startOfDay(),
                Carbon::parse($filters['end'])->endOfDay(),
            ]),
            default => $query->where('created_at', '>=', $now->copy()->subDays(6)->startOfDay()),
        };

        if (isset($filters['branch'])) {
            $query->where('branch_id', $filters['branch']);
        }

        if (isset($filters['division'])) {
            $query->where('division_id', $filters['division']);
        }

        return $query;
    }

    private function applyAccessScope(Builder $query, User $user): Builder
    {
        if ($user->role === 'branch_admin') {
            return $query->where('branch_id', $user->branch_id ?? 0);
        }

        if (! $user->isSuperAdmin()) {
            return $query->where('assignee_id', $user->id);
        }

        return $query;
    }
}
