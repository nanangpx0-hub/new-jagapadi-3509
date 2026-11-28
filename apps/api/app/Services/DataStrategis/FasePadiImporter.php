<?php

declare(strict_types=1);

namespace App\Services\DataStrategis;

use App\Models\BpsRegionalStat;
use App\Models\ReferenceImport;
use App\Models\User;
use App\Services\ReferenceImportHistory;
use App\Support\BpsRegionCode;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/**
 * Importer S3: Penghitungan Fase Amat Padi (V1, V2, Generatif, LP, Standing Crop, PL, Gagal Panen, Bera, Tanaman Lain).
 *
 * Sel kosong dilewati (tidak disimpan sebagai 0).
 */
final class FasePadiImporter
{
    public const IMPORT_TYPE = 'bps_fase_padi';

    private const SHEET_MAP = [
        'lp' => 'luas_panen_ha',
        'g' => 'luas_generatif_ha',
        'v2' => 'luas_v2_ha',
        'v1' => 'luas_v1_ha',
        'standing crop' => 'luas_standing_crop_ha',
        'pl' => 'luas_persiapan_lahan_ha',
        'gagal panen' => 'luas_gagal_panen_ha',
        'bera' => 'luas_bera_ha',
        'tanaman lain' => 'luas_tanaman_lain_ha',
    ];

    public function __construct(private readonly ReferenceImportHistory $history) {}

    public function import(string $filePath, bool $dryRun = false, bool $force = false, ?User $user = null): ImportResult
    {
        $fileName = basename($filePath);
        $sha = (string) hash_file('sha256', $filePath);
        $result = new ImportResult(self::IMPORT_TYPE, $fileName, $sha);

        if (! $force && ReferenceImport::where('file_sha256', $sha)->where('type', self::IMPORT_TYPE)->exists()) {
            $result->duplicateSkipped = true;
            $result->note = 'Berkas identik sudah pernah diimpor (sha256 sama).';

            return $result;
        }

        $available = SpreadsheetHelper::listSheets($filePath);
        $loadSheets = [];
        foreach ($available as $sn) {
            if (isset(self::SHEET_MAP[strtolower(trim($sn))])) {
                $loadSheets[] = $sn;
            }
        }
        if ($loadSheets === []) {
            $result->addRejected(0, 'Sheet fase padi (LP/G/V2/V1/dll.) tidak ditemukan.');

            return $result;
        }

        $spreadsheet = SpreadsheetHelper::loadSheets($filePath, $loadSheets);

        try {
            $work = function () use ($spreadsheet, $loadSheets, $fileName, $sha, $dryRun, $user, $result): void {
                foreach ($loadSheets as $sheetName) {
                    $indikator = self::SHEET_MAP[strtolower(trim($sheetName))];
                    $ws = $spreadsheet->getSheetByName($sheetName);
                    if ($ws === null) {
                        continue;
                    }

                    $highestRow = $ws->getHighestRow();
                    $highestCol = Coordinate::columnIndexFromString($ws->getHighestColumn());

                    // Cari baris header (memuat "Kode Kabupaten")
                    $headerRow = null;
                    $kabCol = null;
                    $namaCol = null;
                    for ($r = 1; $r <= min(6, $highestRow); $r++) {
                        for ($c = 1; $c <= min(10, $highestCol); $c++) {
                            $txt = strtolower(SpreadsheetHelper::stringValue($ws->getCell([$c, $r])));
                            if (str_contains($txt, 'kode kabupaten') || str_contains($txt, 'idkab')) {
                                $headerRow = $r;
                                if ($kabCol === null) {
                                    $kabCol = $c;
                                }
                            } elseif (str_contains($txt, 'nama kabupaten')) {
                                $namaCol = $c;
                            }
                        }
                        if ($headerRow !== null) {
                            break;
                        }
                    }

                    if ($headerRow === null || $kabCol === null) {
                        $result->addRejected($sheetName, 'Header Kode Kabupaten tidak ditemukan.');

                        continue;
                    }

                    /** @var array<int, array{tahun: int, periode_jenis: string, periode: int, is_potensi: bool}> $periodCols */
                    $periodCols = [];
                    $maxYm = '0000.00';
                    for ($c = ($namaCol ?? $kabCol) + 1; $c <= $highestCol; $c++) {
                        $parsed = SpreadsheetHelper::parsePeriodHeader($ws->getCell([$c, $headerRow])->getValue());
                        if ($parsed !== null) {
                            $periodCols[$c] = $parsed;
                            $ym = sprintf('%04d.%02d', $parsed['tahun'], $parsed['periode']);
                            if ($ym > $maxYm) {
                                $maxYm = $ym;
                            }
                        }
                    }

                    $dataVersion = 'FASE '.$maxYm;

                    for ($r = $headerRow + 1; $r <= $highestRow; $r++) {
                        $rawKab = SpreadsheetHelper::stringValue($ws->getCell([$kabCol, $r]));
                        $rawNama = $namaCol !== null ? SpreadsheetHelper::stringValue($ws->getCell([$namaCol, $r])) : $rawKab;
                        if ($rawKab === '' && $rawNama === '') {
                            continue;
                        }
                        $kabCode = BpsRegionCode::normalizeKab($rawKab);
                        if ($kabCode === null) {
                            $lowNama = strtolower($rawNama);
                            if ($rawKab === '' || str_contains($lowNama, 'jawa timur') || str_contains($lowNama, 'total') || str_contains($lowNama, 'jumlah') || $rawKab === '3500' || $rawKab === '35') {
                                continue;
                            }
                            $result->addRejected("{$sheetName}:{$r}", "Kode kabupaten tidak valid: {$rawKab}");

                            continue;
                        }
                        if (! BpsRegionCode::isEastJavaKab($kabCode)) {
                            $result->addRejected("{$sheetName}:{$r}", "Kode kabupaten di luar Jawa Timur: {$kabCode}");

                            continue;
                        }

                        $nama = BpsRegionCode::cleanName($rawNama) ?: $kabCode;

                        foreach ($periodCols as $c => $p) {
                            $val = SpreadsheetHelper::numericValue($ws->getCell([$c, $r]));
                            // Sel kosong dilewati (jangan simpan 0 untuk sel kosong)
                            if ($val === null) {
                                continue;
                            }
                            $result->rowsTotal++;

                            $payload = [
                                'wilayah_level' => 'kab',
                                'wilayah_kode' => $kabCode,
                                'wilayah_nama' => $nama,
                                'indikator' => $indikator,
                                'komoditas' => 'padi',
                                'tahun' => $p['tahun'],
                                'periode_jenis' => $p['periode_jenis'],
                                'periode' => $p['periode'],
                                'nilai' => round($val, 4),
                                'satuan' => 'ha',
                                'status_rilis' => BpsRegionalStat::STATUS_SEMENTARA,
                                'data_version' => $dataVersion,
                                'source_file' => $fileName,
                                'source_sha256' => $sha,
                                'imported_by' => $user?->id,
                            ];

                            if ($dryRun) {
                                $result->inserted++;
                            } else {
                                $action = BpsRegionalStat::upsertWithPrecedence($payload);
                                if ($action === 'inserted') {
                                    $result->inserted++;
                                } elseif ($action === 'updated') {
                                    $result->updated++;
                                } else {
                                    $result->skipped++;
                                }
                            }
                        }
                    }
                }

                if (! $dryRun) {
                    $this->history->finish(
                        self::IMPORT_TYPE,
                        $fileName,
                        $sha,
                        $result->rowsTotal,
                        $result->inserted,
                        $result->updated,
                        $result->rejected,
                        $user,
                    );
                }
            };

            if ($dryRun) {
                $work();
            } else {
                DB::transaction($work);
            }
        } finally {
            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);
        }

        return $result;
    }
}
