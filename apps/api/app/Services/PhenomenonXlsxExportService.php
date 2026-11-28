<?php

declare(strict_types=1);

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ekspor XLSX multi-sheet bergrafik (P2-3, UI-8).
 * Menghasilkan sheet "Grafik" native Excel (bar, donut, grouped bar, line)
 * disisipkan di posisi kedua (setelah Metadata) dan mempertahankan 6 sheet lainnya.
 */
final class PhenomenonXlsxExportService
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function stream(array $payload): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $filename = 'rekap-fenomena-bps-'.now()->format('Ymd-His').'.xlsx';

        return response()->stream(function () use ($spreadsheet, $payload): void {
            // Sheet 1: Metadata
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Metadata');
            $sheet->fromArray($payload['metadata'], null, 'A1');

            // Sheet 2: Grafik (UI-8)
            $grafikSheet = $spreadsheet->createSheet(1);
            $grafikSheet->setTitle('Grafik');
            $this->buildGrafikSheet($grafikSheet, $payload);

            // Sheet 3-7: Sheet lama tetap ada dan kompatibel
            $this->addSheet($spreadsheet, 'Matriks Kecamatan', $payload['matrix_rows'], $payload['matrix_headers']);
            $this->addSheet($spreadsheet, 'Data Mikro', $payload['micro_rows'], $payload['micro_headers']);
            $this->addSheet($spreadsheet, 'Narasi', $payload['narrative_rows'], ['Kode Kecamatan', 'Nama Kecamatan', 'Narasi']);
            $this->addSheet($spreadsheet, 'Anomali KSA', $payload['anomaly_rows'], $payload['anomaly_headers']);
            $this->addSheet($spreadsheet, 'Fenomena PDRB', $payload['pdrb_rows'], $payload['pdrb_headers']);

            $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
            $writer->setIncludeCharts(true);
            $writer->save('php://output');
        }, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * Menyusun sheet Grafik dengan tabel bantu dan native Excel charts (UI-8).
     *
     * @param  array<string, mixed>  $payload
     */
    private function buildGrafikSheet(Worksheet $sheet, array $payload): void
    {
        $sheet->setCellValue('A1', 'RINGKASAN GRAFIK REKAP FENOMENA PERTANIAN');
        $sheet->setCellValue('A2', 'BPS Kabupaten Jember — JAGAPADI v3');

        $isSimulated = (bool) ($payload['ksa_meta']['is_simulated'] ?? false);
        if ($isSimulated) {
            $sheet->setCellValue('A3', 'Catatan: DATA KSA SIMULASI — bukan angka BPS');
        }

        // --- 1. Tabel Bantu & Grafik Batang Total Laporan per Kecamatan (A5:B36) ---
        $districts = $payload['matrix_raw'] ?? [];
        $c1Rows = [];
        if (is_array($districts) && count($districts) > 0) {
            foreach ($districts as $d) {
                $c1Rows[] = [
                    $d['district_name'] ?? ('Kecamatan '.$d['district_code']),
                    is_numeric($d['total_reports'] ?? null) ? (int) $d['total_reports'] : 0,
                ];
            }
        }
        if ($c1Rows === []) {
            $c1Rows = [['Belum ada data', 0]];
        }
        $sheet->fromArray([['Kecamatan', 'Total Laporan']], null, 'A5');
        $sheet->fromArray($c1Rows, null, 'A6');
        $c1Count = count($c1Rows);
        $c1EndRow = 5 + $c1Count;

        $labels1 = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Grafik'!\$B\$5", null, 1)];
        $cat1 = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Grafik'!\$A\$6:\$A\${$c1EndRow}", null, $c1Count)];
        $val1 = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Grafik'!\$B\$6:\$B\${$c1EndRow}", null, $c1Count)];
        $series1 = new DataSeries(DataSeries::TYPE_BARCHART, DataSeries::GROUPING_STANDARD, [0], $labels1, $cat1, $val1);
        $chart1 = new Chart(
            'chart_kecamatan_laporan',
            new Title('Total Laporan per Kecamatan'),
            new Legend(Legend::POSITION_RIGHT, null, false),
            new PlotArea(null, [$series1]),
            true,
            DataSeries::EMPTY_AS_GAP,
            new Title('Kecamatan'),
            new Title('Laporan')
        );
        $chart1->setTopLeftPosition('D5');
        $chart1->setBottomRightPosition('L20');
        $sheet->addChart($chart1);

        // --- 2. Tabel Bantu & Grafik Donat Komposisi 6 Domain (A39:B45) ---
        $regency = $payload['regency'] ?? [];
        $domainRows = [
            ['Serangan OPT', is_numeric($regency['pest_count'] ?? null) ? (int) $regency['pest_count'] : 0],
            ['Irigasi', is_numeric($regency['irrigation_count'] ?? null) ? (int) $regency['irrigation_count'] : 0],
            ['Pupuk', is_numeric($regency['fertilizer_count'] ?? null) ? (int) $regency['fertilizer_count'] : 0],
            ['Panen', is_numeric($regency['harvest_count'] ?? null) ? (int) $regency['harvest_count'] : 0],
            ['Cuaca / Iklim', is_numeric($regency['weather_count'] ?? null) ? (int) $regency['weather_count'] : 0],
            ['Alsintan', is_numeric($regency['equipment_count'] ?? null) ? (int) $regency['equipment_count'] : 0],
        ];
        $sheet->fromArray([['Domain', 'Jumlah Laporan']], null, 'A39');
        $sheet->fromArray($domainRows, null, 'A40');

        $labels2 = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Grafik'!\$B\$39", null, 1)];
        $cat2 = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Grafik'!\$A\$40:\$A\$45", null, 6)];
        $val2 = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Grafik'!\$B\$40:\$B\$45", null, 6)];
        $series2 = new DataSeries(DataSeries::TYPE_DONUTCHART, null, [0], $labels2, $cat2, $val2);
        $chart2 = new Chart(
            'chart_domain_komposisi',
            new Title('Komposisi 6 Domain (Kabupaten Jember)'),
            new Legend(Legend::POSITION_RIGHT, null, false),
            new PlotArea(null, [$series2])
        );
        $chart2->setTopLeftPosition('D22');
        $chart2->setBottomRightPosition('L37');
        $sheet->addChart($chart2);

        // --- 3. Tabel Bantu & Grafik Batang Berkelompok Puso KSA vs Luas Terdampak (A48:C79) ---
        $c3Rows = [];
        if (is_array($districts) && count($districts) > 0) {
            foreach ($districts as $d) {
                $puso = is_numeric($d['ksa_puso_ha'] ?? null) ? (float) $d['ksa_puso_ha'] : 0.0;
                $pestHa = is_numeric($d['affected_pest_ha'] ?? null) ? (float) $d['affected_pest_ha'] : 0.0;
                $weatherHa = is_numeric($d['impacted_weather_ha'] ?? null) ? (float) $d['impacted_weather_ha'] : 0.0;
                $fieldHa = round($pestHa + $weatherHa, 2);

                $c3Rows[] = [
                    $d['district_name'] ?? ('Kecamatan '.$d['district_code']),
                    $puso,
                    $fieldHa,
                ];
            }
        }
        if ($c3Rows === []) {
            $c3Rows = [['Belum ada data', 0.0, 0.0]];
        }
        $sheet->fromArray([['Kecamatan', 'Puso KSA (Ha)', 'Luas Terdampak Lapangan (Ha)']], null, 'A48');
        $sheet->fromArray($c3Rows, null, 'A49');
        $c3Count = count($c3Rows);
        $c3EndRow = 48 + $c3Count;

        $labels3 = [
            new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Grafik'!\$B\$48", null, 1),
            new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Grafik'!\$C\$48", null, 1),
        ];
        $cat3 = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Grafik'!\$A\$49:\$A\${$c3EndRow}", null, $c3Count)];
        $val3 = [
            new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Grafik'!\$B\$49:\$B\${$c3EndRow}", null, $c3Count),
            new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Grafik'!\$C\$49:\$C\${$c3EndRow}", null, $c3Count),
        ];
        $series3 = new DataSeries(DataSeries::TYPE_BARCHART, DataSeries::GROUPING_CLUSTERED, [0, 1], $labels3, $cat3, $val3);
        $chart3 = new Chart(
            'chart_ksa_vs_lapangan',
            new Title('Puso KSA vs Luas Terdampak Lapangan (Ha)'),
            new Legend(Legend::POSITION_TOP, null, false),
            new PlotArea(null, [$series3]),
            true,
            DataSeries::EMPTY_AS_GAP,
            new Title('Kecamatan'),
            new Title('Ha')
        );
        $chart3->setTopLeftPosition('N5');
        $chart3->setBottomRightPosition('V20');
        $sheet->addChart($chart3);

        // --- 4. Tabel Bantu & Grafik Garis Tren Bulanan (A82:B94) ---
        $monthNames = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];
        $trendMonths = $payload['trend_months'] ?? [];
        $trendMap = [];
        if (is_array($trendMonths)) {
            foreach ($trendMonths as $tm) {
                $trendMap[(int) ($tm['month'] ?? 0)] = is_numeric($tm['total'] ?? null) ? (int) $tm['total'] : 0;
            }
        }
        $trendRows = [];
        for ($m = 1; $m <= 12; $m++) {
            $trendRows[] = [
                $monthNames[$m],
                $trendMap[$m] ?? 0,
            ];
        }
        $sheet->fromArray([['Bulan', 'Total Laporan']], null, 'A82');
        $sheet->fromArray($trendRows, null, 'A83');

        $labels4 = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Grafik'!\$B\$82", null, 1)];
        $cat4 = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Grafik'!\$A\$83:\$A\$94", null, 12)];
        $val4 = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Grafik'!\$B\$83:\$B\$94", null, 12)];
        $series4 = new DataSeries(DataSeries::TYPE_LINECHART, DataSeries::GROUPING_STANDARD, [0], $labels4, $cat4, $val4);
        $chart4 = new Chart(
            'chart_tren_bulanan',
            new Title('Tren Bulanan Jumlah Laporan'),
            new Legend(Legend::POSITION_RIGHT, null, false),
            new PlotArea(null, [$series4]),
            true,
            DataSeries::EMPTY_AS_GAP,
            new Title('Bulan'),
            new Title('Laporan')
        );
        $chart4->setTopLeftPosition('N22');
        $chart4->setBottomRightPosition('V37');
        $sheet->addChart($chart4);

        // --- 5. Tabel Bantu & Grafik Harga Produsen vs HPP (A97:C101) ---
        $hargaData = $payload['harga_produsen'] ?? [];
        $perKualitas = $hargaData['per_kualitas'] ?? [];
        $priceRows = [];
        if (is_array($perKualitas) && count($perKualitas) > 0) {
            foreach ($perKualitas as $pk) {
                $priceRows[] = [
                    (string) ($pk['kualitas'] ?? 'Lainnya'),
                    is_numeric($pk['harga_rata_tertimbang'] ?? null) ? (float) $pk['harga_rata_tertimbang'] : 0.0,
                    is_numeric($pk['hpp'] ?? null) ? (float) $pk['hpp'] : 0.0,
                ];
            }
        }
        if ($priceRows === []) {
            $priceRows = [
                ['GKP', 0.0, 6000.0],
                ['GKG', 0.0, 7400.0],
            ];
        }
        $sheet->fromArray([['Kualitas', 'Harga Produsen (Rp/kg)', 'HPP (Rp/kg)']], null, 'A97');
        $sheet->fromArray($priceRows, null, 'A98');
        $priceCount = count($priceRows);
        $priceEndRow = 97 + $priceCount;

        $labels5 = [
            new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Grafik'!\$B\$97", null, 1),
            new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Grafik'!\$C\$97", null, 1),
        ];
        $cat5 = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Grafik'!\$A\$98:\$A\${$priceEndRow}", null, $priceCount)];
        $val5 = [
            new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Grafik'!\$B\$98:\$B\${$priceEndRow}", null, $priceCount),
            new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Grafik'!\$C\$98:\$C\${$priceEndRow}", null, $priceCount),
        ];
        $series5 = new DataSeries(DataSeries::TYPE_BARCHART, DataSeries::GROUPING_CLUSTERED, [0, 1], $labels5, $cat5, $val5);
        $chart5 = new Chart(
            'chart_harga_vs_hpp',
            new Title('Harga Produsen vs HPP (Rp per kg)'),
            new Legend(Legend::POSITION_TOP, null, false),
            new PlotArea(null, [$series5]),
            true,
            DataSeries::EMPTY_AS_GAP,
            new Title('Kualitas'),
            new Title('Rp per kg')
        );
        $chart5->setTopLeftPosition('D39');
        $chart5->setBottomRightPosition('L54');
        $sheet->addChart($chart5);
    }

    /** @param list<list<mixed>> $rows @param list<string> $headers */
    private function addSheet(Spreadsheet $spreadsheet, string $title, array $rows, array $headers): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle($title);
        $sheet->fromArray($headers, null, 'A1');
        if ($rows !== []) {
            $safeRows = array_map(
                static fn (array $row): array => array_map(static function (mixed $cell): mixed {
                    if (! is_string($cell) || $cell === '' || is_numeric($cell)) {
                        return $cell;
                    }
                    if (in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                        return "'".$cell;
                    }

                    return $cell;
                }, $row),
                $rows
            );
            $sheet->fromArray($safeRows, null, 'A2');
        }
    }
}
