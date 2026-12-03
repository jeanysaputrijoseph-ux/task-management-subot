<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Task;
use App\Models\TaskAssignee;
use App\Models\TaskAttachment;
use App\Models\TaskComment;
use App\Models\TaskStatus;
use App\Models\User;
use App\Support\TaskDescriptionSanitizer;
use App\Support\TaskNotificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TaskController extends Controller
{
    private const STATUSES = ['todo', 'in_progress', 'completed'];

    private const PRIORITIES = ['high', 'medium', 'low'];

    public function index(Request $request): View
    {
        $statuses = TaskStatus::query()->orderBy('sort_order')->get();

        return view('tasks.index', [
            'currentBranchName' => $request->user()->branch?->name ?? '',
            'statuses' => $statuses,
            'defaultTaskStatus' => $statuses->firstWhere('slug', 'todo')?->slug ?? $statuses->first()?->slug ?? 'todo',
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'task' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in([...self::STATUSES, ...TaskStatus::query()->pluck('slug')->all(), 'all', 'overdue'])],
            'branch' => ['nullable', 'integer'],
            'division' => ['nullable', 'integer'],
            'assignee' => ['nullable', 'integer'],
            'personal' => ['nullable', 'boolean'],
            'deadline' => ['nullable', Rule::in(['all', 'overdue', 'today', 'next-7-days', 'no-deadline'])],
            'priority' => ['nullable', Rule::in(['all', ...self::PRIORITIES])],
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
            'overdue' => (clone $visibleTasks)->where('status', '!=', 'completed')
                ->whereNotNull('due_at')->where('due_at', '<', $now)->count(),
        ];
        $query = $this->applyFilters(clone $visibleTasks, $filters);
        if (isset($filters['task'])) {
            $query->whereKey($filters['task']);
        }
        $total = (clone $query)->count();
        $perPage = (int) ($filters['per_page'] ?? 6);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min((int) ($filters['page'] ?? 1), $lastPage);
        $tasks = $query->with([
            'branch', 'division', 'assignee', 'creator',
            'assignees.user.branch', 'assignees.user.division', 'assignees.status', 'assignees.branch', 'assignees.division',
            'assignees.comments.author', 'attachments',
        ])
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
                'divisions' => Division::query()->where(function (Builder $query) use ($user): void {
                    $query->whereHas('users', fn (Builder $users) => $users->whereIn('id', $this->visibleAssignees($user)->select('id')))
                        ->orWhereHas('assignees', fn (Builder $assignments) => $assignments
                            ->whereIn('branch_id', $this->visibleBranches($user)->select('id')));
                })
                    ->orderBy('name')->orderBy('id')->get(['id', 'name']),
                'assignees' => $this->visibleAssignees($user)->with(['branch:id,name', 'division:id,name'])
                    ->get(['id', 'name', 'role', 'branch_id', 'division_id']),
                'statuses' => TaskStatus::query()->orderBy('sort_order')->get(['id', 'slug', 'name', 'progress', 'color', 'is_default']),
            ],
        ]);
    }

    public function assignees(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:1', 'max:80'],
        ]);
        $search = mb_strtolower(trim($validated['q']));
        $pattern = '%'.$search.'%';
        $assignees = $this->visibleAssignees($request->user())
            ->where(function (Builder $query) use ($pattern): void {
                $query->whereRaw('LOWER(name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(username) LIKE ?', [$pattern])
                    ->orWhereHas('branch', fn (Builder $branch) => $branch->whereRaw('LOWER(name) LIKE ?', [$pattern]))
                    ->orWhereHas('division', fn (Builder $division) => $division->whereRaw('LOWER(name) LIKE ?', [$pattern]));
            })
            ->with(['branch:id,name', 'division:id,name'])
            ->orderBy('name')
            ->orderBy('id')
            ->limit(20)
            ->get(['id', 'name', 'username', 'branch_id', 'division_id'])
            ->map(fn (User $assignee): array => [
                'id' => $assignee->id,
                'name' => $assignee->name,
                'username' => $assignee->username,
                'branch_id' => $assignee->branch_id,
                'branch' => ['name' => $assignee->branch?->name],
                'division' => ['name' => $assignee->division?->name],
            ])
            ->values();

        return response()->json(['assignees' => $assignees]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in([...self::STATUSES, ...TaskStatus::query()->pluck('slug')->all(), 'all', 'overdue'])],
            'branch' => ['nullable', 'integer'],
            'division' => ['nullable', 'integer'],
            'assignee' => ['nullable', 'integer'],
            'personal' => ['nullable', 'boolean'],
            'deadline' => ['nullable', Rule::in(['all', 'overdue', 'today', 'next-7-days', 'no-deadline'])],
            'priority' => ['nullable', Rule::in(['all', ...self::PRIORITIES])],
            'start' => ['nullable', 'date_format:Y-m-d'],
            'end' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start'],
        ]);
        $query = $this->applyFilters($this->visibleTasks($request->user()), $filters)
            ->with(['branch', 'division', 'assignee', 'creator', 'assignees.user'])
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
                    if ($status !== 'completed' && $task->due_at?->isPast()) {
                        $status = 'overdue';
                    }

                    $values = [
                        'TSK-'.str_pad((string) $task->id, 3, '0', STR_PAD_LEFT),
                        $task->title,
                        $this->descriptionText(TaskDescriptionSanitizer::sanitize($task->description)),
                        ['todo' => 'Belum Dikerjakan', 'in_progress' => 'Sedang Dikerjakan', 'completed' => 'Selesai', 'overdue' => 'Terlambat'][$status] ?? $status,
                        ['low' => 'Rendah', 'medium' => 'Sedang', 'high' => 'Tinggi'][$task->priority] ?? $task->priority,
                        $task->due_at?->toIso8601String(),
                        $task->assignees->pluck('user.name')->filter()->implode(', ') ?: ($task->assignee?->name ?? 'Belum ditugaskan'),
                        $task->branch?->name ?? 'Task pribadi',
                        $task->division?->name ?? '',
                        $task->creator->name,
                    ];
                    fputcsv($output, array_map($this->safeCsvValue(...), $values), ',', '"', '');
                }
            });
            fclose($output);
        }, 'tasks.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function storeStatus(Request $request): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $data = $request->validate([
            'slug' => ['nullable', 'alpha_dash', 'max:48', Rule::unique('task_statuses', 'slug')],
            'name' => ['required', 'string', 'max:80'],
            'progress' => ['required', Rule::in(['todo', 'in_progress', 'completed'])],
            'color' => ['nullable', 'string', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
        ], [
            'color.regex' => 'Warna status harus berupa kode HEX 6 digit yang valid.',
        ]);
        $slug = $data['slug'] ?? Str::slug($data['name']);
        if ($slug === '' || strlen($slug) > 48) {
            throw ValidationException::withMessages(['name' => 'Nama status harus menghasilkan kode status yang valid.']);
        }
        if (in_array($slug, ['all', 'overdue'], true)) {
            throw ValidationException::withMessages(['name' => 'Nama status tersebut menggunakan kode khusus.']);
        }
        if (TaskStatus::query()->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages(['name' => 'Nama status tersebut sudah digunakan.']);
        }

        $status = TaskStatus::query()->create([
            ...$data,
            'slug' => $slug,
            'color' => $data['color'] ?? '#8b5cf6',
            'is_default' => false,
            'sort_order' => (int) TaskStatus::query()->max('sort_order') + 1,
        ]);
        ActivityLog::query()->create([
            'user_id' => $request->user()->id,
            'branch_id' => $request->user()->branch_id,
            'object_type' => 'task_status',
            'object_id' => $status->id,
            'action' => 'status.created',
            'description' => 'membuat status '.$status->name,
            'new_values' => ['name' => $status->name, 'progress' => $status->progress, 'color' => $status->color],
        ]);

        if (! $request->expectsJson()) {
            return redirect()->route('settings.index')->with('status', 'Status task berhasil ditambahkan.');
        }

        return response()->json(['status' => $status], 201);
    }

    public function updateStatusDefinition(Request $request, TaskStatus $status): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('task_statuses', 'name')->ignore($status)],
            'progress' => ['sometimes', Rule::in(['todo', 'in_progress', 'completed'])],
            'color' => ['sometimes', 'required', 'string', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
        ], [
            'color.regex' => 'Warna status harus berupa kode HEX 6 digit yang valid.',
        ]);
        if (isset($data['progress'])
            && $data['progress'] !== $status->progress
            && ($status->is_default || $status->assignments()->exists())) {
            throw ValidationException::withMessages([
                'progress' => 'Kategori workflow status bawaan atau yang sudah digunakan tidak dapat diubah.',
            ]);
        }
        $oldValues = ['name' => $status->name, 'progress' => $status->progress, 'color' => $status->color];
        $status->update($data);
        ActivityLog::query()->create([
            'user_id' => $request->user()->id,
            'branch_id' => $request->user()->branch_id,
            'object_type' => 'task_status',
            'object_id' => $status->id,
            'action' => 'status.updated',
            'description' => 'memperbarui status '.$status->name,
            'old_values' => $oldValues,
            'new_values' => ['name' => $status->name, 'progress' => $status->progress, 'color' => $status->color],
        ]);

        if (! $request->expectsJson()) {
            return redirect()->route('settings.index')->with('status', 'Status task berhasil diperbarui.');
        }

        return response()->json(['status' => $status->fresh()]);
    }

    public function destroyStatus(Request $request, TaskStatus $status): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        if ($status->assignments()->exists()) {
            throw ValidationException::withMessages(['status' => 'Status masih digunakan oleh penerima task.']);
        }
        if (TaskStatus::query()->count() <= 1) {
            throw ValidationException::withMessages(['status' => 'Minimal satu status task harus tetap tersedia.']);
        }
        $oldValues = ['name' => $status->name, 'progress' => $status->progress, 'color' => $status->color];
        ActivityLog::query()->create([
            'user_id' => $request->user()->id,
            'branch_id' => $request->user()->branch_id,
            'object_type' => 'task_status',
            'object_id' => $status->id,
            'action' => 'status.deleted',
            'description' => 'menghapus status '.$status->name,
            'old_values' => $oldValues,
        ]);
        $status->delete();

        if (! $request->expectsJson()) {
            return redirect()->route('settings.index')->with('status', 'Status task berhasil dihapus.');
        }

        return response()->json(['message' => 'Status berhasil dihapus.']);
    }

    public function downloadAttachment(Request $request, Task $task, TaskAttachment $attachment)
    {
        $this->authorizeView($request->user(), $task);
        abort_unless((int) $attachment->task_id === (int) $task->id, 404);

        return Storage::disk($attachment->disk)->download(
            $attachment->path,
            $attachment->original_name,
            ['X-Content-Type-Options' => 'nosniff'],
        );
    }

    public function store(Request $request, TaskNotificationService $notifications): JsonResponse|RedirectResponse
    {
        abort_if($request->user()->role === 'branch_admin' && ! $request->user()->branch_id, 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['nullable', 'string', Rule::exists('task_statuses', 'slug')],
            'assignee_ids' => ['nullable', 'array', 'min:1'],
            'assignee_ids.*' => ['required', 'integer', 'distinct', 'exists:users,id'],
            'due_at' => ['required', 'date', function (string $attribute, mixed $value, \Closure $fail): void {
                if (Carbon::parse($value)->lt(now())) {
                    $fail('Deadline tidak boleh lebih awal dari waktu pembuatan task.');
                }
            }],
            'priority' => ['required', Rule::in(self::PRIORITIES)],
            'attachment' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,docx,xlsx,csv', 'extensions:pdf,jpg,jpeg,png,docx,xlsx,csv'],
            'personal' => ['prohibited'],
        ]);

        if ($request->user()->role === 'staff') {
            $data['assignee_ids'] = [$request->user()->id];
        } elseif (empty($data['assignee_ids'])) {
            throw ValidationException::withMessages(['assignee_ids' => 'Pilih setidaknya satu penerima task.']);
        }

        $this->validateAssigneeIds($data['assignee_ids'], $request->user());
        $storedPath = null;
        try {
            $task = DB::transaction(function () use ($data, $request, &$storedPath): Task {
                $assignees = User::query()->with(['branch', 'division'])->whereIn('id', $data['assignee_ids'])->get();
                $firstAssignee = $assignees->firstOrFail();
                $branch = $firstAssignee->branch;
                $division = $firstAssignee->division;
                abort_if(! $branch || ! $division, 422, 'Setiap penerima harus memiliki cabang dan divisi pada profilnya.');
                $initialStatusSlug = $data['status'] ?? TaskStatus::query()->orderBy('sort_order')->value('slug');
                $initialStatus = TaskStatus::query()->where('slug', $initialStatusSlug)->firstOrFail();
                $task = Task::query()->create([
                    'title' => $data['title'],
                    'description' => TaskDescriptionSanitizer::sanitize($data['description'] ?? null) ?: null,
                    'branch_id' => $branch?->id,
                    'division_id' => $division?->id,
                    'assignee_id' => $firstAssignee->id,
                    'created_by' => $request->user()->id,
                    'due_at' => $data['due_at'] ?? null,
                    'priority' => $data['priority'],
                    'status' => $initialStatus->progress,
                    'personal' => false,
                ]);

                foreach ($assignees as $assignee) {
                    $trackingStartedAt = now();
                    $assignment = $task->assignees()->create([
                        'user_id' => $assignee->id,
                        'task_status_id' => $initialStatus->id,
                        'branch_id' => $assignee->branch_id,
                        'division_id' => $assignee->division_id,
                        'deadline_at' => $data['due_at'],
                        'completed_at' => $initialStatus->progress === 'completed' ? $trackingStartedAt : null,
                        'completion_deadline_at' => $initialStatus->progress === 'completed' ? $data['due_at'] : null,
                        'history_tracking_started_at' => $trackingStartedAt,
                        'baseline_task_status_id' => $initialStatus->id,
                        'baseline_workflow_category' => $initialStatus->progress,
                        'baseline_deadline_at' => $data['due_at'],
                    ]);
                    $assignment->statusHistories()->create([
                        'new_task_status_id' => $initialStatus->id,
                        'new_status_name' => $initialStatus->name,
                        'new_workflow_category' => $initialStatus->progress,
                        'deadline_at' => $data['due_at'],
                        'changed_by' => $request->user()->id,
                        'changed_at' => $trackingStartedAt,
                    ]);
                    $assignment->deadlineHistories()->create([
                        'new_deadline_at' => $data['due_at'],
                        'changed_by' => $request->user()->id,
                        'changed_at' => $trackingStartedAt,
                    ]);
                }

                if ($request->file('attachment')) {
                    $file = $request->file('attachment');
                    $storedPath = $file->store('task-attachments', 'local');
                    $task->attachments()->create([
                        'uploaded_by' => $request->user()->id,
                        'disk' => 'local',
                        'path' => $storedPath,
                        'original_name' => $file->getClientOriginalName(),
                        'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
                        'size' => $file->getSize(),
                    ]);
                }

                $this->recordActivity($request->user(), $task, 'task.created', 'membuat task '.$task->title);

                return $task;
            }, attempts: 3);
        } catch (\Throwable $exception) {
            if ($storedPath) {
                Storage::disk('local')->delete($storedPath);
            }

            throw $exception;
        }

        $task->load(['branch', 'division', 'assignee', 'creator', 'assignees.user.branch', 'assignees.user.division', 'assignees.status', 'assignees.branch', 'assignees.division', 'assignees.comments.author', 'attachments']);
        $notifications->notifyTask(
            $task,
            'task.assigned',
            'Tugas baru ditugaskan',
            $request->user()->name.' menugaskan Anda tugas "'.$task->title.'".',
            'task:'.$task->id.':assigned',
            $request->user(),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Task berhasil disimpan.',
                'task' => $this->taskData($task),
            ], 201);
        }

        return redirect()->route('dashboard')->with('status', 'Task "'.$task->title.'" berhasil disimpan.');
    }

    public function update(Request $request, Task $task, TaskNotificationService $notifications): JsonResponse
    {
        $this->authorizeManage($request->user(), $task);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:5000'],
            'due_at' => ['required', 'date', function (string $attribute, mixed $value, \Closure $fail): void {
                if (Carbon::parse($value)->lt(now())) {
                    $fail('Deadline tidak boleh lebih awal dari waktu saat ini.');
                }
            }],
            'priority' => ['required', Rule::in(self::PRIORITIES)],
        ]);

        $description = TaskDescriptionSanitizer::sanitize($data['description'] ?? null) ?: null;
        $dueAt = Carbon::parse($data['due_at']);
        $changedFields = [];
        if ($task->title !== $data['title']) {
            $changedFields[] = 'judul';
        }
        if ($task->description !== $description) {
            $changedFields[] = 'deskripsi';
        }
        if (! $task->due_at?->equalTo($dueAt)) {
            $changedFields[] = 'tenggat';
        }
        if ($task->priority !== $data['priority']) {
            $changedFields[] = 'prioritas';
        }

        $activity = DB::transaction(function () use ($data, $description, $dueAt, $request, $task): ActivityLog {
            $deadlineChanged = ! $task->due_at?->equalTo($dueAt);
            $oldValues = [
                'title' => $task->title,
                'description' => $task->description,
                'due_at' => $task->due_at?->toIso8601String(),
                'priority' => $task->priority,
            ];
            $task->update([
                'title' => $data['title'],
                'description' => $description,
                'due_at' => $data['due_at'] ?? null,
                'priority' => $data['priority'],
            ]);

            if ($deadlineChanged) {
                $changedAt = now();
                $assignments = $task->assignees()
                    ->with('status')
                    ->where('lifecycle_status', 'active')
                    ->lockForUpdate()
                    ->get();

                foreach ($assignments as $assignment) {
                    if ($assignment->status?->progress === 'completed'
                        || $assignment->deadline_at?->equalTo($dueAt)) {
                        continue;
                    }

                    $previousDeadline = $assignment->deadline_at;
                    $assignment->update(['deadline_at' => $dueAt]);
                    $assignment->deadlineHistories()->create([
                        'previous_deadline_at' => $previousDeadline,
                        'new_deadline_at' => $dueAt,
                        'changed_by' => $request->user()->id,
                        'changed_at' => $changedAt,
                    ]);
                }
            }

            return $this->recordActivity(
                $request->user(),
                $task,
                'task.updated',
                'memperbarui task '.$task->title,
                $oldValues,
                [
                    'title' => $task->title,
                    'description' => $task->description,
                    'due_at' => $task->due_at?->toIso8601String(),
                    'priority' => $task->priority,
                ],
            );
        });
        if ($changedFields !== []) {
            $notifications->notifyTask(
                $task,
                'task.updated',
                'Tugas diperbarui',
                $request->user()->name.' memperbarui '.implode(', ', $changedFields).' pada tugas "'.$task->title.'".',
                'activity:'.$activity->id,
                $request->user(),
            );
        }

        return response()->json([
            'message' => 'Task berhasil diperbarui.',
            'task' => $this->taskData($task->fresh()->load([
                'branch', 'division', 'assignee', 'creator', 'assignees.user.branch', 'assignees.user.division',
                'assignees.status', 'assignees.branch', 'assignees.division', 'assignees.comments.author', 'attachments',
            ])),
        ]);
    }

    public function updateStatus(Request $request, Task $task, TaskNotificationService $notifications): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'status' => ['required', 'string', 'exists:task_statuses,slug'],
            'task_assignee_id' => ['nullable', 'integer', 'exists:task_assignees,id'],
        ]);
        $assignment = isset($data['task_assignee_id'])
            ? $task->assignees()->with('status')->findOrFail($data['task_assignee_id'])
            : $this->assignmentForUser($task, $user);
        abort_unless($assignment && $this->canManageAssignment($user, $assignment), 403);

        [$status, $activity] = DB::transaction(function () use ($data, $request, $task, $assignment): array {
            $assignment = $task->assignees()
                ->with('status')
                ->lockForUpdate()
                ->findOrFail($assignment->id);
            abort_unless($this->canManageAssignment($request->user(), $assignment), 403);

            $status = TaskStatus::query()->where('slug', $data['status'])->firstOrFail();
            if ((int) $assignment->task_status_id === (int) $status->id) {
                return [$status, null];
            }

            $previousStatus = $assignment->status;
            $changedAt = now();
            $completedAt = $status->progress === 'completed'
                ? ($previousStatus?->progress === 'completed' ? $assignment->completed_at : $changedAt)
                : null;
            $assignment->update([
                'task_status_id' => $status->id,
                'completed_at' => $completedAt,
                'completion_deadline_at' => $status->progress === 'completed'
                    ? ($previousStatus?->progress === 'completed' ? $assignment->completion_deadline_at : $assignment->deadline_at)
                    : null,
            ]);
            $assignment->statusHistories()->create([
                'previous_task_status_id' => $previousStatus?->id,
                'new_task_status_id' => $status->id,
                'previous_status_name' => $previousStatus?->name,
                'new_status_name' => $status->name,
                'previous_workflow_category' => $previousStatus?->progress,
                'new_workflow_category' => $status->progress,
                'deadline_at' => $assignment->deadline_at,
                'changed_by' => $request->user()->id,
                'changed_at' => $changedAt,
            ]);
            $this->refreshAggregateStatus($task);

            return [
                $status,
                $this->recordActivity($request->user(), $task, 'task.status_updated', 'mengubah status task '.$task->title.' menjadi '.$status->name),
            ];
        });
        if ($activity instanceof ActivityLog) {
            $notifications->notifyTask(
                $task,
                'task.status_changed',
                'Status tugas diperbarui',
                $request->user()->name.' mengubah status tugas "'.$task->title.'" menjadi '.$status->name.'.',
                'activity:'.$activity->id,
                $request->user(),
                assignmentIds: [(int) $assignment->id],
            );
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Status task berhasil diperbarui.',
                'task' => $this->taskData($task->fresh()->load([
                    'branch', 'division', 'assignee', 'creator', 'assignees.user.branch', 'assignees.user.division',
                    'assignees.status', 'assignees.branch', 'assignees.division', 'assignees.comments.author', 'attachments',
                ])),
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

    public function storeComment(Request $request, Task $task, TaskNotificationService $notifications): JsonResponse
    {
        $user = $request->user();
        $this->authorizeView($user, $task);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
            'task_assignee_id' => ['required', 'integer', 'exists:task_assignees,id'],
        ]);
        $assignment = $task->assignees()->findOrFail($data['task_assignee_id']);
        abort_unless($this->canManageAssignment($user, $assignment), 403);
        $comment = DB::transaction(function () use ($data, $request, $task, $assignment): TaskComment {
            $comment = $assignment->comments()->create([
                'task_id' => $task->id,
                'user_id' => $request->user()->id,
                'body' => trim($data['body']),
            ]);
            $this->recordActivity($request->user(), $task, 'task.comment_created', 'menambahkan komentar pada task '.$task->title);

            return $comment;
        });
        $notifications->notifyTask(
            $task,
            'task.comment',
            'Komentar baru dari '.$user->name,
            $user->name.' mengomentari tugas "'.$task->title.'".',
            'task-comment:'.$comment->id,
            $user,
            $comment,
            [(int) $assignment->id],
        );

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
        return Task::query()->visibleTo($user);
    }

    private function visibleBranches(User $user): Builder
    {
        return Branch::query()
            ->where(fn (Builder $query): Builder => $query
                ->where('is_active', true)
                ->orWhereHas('taskAssignments'))
            ->when($user->role === 'branch_admin', fn (Builder $query) => $query->whereKey($user->branch_id ?? 0))
            ->when($user->role === 'staff', fn (Builder $query) => $query->whereHas('users', fn (Builder $users) => $users->whereKey($user->id)))
            ->orderBy('name');
    }

    private function visibleAssignees(User $user): Builder
    {
        $assignees = User::query()
            ->where('is_active', true)
            ->whereIn('role', $user->isSuperAdmin() ? ['staff', 'branch_admin'] : ['staff'])
            ->whereNotNull('branch_id')
            ->whereNotNull('division_id')
            ->whereHas('branch', fn (Builder $branch): Builder => $branch->where('is_active', true))
            ->whereHas('division', fn (Builder $division): Builder => $division
                ->where('is_active', true)
                ->whereColumn('divisions.branch_id', 'users.branch_id'))
            ->when($user->role === 'branch_admin', fn (Builder $query) => $query->where('branch_id', $user->branch_id ?? 0))
            ->when($user->role === 'staff', fn (Builder $query) => $query->whereKey($user->id))
            ->orderBy('name');

        return $assignees;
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
            if (in_array($filters['status'], self::STATUSES, true)) {
                $query->where('status', $filters['status']);
            } else {
                $query->whereHas('assignees.status', fn (Builder $statuses) => $statuses->where('slug', $filters['status']));
            }
        }

        if (($filters['status'] ?? null) === 'overdue' || ($filters['deadline'] ?? null) === 'overdue') {
            $query->where('status', '!=', 'completed')->whereNotNull('due_at')->where('due_at', '<', now());
        }

        if (isset($filters['priority']) && $filters['priority'] !== 'all') {
            $query->where('priority', $filters['priority']);
        }

        if (isset($filters['branch'])) {
            $query->whereHas('assignees', fn (Builder $assignments) => $assignments->where('branch_id', $filters['branch']));
        }
        if (isset($filters['division'])) {
            $query->whereHas('assignees', fn (Builder $assignments) => $assignments->where('division_id', $filters['division']));
        }
        if (isset($filters['assignee'])) {
            $query->whereHas('assignees', fn (Builder $assignments) => $assignments->where('user_id', $filters['assignee']));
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
        $assignments = $task->relationLoaded('assignees')
            ? $task->assignees->filter(fn (TaskAssignee $assignment): bool => $this->canViewAssignment(auth()->user(), $assignment))->values()
            : collect();
        $singleStatusAssignment = $assignments->isNotEmpty() && $assignments->pluck('task_status_id')->unique()->count() === 1
            ? $assignments->first()
            : null;
        $description = TaskDescriptionSanitizer::sanitize($task->description);

        return [
            'id' => $task->id,
            'code' => 'TSK-'.str_pad((string) $task->id, 3, '0', STR_PAD_LEFT),
            'title' => $task->title,
            'description' => $description,
            'descriptionText' => $this->descriptionText($description),
            'status' => $task->status,
            'statusName' => $singleStatusAssignment?->status?->name,
            'statusColor' => $singleStatusAssignment?->status?->color,
            'priority' => $task->priority === 'normal' ? 'low' : $task->priority,
            'dueAt' => $task->due_at?->toIso8601String(),
            'createdAt' => $task->created_at?->toIso8601String(),
            'personal' => $task->personal,
            'creator' => $task->creator?->name ?? 'Pengguna dihapus',
            'assigneeId' => $assignments->first()?->user_id,
            'assigneeName' => $assignments->pluck('user.name')->filter()->implode(', ') ?: 'Belum ditugaskan',
            'assigneeRole' => $assignments->first()?->user?->role ? str_replace('_', ' ', $assignments->first()->user->role) : '',
            'branchId' => $task->branch_id,
            'branchName' => $task->personal ? 'Tugas Personal' : ($task->branch?->name ?? 'Cabang tidak tersedia'),
            'divisionId' => $task->division_id,
            'division' => $task->personal ? '—' : ($task->division?->name ?? 'Divisi tidak tersedia'),
            'assignees' => $assignments->map(fn (TaskAssignee $assignment): array => [
                'id' => $assignment->id,
                'branchId' => $assignment->branch_id,
                'userId' => $assignment->user_id,
                'name' => $assignment->user?->name ?? 'Pengguna dihapus',
                'role' => $assignment->user?->role ? str_replace('_', ' ', $assignment->user->role) : '',
                'branch' => $task->personal ? 'Tugas Personal' : ($assignment->branch?->name ?? 'Cabang tidak tersedia'),
                'division' => $task->personal ? '—' : ($assignment->division?->name ?? 'Divisi tidak tersedia'),
                'status' => $assignment->status?->slug ?? 'todo',
                'statusName' => $assignment->status?->name ?? 'Belum Dikerjakan',
                'statusColor' => $assignment->status?->color ?? '#64748b',
                'progress' => $assignment->status?->progress ?? 'todo',
                'lifecycleStatus' => $assignment->lifecycle_status,
                'comments' => $assignment->comments->map(fn (TaskComment $comment): array => $this->commentData($comment))->values(),
            ])->values(),
            'attachments' => $task->relationLoaded('attachments')
                ? $task->attachments->map(fn (TaskAttachment $attachment): array => [
                    'id' => $attachment->id,
                    'name' => $attachment->original_name,
                    'url' => route('tasks.attachments.download', [$task, $attachment]),
                    'size' => $attachment->size,
                ])->values()
                : [],
            'comments' => $assignments->flatMap(fn (TaskAssignee $assignment) => $assignment->comments)->map(fn (TaskComment $comment): array => $this->commentData($comment))->values(),
        ];
    }

    private function commentData(TaskComment $comment): array
    {
        return [
            'id' => $comment->id,
            'assignmentId' => $comment->task_assignee_id,
            'authorId' => $comment->user_id,
            'authorName' => $comment->author?->name ?? 'Pengguna dihapus',
            'role' => $comment->author?->role ? str_replace('_', ' ', $comment->author->role) : '',
            'text' => $comment->body,
            'createdAt' => $comment->created_at?->toIso8601String(),
        ];
    }

    private function descriptionText(string $description): string
    {
        $text = html_entity_decode(
            strip_tags(str_ireplace(['</p>', '</div>', '</li>', '</ul>', '</ol>'], ' ', $description)),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8',
        );

        return trim(preg_replace('/\s+/', ' ', $text) ?? $text);
    }

    private function authorizeView(User $user, Task $task): void
    {
        abort_unless($this->visibleTasks($user)->whereKey($task->id)->exists(), 403);
    }

    private function authorizeManage(User $user, Task $task): void
    {
        abort_unless($user->isSuperAdmin(), 403);
    }

    private function authorizeComment(User $user, TaskComment $comment): void
    {
        $assignment = $comment->taskAssignee;
        abort_unless(
            (int) $comment->user_id === (int) $user->id
                || ($assignment && $this->canModerateAssignment($user, $assignment)),
            403,
        );
    }

    private function validateAssigneeIds(array $assigneeIds, User $actor): void
    {
        $assignees = User::query()
            ->with(['branch', 'division'])
            ->whereIn('id', $assigneeIds)
            ->where('is_active', true)
            ->get();
        if ($assignees->count() !== count(array_unique($assigneeIds))) {
            throw ValidationException::withMessages([
                'assignee_ids' => 'Satu atau beberapa penerima tidak tersedia.',
            ]);
        }
        if ($assignees->contains(function (User $assignee): bool {
            return ! $assignee->branch_id
                || ! $assignee->division_id
                || ! $assignee->branch?->is_active
                || ! $assignee->division?->is_active
                || (int) $assignee->division->branch_id !== (int) $assignee->branch_id;
        })) {
            throw ValidationException::withMessages(['assignee_ids' => 'Setiap penerima harus memiliki cabang dan divisi pada profilnya.']);
        }
        $allowedRoles = $actor->isSuperAdmin() ? ['staff', 'branch_admin'] : ['staff'];
        if ($assignees->contains(
            fn (User $assignee): bool => ! in_array($assignee->role, $allowedRoles, true)
                && ! ($actor->isBranchAdmin() && $assignee->is($actor)),
        )) {
            $message = $actor->isSuperAdmin()
                ? 'Penerima harus karyawan atau admin cabang.'
                : 'Penerima harus karyawan atau akun Anda sendiri.';
            throw ValidationException::withMessages(['assignee_ids' => $message]);
        }
        if ($actor->isBranchAdmin() && $assignees->contains(fn (User $assignee): bool => (int) $assignee->branch_id !== (int) $actor->branch_id)) {
            throw ValidationException::withMessages(['assignee_ids' => 'Admin Cabang hanya dapat memilih karyawan dari cabangnya.']);
        }
        if ($actor->role === 'staff' && $assignees->contains(fn (User $assignee): bool => (int) $assignee->id !== (int) $actor->id)) {
            throw ValidationException::withMessages(['assignee_ids' => 'Karyawan hanya dapat membuat task untuk dirinya sendiri.']);
        }
    }

    private function assignmentForUser(Task $task, User $user): ?TaskAssignee
    {
        return $task->assignees()
            ->where('user_id', $user->id)
            ->where('lifecycle_status', 'active')
            ->first();
    }

    private function canViewAssignment(User $user, TaskAssignee $assignment): bool
    {
        return $user->isSuperAdmin()
            || ($user->isBranchAdmin() && (int) $assignment->branch_id === (int) $user->branch_id)
            || ($user->role === 'staff' && (int) $assignment->user_id === (int) $user->id);
    }

    private function canManageAssignment(User $user, TaskAssignee $assignment): bool
    {
        return $assignment->lifecycle_status === 'active' && $this->canViewAssignment($user, $assignment);
    }

    private function canModerateAssignment(User $user, TaskAssignee $assignment): bool
    {
        return $user->isSuperAdmin()
            || ($user->isBranchAdmin() && (int) $assignment->branch_id === (int) $user->branch_id);
    }

    private function refreshAggregateStatus(Task $task): void
    {
        $task->refreshAggregateStatus();
    }

    private function recordActivity(
        User $user,
        Task $task,
        string $action,
        string $description,
        ?array $oldValues = null,
        ?array $newValues = null,
    ): ActivityLog {
        return ActivityLog::query()->create([
            'user_id' => $user->id,
            'task_id' => $task->id,
            'branch_id' => $task->branch_id,
            'object_type' => 'task',
            'object_id' => $task->id,
            'action' => $action,
            'description' => $description,
            'old_values' => $oldValues,
            'new_values' => $newValues,
        ]);
    }

    private function safeCsvValue(mixed $value): string
    {
        $value = (string) ($value ?? '');

        return preg_match('/^[\s]*[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }
}
