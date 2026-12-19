<?php

namespace Tests\Unit;

use App\Services\Reports\ReportSpreadsheetExporter;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class ReportSpreadsheetExporterTest extends TestCase
{
    public function test_export_creates_a_branded_xlsx_with_trend_chart_and_safe_text_cells(): void
    {
        $path = (new ReportSpreadsheetExporter)->create([
            'Ringkasan' => [
                'rows' => [
                    ['Laporan', 'Laporan Jadwal'],
                    ['Periode', '1–31 Des 2026'],
                    ['Dibuat', '19 Des 2026'],
                    ['Metrik', 'Nilai'],
                    ['Total jadwal', 2],
                ],
                'header_row' => 4,
            ],
            'Tren' => [
                'rows' => [
                    ['Periode', 'Jumlah jadwal'],
                    ['Des 2026', 2],
                ],
            ],
            'Rincian' => [
                'rows' => [
                    ['Judul', 'Status'],
                    ['=1+1', 'Terjadwal'],
                ],
            ],
        ], 'Laporan Jadwal', [
            'source_sheet' => 'Tren',
            'label_column' => 'A',
            'series' => [['name' => 'Jumlah jadwal', 'column' => 'B', 'color' => '168F84']],
        ]);
        $spreadsheet = null;

        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setIncludeCharts(true);
            $spreadsheet = $reader->load($path);

            $this->assertSame(['Ringkasan', 'Tren', 'Rincian'], $spreadsheet->getSheetNames());
            $this->assertSame('Laporan Jadwal', $spreadsheet->getSheetByName('Ringkasan')?->getCell('B1')->getValue());
            $this->assertCount(1, $spreadsheet->getSheetByName('Ringkasan')?->getChartCollection());
            $formulaLikeCell = $spreadsheet->getSheetByName('Rincian')?->getCell('A2');
            $this->assertSame('=1+1', $formulaLikeCell?->getValue());
            $this->assertSame(DataType::TYPE_STRING, $formulaLikeCell?->getDataType());
        } finally {
            if ($spreadsheet instanceof Spreadsheet) {
                $spreadsheet->disconnectWorksheets();
            }
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
