<?php

namespace App\Services\Reports;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Throwable;

class ReportSpreadsheetExporter
{
    /**
     * @param  array<string, array{rows: list<list<mixed>>, header_row?: int}>  $sheets
     * @param  array{source_sheet: string, label_column: string, series: list<array{name: string, column: string, color: string}>}|null  $chart
     */
    public function create(array $sheets, string $reportTitle, ?array $chart = null): string
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()
            ->setCreator('Sukarobot Task Management')
            ->setTitle($reportTitle)
            ->setCompany('Sukarobot')
            ->setDescription('Laporan dan analitik aplikasi Sukarobot Task Management');

        foreach ($sheets as $name => $definition) {
            $worksheet = $name === 'Ringkasan' ? $spreadsheet->getActiveSheet() : $spreadsheet->createSheet();
            $worksheet->setTitle($name);
            $this->populateWorksheet($worksheet, $definition['rows']);
            $this->styleWorksheet($worksheet, $definition['header_row'] ?? 1);
        }

        if ($chart !== null) {
            $this->addTrendChart($spreadsheet, $chart);
        }

        $logoPath = public_path('images/sukarobot-academy.jpg');
        $overview = $spreadsheet->getSheetByName('Ringkasan');
        if (is_file($logoPath) && $overview !== null) {
            $logo = new Drawing;
            $logo->setName('Sukarobot Academy')
                ->setDescription('Sukarobot Academy')
                ->setPath($logoPath)
                ->setHeight(38)
                ->setCoordinates('G1')
                ->setWorksheet($overview);
        }

        $temporaryPath = tempnam(sys_get_temp_dir(), 'sukarobot-report-');
        if ($temporaryPath === false) {
            throw new RuntimeException('Tidak dapat menyiapkan file sementara untuk ekspor Excel.');
        }

        try {
            $writer = new Xlsx($spreadsheet);
            $writer->setIncludeCharts($chart !== null);
            $writer->save($temporaryPath);

            return $temporaryPath;
        } catch (Throwable $exception) {
            if (is_file($temporaryPath) && ! unlink($temporaryPath)) {
                throw new RuntimeException('Tidak dapat membersihkan file Excel sementara setelah ekspor gagal.', previous: $exception);
            }
            throw $exception;
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    /**
     * @param  list<list<mixed>>  $rows
     */
    private function populateWorksheet(Worksheet $worksheet, array $rows): void
    {
        foreach ($rows as $rowIndex => $row) {
            foreach ($row as $columnIndex => $value) {
                $cell = $worksheet->getCell([$columnIndex + 1, $rowIndex + 1]);
                if (is_int($value) || is_float($value)) {
                    $cell->setValueExplicit($value, DataType::TYPE_NUMERIC);
                } else {
                    $cell->setValueExplicit((string) ($value ?? ''), DataType::TYPE_STRING);
                }
            }
        }
    }

    private function styleWorksheet(Worksheet $worksheet, int $headerRow): void
    {
        $lastColumn = $worksheet->getHighestColumn();
        $lastRow = $worksheet->getHighestRow();
        $headerRange = "A{$headerRow}:{$lastColumn}{$headerRow}";

        $worksheet->getStyle($headerRange)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E85D04']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $worksheet->getStyle("A1:{$lastColumn}{$lastRow}")
            ->getAlignment()
            ->setVertical(Alignment::VERTICAL_TOP)
            ->setWrapText(true);
        $worksheet->getRowDimension($headerRow)->setRowHeight(28);
        $worksheet->freezePane('A'.($headerRow + 1));

        if ($lastRow > $headerRow) {
            $worksheet->setAutoFilter("A{$headerRow}:{$lastColumn}{$lastRow}");
        }

        for ($columnIndex = 1; $columnIndex <= Coordinate::columnIndexFromString($lastColumn); $columnIndex++) {
            $column = Coordinate::stringFromColumnIndex($columnIndex);
            $worksheet->getColumnDimension($column)->setAutoSize(true);
        }
    }

    /**
     * @param  array{source_sheet: string, label_column: string, series: list<array{name: string, column: string, color: string}>}  $chart
     */
    private function addTrendChart(Spreadsheet $spreadsheet, array $chart): void
    {
        $source = $spreadsheet->getSheetByName($chart['source_sheet']);
        $overview = $spreadsheet->getSheetByName('Ringkasan');
        if ($source === null || $overview === null || $source->getHighestRow() < 2 || $chart['series'] === []) {
            return;
        }

        $lastRow = $source->getHighestRow();
        $pointCount = $lastRow - 1;
        $labelColumn = $chart['label_column'];
        $categoriesRange = "'".$chart['source_sheet']."'!$".$labelColumn.'$2:$'.$labelColumn.'$'.$lastRow;
        $categories = [new DataSeriesValues(
            DataSeriesValues::DATASERIES_TYPE_STRING,
            $categoriesRange,
            null,
            $pointCount,
        )];
        $labels = [];
        $values = [];

        foreach ($chart['series'] as $series) {
            $column = $series['column'];
            $labelRange = "'".$chart['source_sheet']."'!$".$column.'$1';
            $valueRange = "'".$chart['source_sheet']."'!$".$column.'$2:$'.$column.'$'.$lastRow;
            $labels[] = new DataSeriesValues(
                DataSeriesValues::DATASERIES_TYPE_STRING,
                $labelRange,
                null,
                1,
            );
            $values[] = new DataSeriesValues(
                DataSeriesValues::DATASERIES_TYPE_NUMBER,
                $valueRange,
                null,
                $pointCount,
                null,
                null,
                $series['color'],
            );
        }

        $dataSeries = new DataSeries(
            DataSeries::TYPE_BARCHART,
            DataSeries::GROUPING_CLUSTERED,
            range(0, count($values) - 1),
            $labels,
            $categories,
            $values,
            DataSeries::DIRECTION_COL,
        );
        $chartObject = new Chart(
            'report-trend',
            new Title('Tren Laporan'),
            new Legend(Legend::POSITION_BOTTOM),
            new PlotArea(null, [$dataSeries]),
        );
        $chartObject->setTopLeftPosition('G4')
            ->setBottomRightPosition('P20');
        $overview->addChart($chartObject);
    }
}
