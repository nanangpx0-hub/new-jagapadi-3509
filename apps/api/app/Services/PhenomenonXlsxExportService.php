<?php

declare(strict_types=1);

namespace App\Services;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ekspor XLSX multi-sheet (P2-3) — phpoffice/phpspreadsheet dipilih karena
 * murni PHP, tidak memerlukan ekstensi PHP tambahan, dan sudah lazim dipakai
 * Laravel. Data mikro dianonimkan (identitas petugas → kode mitra/hash).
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
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Metadata');
            $sheet->fromArray($payload['metadata'], null, 'A1');

            $this->addSheet($spreadsheet, 'Matriks Kecamatan', $payload['matrix_rows'], $payload['matrix_headers']);
            $this->addSheet($spreadsheet, 'Data Mikro', $payload['micro_rows'], $payload['micro_headers']);
            $this->addSheet($spreadsheet, 'Narasi', $payload['narrative_rows'], ['Kode Kecamatan', 'Nama Kecamatan', 'Narasi']);
            $this->addSheet($spreadsheet, 'Anomali KSA', $payload['anomaly_rows'], $payload['anomaly_headers']);
            $this->addSheet($spreadsheet, 'Fenomena PDRB', $payload['pdrb_rows'], $payload['pdrb_headers']);

            $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
            $writer->save('php://output');
        }, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** @param list<list<mixed>> $rows @param list<string> $headers */
    private function addSheet(Spreadsheet $spreadsheet, string $title, array $rows, array $headers): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle($title);
        $sheet->fromArray($headers, null, 'A1');
        if ($rows !== []) {
            $sheet->fromArray($rows, null, 'A2');
        }
    }
}
