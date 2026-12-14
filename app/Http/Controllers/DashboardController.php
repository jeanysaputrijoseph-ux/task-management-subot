<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Task;
use App\Models\TaskAssignee;
use App\Models\TaskStatus;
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
            'start' => ['nullable', 'date', 'required_if:period,custom', 'required_with:end'],
            'end' => ['nullable', 'date', 'after_or_equal:start', 'required_if:period,custom', 'required_with:start'],
            'branch' => ['nullable', 'integer', 'exists:branches,id'],
            'division' => ['nullable', 'integer', 'exists:divisions,id'],
        ]);
        $filters['period'] ??= '7days';
        if ($user->role === 'staff' && $filters['period'] === 'custom') {
            $filters['period'] = '7days';
        }

        $tasks = $this->applyAccessScope($this->applyFilters(Task::query(), $filters), $user);
        $now = now();
        $metrics = [
            'total' => (clone $tasks)->count(),
            'completed' => (clone $tasks)->where('status', 'completed')->count(),
            'in_progress' => (clone $tasks)->where('status', 'in_progress')
                ->where(fn (Builder $query) => $query->whereNull('due_at')->orWhere('due_at', '>=', $now))
                ->count(),
            'overdue' => (clone $tasks)->where('status', '!=', 'completed')->whereNotNull('due_at')
                ->where('due_at', '<', $now)->count(),
        ];

        $branchQuery = Branch::query()->where('is_active', true)->orderBy('name');
        if ($user->role === 'branch_admin') {
            $branchQuery->whereKey($user->branch_id ?? 0);
        } elseif ($user->role === 'staff') {
            $branchQuery->whereHas('users', fn (Builder $query) => $query->whereKey($user->id));
        }

        $branches = $branchQuery->get()->each(function (Branch $branch) use ($filters, $user, $now): void {
            $branchTasks = $this->applyAccessScope($this->applyFilters(Task::query(), $filters), $user)
                ->whereHas('assignees', fn (Builder $query) => $query->where('branch_id', $branch->id));
            $branch->setAttribute('total_tasks', (clone $branchTasks)->count());
            $branch->setAttribute('completed_tasks', (clone $branchTasks)->where('status', 'completed')->count());
            $branch->setAttribute('in_progress_tasks', (clone $branchTasks)->where('status', 'in_progress')
                ->where(fn (Builder $query) => $query->whereNull('due_at')->orWhere('due_at', '>=', $now))->count());
            $branch->setAttribute('overdue_tasks', (clone $branchTasks)->where('status', '!=', 'completed')
                ->whereNotNull('due_at')->where('due_at', '<', $now)->count());
        });

        $overdueTasks = (clone $tasks)->with(['branch', 'division', 'assignee', 'assignees.user'])
            ->where('status', '!=', 'completed')->whereNotNull('due_at')->where('due_at', '<', $now)
            ->orderBy('due_at')->limit(5)->get();
        $upcomingTasks = (clone $tasks)->with(['branch', 'division', 'assignee', 'assignees.user'])
            ->where('status', '!=', 'completed')->whereNotNull('due_at')
            ->whereBetween('due_at', [$now, $now->copy()->addHours(48)])
            ->orderBy('due_at')->limit(5)->get();
        $recentTasks = (clone $tasks)->with(['branch', 'division', 'assignee', 'assignees.user'])
            ->latest()->limit(5)->get();
        foreach ([$overdueTasks, $upcomingTasks, $recentTasks] as $taskGroup) {
            foreach ($taskGroup as $task) {
                $visibleAssignees = $task->assignees->filter(fn (TaskAssignee $assignment): bool => $user->isSuperAdmin()
                    || ($user->isBranchAdmin() && (int) $assignment->branch_id === (int) $user->branch_id)
                    || ($user->role === 'staff' && (int) $assignment->user_id === (int) $user->id));
                $task->setAttribute('visible_assignee_names', $visibleAssignees->pluck('user.name')->filter()->implode(', ') ?: 'Belum ditugaskan');
            }
        }
        $visibleUsers = User::query();
        if ($user->role === 'branch_admin') {
            $visibleUsers->where('branch_id', $user->branch_id ?? 0);
        } elseif (! $user->isSuperAdmin()) {
            $visibleUsers->whereKey($user->id);
        }
        $userCountsByRole = (clone $visibleUsers)->selectRaw('role, COUNT(*) as aggregate')
            ->groupBy('role')->pluck('aggregate', 'role');
        $visibleDivisions = Division::query()->whereHas('users', fn (Builder $query) => $query->whereIn('id', (clone $visibleUsers)->select('id')))
            ->orderBy('name')->get();
        $assignees = (clone $visibleUsers)
            ->where('is_active', true)
            ->whereNotNull('branch_id')
            ->whereNotNull('division_id')
            ->whereHas('branch', fn (Builder $query): Builder => $query->where('is_active', true))
            ->whereHas('division', fn (Builder $query): Builder => $query
                ->where('is_active', true)
                ->whereColumn('divisions.branch_id', 'users.branch_id'))
            ->where('role', 'staff')
            ->with(['branch:id,name', 'division:id,name'])
            ->select(['id', 'name', 'email', 'branch_id', 'division_id'])->orderBy('name')->get();
        $activities = ActivityLog::query()->with(['user', 'task'])
            ->when(! $user->isSuperAdmin(), function (Builder $query) use ($user): void {
                $query->where(function (Builder $query) use ($user): void {
                    $query->where('user_id', $user->id)
                        ->orWhereHas('task', fn (Builder $tasks) => $this->applyAccessScope($tasks, $user));
                });
            })
            ->latest()->limit(5)->get();
        $visibleBranchCount = $branches->count();
        $statuses = TaskStatus::query()->orderBy('sort_order')->get();

        return view('dashboard.index', [
            'branches' => $branches,
            'divisions' => $visibleDivisions,
            'overdueTasks' => $overdueTasks,
            'upcomingTasks' => $upcomingTasks,
            'recentTasks' => $recentTasks,
            'assignees' => $assignees,
            'statuses' => $statuses,
            'defaultTaskStatus' => $statuses->firstWhere('slug', 'todo')?->slug ?? $statuses->first()?->slug ?? 'todo',
            'activities' => $activities,
            'metrics' => $metrics,
            'filters' => $filters,
            'dashboard' => [
                'greeting' => match (true) {
                    $now->hour < 11 => 'Selamat pagi',
                    $now->hour < 15 => 'Selamat siang',
                    $now->hour < 18 => 'Selamat sore',
                    default => 'Selamat malam',
                },
                'dateLabel' => $now->locale('id')->translatedFormat('l, d F Y'),
                'usersCount' => (clone $visibleUsers)->count(),
                'staffCount' => (int) $userCountsByRole->get('staff', 0),
                'branchAdminCount' => (int) $userCountsByRole->get('branch_admin', 0),
                'superAdminCount' => (int) $userCountsByRole->get('super_admin', 0),
                'activeBranchesCount' => $visibleBranchCount,
                'divisionsCount' => $visibleDivisions->count(),
            ],
        ]);
    }

    private function applyFilters(Builder $query, array $filters): Builder
    {
        $now = now();

        if (isset($filters['start'], $filters['end'])) {
            $query->whereBetween('created_at', [
                Carbon::parse($filters['start'])->startOfDay(),
                Carbon::parse($filters['end'])->endOfDay(),
            ]);
        } else {
            match ($filters['period']) {
                'today' => $query->whereBetween('created_at', [$now->copy()->startOfDay(), $now->copy()->endOfDay()]),
                'month' => $query->whereBetween('created_at', [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()]),
                default => $query->where('created_at', '>=', $now->copy()->subDays(6)->startOfDay()),
            };
        }

        if (isset($filters['branch'])) {
            $query->whereHas('assignees', fn (Builder $assignees) => $assignees->where('branch_id', $filters['branch']));
        }

        if (isset($filters['division'])) {
            $query->whereHas('assignees', fn (Builder $assignees) => $assignees->where('division_id', $filters['division']));
        }

        return $query;
    }

    private function applyAccessScope(Builder $query, User $user): Builder
    {
        return $query->visibleTo($user);
    }
}
