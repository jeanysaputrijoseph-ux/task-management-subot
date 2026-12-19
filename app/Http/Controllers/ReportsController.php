<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CalendarEvent;
use App\Models\Division;
use App\Models\TaskAssignee;
use App\Models\TaskStatus;
use App\Models\User;
use App\Services\Reports\ReportsAnalyticsService;
use App\Services\Reports\ReportSpreadsheetExporter;
use App\Services\Reports\ScheduleReportsService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class ReportsController extends Controller
{
    private const PAGE_SIZE_OPTIONS = [6, 12, 24];

    public function index(
        Request $request,
        ReportsAnalyticsService $reports,
        ScheduleReportsService $scheduleReports,
    ): View {
        $user = $request->user();
        $this->authorizeReports($user);
        $filters = $this->validatedFilters($request, $user);
        $period = $reports->resolvePeriod($filters);
        $reportData = ($filters['tab'] ?? 'tasks') === 'schedule'
            ? $scheduleReports->build($user, $filters, $period)
            : $reports->build($user, $filters);
        $employeeDetail = null;
        $employeeDetailMetrics = null;
        $employeeDetailAssignments = null;

        if (isset($filters['employee_detail'])) {
            abort_unless($filters['tab'] === 'tasks' && $filters['section'] === 'employees', 404);

            $employeeDetail = User::query()
                ->with(['branch:id,name', 'division:id,name'])
                ->where('role', 'staff')
                ->when($user->role === 'staff', fn (Builder $query): Builder => $query->whereKey($user->id))
                ->when($user->isBranchAdmin(), fn (Builder $query): Builder => $query->where('branch_id', $user->branch_id ?? 0))
                ->when(isset($filters['branch']), fn (Builder $query): Builder => $query->where('branch_id', $filters['branch']))
                ->when(isset($filters['division']), fn (Builder $query): Builder => $query->where('division_id', $filters['division']))
                ->findOrFail($filters['employee_detail']);
            $employeeDetailMetrics = collect($reportData['employeePerformance']->items())
                ->firstWhere('id', (int) $employeeDetail->id);
            abort_if($employeeDetailMetrics === null, 404);
            $employeeDetailAssignments = $reports->detailedExportQuery($user, $filters)
                ->where('task_assignees.user_id', $employeeDetail->id)
                ->paginate(
                    (int) ($filters['employee_assignment_per_page'] ?? 6),
                    ['task_assignees.*'],
                    'employee_assignment_page',
                )
                ->withQueryString();
        }

        return view('reports.index', [
            ...$reportData,
            'filters' => $filters,
            'employeeDetail' => $employeeDetail,
            'employeeDetailMetrics' => $employeeDetailMetrics,
            'employeeDetailAssignments' => $employeeDetailAssignments,
            'pageSizeOptions' => self::PAGE_SIZE_OPTIONS,
            'branches' => Branch::query()
                ->where(fn (Builder $query): Builder => $query->where('is_active', true)->orWhereHas('taskAssignments'))
                ->when($user->isBranchAdmin(), fn (Builder $query): Builder => $query->whereKey($user->branch_id ?? 0))
                ->when($user->role === 'staff', fn (Builder $query): Builder => $query->whereKey($user->branch_id ?? 0))
                ->orderBy('name')
                ->get(['id', 'name']),
            'reportEmployees' => ($user->isSuperAdmin() || $user->isBranchAdmin())
                ? User::query()
                    ->where('role', 'staff')
                    ->where('is_active', true)
                    ->when($user->isBranchAdmin(), fn (Builder $query): Builder => $query->where('branch_id', $user->branch_id ?? 0))
                    ->when(isset($filters['branch']), fn (Builder $query): Builder => $query->where('branch_id', $filters['branch']))
                    ->when(isset($filters['division']), fn (Builder $query): Builder => $query->where('division_id', $filters['division']))
                    ->orderBy('name')
                    ->get(['id', 'name'])
                : collect(),
            'statuses' => TaskStatus::query()->orderBy('sort_order')->orderBy('id')->get(['slug', 'name', 'color']),
            'divisions' => Division::query()
                ->where(fn (Builder $query): Builder => $query->where('is_active', true)->orWhereHas('assignees'))
                ->when($user->isBranchAdmin(), fn (Builder $query): Builder => $query->where('branch_id', $user->branch_id ?? 0))
                ->when($user->role === 'staff', fn (Builder $query): Builder => $query->whereKey($user->division_id ?? 0))
                ->when(isset($filters['branch']), fn (Builder $query): Builder => $query->where('branch_id', $filters['branch']))
                ->orderBy('name')
                ->get(['id', 'name', 'branch_id']),
            'participants' => ($filters['tab'] ?? 'tasks') === 'schedule' ? User::query()
                ->where('is_active', true)
                ->when($user->isBranchAdmin(), fn (Builder $query): Builder => $query->where(function (Builder $users) use ($user): void {
                    $users->where('branch_id', $user->branch_id ?? 0)->orWhere('role', 'super_admin');
                }))
                ->when($user->role === 'staff', fn (Builder $query): Builder => $query->whereKey($user->id))
                ->orderBy('name')
                ->get(['id', 'name', 'branch_id']) : collect(),
        ]);
    }

    public function export(
        Request $request,
        ReportsAnalyticsService $reports,
        ScheduleReportsService $scheduleReports,
        ReportSpreadsheetExporter $spreadsheetExporter,
    ): SymfonyResponse {
        $user = $request->user();
        $this->authorizeReports($user);
        $filters = $this->validatedFilters($request, $user);
        $period = $reports->resolvePeriod($filters);
        $isScheduleReport = $filters['tab'] === 'schedule';
        $reportData = $isScheduleReport
            ? $scheduleReports->build($user, $filters, $period)
            : $reports->buildExportData($user, $filters);
        $details = $isScheduleReport
            ? $scheduleReports->exportRows($user, $filters, $period)
            : ($reportData['historyAvailable']
                ? $this->taskExportRows($reports->detailedExportQuery($user, $filters)->get())
                : collect());
        $title = $isScheduleReport ? 'Laporan Jadwal' : 'Laporan Penugasan';
        $filterSummary = [
            'Periode' => $period['start']->locale('id')->translatedFormat('d M Y')
                .' – '.$period['end']->locale('id')->translatedFormat('d M Y'),
            ...$this->reportExportFilterSummary($filters),
        ];
        $generatedAt = now()->locale('id')->translatedFormat('d M Y H:i');
        $filename = $isScheduleReport ? 'reports-jadwal' : 'reports-analytics';
        $csvHeaders = $isScheduleReport
            ? ['ID Jadwal', 'Tanggal', 'Waktu', 'Judul', 'Jenis', 'Status', 'Cabang', 'Jumlah Peserta', 'Peserta', 'Sumber', 'Pembuat', 'Pemilik', 'Deskripsi']
            : ['ID Penugasan', 'ID Tugas', 'Judul tugas', 'Pembuat', 'Tanggal dibuat', 'Prioritas', 'Karyawan', 'Cabang', 'Divisi', 'Status', 'Tenggat', 'Tanggal selesai', 'Ketepatan waktu', 'Siklus', 'Alasan pembatalan', 'Dialihkan kepada'];
        $csvRows = $isScheduleReport
            ? $details->map(fn (array $event): array => $this->scheduleCsvRow($event))
            : $details->map(fn (array $assignment): array => $this->taskCsvRow($assignment));

        if (($filters['format'] ?? 'pdf') === 'csv') {
            return response()->streamDownload(function () use ($csvHeaders, $csvRows): void {
                $stream = fopen('php://output', 'wb');
                if ($stream === false) {
                    throw new \RuntimeException('Tidak dapat membuka aliran ekspor CSV.');
                }

                try {
                    if (fwrite($stream, "\xEF\xBB\xBF") !== 3) {
                        throw new \RuntimeException('Tidak dapat menulis penanda UTF-8 untuk ekspor CSV.');
                    }
                    if (fputcsv($stream, $csvHeaders, ',', '"', '', "\r\n") === false) {
                        throw new \RuntimeException('Tidak dapat menulis header ekspor CSV.');
                    }

                    foreach ($csvRows as $row) {
                        $safeRow = array_map(fn (mixed $value): mixed => $this->safeCsvCell($value), $row);
                        if (fputcsv($stream, $safeRow, ',', '"', '', "\r\n") === false) {
                            throw new \RuntimeException('Tidak dapat menulis data ekspor CSV.');
                        }
                    }
                } finally {
                    fclose($stream);
                }
            }, $filename.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        if (($filters['format'] ?? 'pdf') === 'xlsx') {
            $spreadsheetPath = $spreadsheetExporter->create(
                $this->spreadsheetSheets($reportData, $details, $filterSummary, $generatedAt, $title, $isScheduleReport),
                $title,
                $this->spreadsheetTrendChart($reportData, $isScheduleReport),
            );

            return response()->download(
                $spreadsheetPath,
                $filename.'.xlsx',
                ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            )->deleteFileAfterSend(true);
        }

        return Pdf::loadView('pdf.exports.reports', [
            'reportTitle' => $title,
            'reportTab' => $filters['tab'],
            'generatedAt' => $generatedAt,
            'filterSummary' => $filterSummary,
            'summary' => $reportData['summary'],
            'trend' => $reportData['trend'],
            'branchPerformance' => $reportData['branchPerformance'],
            'employeePerformance' => $reportData['employeePerformance'] ?? collect(),
            'distribution' => $reportData['distribution'] ?? [],
            'typeBreakdown' => $reportData['typeBreakdown'] ?? [],
            'divisionPerformance' => $reportData['divisionPerformance'] ?? collect(),
            'historyAvailable' => $reportData['historyAvailable'] ?? true,
            'assignments' => $isScheduleReport ? [] : $details,
            'scheduleEvents' => $isScheduleReport ? $details : [],
        ])->setPaper('a4', 'landscape')->download($filename.'.pdf');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedFilters(Request $request, User $user): array
    {
        $filters = $request->validate([
            'tab' => ['nullable', Rule::in(['tasks', 'schedule'])],
            'section' => ['nullable', Rule::in(['summary', 'branches', 'employees', 'details'])],
            'period_mode' => ['nullable', Rule::in(['monthly', 'yearly', 'custom'])],
            'month' => ['nullable', 'required_if:period_mode,monthly', 'integer', 'between:1,12'],
            'year' => ['nullable', 'required_if:period_mode,monthly,yearly', 'integer', 'between:2000,'.now()->year],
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
            'start' => ['nullable', 'required_if:period,custom', 'required_if:period_mode,custom', 'date_format:Y-m-d'],
            'end' => ['nullable', 'required_if:period,custom', 'required_if:period_mode,custom', 'date_format:Y-m-d', 'after_or_equal:start'],
            'branch' => ['nullable', 'integer', 'exists:branches,id'],
            'division' => ['nullable', 'integer', 'exists:divisions,id'],
            'trend' => ['nullable', Rule::in(['daily', 'weekly', 'monthly'])],
            'employee_q' => ['nullable', 'string', 'max:100'],
            'employee_sort' => ['nullable', Rule::in(['name', 'total', 'completed', 'in_progress', 'not_started', 'overdue'])],
            'employee_direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'branch_page' => ['nullable', 'integer', 'min:1'],
            'branch_per_page' => ['nullable', 'integer', Rule::in(self::PAGE_SIZE_OPTIONS)],
            'division_page' => ['nullable', 'integer', 'min:1'],
            'division_per_page' => ['nullable', 'integer', Rule::in(self::PAGE_SIZE_OPTIONS)],
            'employee_page' => ['nullable', 'integer', 'min:1'],
            'employee_per_page' => ['nullable', 'integer', Rule::in(self::PAGE_SIZE_OPTIONS)],
            'employee' => $user->isSuperAdmin() || $user->isBranchAdmin()
                ? ['nullable', 'integer', Rule::exists('users', 'id')->where('role', 'staff')]
                : ['prohibited'],
            'employee_detail' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', 'staff')],
            'employee_assignment_page' => ['nullable', 'integer', 'min:1'],
            'employee_assignment_per_page' => ['nullable', 'integer', Rule::in(self::PAGE_SIZE_OPTIONS)],
            'assignment_page' => ['nullable', 'integer', 'min:1'],
            'assignment_per_page' => ['nullable', 'integer', Rule::in(self::PAGE_SIZE_OPTIONS)],
            'task_q' => ['nullable', 'string', 'max:120'],
            'task_employee' => ['nullable', 'string', 'max:100'],
            'task_id' => ['nullable', 'integer', 'min:1'],
            'task_status' => ['nullable', 'string', Rule::exists('task_statuses', 'slug')],
            'task_priority' => ['nullable', Rule::in(['high', 'medium', 'low'])],
            'task_overdue' => ['nullable', Rule::in(['yes', 'no'])],
            'schedule_q' => ['nullable', 'string', 'max:120'],
            'schedule_type' => ['nullable', Rule::in(CalendarEvent::EVENT_TYPES)],
            'schedule_source' => ['nullable', Rule::in(['manual', 'google'])],
            'schedule_status' => ['nullable', Rule::in(['scheduled', 'completed', 'cancelled', 'all'])],
            'schedule_page' => ['nullable', 'integer', 'min:1'],
            'schedule_per_page' => ['nullable', 'integer', Rule::in([12, 24])],
            'participant' => $user->isSuperAdmin() || $user->isBranchAdmin()
                ? ['nullable', 'integer', Rule::exists('users', 'id')]
                : ['prohibited'],
            'include_personal' => ['nullable', 'boolean'],
            'format' => ['nullable', Rule::in(['xlsx', 'pdf', 'csv'])],
        ]);
        $filters['tab'] ??= 'tasks';
        $allowedSections = $filters['tab'] === 'schedule'
            ? ['summary', 'branches', 'details']
            : ['summary', 'branches', 'employees', 'details'];
        if (! in_array($filters['section'] ?? 'summary', $allowedSections, true)) {
            $filters['section'] = 'summary';
        }

        if (in_array($filters['period_mode'] ?? null, ['monthly', 'yearly'], true)) {
            $periodStart = Carbon::createFromDate(
                (int) $filters['year'],
                $filters['period_mode'] === 'monthly' ? (int) $filters['month'] : 1,
                1,
            )->startOfDay();
            if ($periodStart->greaterThan(now()->copy()->startOfMonth())) {
                throw ValidationException::withMessages([
                    'month' => 'Periode laporan tidak boleh dimulai di masa mendatang.',
                ]);
            }
            $periodEnd = $filters['period_mode'] === 'monthly'
                ? $periodStart->copy()->endOfMonth()
                : $periodStart->copy()->endOfYear();

            if ($filters['period_mode'] === 'monthly' && $periodStart->isSameMonth(now()) && $periodStart->isSameYear(now())) {
                $periodEnd = now()->endOfDay();
            }

            $filters['period'] = 'custom';
            $filters['start'] = $periodStart->toDateString();
            $filters['end'] = $periodEnd->toDateString();
        } elseif (($filters['period_mode'] ?? null) === 'custom') {
            $filters['period'] = 'custom';
        } elseif (($filters['period'] ?? null) === 'custom') {
            $filters['period_mode'] = 'custom';
            $filters['month'] = (int) Carbon::parse($filters['start'])->month;
            $filters['year'] = (int) Carbon::parse($filters['start'])->year;
        } else {
            $filters['period_mode'] ??= in_array($filters['period'] ?? 'this_month', ['this_year', 'last_year'], true)
                ? 'yearly'
                : 'monthly';
            $filters['year'] ??= now()->year;
            $filters['month'] ??= now()->month;
        }
        $filters['trend'] ??= ($filters['period_mode'] ?? 'monthly') === 'yearly' ? 'monthly' : 'daily';

        if (isset($filters['branch']) && ! $user->isSuperAdmin() && (int) $filters['branch'] !== (int) $user->branch_id) {
            abort(403);
        }

        if (isset($filters['employee'])) {
            $employee = User::query()->findOrFail($filters['employee']);
            if (($user->isBranchAdmin() && (int) $employee->branch_id !== (int) $user->branch_id)
                || (isset($filters['branch']) && (int) $employee->branch_id !== (int) $filters['branch'])) {
                abort(403);
            }
        }

        if (isset($filters['division'])) {
            $division = Division::query()->findOrFail($filters['division']);
            if ((($user->isBranchAdmin() || $user->role === 'staff')
                    && (int) $division->branch_id !== (int) $user->branch_id)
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
        abort_unless($user->isSuperAdmin() || $user->isBranchAdmin() || $user->role === 'staff', 403);
    }

    /**
     * @param  Collection<int, TaskAssignee>  $assignments
     * @return Collection<int, array<string, mixed>>
     */
    private function taskExportRows(Collection $assignments): Collection
    {
        return $assignments->map(static function (TaskAssignee $assignment): array {
            $isCompleted = $assignment->status?->progress === 'completed';
            $onTime = $isCompleted && $assignment->completed_at && $assignment->completion_deadline_at
                ? ($assignment->completed_at->lessThanOrEqualTo($assignment->completion_deadline_at) ? 'Tepat waktu' : 'Terlambat')
                : 'Belum tersedia';

            return [
                'assignment_id' => $assignment->id,
                'task_id' => $assignment->task?->id ?? 'Tugas tidak tersedia',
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
    }

    /**
     * @param  array<string, mixed>  $assignment
     * @return list<mixed>
     */
    private function taskCsvRow(array $assignment): array
    {
        return [
            $assignment['assignment_id'],
            $assignment['task_id'],
            $assignment['task'],
            $assignment['creator'],
            $assignment['created_at'],
            $assignment['priority'],
            $assignment['employee'],
            $assignment['branch'],
            $assignment['division'],
            $assignment['status'],
            $assignment['deadline'],
            $assignment['completed_at'],
            $assignment['on_time'],
            $assignment['lifecycle'],
            $assignment['cancellation_reason'],
            $assignment['reassigned_to'],
        ];
    }

    /**
     * @param  array<string, mixed>  $event
     * @return list<mixed>
     */
    private function scheduleCsvRow(array $event): array
    {
        return [
            $event['id'],
            $event['date_label'],
            $event['time_label'],
            $event['title'],
            $event['type_label'],
            $event['status_label'],
            $event['branch_label'],
            $event['participants_count'],
            implode(', ', $event['participant_names']),
            $event['source_label'],
            $event['creator'],
            $event['owner'],
            $event['description'] ?? '',
        ];
    }

    private function safeCsvCell(mixed $value): mixed
    {
        if (! is_string($value) || preg_match('/^\s*[=+\-@]/u', $value) !== 1) {
            return $value;
        }

        return "'".$value;
    }

    /**
     * @param  array<string, mixed>  $reportData
     * @param  Collection<int, array<string, mixed>>  $details
     * @param  array<string, string>  $filterSummary
     * @return array<string, array{rows: list<list<mixed>>, header_row?: int}>
     */
    private function spreadsheetSheets(
        array $reportData,
        Collection $details,
        array $filterSummary,
        string $generatedAt,
        string $title,
        bool $isScheduleReport,
    ): array {
        $summary = $reportData['summary'];
        $metrics = $isScheduleReport
            ? [
                ['Total jadwal', $summary['total']],
                ['Terjadwal', $summary['scheduled']],
                ['Selesai', $summary['completed']],
                ['Dibatalkan', $summary['cancelled']],
                ['Jumlah peserta', $summary['participants']],
                ['Sumber manual', $summary['manual']],
                ['Google Calendar', $summary['google']],
            ]
            : [
                ['Total penugasan', $summary['total_assignments']],
                ['Selesai pada akhir periode', $summary['completed_assignments']],
                ['Sedang dikerjakan', $summary['in_progress_assignments']],
                ['Belum dimulai', $summary['not_started_assignments']],
                ['Terlambat pada akhir periode', $summary['overdue_at_period_end']],
                ['Terlambat saat ini', $summary['current_overdue']],
                ['Dibatalkan', $summary['cancelled_assignments']],
                ['Tingkat penyelesaian', $summary['completion_rate'] === null ? null : $summary['completion_rate'].'%'],
                ['Selesai tepat waktu', $summary['on_time_completion_rate'] === null ? null : $summary['on_time_completion_rate'].'%'],
                ['Menjadi terlambat selama periode', $summary['became_overdue']],
            ];

        $overviewRows = [
            ['LAPORAN & ANALITIK', $title],
            ['Sukarobot Task Management'],
            ['Periode', $filterSummary['Periode']],
            ['Dibuat', $generatedAt],
            [''],
            ['Metrik', 'Nilai'],
            ...array_map(fn (array $metric): array => [$metric[0], $metric[1] ?? 'Belum tersedia'], $metrics),
        ];
        $sheets = [
            'Ringkasan' => ['rows' => $overviewRows, 'header_row' => 6],
            'Filter' => [
                'rows' => [
                    ['Filter', 'Nilai'],
                    ...array_map(fn (string $label, string $value): array => [$label, $value], array_keys($filterSummary), array_values($filterSummary)),
                ],
            ],
            'Tren' => ['rows' => $this->spreadsheetTrendRows($reportData, $isScheduleReport)],
            'Rincian' => ['rows' => $this->spreadsheetDetailRows($details, $isScheduleReport)],
        ];

        if ($isScheduleReport) {
            $sheets['Jenis jadwal'] = [
                'rows' => [
                    ['Jenis', 'Jumlah'],
                    ...array_map(fn (array $type): array => [$type['label'], $type['count']], $reportData['typeBreakdown']),
                ],
            ];
            $sheets['Cabang'] = ['rows' => $this->breakdownRows($reportData['branchPerformance'], ['Cabang', 'Jumlah'], ['name', 'total'])];
            $sheets['Divisi'] = ['rows' => $this->breakdownRows($reportData['divisionPerformance'], ['Divisi', 'Jumlah'], ['name', 'total'])];
            $sheets['Sumber'] = [
                'rows' => [
                    ['Sumber', 'Jumlah'],
                    ['Manual', $summary['manual']],
                    ['Google Calendar', $summary['google']],
                ],
            ];
        } else {
            $sheets['Distribusi status'] = [
                'rows' => [
                    ['Status', 'Jumlah', 'Persentase'],
                    ...array_map(fn (array $category): array => [
                        $category['label'],
                        $category['count'],
                        $category['percentage'] === null ? 'Belum tersedia' : $category['percentage'].'%',
                    ], $reportData['distribution']),
                ],
            ];
            $sheets['Cabang'] = [
                'rows' => $this->breakdownRows(
                    $reportData['branchPerformance'],
                    ['Cabang', 'Total', 'Selesai', 'Sedang dikerjakan', 'Belum dimulai', 'Terlambat saat ini', 'Penyelesaian %', 'Tepat waktu %', 'Dibatalkan'],
                    ['name', 'total', 'completed', 'in_progress', 'not_started', 'current_overdue', 'completion_rate', 'on_time_rate', 'cancelled'],
                ),
            ];
            $sheets['Karyawan'] = [
                'rows' => $this->breakdownRows(
                    $reportData['employeePerformance'],
                    ['Karyawan', 'Cabang', 'Divisi', 'Total', 'Selesai', 'Sedang dikerjakan', 'Belum dimulai', 'Terlambat saat ini', 'Penyelesaian %', 'Tepat waktu %', 'Dibatalkan'],
                    ['name', 'branch', 'division', 'total', 'completed', 'in_progress', 'not_started', 'current_overdue', 'completion_rate', 'on_time_rate', 'cancelled'],
                ),
            ];
        }

        return $sheets;
    }

    /**
     * @param  array<string, mixed>  $reportData
     * @return list<list<mixed>>
     */
    private function spreadsheetTrendRows(array $reportData, bool $isScheduleReport): array
    {
        if ($isScheduleReport) {
            return [
                ['Periode', 'Jumlah jadwal'],
                ...array_map(fn (array $point): array => [$point['label'], $point['total']], $reportData['trend']['points']),
            ];
        }

        return [
            ['Periode', 'Penugasan dibuat', 'Selesai', 'Menjadi terlambat'],
            ...array_map(fn (array $point): array => [
                $point['label'],
                $point['created'],
                $point['completed'],
                $point['became_overdue'],
            ], $reportData['trend']['points']),
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $details
     * @return list<list<mixed>>
     */
    private function spreadsheetDetailRows(Collection $details, bool $isScheduleReport): array
    {
        if ($isScheduleReport) {
            $headers = ['ID Jadwal', 'Tanggal', 'Waktu', 'Judul', 'Jenis', 'Status', 'Cabang', 'Jumlah Peserta', 'Peserta', 'Sumber', 'Pembuat', 'Pemilik', 'Deskripsi'];

            return [
                $headers,
                ...$details->map(fn (array $event): array => $this->scheduleCsvRow($event))->all(),
            ];
        }

        $headers = ['ID Penugasan', 'ID Tugas', 'Judul tugas', 'Pembuat', 'Tanggal dibuat', 'Prioritas', 'Karyawan', 'Cabang', 'Divisi', 'Status', 'Tenggat', 'Tanggal selesai', 'Ketepatan waktu', 'Siklus', 'Alasan pembatalan', 'Dialihkan kepada'];

        return [
            $headers,
            ...$details->map(fn (array $assignment): array => $this->taskCsvRow($assignment))->all(),
        ];
    }

    /**
     * @param  iterable<array<string, mixed>>|LengthAwarePaginator  $rows
     * @param  list<string>  $headers
     * @param  list<string>  $keys
     * @return list<list<mixed>>
     */
    private function breakdownRows(iterable|LengthAwarePaginator $rows, array $headers, array $keys): array
    {
        $items = $rows instanceof LengthAwarePaginator ? $rows->getCollection() : collect($rows);

        return [
            $headers,
            ...$items->map(fn (array $row): array => array_map(
                fn (string $key): mixed => $row[$key] === null ? 'Belum tersedia' : $row[$key],
                $keys,
            ))->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $reportData
     * @return array{source_sheet: string, label_column: string, series: list<array{name: string, column: string, color: string}>}|null
     */
    private function spreadsheetTrendChart(array $reportData, bool $isScheduleReport): ?array
    {
        if ($reportData['trend']['points'] === []
            || (! $isScheduleReport && ! ($reportData['trend']['history_available'] ?? false))) {
            return null;
        }

        return [
            'source_sheet' => 'Tren',
            'label_column' => 'A',
            'series' => $isScheduleReport
                ? [['name' => 'Jumlah jadwal', 'column' => 'B', 'color' => '168F84']]
                : [
                    ['name' => 'Penugasan dibuat', 'column' => 'B', 'color' => 'E85D04'],
                    ['name' => 'Selesai', 'column' => 'C', 'color' => '168F84'],
                    ['name' => 'Menjadi terlambat', 'column' => 'D', 'color' => 'C83E4D'],
                ],
        ];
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
            'schedule_type' => 'Jenis jadwal',
            'schedule_source' => 'Sumber jadwal',
            'schedule_status' => 'Status jadwal',
            'schedule_q' => 'Pencarian jadwal',
            'participant' => 'ID peserta',
            'include_personal' => 'Sertakan jadwal pribadi',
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
                'schedule_type' => CalendarEvent::EVENT_TYPE_LABELS[$value] ?? (string) $value,
                'schedule_source' => ['manual' => 'Manual', 'google' => 'Google Calendar'][$value] ?? (string) $value,
                'schedule_status' => ['scheduled' => 'Terjadwal', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan', 'all' => 'Semua status'][$value] ?? (string) $value,
                'include_personal' => (bool) $value ? 'Ya' : 'Tidak',
                default => (string) $value,
            };
        }

        return $values;
    }
}
