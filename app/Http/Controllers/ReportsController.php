<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Division;
use App\Models\TaskAssignee;
use App\Models\TaskStatus;
use App\Models\User;
use App\Services\Reports\ReportsAnalyticsService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReportsController extends Controller
{
    private const PAGE_SIZE_OPTIONS = [6, 12, 24];

    public function index(Request $request, ReportsAnalyticsService $reports): View
    {
        $user = $request->user();
        $this->authorizeReports($user);
        $filters = $this->validatedFilters($request, $user);

        return view('reports.index', [
            ...$reports->build($user, $filters),
            'filters' => $filters,
            'pageSizeOptions' => self::PAGE_SIZE_OPTIONS,
            'branches' => Branch::query()
                ->where(fn (Builder $query): Builder => $query->where('is_active', true)->orWhereHas('taskAssignments'))
                ->when($user->isBranchAdmin(), fn (Builder $query): Builder => $query->whereKey($user->branch_id ?? 0))
                ->orderBy('name')
                ->get(['id', 'name']),
            'statuses' => TaskStatus::query()->orderBy('sort_order')->orderBy('id')->get(['slug', 'name', 'color']),
            'divisions' => Division::query()
                ->where(fn (Builder $query): Builder => $query->where('is_active', true)->orWhereHas('assignees'))
                ->when($user->isBranchAdmin(), fn (Builder $query): Builder => $query->where('branch_id', $user->branch_id ?? 0))
                ->when(isset($filters['branch']), fn (Builder $query): Builder => $query->where('branch_id', $filters['branch']))
                ->orderBy('name')
                ->get(['id', 'name', 'branch_id']),
        ]);
    }

    public function export(Request $request, ReportsAnalyticsService $reports): Response
    {
        $user = $request->user();
        $this->authorizeReports($user);
        $filters = $this->validatedFilters($request, $user);
        $query = $reports->detailedExportQuery($user, $filters);
        $assignments = $query->get()->map(static function (TaskAssignee $assignment): array {
            $isCompleted = $assignment->status?->progress === 'completed';
            $onTime = $isCompleted && $assignment->completed_at && $assignment->completion_deadline_at
                ? ($assignment->completed_at->lessThanOrEqualTo($assignment->completion_deadline_at) ? 'Tepat waktu' : 'Terlambat')
                : 'Belum tersedia';

            return [
                'task' => $assignment->task?->title ?? 'Tugas tidak tersedia',
                'creator' => $assignment->task?->creator?->name ?? 'Pengguna dihapus',
                'created_at' => $assignment->task?->created_at?->locale('id')->translatedFormat('d M Y') ?? 'Belum tersedia',
                'priority' => ['low' => 'Rendah', 'medium' => 'Sedang', 'high' => 'Tinggi'][$assignment->task?->priority ?? ''] ?? $assignment->task?->priority ?? 'Tidak tersedia',
                'employee' => $assignment->user?->name ?? 'Pengguna dihapus',
                'branch' => $assignment->branch?->name ?? 'Cabang tidak tersedia',
                'division' => $assignment->division?->name ?? 'Divisi tidak tersedia',
                'status' => $assignment->status?->name ?? 'Status tidak tersedia',
                'deadline' => $assignment->deadline_at?->locale('id')->translatedFormat('d M Y H:i') ?? 'Belum ditentukan',
                'completed_at' => $assignment->completed_at?->locale('id')->translatedFormat('d M Y H:i') ?? 'Belum tersedia',
                'on_time' => $onTime,
                'lifecycle' => match ($assignment->lifecycle_status) {
                    'reassigned' => 'Dialihkan',
                    'cancelled' => 'Dibatalkan',
                    default => 'Aktif',
                },
                'cancellation_reason' => $assignment->cancellations->last()?->reason ?? '',
                'reassigned_to' => $assignment->reassignments->last()?->newAssignee?->name ?? '',
            ];
        });
        $period = $reports->resolvePeriod($filters);
        $filterSummary = [
            'Periode' => $period['start']->locale('id')->translatedFormat('d M Y')
                .' – '.$period['end']->locale('id')->translatedFormat('d M Y'),
            ...$this->reportExportFilterSummary($filters),
        ];

        return Pdf::loadView('pdf.exports.reports', [
            'reportTitle' => 'Laporan Manajemen Reports & Analytics',
            'generatedAt' => now()->locale('id')->translatedFormat('d M Y H:i'),
            'filterSummary' => $filterSummary,
            'assignments' => $assignments,
        ])->setPaper('a4', 'landscape')->download('reports-analytics.pdf');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedFilters(Request $request, User $user): array
    {
        $filters = $request->validate([
            'period' => ['nullable', Rule::in([
                'today',
                'this_week',
                'this_month',
                'last_month',
                'this_quarter',
                'last_quarter',
                'this_year',
                'last_year',
                'custom',
            ])],
            'start' => ['nullable', 'required_if:period,custom', 'date_format:Y-m-d'],
            'end' => ['nullable', 'required_if:period,custom', 'date_format:Y-m-d', 'after_or_equal:start'],
            'branch' => ['nullable', 'integer', 'exists:branches,id'],
            'division' => ['nullable', 'integer', 'exists:divisions,id'],
            'trend' => ['nullable', Rule::in(['daily', 'weekly', 'monthly'])],
            'employee_q' => ['nullable', 'string', 'max:100'],
            'employee_sort' => ['nullable', Rule::in(['name', 'total', 'completed', 'in_progress', 'not_started', 'overdue'])],
            'employee_direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'branch_page' => ['nullable', 'integer', 'min:1'],
            'branch_per_page' => ['nullable', 'integer', Rule::in(self::PAGE_SIZE_OPTIONS)],
            'employee_page' => ['nullable', 'integer', 'min:1'],
            'employee_per_page' => ['nullable', 'integer', Rule::in(self::PAGE_SIZE_OPTIONS)],
            'assignment_page' => ['nullable', 'integer', 'min:1'],
            'assignment_per_page' => ['nullable', 'integer', Rule::in(self::PAGE_SIZE_OPTIONS)],
            'task_q' => ['nullable', 'string', 'max:120'],
            'task_employee' => ['nullable', 'string', 'max:100'],
            'task_id' => ['nullable', 'integer', 'min:1'],
            'task_status' => ['nullable', 'string', Rule::exists('task_statuses', 'slug')],
            'task_priority' => ['nullable', Rule::in(['high', 'medium', 'low'])],
            'task_overdue' => ['nullable', Rule::in(['yes', 'no'])],
        ]);

        if (isset($filters['branch']) && ! $user->isSuperAdmin() && (int) $filters['branch'] !== (int) $user->branch_id) {
            abort(403);
        }

        if (isset($filters['division'])) {
            $division = Division::query()->findOrFail($filters['division']);
            if (($user->isBranchAdmin() && (int) $division->branch_id !== (int) $user->branch_id)
                || (isset($filters['branch']) && (int) $division->branch_id !== (int) $filters['branch'])) {
                throw ValidationException::withMessages([
                    'division' => 'Divisi harus berada pada cabang yang dipilih.',
                ]);
            }
        }

        return $filters;
    }

    private function authorizeReports(User $user): void
    {
        abort_unless($user->isSuperAdmin() || $user->isBranchAdmin(), 403);
    }

    private function reportExportFilterSummary(array $filters): array
    {
        $labels = [
            'branch' => 'Cabang',
            'division' => 'Divisi',
            'task_q' => 'Pencarian tugas',
            'task_employee' => 'Pencarian karyawan',
            'task_id' => 'ID tugas',
            'task_status' => 'Status tugas',
            'task_priority' => 'Prioritas tugas',
            'task_overdue' => 'Status tenggat',
        ];
        $values = [];

        foreach ($filters as $key => $value) {
            if (! isset($labels[$key]) || $value === null || $value === '') {
                continue;
            }

            $values[$labels[$key]] = match ($key) {
                'branch' => Branch::query()->whereKey($value)->value('name') ?? 'ID '.$value,
                'division' => Division::query()->whereKey($value)->value('name') ?? 'ID '.$value,
                'task_status' => TaskStatus::query()->where('slug', $value)->value('name') ?? (string) $value,
                'task_priority' => ['low' => 'Rendah', 'medium' => 'Sedang', 'high' => 'Tinggi'][$value] ?? (string) $value,
                'task_overdue' => ['yes' => 'Terlambat', 'no' => 'Tidak terlambat'][$value] ?? (string) $value,
                default => (string) $value,
            };
        }

        return $values;
    }
}
