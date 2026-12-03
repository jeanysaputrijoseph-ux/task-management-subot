<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Division;
use App\Models\TaskStatus;
use App\Models\User;
use App\Services\Reports\ReportsAnalyticsService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    public function export(Request $request, ReportsAnalyticsService $reports): StreamedResponse
    {
        $user = $request->user();
        $this->authorizeReports($user);
        $filters = $this->validatedFilters($request, $user);
        $query = $reports->detailedExportQuery($user, $filters);

        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'wb');
            if ($output === false) {
                throw new \RuntimeException('Unable to open the report export stream.');
            }

            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, [
                'Task',
                'Dibuat oleh',
                'Tanggal dibuat',
                'Prioritas',
                'Karyawan',
                'Cabang',
                'Divisi',
                'Status assignment',
                'Deadline',
                'Tanggal selesai',
                'Ketepatan waktu',
                'Lifecycle',
                'Alasan pembatalan',
                'Dialihkan kepada',
            ], ',', '"', '');

            $query->chunkById(500, function ($assignments) use ($output): void {
                foreach ($assignments as $assignment) {
                    $isCompleted = $assignment->status?->progress === 'completed';
                    $onTime = $isCompleted && $assignment->completed_at && $assignment->completion_deadline_at
                        ? ($assignment->completed_at->lessThanOrEqualTo($assignment->completion_deadline_at) ? 'Tepat waktu' : 'Terlambat')
                        : 'Belum tersedia';
                    $lifecycle = match ($assignment->lifecycle_status) {
                        'reassigned' => 'Dialihkan',
                        'cancelled' => 'Dibatalkan',
                        default => 'Aktif',
                    };
                    $values = [
                        $assignment->task?->title,
                        $assignment->task?->creator?->name,
                        $assignment->task?->created_at?->locale('id')->translatedFormat('d M Y'),
                        ['low' => 'Rendah', 'medium' => 'Sedang', 'high' => 'Tinggi'][$assignment->task?->priority ?? ''] ?? $assignment->task?->priority,
                        $assignment->user?->name ?? 'Pengguna dihapus',
                        $assignment->branch?->name ?? 'Cabang tidak tersedia',
                        $assignment->division?->name ?? 'Divisi tidak tersedia',
                        $assignment->status?->name ?? 'Status tidak tersedia',
                        $assignment->deadline_at?->locale('id')->translatedFormat('d M Y H:i') ?? 'Belum ditentukan',
                        $assignment->completed_at?->locale('id')->translatedFormat('d M Y H:i') ?? 'Belum tersedia',
                        $onTime,
                        $lifecycle,
                        $assignment->cancellations->last()?->reason,
                        $assignment->reassignments->last()?->newAssignee?->name,
                    ];

                    fputcsv($output, array_map($this->safeCsvValue(...), $values), ',', '"', '');
                }
            });

            fclose($output);
        }, 'reports-analytics.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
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

    private function safeCsvValue(mixed $value): string
    {
        $value = (string) ($value ?? '');

        return preg_match('/^[\s]*[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }
}
