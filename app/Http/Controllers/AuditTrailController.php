<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditTrailController extends Controller
{
    private const PAGE_SIZE_OPTIONS = [10, 20, 50];

    public function index(Request $request): View
    {
        $actor = $request->user();
        $this->authorizeAuditTrail($actor);
        $filters = $this->validatedFilters($request, $actor);
        $query = $this->filteredQuery($actor, $filters);
        $perPage = (int) ($filters['per_page'] ?? 20);
        $query = ($filters['sort'] ?? 'newest') === 'oldest'
            ? $query->oldest('created_at')->oldest('id')
            : $query->latest('created_at')->latest('id');

        return view('audit-trail.index', [
            'logs' => $query
                ->with(['user.branch', 'branch', 'task'])
                ->paginate($perPage)
                ->withQueryString(),
            'filters' => $filters,
            'pageSizeOptions' => self::PAGE_SIZE_OPTIONS,
            'branches' => $this->visibleBranches($actor)->orderBy('name')->get(['id', 'name']),
            'users' => $this->visibleUsers($actor)->orderBy('name')->get(['id', 'name', 'role', 'branch_id']),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $actor = $request->user();
        $this->authorizeAuditTrail($actor);
        $filters = $this->validatedFilters($request, $actor);
        $query = $this->filteredQuery($actor, $filters)
            ->with(['user.branch', 'branch', 'task']);
        $query = ($filters['sort'] ?? 'newest') === 'oldest'
            ? $query->oldest('created_at')->oldest('id')
            : $query->latest('created_at')->latest('id');

        ActivityLog::query()->create([
            'user_id' => $actor->id,
            'branch_id' => $actor->branch_id,
            'actor_role' => $actor->role,
            'object_type' => 'audit_export',
            'action' => 'audit.exported',
            'description' => 'mengekspor Audit Trail',
            'result' => 'success',
            'metadata' => ['filters' => array_filter($filters, fn (mixed $value): bool => $value !== null && $value !== '')],
        ]);

        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'wb');
            if ($output === false) {
                throw new \RuntimeException('Unable to open the audit trail export stream.');
            }

            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Waktu', 'Pengguna', 'Role', 'Cabang', 'Aktivitas', 'Objek', 'Deskripsi', 'Hasil', 'Sebelum', 'Sesudah', 'Metadata'], ',', '"', '');
            $query->chunkById(500, function ($logs) use ($output): void {
                foreach ($logs as $log) {
                    $values = [
                        $log->created_at?->locale('id')->translatedFormat('d M Y H:i:s'),
                        $log->user?->name ?? 'Tidak ada actor',
                        $log->actor_role ? str_replace('_', ' ', ucfirst($log->actor_role)) : 'Tidak tersedia',
                        $log->branch?->name ?? 'Tidak tersedia',
                        $log->action,
                        $log->object_type ? $log->object_type.' #'.($log->object_id ?? '-') : '-',
                        $log->description,
                        $log->result,
                        $log->old_values ? json_encode($log->old_values, JSON_UNESCAPED_UNICODE) : '',
                        $log->new_values ? json_encode($log->new_values, JSON_UNESCAPED_UNICODE) : '',
                        $log->metadata ? json_encode($log->metadata, JSON_UNESCAPED_UNICODE) : '',
                    ];
                    fputcsv($output, array_map($this->safeCsvValue(...), $values), ',', '"', '');
                }
            });
            fclose($output);
        }, 'audit-trail.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function authorizeAuditTrail(User $actor): void
    {
        abort_unless($actor->isSuperAdmin() || $actor->isBranchAdmin(), 403);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedFilters(Request $request, User $actor): array
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'start' => ['nullable', 'date_format:Y-m-d'],
            'end' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start'],
            'branch' => ['nullable', 'integer'],
            'category' => ['nullable', Rule::in(['auth', 'user', 'branch', 'division', 'task', 'task_status', 'audit'])],
            'object_type' => ['nullable', Rule::in(['authentication', 'user', 'branch', 'division', 'task', 'task_status', 'audit_export'])],
            'user' => ['nullable', 'integer'],
            'role' => ['nullable', Rule::in(['super_admin', 'branch_admin', 'staff'])],
            'result' => ['nullable', Rule::in(['success', 'failed', 'denied'])],
            'per_page' => ['nullable', 'integer', Rule::in(self::PAGE_SIZE_OPTIONS)],
            'sort' => ['nullable', Rule::in(['oldest', 'newest'])],
        ]);

        if (isset($filters['branch']) && ! $actor->isSuperAdmin()
            && (int) $filters['branch'] !== (int) $actor->branch_id) {
            abort(403);
        }

        if (isset($filters['user'])) {
            $selectedUser = User::query()->withTrashed()->find($filters['user']);
            abort_if(! $selectedUser, 404);
            if ($actor->isBranchAdmin() && (int) $selectedUser->branch_id !== (int) $actor->branch_id) {
                abort(403);
            }
        }

        return array_merge(['per_page' => 20, 'sort' => 'newest'], array_filter(
            $filters,
            fn (mixed $value): bool => $value !== null && $value !== '',
        ));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function filteredQuery(User $actor, array $filters): Builder
    {
        $query = ActivityLog::query();

        if ($actor->isBranchAdmin()) {
            $query->where('branch_id', $actor->branch_id);
        } elseif (isset($filters['branch'])) {
            $query->where('branch_id', $filters['branch']);
        }

        if (isset($filters['q'])) {
            $search = '%'.$filters['q'].'%';
            $query->where(function (Builder $query) use ($search): void {
                $query->where('description', 'like', $search)
                    ->orWhere('action', 'like', $search)
                    ->orWhere('object_type', 'like', $search)
                    ->orWhereHas('user', fn (Builder $users) => $users->where('name', 'like', $search));
            });
        }
        if (isset($filters['start'])) {
            $query->whereDate('created_at', '>=', $filters['start']);
        }
        if (isset($filters['end'])) {
            $query->whereDate('created_at', '<=', $filters['end']);
        }
        if (isset($filters['category'])) {
            $prefix = match ($filters['category']) {
                'auth' => 'auth.',
                'audit' => 'audit.',
                'task_status' => 'status.',
                default => $filters['category'].'.',
            };
            $query->where('action', 'like', $prefix.'%');
        }
        if (isset($filters['object_type'])) {
            $query->where('object_type', $filters['object_type']);
        }
        if (isset($filters['user'])) {
            $query->where('user_id', $filters['user']);
        }
        if (isset($filters['role'])) {
            $query->where('actor_role', $filters['role']);
        }
        if (isset($filters['result'])) {
            $query->where('result', $filters['result']);
        }

        return $query;
    }

    private function visibleBranches(User $actor): Builder
    {
        $query = Branch::query();

        return $actor->isBranchAdmin()
            ? $query->whereKey($actor->branch_id)
            : $query;
    }

    private function visibleUsers(User $actor): Builder
    {
        $query = User::query()->withTrashed();

        return $actor->isBranchAdmin()
            ? $query->where('branch_id', $actor->branch_id)
            : $query;
    }

    private function safeCsvValue(mixed $value): string
    {
        $value = (string) ($value ?? '');

        return preg_match('/^[\s]*[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }
}
