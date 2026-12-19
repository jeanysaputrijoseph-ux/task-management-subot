<?php

namespace Tests\Unit;

use Barryvdh\DomPDF\Facade\Pdf;
use Tests\TestCase;

class ReportsPdfExportTest extends TestCase
{
    public function test_task_and_schedule_reports_render_as_valid_pdf_documents(): void
    {
        $baseData = [
            'reportTitle' => 'Laporan Penugasan',
            'generatedAt' => '19 Des 2026 10:00',
            'filterSummary' => ['Periode' => '1 Des 2026 – 31 Des 2026'],
            'summary' => [
                'total_assignments' => null,
                'completed_assignments' => null,
                'in_progress_assignments' => null,
                'not_started_assignments' => null,
                'overdue_at_period_end' => null,
                'current_overdue' => 1,
                'cancelled_assignments' => null,
                'completion_rate' => null,
                'on_time_completion_rate' => null,
                'became_overdue' => null,
                'total' => 1,
                'scheduled' => 1,
                'completed' => 0,
                'cancelled' => 0,
                'participants' => 2,
                'manual' => 1,
                'google' => 0,
            ],
            'trend' => [
                'points' => [[
                    'label' => 'Des',
                    'created' => null,
                    'completed' => null,
                    'became_overdue' => null,
                    'total' => 1,
                ]],
            ],
            'branchPerformance' => collect(),
            'employeePerformance' => collect(),
            'distribution' => [],
            'typeBreakdown' => [],
            'divisionPerformance' => collect(),
            'historyAvailable' => false,
            'assignments' => [],
            'scheduleEvents' => [],
        ];

        $taskHtml = view('pdf.exports.reports', [
            ...$baseData,
            'reportTab' => 'tasks',
        ])->render();
        $taskPdf = Pdf::loadHtml($taskHtml)->setPaper('a4', 'landscape')->output();
        $this->assertStringStartsWith('%PDF-', $taskPdf);

        $scheduleHtml = view('pdf.exports.reports', [
            ...$baseData,
            'reportTitle' => 'Laporan Jadwal',
            'reportTab' => 'schedule',
            'typeBreakdown' => [[
                'label' => 'Rapat',
                'count' => 1,
            ]],
            'scheduleEvents' => [[
                'date_label' => '19 Des 2026',
                'time_label' => 'Sepanjang hari',
                'title' => 'Agenda Operasional',
                'type_label' => 'Rapat',
                'status_label' => 'Terjadwal',
                'branch_label' => '',
                'participants_count' => 2,
                'participant_names' => ['Alya', 'Budi'],
                'source_label' => 'Manual',
                'creator' => 'Admin',
            ]],
        ])->render();
        $schedulePdf = Pdf::loadHtml($scheduleHtml)->setPaper('a4', 'landscape')->output();
        $this->assertStringStartsWith('%PDF-', $schedulePdf);
        $this->assertStringContainsString('Agenda Operasional', $scheduleHtml);
    }
}
