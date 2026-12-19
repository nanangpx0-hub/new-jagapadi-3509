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
 * Importer S5: Evaluasi Provitas Subround Prov Jawa Timur.
 *
 * Membaca sheet per komoditas (Padi Sawah, Padi Ladang, Jagung, Kedelai, Ubi Kayu,
 * Kacang Tanah, Ubi Jalar) beserta faktor konversi dari sheet Konversi.
 */
final class ProvitasImporter
{
    public const IMPORT_TYPE = 'bps_provitas';

    private const SHEET_COMMODITY_MAP = [
        'padi sawah' => ['komoditas' => 'padi_sawah', 'satuan' => 'ku/ha_gkp'],
        'padi ladang' => ['komoditas' => 'padi_ladang', 'satuan' => 'ku/ha_gkp'],
        'jagung' => ['komoditas' => 'jagung', 'satuan' => 'ku/ha_pipilan'],
        'kedelai' => ['komoditas' => 'kedelai', 'satuan' => 'ku/ha_biji'],
        'ubi kayu' => ['komoditas' => 'ubi_kayu', 'satuan' => 'ku/ha_umbi'],
        'kacang tanah' => ['komoditas' => 'kacang_tanah', 'satuan' => 'ku/ha_biji'],
        'ubi jalar' => ['komoditas' => 'ubi_jalar', 'satuan' => 'ku/ha_umbi'],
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
            if (isset(self::SHEET_COMMODITY_MAP[strtolower(trim($sn))])) {
                $loadSheets[] = $sn;
            }
        }
        if ($loadSheets === []) {
            $result->addRejected(0, 'Sheet komoditas provitas tidak ditemukan.');

            return $result;
        }

        $spreadsheet = SpreadsheetHelper::loadSheets($filePath, $loadSheets);

        try {
            $work = function () use ($spreadsheet, $loadSheets, $fileName, $sha, $dryRun, $user, $result): void {
                foreach ($loadSheets as $sheetName) {
                    $meta = self::SHEET_COMMODITY_MAP[strtolower(trim($sheetName))];
                    $ws = $spreadsheet->getSheetByName($sheetName);
                    if ($ws === null) {
                        continue;
                    }

                    $highestRow = $ws->getHighestRow();
                    $highestCol = Coordinate::columnIndexFromString($ws->getHighestColumn());

                    // Header bertingkat: R1 = Kode Prov | Kode Kab | Provinsi | Kabupaten, R2 = Tahun, R3 = SR I/II/III
                    $kabCol = null;
                    $namaCol = null;
                    $provCol = null;
                    $headerRow1 = null;

                    for ($r = 1; $r <= min(5, $highestRow); $r++) {
                        for ($c = 1; $c <= min(8, $highestCol); $c++) {
                            $txt = strtolower(SpreadsheetHelper::stringValue($ws->getCell([$c, $r])));
                            if (str_contains($txt, 'kode prov')) {
                                $provCol = $c;
                            } elseif (str_contains($txt, 'kode kab')) {
                                $headerRow1 = $r;
                                $kabCol = $c;
                            } elseif ($txt === 'kabupaten' || str_contains($txt, 'nama kab')) {
                                $namaCol = $c;
                            }
                        }
                        if ($headerRow1 !== null) {
                            break;
                        }
                    }

                    if ($headerRow1 === null || $kabCol === null) {
                        $result->addRejected($sheetName, 'Header Kode Kab tidak ditemukan.');

                        continue;
                    }

                    $yearRow = $headerRow1 + 1;
                    $srRow = $headerRow1 + 2;

                    // Petakan kolom (tahun + subround 1..3) dengan carry-forward untuk sel tahun merged
                    /** @var array<int, array{tahun: int, sr: int}> $cols */
                    $cols = [];
                    $currentYear = null;
                    $maxYear = 0;
                    for ($c = ($namaCol ?? $kabCol) + 1; $c <= $highestCol; $c++) {
                        $yRaw = SpreadsheetHelper::stringValue($ws->getCell([$c, $yearRow]));
                        if (preg_match('/^(20\d{2})$/', $yRaw, $ym) === 1) {
                            $currentYear = (int) $ym[1];
                            if ($currentYear > $maxYear) {
                                $maxYear = $currentYear;
                            }
                        }
                        if ($currentYear === null) {
                            continue;
                        }
                        $srRaw = strtoupper(trim(SpreadsheetHelper::stringValue($ws->getCell([$c, $srRow]))));
                        $sr = match ($srRaw) {
                            'SR I', 'SR 1', 'SR1', 'I', '1' => 1,
                            'SR II', 'SR 2', 'SR2', 'II', '2' => 2,
                            'SR III', 'SR 3', 'SR3', 'III', '3' => 3,
                            default => null,
                        };
                        if ($sr !== null) {
                            $cols[$c] = ['tahun' => $currentYear, 'sr' => $sr];
                        }
                    }

                    $dataVersion = 'PROVITAS '.($maxYear > 0 ? $maxYear : '2026');

                    for ($r = $srRow + 1; $r <= $highestRow; $r++) {
                        $rawKab = SpreadsheetHelper::stringValue($ws->getCell([$kabCol, $r]));
                        $rawProv = $provCol !== null ? SpreadsheetHelper::stringValue($ws->getCell([$provCol, $r])) : '35';
                        $rawNama = $namaCol !== null ? SpreadsheetHelper::stringValue($ws->getCell([$namaCol, $r])) : '';

                        // Lewati baris nomor kolom (-1, -2, ...) dan baris total nasional (0000)
                        if ($rawKab === '' || str_starts_with($rawKab, '-') || $rawKab === '0000') {
                            continue;
                        }

                        $kabCode = BpsRegionCode::normalizeKab($rawKab, $rawProv ?: '35');
                        $level = 'kab';
                        $kode = $kabCode;
                        $nama = BpsRegionCode::cleanName($rawNama);

                        if ($kabCode === null) {
                            // Baris provinsi Jawa Timur (3500 / 35)
                            if (str_contains(strtolower($rawNama), 'jawa timur') || $rawKab === '3500' || $rawKab === '35') {
                                $level = 'prov';
                                $kode = '35';
                                $nama = 'Jawa Timur';
                            } else {
                                $result->addRejected("{$sheetName}:{$r}", "Kode kabupaten tidak valid: {$rawKab}");

                                continue;
                            }
                        } elseif (! BpsRegionCode::isEastJavaKab($kabCode)) {
                            $result->addRejected("{$sheetName}:{$r}", "Kode kabupaten di luar Jawa Timur: {$kabCode}");

                            continue;
                        }

                        foreach ($cols as $c => $metaCol) {
                            $val = SpreadsheetHelper::numericValue($ws->getCell([$c, $r]));
                            if ($val === null || $val <= 0) {
                                continue;
                            }
                            $result->rowsTotal++;

                            // Tahun sebelum tahun maksimum dianggap ATAP; tahun berjalan (2026) sementara
                            $status = $metaCol['tahun'] < $maxYear
                                ? BpsRegionalStat::STATUS_ATAP
                                : BpsRegionalStat::STATUS_SEMENTARA;

                            $payload = [
                                'wilayah_level' => $level,
                                'wilayah_kode' => (string) $kode,
                                'wilayah_nama' => $nama ?: (string) $kode,
                                'indikator' => 'provitas_ku_ha',
                                'komoditas' => $meta['komoditas'],
                                'tahun' => $metaCol['tahun'],
                                'periode_jenis' => 'subround',
                                'periode' => $metaCol['sr'],
                                'nilai' => round($val, 4),
                                'satuan' => $meta['satuan'],
                                'status_rilis' => $status,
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

    /**
     * Baca faktor konversi GKP -> GKG padi dari sheet Konversi (default 0.8602 sesuai config).
     */
    public static function readGkpToGkgFactor(string $filePath): float
    {
        $default = (float) config('bps.data_strategis.gkp_to_gkg_bps', 0.8602);
        if (! is_file($filePath)) {
            return $default;
        }
        $sheets = SpreadsheetHelper::listSheets($filePath);
        if (! in_array('Konversi', $sheets, true)) {
            return $default;
        }
        $ss = SpreadsheetHelper::loadSheets($filePath, ['Konversi']);
        try {
            $ws = $ss->getSheetByName('Konversi');
            if ($ws === null) {
                return $default;
            }
            for ($r = 2; $r <= min(20, $ws->getHighestRow()); $r++) {
                $jenis = strtolower(SpreadsheetHelper::stringValue($ws->getCell([2, $r])));
                if (str_contains($jenis, 'padi sawah')) {
                    $val = SpreadsheetHelper::numericValue($ws->getCell([3, $r]));
                    if ($val !== null && $val > 0.5 && $val < 1.0) {
                        return $val;
                    }
                }
            }
        } finally {
            $ss->disconnectWorksheets();
            unset($ss);
        }

        return $default;
    }
}
