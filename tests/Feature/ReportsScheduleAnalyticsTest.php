<?php

namespace Tests\Feature;

use App\Models\CalendarEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class ReportsScheduleAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_only_sees_accessible_schedules_and_personal_events_require_opt_in(): void
    {
        $this->travelTo('2026-12-19 10:00:00');
        $branch = $this->createTestBranch('Jadwal staff');
        $division = $this->createTestDivision($branch, 'Operasional');
        $staff = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
        $otherStaff = User::factory()->create([
            'role' => 'staff',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);

        $ownShared = $this->createTimedEvent($staff, 'Jadwal bersama milik saya', 'shared');
        $sharedWithStaff = $this->createTimedEvent($otherStaff, 'Jadwal bersama peserta', 'shared');
        $sharedWithStaff->participants()->attach($staff);
        $ownPersonal = $this->createTimedEvent($staff, 'Jadwal pribadi milik saya', 'private', 'personal');
        $otherPrivate = $this->createTimedEvent($otherStaff, 'Jadwal pribadi orang lain', 'private');
        $taskDeadline = $this->createTimedEvent($staff, 'Tenggat tugas', 'shared', 'agenda', 'task');

        $response = $this->actingAs($staff)->get(route('reports.index', [
            'tab' => 'schedule',
            'section' => 'details',
            'period' => 'custom',
            'start' => '2026-12-18',
            'end' => '2026-12-21',
        ]));

        $response->assertOk()
            ->assertSee($ownShared->title)
            ->assertSee($sharedWithStaff->title)
            ->assertDontSee($ownPersonal->title)
            ->assertDontSee($otherPrivate->title)
            ->assertDontSee($taskDeadline->title)
            ->assertViewHas('summary', fn (array $summary): bool => $summary['total'] === 2
                && $summary['manual'] === 2);

        $this->get(route('reports.index', [
            'tab' => 'schedule',
            'section' => 'details',
            'period' => 'custom',
            'start' => '2026-12-18',
            'end' => '2026-12-21',
            'include_personal' => '1',
        ]))
            ->assertOk()
            ->assertSee($ownPersonal->title)
            ->assertDontSee($otherPrivate->title)
            ->assertViewHas('summary', fn (array $summary): bool => $summary['total'] === 3);

        $this->getJson(route('reports.index', [
            'tab' => 'schedule',
            'participant' => $otherStaff->id,
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('participant');
    }

    public function test_schedule_period_counts_overlapping_events_once_and_applies_type_and_source_filters(): void
    {
        $this->travelTo('2026-12-19 10:00:00');
        $admin = User::factory()->create(['role' => 'super_admin']);
        $allDay = $this->createAllDayEvent(
            $admin,
            'Pelatihan sepanjang hari',
            'shared',
            'training',
            'google',
            '2026-12-10',
            '2026-12-19',
        );
        $multiDay = $this->createTimedEvent(
            $admin,
            'Rapat lintas periode',
            'shared',
            'meeting',
            'manual',
            Carbon::parse('2026-12-14 10:00:00'),
            Carbon::parse('2026-12-18 11:00:00'),
        );

        $this->actingAs($admin)->get(route('reports.index', [
            'tab' => 'schedule',
            'section' => 'details',
            'period' => 'custom',
            'start' => '2026-12-15',
            'end' => '2026-12-17',
            'schedule_type' => 'meeting',
            'schedule_source' => 'manual',
        ]))
            ->assertOk()
            ->assertSee($multiDay->title)
            ->assertDontSee($allDay->title)
            ->assertViewHas('summary', fn (array $summary): bool => $summary['total'] === 1
                && $summary['manual'] === 1
                && $summary['google'] === 0);

        $this->get(route('reports.index', [
            'tab' => 'schedule',
            'section' => 'details',
            'period' => 'custom',
            'start' => '2026-12-15',
            'end' => '2026-12-17',
        ]))
            ->assertOk()
            ->assertSee($multiDay->title)
            ->assertSee($allDay->title)
            ->assertViewHas('summary', fn (array $summary): bool => $summary['total'] === 2
                && $summary['manual'] === 1
                && $summary['google'] === 1);
    }

    public function test_schedule_exports_include_filtered_data_in_csv_pdf_and_xlsx(): void
    {
        $this->travelTo('2026-12-19 10:00:00');
        $admin = User::factory()->create(['role' => 'super_admin']);
        $visibleEvent = $this->createTimedEvent($admin, 'Jadwal untuk ekspor', 'shared');
        $privateEvent = $this->createTimedEvent($admin, 'Jadwal pribadi tersembunyi', 'private', 'personal');
        $filters = [
            'tab' => 'schedule',
            'period' => 'custom',
            'start' => '2026-12-18',
            'end' => '2026-12-20',
        ];

        $csvResponse = $this->actingAs($admin)->get(route('reports.export', [...$filters, 'format' => 'csv']));
        $csvResponse->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $csv = $csvResponse->streamedContent();
        $this->assertStringContainsString($visibleEvent->title, $csv);
        $this->assertStringNotContainsString($privateEvent->title, $csv);

        $this->get(route('reports.export', [...$filters, 'format' => 'pdf']))
            ->assertOk()
            ->assertDownload('reports-jadwal.pdf')
            ->assertHeader('content-type', 'application/pdf');

        $xlsxResponse = $this->get(route('reports.export', [...$filters, 'format' => 'xlsx']));
        $xlsxResponse->assertOk()
            ->assertDownload('reports-jadwal.xlsx')
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $xlsxPath = $xlsxResponse->baseResponse->getFile()->getPathname();
        $spreadsheet = null;

        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setIncludeCharts(true);
            $spreadsheet = $reader->load($xlsxPath);

            $this->assertSame('Jadwal untuk ekspor', $spreadsheet->getSheetByName('Rincian')?->getCell('D2')->getValue());
            $this->assertCount(1, $spreadsheet->getSheetByName('Ringkasan')?->getChartCollection());
        } finally {
            if ($spreadsheet instanceof Spreadsheet) {
                $spreadsheet->disconnectWorksheets();
            }
            if (is_file($xlsxPath)) {
                unlink($xlsxPath);
            }
        }
    }

    private function createTimedEvent(
        User $creator,
        string $title,
        string $visibility,
        string $eventType = 'meeting',
        string $source = 'manual',
        ?Carbon $startsAt = null,
        ?Carbon $endsAt = null,
    ): CalendarEvent {
        $startsAt ??= Carbon::parse('2026-12-19 11:00:00');
        $endsAt ??= $startsAt->copy()->addHour();

        return CalendarEvent::query()->create([
            'created_by' => $creator->id,
            'owner_id' => $creator->id,
            'branch_id' => $creator->branch_id,
            'source' => $source,
            'event_type' => $eventType,
            'visibility' => $visibility,
            'title' => $title,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'timezone' => 'Asia/Jakarta',
        ]);
    }

    private function createAllDayEvent(
        User $creator,
        string $title,
        string $visibility,
        string $eventType,
        string $source,
        string $startDate,
        string $endDate,
    ): CalendarEvent {
        return CalendarEvent::query()->create([
            'created_by' => $creator->id,
            'owner_id' => $creator->id,
            'source' => $source,
            'event_type' => $eventType,
            'visibility' => $visibility,
            'title' => $title,
            'is_all_day' => true,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'timezone' => 'Asia/Jakarta',
        ]);
    }
}
