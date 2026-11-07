<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TaskController extends Controller
{
    private const STATUSES = ['todo', 'in_progress', 'completed'];

    public function index(Request $request): View
    {
        return view('tasks.index', [
            'currentBranchName' => $request->user()->branch?->name ?? '',
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in([...self::STATUSES, 'all', 'overdue'])],
            'branch' => ['nullable', 'integer'],
            'division' => ['nullable', 'integer'],
            'assignee' => ['nullable', 'integer'],
            'personal' => ['nullable', 'boolean'],
            'deadline' => ['nullable', Rule::in(['all', 'overdue', 'today', 'next-7-days', 'no-deadline'])],
            'start' => ['nullable', 'date_format:Y-m-d'],
            'end' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', Rule::in([6, 10, 20])],
        ]);
        $user = $request->user();
        $visibleTasks = $this->visibleTasks($user);
        $now = now();
        $metrics = [
            'all' => (clone $visibleTasks)->count(),
            'todo' => (clone $visibleTasks)->where('status', 'todo')->count(),
            'in_progress' => (clone $visibleTasks)->where('status', 'in_progress')
                ->where(fn (Builder $query) => $query->whereNull('due_at')->orWhere('due_at', '>=', $now))
                ->count(),
            'completed' => (clone $visibleTasks)->where('status', 'completed')->count(),
            'overdue' => (clone $visibleTasks)->where('status', 'in_progress')
                ->whereNotNull('due_at')->where('due_at', '<', $now)->count(),
        ];
        $query = $this->applyFilters(clone $visibleTasks, $filters);
        $total = (clone $query)->count();
        $perPage = (int) ($filters['per_page'] ?? 6);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min((int) ($filters['page'] ?? 1), $lastPage);
        $tasks = $query->with(['branch', 'division', 'assignee', 'creator', 'comments.author'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->skip(($page - 1) * $perPage)
            ->take($perPage)
            ->get();

        return response()->json([
            'tasks' => $tasks->map(fn (Task $task): array => $this->taskData($task))->values(),
            'meta' => [
                'total' => $total,
                'current_page' => $page,
                'per_page' => $perPage,
                'last_page' => $lastPage,
            ],
            'metrics' => $metrics,
            'catalogs' => [
                'branches' => $this->visibleBranches($user)->get(['id', 'name']),
                'divisions' => Division::query()->orderBy('name')->get(['id', 'name']),
                'assignees' => $this->visibleAssignees($user)->get(['id', 'name', 'role']),
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in([...self::STATUSES, 'all', 'overdue'])],
            'branch' => ['nullable', 'integer'],
            'division' => ['nullable', 'integer'],
            'assignee' => ['nullable', 'integer'],
            'personal' => ['nullable', 'boolean'],
            'deadline' => ['nullable', Rule::in(['all', 'overdue', 'today', 'next-7-days', 'no-deadline'])],
            'start' => ['nullable', 'date_format:Y-m-d'],
            'end' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start'],
        ]);
        $query = $this->applyFilters($this->visibleTasks($request->user()), $filters)
            ->with(['branch', 'division', 'assignee', 'creator'])
            ->orderBy('id');

        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'wb');
            if ($output === false) {
                throw new \RuntimeException('Unable to open the task export stream.');
            }

            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Referensi', 'Judul', 'Deskripsi', 'Status', 'Prioritas', 'Tenggat', 'PIC', 'Cabang', 'Divisi', 'Dibuat oleh'], ',', '"', '');
            $query->chunkById(500, function ($tasks) use ($output): void {
                foreach ($tasks as $task) {
                    $status = $task->status;
                    if ($status === 'in_progress' && $task->due_at?->isPast()) {
                        $status = 'overdue';
                    }

                    $values = [
                        'TSK-'.str_pad((string) $task->id, 3, '0', STR_PAD_LEFT),
                        $task->title,
                        $task->description,
                        ['todo' => 'To Do', 'in_progress' => 'In Progress', 'completed' => 'Done', 'overdue' => 'Terlambat'][$status] ?? $status,
                        ['normal' => 'Normal', 'medium' => 'Medium', 'high' => 'Tinggi'][$task->priority] ?? $task->priority,
                        $task->due_at?->toIso8601String(),
                        $task->assignee?->name ?? 'Belum ditugaskan',
                        $task->branch->name,
                        $task->division->name,
                        $task->creator->name,
                    ];
                    fputcsv($output, array_map($this->safeCsvValue(...), $values), ',', '"', '');
                }
            });
            fclose($output);
        }, 'tasks.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        abort_if($request->user()->role === 'staff', 403);
        abort_if($request->user()->role === 'branch_admin' && ! $request->user()->branch_id, 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:5000'],
            'branch' => ['required', 'string', 'max:255'],
            'division' => ['required', 'string', 'max:255'],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
            'due_at' => ['nullable', 'date'],
            'priority' => ['required', Rule::in(['normal', 'medium', 'high'])],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'personal' => ['nullable', 'boolean'],
        ]);

        $task = DB::transaction(function () use ($data, $request): Task {
            $branch = $request->user()->role === 'branch_admin'
                ? $request->user()->branch
                : Branch::query()->firstOrCreate(['name' => trim($data['branch'])]);
            abort_if(! $branch, 403);
            $division = Division::query()->firstOrCreate(['name' => trim($data['division'])]);
            $this->validateAssignee($data['assignee_id'] ?? null, $branch, $request->user());
            $task = Task::query()->create([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'branch_id' => $branch->id,
                'division_id' => $division->id,
                'assignee_id' => $data['assignee_id'] ?? null,
                'created_by' => $request->user()->id,
                'due_at' => $data['due_at'] ?? null,
                'priority' => $data['priority'],
                'status' => $data['status'] ?? 'in_progress',
                'personal' => $request->boolean('personal'),
            ]);

            $this->recordActivity($request->user(), $task, 'task.created', 'membuat task '.$task->title);

            return $task;
        });

        $task->load(['branch', 'division', 'assignee', 'creator', 'comments.author']);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Task berhasil disimpan.',
                'task' => $this->taskData($task),
            ], 201);
        }

        return redirect()->route('dashboard')->with('status', 'Task "'.$task->title.'" berhasil disimpan.');
    }

    public function update(Request $request, Task $task): JsonResponse
    {
        $this->authorizeManage($request->user(), $task);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:5000'],
            'branch' => ['required', 'string', 'max:255'],
            'division' => ['required', 'string', 'max:255'],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
            'due_at' => ['nullable', 'date'],
            'priority' => ['required', Rule::in(['normal', 'medium', 'high'])],
            'status' => ['required', Rule::in(self::STATUSES)],
        ]);

        DB::transaction(function () use ($data, $request, $task): void {
            $branch = $request->user()->role === 'branch_admin'
                ? $request->user()->branch
                : Branch::query()->firstOrCreate(['name' => trim($data['branch'])]);
            abort_if(! $branch, 403);
            $division = Division::query()->firstOrCreate(['name' => trim($data['division'])]);
            $this->validateAssignee($data['assignee_id'] ?? null, $branch, $request->user());
            $task->update([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'branch_id' => $branch->id,
                'division_id' => $division->id,
                'assignee_id' => $data['assignee_id'] ?? null,
                'due_at' => $data['due_at'] ?? null,
                'priority' => $data['priority'],
                'status' => $data['status'],
            ]);
            $this->recordActivity($request->user(), $task, 'task.updated', 'memperbarui task '.$task->title);
        });

        return response()->json([
            'message' => 'Task berhasil diperbarui.',
            'task' => $this->taskData($task->fresh()->load(['branch', 'division', 'assignee', 'creator', 'comments.author'])),
        ]);
    }

    public function updateStatus(Request $request, Task $task): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        abort_unless(
            $user->isSuperAdmin()
                || ($user->role === 'branch_admin' && (int) $user->branch_id === (int) $task->branch_id)
                || ($user->role === 'staff' && (int) $user->id === (int) $task->assignee_id),
            403,
        );

        $data = $request->validate([
            'status' => ['required', Rule::in(self::STATUSES)],
        ]);
        DB::transaction(function () use ($data, $request, $task): void {
            $task->update(['status' => $data['status']]);
            $label = ['todo' => 'To Do', 'in_progress' => 'Dalam pengerjaan', 'completed' => 'selesai'][$data['status']];
            $this->recordActivity($request->user(), $task, 'task.status_updated', 'mengubah status task '.$task->title.' menjadi '.$label);
        });

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Status task berhasil diperbarui.',
                'task' => $this->taskData($task->fresh()->load(['branch', 'division', 'assignee', 'creator', 'comments.author'])),
            ]);
        }

        return back()->with('status', 'Status task berhasil diperbarui.');
    }

    public function destroy(Request $request, Task $task): JsonResponse
    {
        $this->authorizeManage($request->user(), $task);
        DB::transaction(function () use ($request, $task): void {
            $this->recordActivity($request->user(), $task, 'task.archived', 'mengarsipkan task '.$task->title);
            $task->delete();
        });

        return response()->json(['message' => 'Task berhasil diarsipkan.']);
    }

    public function storeComment(Request $request, Task $task): JsonResponse
    {
        $this->authorizeView($request->user(), $task);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
        ]);
        $comment = DB::transaction(function () use ($data, $request, $task): TaskComment {
            $comment = $task->comments()->create([
                'user_id' => $request->user()->id,
                'body' => trim($data['body']),
            ]);
            $this->recordActivity($request->user(), $task, 'task.comment_created', 'menambahkan komentar pada task '.$task->title);

            return $comment;
        });

        return response()->json([
            'message' => 'Komentar berhasil disimpan.',
            'comment' => $this->commentData($comment->load('author')),
        ], 201);
    }

    public function updateComment(Request $request, Task $task, int $comment): JsonResponse
    {
        $taskComment = $task->comments()->whereKey($comment)->firstOrFail();
        $this->authorizeComment($request->user(), $taskComment);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
        ]);
        DB::transaction(function () use ($data, $request, $task, $taskComment): void {
            $taskComment->update(['body' => trim($data['body'])]);
            $this->recordActivity($request->user(), $task, 'task.comment_updated', 'memperbarui komentar pada task '.$task->title);
        });

        return response()->json([
            'message' => 'Komentar berhasil diperbarui.',
            'comment' => $this->commentData($taskComment->fresh()->load('author')),
        ]);
    }

    public function destroyComment(Request $request, Task $task, int $comment): JsonResponse
    {
        $taskComment = $task->comments()->whereKey($comment)->firstOrFail();
        $this->authorizeComment($request->user(), $taskComment);
        DB::transaction(function () use ($request, $task, $taskComment): void {
            $this->recordActivity($request->user(), $task, 'task.comment_archived', 'mengarsipkan komentar pada task '.$task->title);
            $taskComment->delete();
        });

        return response()->json(['message' => 'Komentar berhasil diarsipkan.']);
    }

    private function visibleTasks(User $user): Builder
    {
        $query = Task::query();

        if ($user->isSuperAdmin()) {
            return $query;
        }

        if ($user->role === 'branch_admin') {
            return $query->where('branch_id', $user->branch_id ?? 0);
        }

        return $query->where('assignee_id', $user->id);
    }

    private function visibleBranches(User $user): Builder
    {
        return Branch::query()
            ->where('is_active', true)
            ->when($user->role === 'branch_admin', fn (Builder $query) => $query->whereKey($user->branch_id ?? 0))
            ->when($user->role === 'staff', fn (Builder $query) => $query->whereHas(
                'tasks',
                fn (Builder $tasks) => $tasks->where('assignee_id', $user->id),
            ))
            ->orderBy('name');
    }

    private function visibleAssignees(User $user): Builder
    {
        return User::query()
            ->when($user->role === 'branch_admin', fn (Builder $query) => $query->where('branch_id', $user->branch_id ?? 0))
            ->when($user->role === 'staff', fn (Builder $query) => $query->whereKey($user->id))
            ->orderBy('name');
    }

    private function applyFilters(Builder $query, array $filters): Builder
    {
        if (filled($filters['q'] ?? null)) {
            $search = trim($filters['q']);
            if (preg_match('/^#?TSK[- ]?(\d+)$/i', $search, $matches) === 1) {
                $query->whereKey((int) $matches[1]);
            } else {
                $query->where('title', 'like', '%'.$search.'%');
            }
        }

        if (isset($filters['status']) && ! in_array($filters['status'], ['all', 'overdue'], true)) {
            $query->where('status', $filters['status']);
        }

        if (($filters['status'] ?? null) === 'overdue' || ($filters['deadline'] ?? null) === 'overdue') {
            $query->where('status', 'in_progress')->whereNotNull('due_at')->where('due_at', '<', now());
        }

        foreach (['branch' => 'branch_id', 'division' => 'division_id', 'assignee' => 'assignee_id'] as $filter => $column) {
            if (isset($filters[$filter])) {
                $query->where($column, $filters[$filter]);
            }
        }

        if ($filters['personal'] ?? false) {
            $query->where('personal', true);
        }

        $now = now();
        match ($filters['deadline'] ?? 'all') {
            'today' => $query->whereBetween('due_at', [$now->copy()->startOfDay(), $now->copy()->endOfDay()]),
            'next-7-days' => $query->whereBetween('due_at', [$now->copy()->startOfDay(), $now->copy()->addDays(7)->endOfDay()]),
            'no-deadline' => $query->whereNull('due_at'),
            default => null,
        };

        if (isset($filters['start'])) {
            $query->where('due_at', '>=', Carbon::parse($filters['start'])->startOfDay());
        }
        if (isset($filters['end'])) {
            $query->where('due_at', '<=', Carbon::parse($filters['end'])->endOfDay());
        }

        return $query;
    }

    private function taskData(Task $task): array
    {
        return [
            'id' => $task->id,
            'code' => 'TSK-'.str_pad((string) $task->id, 3, '0', STR_PAD_LEFT),
            'title' => $task->title,
            'description' => $task->description,
            'status' => $task->status,
            'priority' => $task->priority,
            'dueAt' => $task->due_at?->toIso8601String(),
            'createdAt' => $task->created_at?->toIso8601String(),
            'creator' => $task->creator?->name ?? 'Pengguna dihapus',
            'assigneeId' => $task->assignee_id,
            'assigneeName' => $task->assignee?->name ?? 'Belum ditugaskan',
            'assigneeRole' => $task->assignee?->role ? str_replace('_', ' ', $task->assignee->role) : '',
            'branchId' => $task->branch_id,
            'branchName' => $task->branch?->name ?? 'Cabang tidak tersedia',
            'divisionId' => $task->division_id,
            'division' => $task->division?->name ?? 'Divisi tidak tersedia',
            'comments' => $task->relationLoaded('comments')
                ? $task->comments->map(fn (TaskComment $comment): array => $this->commentData($comment))->values()
                : [],
        ];
    }

    private function commentData(TaskComment $comment): array
    {
        return [
            'id' => $comment->id,
            'authorId' => $comment->user_id,
            'authorName' => $comment->author?->name ?? 'Pengguna dihapus',
            'role' => $comment->author?->role ? str_replace('_', ' ', $comment->author->role) : '',
            'text' => $comment->body,
            'createdAt' => $comment->created_at?->toIso8601String(),
        ];
    }

    private function authorizeView(User $user, Task $task): void
    {
        abort_unless(
            $user->isSuperAdmin()
                || ($user->role === 'branch_admin' && (int) $user->branch_id === (int) $task->branch_id)
                || ($user->role === 'staff' && (int) $user->id === (int) $task->assignee_id),
            403,
        );
    }

    private function authorizeManage(User $user, Task $task): void
    {
        abort_unless(
            $user->isSuperAdmin()
                || ($user->role === 'branch_admin' && (int) $user->branch_id === (int) $task->branch_id),
            403,
        );
    }

    private function authorizeComment(User $user, TaskComment $comment): void
    {
        abort_unless($user->isSuperAdmin() || (int) $comment->user_id === (int) $user->id, 403);
    }

    private function validateAssignee(?int $assigneeId, Branch $branch, User $actor): void
    {
        if (! $assigneeId) {
            return;
        }

        $assignee = User::query()->findOrFail($assigneeId);
        if (
            ($actor->role === 'branch_admin' && (int) $assignee->branch_id !== (int) $branch->id)
            || ($assignee->branch_id && (int) $assignee->branch_id !== (int) $branch->id)
        ) {
            throw ValidationException::withMessages([
                'assignee_id' => 'Penanggung jawab harus berasal dari cabang yang dipilih.',
            ]);
        }
    }

    private function recordActivity(User $user, Task $task, string $action, string $description): void
    {
        ActivityLog::query()->create([
            'user_id' => $user->id,
            'task_id' => $task->id,
            'action' => $action,
            'description' => $description,
        ]);
    }

    private function safeCsvValue(mixed $value): string
    {
        $value = (string) ($value ?? '');

        return preg_match('/^[\s]*[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }
}
