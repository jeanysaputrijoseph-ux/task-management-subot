<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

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

    public function export(Request $request): Response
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
            'description' => 'mengekspor riwayat audit',
            'result' => 'success',
            'metadata' => ['filters' => array_filter($filters, fn (mixed $value): bool => $value !== null && $value !== '')],
        ]);

        $logs = $query->get()->map(fn (ActivityLog $log): array => [
            'created_at' => $log->created_at?->locale('id')->translatedFormat('d M Y H:i:s') ?? 'Tidak tersedia',
            'user' => $log->user?->name ?? 'Tidak ada pelaku',
            'role' => $log->actor_role ? __('audit.roles.'.$log->actor_role) : 'Tidak tersedia',
            'branch' => $log->branch?->name ?? 'Tidak tersedia',
            'action' => __('audit.actions.'.$log->action),
            'object' => $log->object_type ? __('audit.objects.'.$log->object_type).' #'.($log->object_id ?? '-') : '—',
            'description' => $log->description === $log->action
                ? __('audit.actions.'.$log->action)
                : $log->description,
            'result' => __('audit.results.'.$log->result),
            'old_values' => $this->encodeAuditValues($log->old_values),
            'new_values' => $this->encodeAuditValues($log->new_values),
            'metadata' => $this->encodeAuditValues($log->metadata),
        ]);

        return Pdf::loadView('pdf.exports.audit-trail', [
            'reportTitle' => 'Laporan Manajemen Riwayat Audit',
            'generatedAt' => now()->locale('id')->translatedFormat('d M Y H:i'),
            'filterSummary' => $this->auditExportFilterSummary($filters, $actor),
            'logs' => $logs,
        ])->setPaper('a4', 'landscape')->download('audit-trail.pdf');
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

    private function auditExportFilterSummary(array $filters, User $actor): array
    {
        $labels = [
            'q' => 'Pencarian',
            'start' => 'Dari',
            'end' => 'Sampai',
            'branch' => 'Cabang',
            'category' => 'Kategori',
            'object_type' => 'Jenis objek',
            'user' => 'Pengguna',
            'role' => 'Peran',
            'result' => 'Hasil',
            'sort' => 'Urutan',
        ];
        $values = [];

        foreach ($filters as $key => $value) {
            if (! isset($labels[$key]) || $value === null || $value === '') {
                continue;
            }

            $values[$labels[$key]] = match ($key) {
                'branch' => $this->visibleBranches($actor)->whereKey($value)->value('name') ?? 'ID '.$value,
                'category' => [
                    'auth' => 'Autentikasi',
                    'user' => 'Pengguna',
                    'branch' => 'Cabang',
                    'division' => 'Divisi',
                    'task' => 'Tugas',
                    'task_status' => 'Status tugas',
                    'audit' => 'Audit',
                ][$value] ?? (string) $value,
                'object_type' => __('audit.objects.'.$value),
                'user' => $this->visibleUsers($actor)->whereKey($value)->value('name') ?? 'ID '.$value,
                'role' => ['super_admin' => 'Admin Super', 'branch_admin' => 'Admin Cabang', 'staff' => 'Karyawan'][$value] ?? (string) $value,
                'result' => ['success' => 'Berhasil', 'failed' => 'Gagal', 'denied' => 'Ditolak'][$value] ?? (string) $value,
                'sort' => $value === 'oldest' ? 'Terlama' : 'Terbaru',
                default => (string) $value,
            };
        }

        return $values;
    }

    private function encodeAuditValues(?array $values): string
    {
        return $values === null
            ? ''
            : json_encode($values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
