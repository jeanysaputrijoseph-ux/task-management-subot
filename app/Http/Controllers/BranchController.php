<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Task;
use App\Models\TaskStatus;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BranchController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Branch::class);
        $branchId = $request->user()->isBranchAdmin()
            ? (int) $request->user()->branch_id
            : null;

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'sort' => ['nullable', Rule::in(['name', 'code', 'administrators', 'employees', 'divisions'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', Rule::in([10, 20, 50])],
        ]);
        $filters = array_merge([
            'q' => '',
            'status' => '',
            'sort' => 'name',
            'direction' => 'asc',
            'per_page' => 10,
        ], array_filter($filters, fn (mixed $value): bool => $value !== null));

        $branchesQuery = Branch::query()
            ->when($branchId !== null, fn (Builder $query): Builder => $query->whereKey($branchId))
            ->withCount([
                'users as administrators_count' => fn (Builder $users): Builder => $users->where('role', 'branch_admin'),
                'users as employees_count' => fn (Builder $users): Builder => $users->where('role', 'staff'),
                'divisions',
            ]);

        if ($filters['q'] !== '') {
            $search = $filters['q'];
            $branchesQuery->where(fn (Builder $query): Builder => $query
                ->where('name', 'like', '%'.$search.'%')
                ->orWhere('code', 'like', '%'.$search.'%'));
        }

        if ($filters['status'] !== '') {
            $branchesQuery->where('is_active', $filters['status'] === 'active');
        }

        $sortColumns = [
            'name' => 'name',
            'code' => 'code',
            'administrators' => 'administrators_count',
            'employees' => 'employees_count',
            'divisions' => 'divisions_count',
        ];
        $branches = $branchesQuery
            ->orderBy($sortColumns[$filters['sort']], $filters['direction'])
            ->orderBy('id')
            ->paginate((int) $filters['per_page'])
            ->withQueryString();

        $taskPerformance = $this->branchTaskPerformance($branchId);
        $branchPerformance = Branch::query()
            ->when($branchId !== null, fn (Builder $query): Builder => $query->whereKey($branchId))
            ->withCount([
                'users as members_count',
                'users as administrators_count' => fn (Builder $users): Builder => $users->where('role', 'branch_admin'),
                'users as employees_count' => fn (Builder $users): Builder => $users->where('role', 'staff'),
                'divisions',
            ])
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->each(fn (Branch $branch): Branch => $this->appendTaskPerformance($branch, $taskPerformance));

        $branches->getCollection()->each(
            fn (Branch $branch): Branch => $this->appendTaskPerformance($branch, $taskPerformance),
        );
        $taskQuery = Task::query()->where(fn (Builder $query): Builder => $query
            ->whereNotNull('branch_id')
            ->orWhereHas('assignees', fn (Builder $assignments): Builder => $assignments->whereNotNull('branch_id')));
        if ($branchId !== null) {
            $taskQuery = $this->tasksForBranch(Branch::query()->findOrFail($branchId));
        }
        $taskOverview = $this->summarizeTasks($taskQuery);
        $branchMetricsQuery = Branch::query()
            ->when($branchId !== null, fn (Builder $query): Builder => $query->whereKey($branchId));

        return view('branches.index', [
            'branches' => $branches,
            'branchPerformance' => $branchPerformance,
            'taskOverview' => $taskOverview,
            'recentActivities' => $this->administrativeActivities($branchId)
                ->with(['branch', 'user'])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(8)
                ->get(),
            'filters' => $filters,
            'metrics' => [
                'total' => (clone $branchMetricsQuery)->count(),
                'active' => (clone $branchMetricsQuery)->where('is_active', true)->count(),
                'members' => User::query()
                    ->whereNotNull('branch_id')
                    ->when($branchId !== null, fn (Builder $query): Builder => $query->where('branch_id', $branchId))
                    ->count(),
                'divisions' => Division::query()
                    ->when($branchId !== null, fn (Builder $query): Builder => $query->where('branch_id', $branchId))
                    ->count(),
                'tasks' => $taskOverview['total'],
                'overdue' => $taskOverview['overdue'],
            ],
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Branch::class);

        return view('branches.form', ['branch' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Branch::class);
        $data = $this->validatedBranchData($request);

        $branch = DB::transaction(function () use ($data, $request): Branch {
            $branch = Branch::query()->create($data);
            $this->recordActivity(
                $request->user(),
                $branch,
                'branch.created',
                'Membuat cabang '.$branch->name,
                null,
                $this->activityValues($branch),
            );

            return $branch;
        });

        return redirect()->route('branches.show', $branch)->with('status', 'Cabang berhasil ditambahkan.');
    }

    public function show(Request $request, Branch $branch): View
    {
        Gate::authorize('view', $branch);

        $filters = $request->validate([
            'tab' => ['nullable', Rule::in(['overview', 'members', 'divisions', 'tasks', 'activities'])],
            'member_q' => ['nullable', 'string', 'max:120'],
            'member_role' => ['nullable', Rule::in(['branch_admin', 'staff'])],
            'member_status' => ['nullable', Rule::in(['active', 'inactive'])],
            'member_division' => [
                'nullable',
                'integer',
                Rule::exists('divisions', 'id')->where(
                    fn (QueryBuilder $query): QueryBuilder => $query->where('branch_id', $branch->id),
                ),
            ],
            'member_per_page' => ['nullable', 'integer', Rule::in([10, 20, 50])],
            'division_q' => ['nullable', 'string', 'max:120'],
            'division_status' => ['nullable', Rule::in(['active', 'inactive'])],
            'task_q' => ['nullable', 'string', 'max:120'],
            'task_status' => ['nullable', Rule::in([...TaskStatus::query()->pluck('slug')->all(), 'overdue'])],
            'task_division' => [
                'nullable',
                'integer',
                Rule::exists('divisions', 'id')->where(
                    fn (QueryBuilder $query): QueryBuilder => $query->where('branch_id', $branch->id),
                ),
            ],
            'task_priority' => ['nullable', Rule::in(['low', 'medium', 'high'])],
            'task_deadline' => ['nullable', Rule::in(['all', 'overdue', 'today', 'next-7-days', 'no-deadline'])],
            'task_per_page' => ['nullable', 'integer', Rule::in([10, 20, 50])],
            'activity_per_page' => ['nullable', 'integer', Rule::in([10, 20, 50])],
        ]);
        $filters = array_merge([
            'tab' => 'overview',
            'member_q' => '',
            'member_role' => '',
            'member_status' => '',
            'member_division' => '',
            'member_per_page' => 10,
            'division_q' => '',
            'division_status' => '',
            'task_q' => '',
            'task_status' => '',
            'task_division' => '',
            'task_priority' => '',
            'task_deadline' => 'all',
            'task_per_page' => 10,
            'activity_per_page' => 10,
        ], array_filter($filters, fn (mixed $value): bool => $value !== null));

        $branch->loadCount([
            'users as members_count',
            'users as administrators_count' => fn (Builder $users): Builder => $users->where('role', 'branch_admin'),
            'users as employees_count' => fn (Builder $users): Builder => $users->where('role', 'staff'),
            'divisions as divisions_count',
        ]);

        $members = null;
        if ($filters['tab'] === 'members') {
            $membersQuery = $branch->users()->with('division');

            if ($filters['member_q'] !== '') {
                $search = $filters['member_q'];
                $membersQuery->where(fn (Builder $query): Builder => $query
                    ->where('name', 'like', '%'.$search.'%')
                    ->orWhere('username', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%'));
            }

            if ($filters['member_role'] !== '') {
                $membersQuery->where('role', $filters['member_role']);
            }

            if ($filters['member_status'] !== '') {
                $membersQuery->where('is_active', $filters['member_status'] === 'active');
            }

            if ($filters['member_division'] !== '') {
                $membersQuery->where('division_id', $filters['member_division']);
            }

            $members = $membersQuery
                ->orderBy('name')
                ->orderBy('id')
                ->paginate((int) $filters['member_per_page'])
                ->withQueryString();
        }

        $divisions = null;
        if ($filters['tab'] === 'divisions') {
            $divisionsQuery = $branch->divisions()->withCount('users');

            if ($filters['division_q'] !== '') {
                $divisionsQuery->where('name', 'like', '%'.$filters['division_q'].'%');
            }

            if ($filters['division_status'] !== '') {
                $divisionsQuery->where('is_active', $filters['division_status'] === 'active');
            }

            $divisions = $divisionsQuery
                ->orderBy('name')
                ->orderBy('id')
                ->paginate(10)
                ->withQueryString();
        }

        $tasks = null;
        if ($filters['tab'] === 'tasks') {
            $tasksQuery = $this->tasksForBranch($branch)->with([
                'creator',
                'division',
                'assignees.user.branch',
                'assignees.branch',
                'assignees.division',
                'assignees.status',
            ]);

            if ($filters['task_q'] !== '') {
                $search = $filters['task_q'];
                $tasksQuery->where(fn (Builder $query): Builder => $query
                    ->where('title', 'like', '%'.$search.'%')
                    ->orWhere('description', 'like', '%'.$search.'%')
                    ->orWhereHas('creator', fn (Builder $creator): Builder => $creator->where('name', 'like', '%'.$search.'%'))
                    ->orWhereHas('assignees.user', fn (Builder $users): Builder => $users
                        ->where('name', 'like', '%'.$search.'%')
                        ->orWhere('username', 'like', '%'.$search.'%')));
            }

            if ($filters['task_status'] !== '') {
                if ($filters['task_status'] === 'overdue') {
                    $tasksQuery->where('status', '!=', 'completed')
                        ->whereNotNull('due_at')
                        ->where('due_at', '<', now());
                } else {
                    $statusProgress = TaskStatus::query()->where('slug', $filters['task_status'])->value('progress');
                    $tasksQuery->where('status', $statusProgress);
                }
            }

            if ($filters['task_division'] !== '') {
                $divisionId = (int) $filters['task_division'];
                $tasksQuery->where(fn (Builder $query): Builder => $query
                    ->where(fn (Builder $tasks): Builder => $tasks
                        ->where('branch_id', $branch->id)
                        ->where('division_id', $divisionId))
                    ->orWhereHas('assignees', fn (Builder $assignments): Builder => $assignments
                        ->where('branch_id', $branch->id)
                        ->where('division_id', $divisionId)));
            }

            if ($filters['task_priority'] !== '') {
                $tasksQuery->where('priority', $filters['task_priority']);
            }

            $now = now();
            match ($filters['task_deadline']) {
                'overdue' => $tasksQuery->where('status', '!=', 'completed')
                    ->whereNotNull('due_at')
                    ->where('due_at', '<', $now),
                'today' => $tasksQuery->whereBetween('due_at', [$now->copy()->startOfDay(), $now->copy()->endOfDay()]),
                'next-7-days' => $tasksQuery->whereBetween('due_at', [$now, $now->copy()->addDays(7)->endOfDay()]),
                'no-deadline' => $tasksQuery->whereNull('due_at'),
                default => null,
            };

            $tasks = $tasksQuery
                ->orderByRaw('CASE WHEN due_at IS NULL THEN 1 ELSE 0 END')
                ->orderBy('due_at')
                ->orderByDesc('id')
                ->paginate((int) $filters['task_per_page'], ['*'], 'task_page')
                ->withQueryString();
        }

        $activities = $filters['tab'] === 'activities'
            ? $this->administrativeActivities()->where('branch_id', $branch->id)
                ->with('user')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate((int) $filters['activity_per_page'])
                ->withQueryString()
            : null;

        $taskStats = $this->summarizeBranchTasks($branch);
        $userFormBranches = collect();
        $userFormDivisionOptions = collect();

        if ($filters['tab'] === 'members' && $branch->is_active && $request->user()->can('create', User::class)) {
            $userFormBranches = Branch::query()
                ->orderBy('name')
                ->orderBy('id')
                ->get(['id', 'name', 'code', 'is_active']);
            $userFormDivisionOptions = Division::query()
                ->with('branch:id,name')
                ->where('is_active', true)
                ->whereHas('branch', fn (Builder $query): Builder => $query->where('is_active', true))
                ->when($request->user()->isBranchAdmin(), fn (Builder $query): Builder => $query->where('branch_id', $request->user()->branch_id))
                ->orderBy('name')
                ->orderBy('id')
                ->get();
        }

        return view('branches.show', [
            'branch' => $branch,
            'filters' => $filters,
            'members' => $members,
            'divisions' => $divisions,
            'tasks' => $tasks,
            'taskStatuses' => TaskStatus::query()->orderBy('sort_order')->get(['slug', 'name']),
            'branchDivisions' => $branch->divisions()->orderBy('name')->orderBy('id')->get(['id', 'name', 'is_active']),
            'recentActivities' => $filters['tab'] === 'overview'
                ? $this->administrativeActivities()
                    ->where('branch_id', $branch->id)
                    ->with('user')
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->limit(5)
                    ->get()
                : collect(),
            'activities' => $activities,
            'taskStats' => $taskStats,
            'userFormBranches' => $userFormBranches,
            'userFormDivisionOptions' => $userFormDivisionOptions,
        ]);
    }

    public function edit(Request $request, Branch $branch): RedirectResponse
    {
        Gate::authorize('update', $branch);

        $queryParameters = array_intersect_key(
            $request->query(),
            array_flip(['q', 'status', 'sort', 'direction', 'per_page', 'page']),
        );
        $queryParameters['edit'] = '1';

        if ($request->boolean('return_to_dashboard')) {
            $queryParameters['return_to_dashboard'] = '1';
        }

        return redirect()->route('branches.show', ['branch' => $branch] + $queryParameters);
    }

    public function update(Request $request, Branch $branch): RedirectResponse
    {
        Gate::authorize('update', $branch);
        $data = $this->validatedBranchData($request, $branch);

        DB::transaction(function () use ($data, $request, $branch): void {
            $lockedBranch = Branch::query()->lockForUpdate()->findOrFail($branch->id);
            Gate::authorize('update', $lockedBranch);
            $oldValues = $this->activityValues($lockedBranch);
            $lockedBranch->update($data);

            $this->recordActivity(
                $request->user(),
                $lockedBranch,
                'branch.updated',
                'Memperbarui informasi cabang '.$lockedBranch->name,
                $oldValues,
                $this->activityValues($lockedBranch),
            );
        });

        $dashboardFilters = array_intersect_key(
            $request->query(),
            array_flip(['q', 'status', 'sort', 'direction', 'per_page', 'page']),
        );

        return redirect()->route('branches.index', $dashboardFilters)->with('status', 'Informasi cabang berhasil diperbarui.');
    }

    public function updateStatus(Request $request, Branch $branch): RedirectResponse
    {
        Gate::authorize('update', $branch);

        DB::transaction(function () use ($request, $branch): void {
            $lockedBranch = Branch::query()->lockForUpdate()->findOrFail($branch->id);
            Gate::authorize('update', $lockedBranch);
            $oldValues = $this->activityValues($lockedBranch);

            if (! $lockedBranch->is_active && Branch::query()
                ->where('active_name', $lockedBranch->name)
                ->where('id', '!=', $lockedBranch->id)
                ->exists()) {
                throw ValidationException::withMessages([
                    'name' => 'Nama cabang sudah digunakan oleh cabang aktif lain.',
                ]);
            }

            $lockedBranch->is_active = ! $lockedBranch->is_active;
            $lockedBranch->save();
            $status = $lockedBranch->is_active ? 'diaktifkan' : 'dinonaktifkan';

            $this->recordActivity(
                $request->user(),
                $lockedBranch,
                'branch.status_updated',
                'Mengubah status cabang '.$lockedBranch->name.' menjadi '.$status,
                $oldValues,
                $this->activityValues($lockedBranch),
            );
        });

        return back()->with('status', 'Status cabang berhasil diperbarui.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedBranchData(Request $request, ?Branch $branch = null): array
    {
        $request->merge([
            'name' => trim((string) $request->input('name')),
            'code' => mb_strtoupper(trim((string) $request->input('code'))),
        ]);

        $active = $request->has('is_active') ? $request->boolean('is_active') : ($branch?->is_active ?? true);
        $nameRules = ['required', 'string', 'max:120'];

        if ($active) {
            $nameRules[] = Rule::unique('branches', 'active_name')->ignore($branch);
        }

        $codeRule = Rule::unique('branches', 'code');
        if ($branch !== null) {
            $codeRule->ignore($branch);
        }

        $data = $request->validate([
            'name' => $nameRules,
            'code' => ['required', 'string', 'max:32', $codeRule],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $data['is_active'] = $data['is_active'] ?? ($branch?->is_active ?? true);

        return $data;
    }

    /**
     * @return array<string, string|bool|null>
     */
    private function activityValues(Branch $branch): array
    {
        return [
            'name' => $branch->name,
            'code' => $branch->code,
            'address' => $branch->address,
            'phone' => $branch->phone,
            'email' => $branch->email,
            'description' => $branch->description,
            'is_active' => $branch->is_active,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    private function recordActivity(
        User $actor,
        Branch $branch,
        string $action,
        string $description,
        ?array $oldValues,
        ?array $newValues,
    ): void {
        ActivityLog::query()->create([
            'user_id' => $actor->id,
            'branch_id' => $branch->id,
            'object_type' => 'branch',
            'object_id' => $branch->id,
            'action' => $action,
            'description' => $description,
            'old_values' => $oldValues,
            'new_values' => $newValues,
        ]);
    }

    private function tasksForBranch(Branch $branch): Builder
    {
        return Task::query()->where(fn (Builder $query): Builder => $query
            ->where('branch_id', $branch->id)
            ->orWhereHas('assignees', fn (Builder $assignments): Builder => $assignments->where('branch_id', $branch->id)));
    }

    /**
     * @return array{total: int, todo: int, in_progress: int, completed: int, overdue: int}
     */
    private function summarizeTasks(Builder $tasks): array
    {
        $now = now();
        $summary = (clone $tasks)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw(
                'SUM(CASE WHEN status = ? AND (due_at IS NULL OR due_at >= ?) THEN 1 ELSE 0 END) as todo',
                ['todo', $now],
            )
            ->selectRaw(
                'SUM(CASE WHEN status = ? AND (due_at IS NULL OR due_at >= ?) THEN 1 ELSE 0 END) as in_progress',
                ['in_progress', $now],
            )
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed', ['completed'])
            ->selectRaw(
                'SUM(CASE WHEN status != ? AND due_at IS NOT NULL AND due_at < ? THEN 1 ELSE 0 END) as overdue',
                ['completed', $now],
            )
            ->first();

        return [
            'total' => (int) ($summary->total ?? 0),
            'todo' => (int) ($summary->todo ?? 0),
            'in_progress' => (int) ($summary->in_progress ?? 0),
            'completed' => (int) ($summary->completed ?? 0),
            'overdue' => (int) ($summary->overdue ?? 0),
        ];
    }

    /**
     * @return Collection<int, object>
     */
    private function branchTaskPerformance(?int $branchId = null): Collection
    {
        $now = now();
        $directTasks = Task::query()
            ->whereNotNull('branch_id')
            ->whereDoesntHave('assignees', fn (Builder $assignments): Builder => $assignments
                ->whereColumn('task_assignees.branch_id', 'tasks.branch_id'))
            ->when($branchId !== null, fn (Builder $query): Builder => $query->where('branch_id', $branchId))
            ->selectRaw('branch_id, id as task_id, status, due_at');
        $assignedTasks = DB::table('task_assignees')
            ->join('tasks', 'tasks.id', '=', 'task_assignees.task_id')
            ->join('task_statuses', 'task_statuses.id', '=', 'task_assignees.task_status_id')
            ->whereNotNull('task_assignees.branch_id')
            ->whereNull('tasks.deleted_at')
            ->when($branchId !== null, fn (QueryBuilder $query): QueryBuilder => $query->where('task_assignees.branch_id', $branchId))
            ->select('task_assignees.branch_id')
            ->selectRaw('tasks.id as task_id')
            ->selectRaw(
                "CASE WHEN SUM(CASE WHEN task_statuses.progress = 'completed' THEN 1 ELSE 0 END) = COUNT(*) THEN 'completed' "
                ."WHEN SUM(CASE WHEN task_statuses.progress = 'todo' THEN 1 ELSE 0 END) = COUNT(*) THEN 'todo' "
                ."ELSE 'in_progress' END as status",
            )
            ->selectRaw('tasks.due_at')
            ->groupBy('task_assignees.branch_id', 'tasks.id', 'tasks.due_at');

        return DB::query()
            ->fromSub($directTasks->union($assignedTasks)->toBase(), 'branch_tasks')
            ->when($branchId !== null, fn (QueryBuilder $query): QueryBuilder => $query->where('branch_id', $branchId))
            ->select('branch_id')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw(
                'SUM(CASE WHEN status = ? AND (due_at IS NULL OR due_at >= ?) THEN 1 ELSE 0 END) as todo',
                ['todo', $now],
            )
            ->selectRaw(
                'SUM(CASE WHEN status = ? AND (due_at IS NULL OR due_at >= ?) THEN 1 ELSE 0 END) as in_progress',
                ['in_progress', $now],
            )
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed', ['completed'])
            ->selectRaw(
                'SUM(CASE WHEN status != ? AND due_at IS NOT NULL AND due_at < ? THEN 1 ELSE 0 END) as overdue',
                ['completed', $now],
            )
            ->groupBy('branch_id')
            ->get()
            ->keyBy('branch_id');
    }

    /**
     * @return array{total: int, todo: int, in_progress: int, completed: int, overdue: int}
     */
    private function summarizeBranchTasks(Branch $branch): array
    {
        $tasks = $this->branchTaskPerformance((int) $branch->id)->get($branch->id);

        return [
            'total' => (int) ($tasks->total ?? 0),
            'todo' => (int) ($tasks->todo ?? 0),
            'in_progress' => (int) ($tasks->in_progress ?? 0),
            'completed' => (int) ($tasks->completed ?? 0),
            'overdue' => (int) ($tasks->overdue ?? 0),
        ];
    }

    /**
     * @param  Collection<int, object>  $taskPerformance
     */
    private function appendTaskPerformance(Branch $branch, Collection $taskPerformance): Branch
    {
        $tasks = $taskPerformance->get($branch->id);

        $branch->setAttribute('tasks_count', (int) ($tasks->total ?? 0));
        $branch->setAttribute('todo_tasks_count', (int) ($tasks->todo ?? 0));
        $branch->setAttribute('in_progress_tasks_count', (int) ($tasks->in_progress ?? 0));
        $branch->setAttribute('completed_tasks_count', (int) ($tasks->completed ?? 0));
        $branch->setAttribute('overdue_tasks_count', (int) ($tasks->overdue ?? 0));

        return $branch;
    }

    private function administrativeActivities(?int $branchId = null): Builder
    {
        return ActivityLog::query()
            ->whereNotNull('branch_id')
            ->when($branchId !== null, fn (Builder $query): Builder => $query->where('branch_id', $branchId))
            ->where(function (Builder $query): void {
                $query->where('action', 'like', 'branch.%')
                    ->orWhere('action', 'like', 'division.%')
                    ->orWhere('action', 'like', 'member.%')
                    ->orWhere('action', 'like', 'user.%');
            });
    }
}
