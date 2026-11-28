<?php

declare(strict_types=1);

namespace App\Services\DataStrategis;

use App\Models\BpsRegionalStat;
use App\Models\District;
use App\Models\KsaMonthly;
use App\Models\ReferenceImport;
use App\Models\User;
use App\Services\ReferenceImportHistory;
use App\Support\BpsRegionCode;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Importer S4: 2025_01_Hasil KSA Januari 2025_3500.xlsx (file besar 18 MB).
 *
 * Memuat HANYA sheet yang diperlukan (setLoadSheetsOnly + setReadDataOnly):
 * 1. kecamatan_round -> ksa_monthly untuk 31 kecamatan Jember (Januari 2025, tidak menghapus simulasi bulan lain)
 * 2. Penduduk 2024-2027 (SP2020) -> bps_regional_stats (penduduk_jiwa, kab/kota Jatim)
 * 3. Konsumsi 2024 / Konsumsi 2023 -> bps_regional_stats (konsumsi_beras_kg_kapita_tahun, prov 35 Jawa Timur)
 */
final class KsaKecamatanImporter
{
    public const IMPORT_TYPE = 'bps_ksa_kecamatan';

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
        $wanted = array_values(array_intersect($available, [
            'kecamatan_round',
            'Penduduk 2024-2027 (SP2020)',
            'Konsumsi 2024',
            'Konsumsi 2023',
        ]));

        if ($wanted === []) {
            $result->addRejected(0, 'Sheet kecamatan_round / Penduduk / Konsumsi tidak ditemukan.');

            return $result;
        }

        // Deteksi periode tahun & bulan dari nama file (default Jan 2025)
        $year = 2025;
        $month = 1;
        if (preg_match('/(20\d{2})[\.\-_](\d{2})/', $fileName, $m) === 1) {
            $year = (int) $m[1];
            $month = (int) $m[2];
        }
        $dataVersion = sprintf('KSA %04d-%02d', $year, $month);

        /** @var array<string, int> $districtMap */
        $districtMap = District::pluck('id', 'code')->all();

        $spreadsheet = SpreadsheetHelper::loadSheets($filePath, $wanted);

        try {
            $work = function () use ($spreadsheet, $fileName, $sha, $year, $month, $dataVersion, $districtMap, $dryRun, $user, $result): void {
                // 1. kecamatan_round -> ksa_monthly (Jember saja)
                $wsKec = $spreadsheet->getSheetByName('kecamatan_round');
                if ($wsKec !== null) {
                    $this->importKecamatanRound($wsKec, $year, $month, $dataVersion, $districtMap, $dryRun, $user, $result);
                }

                // 2. Penduduk 2024-2027 (SP2020) -> bps_regional_stats (Jatim)
                $wsPend = $spreadsheet->getSheetByName('Penduduk 2024-2027 (SP2020)');
                if ($wsPend !== null) {
                    $this->importPenduduk($wsPend, $fileName, $sha, $dryRun, $user, $result);
                }

                // 3. Konsumsi 2024 (dan 2023) -> bps_regional_stats (Jawa Timur)
                foreach (['Konsumsi 2023' => 2023, 'Konsumsi 2024' => 2024] as $sheetName => $kYear) {
                    $wsKons = $spreadsheet->getSheetByName($sheetName);
                    if ($wsKons !== null) {
                        $this->importKonsumsi($wsKons, $kYear, $fileName, $sha, $dryRun, $user, $result);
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

    /** @param array<string, int> $districtMap */
    private function importKecamatanRound(
        Worksheet $ws,
        int $year,
        int $month,
        string $dataVersion,
        array $districtMap,
        bool $dryRun,
        ?User $user,
        ImportResult $result,
    ): void {
        $highestRow = $ws->getHighestRow();
        $highestCol = Coordinate::columnIndexFromString($ws->getHighestColumn());

        /** @var array<string, int> $cols */
        $cols = [];
        for ($c = 1; $c <= $highestCol; $c++) {
            $h = strtolower(trim(SpreadsheetHelper::stringValue($ws->getCell([$c, 1]))));
            if ($h !== '') {
                $cols[$h] = $c;
            }
        }

        $kabCol = $cols['kodekab'] ?? null;
        $kecCol = $cols['kodekec'] ?? null;
        $panenCol = $cols['luas panen total'] ?? ($cols['luas panen'] ?? null);
        $beraCol = $cols['luas bera'] ?? null;
        $pusoCol = $cols['luas puso'] ?? null;

        if ($kabCol === null || $kecCol === null || $panenCol === null) {
            $result->addRejected('kecamatan_round', 'Kolom kodekab/kodekec/Luas Panen Total tidak ditemukan.');

            return;
        }

        for ($r = 2; $r <= $highestRow; $r++) {
            $kab = BpsRegionCode::normalizeKab(SpreadsheetHelper::stringValue($ws->getCell([$kabCol, $r])));
            if ($kab !== '3509') {
                continue;
            }

            $kecCode = BpsRegionCode::normalizeKec(SpreadsheetHelper::stringValue($ws->getCell([$kecCol, $r])), '3509');
            if ($kecCode === null || ! isset($districtMap[$kecCode])) {
                $result->addRejected("kecamatan_round:{$r}", 'Kode kecamatan Jember tidak ditemukan di master districts: '.($kecCode ?? 'kosong'));

                continue;
            }

            $harvest = SpreadsheetHelper::numericValue($ws->getCell([$panenCol, $r])) ?? 0.0;
            $bera = $beraCol !== null ? (SpreadsheetHelper::numericValue($ws->getCell([$beraCol, $r])) ?? 0.0) : 0.0;
            $puso = $pusoCol !== null ? (SpreadsheetHelper::numericValue($ws->getCell([$pusoCol, $r])) ?? 0.0) : 0.0;

            $result->rowsTotal++;
            if ($dryRun) {
                $result->inserted++;

                continue;
            }

            $existing = KsaMonthly::where('district_id', $districtMap[$kecCode])
                ->where('year', $year)
                ->where('month', $month)
                ->where('commodity', 'padi')
                ->first();

            if ($existing !== null && strtolower((string) $existing->release_status) === 'tetap') {
                // Jangan menimpa data KSA resmi berstatus tetap dengan data KSA sementara.
                $result->skipped++;

                continue;
            }

            // planted_area_ha & estimated_production_ton tidak tersedia di kecamatan_round;
            // pertahankan nilai lama jika baris sudah ada agar tidak meng-nol-kan data produksi.
            $attrs = [
                'harvest_area_ha' => round($harvest, 4),
                'puso_area_ha' => round($puso, 4),
                'bera_area_ha' => round($bera, 4),
                'planted_area_ha' => $existing !== null ? (float) $existing->planted_area_ha : 0.0,
                'estimated_production_ton' => $existing !== null ? (float) $existing->estimated_production_ton : 0.0,
                'source' => 'bps_ksa_kecamatan',
                'release_status' => 'sementara',
                'data_version' => $dataVersion,
                'imported_by' => $user?->id,
                'imported_at' => now(),
            ];

            if ($existing !== null) {
                $existing->fill($attrs)->save();
                $result->updated++;
            } else {
                KsaMonthly::create(array_merge([
                    'district_id' => $districtMap[$kecCode],
                    'year' => $year,
                    'month' => $month,
                    'commodity' => 'padi',
                ], $attrs));
                $result->inserted++;
            }
        }
    }

    private function importPenduduk(
        Worksheet $ws,
        string $fileName,
        string $sha,
        bool $dryRun,
        ?User $user,
        ImportResult $result,
    ): void {
        $highestRow = $ws->getHighestRow();
        $highestCol = Coordinate::columnIndexFromString($ws->getHighestColumn());

        // Baris 2 berisi YYYYMM (mis. 202401..202712)
        /** @var array<int, array{tahun: int, periode_jenis: string, periode: int, is_potensi: bool}> $periodCols */
        $periodCols = [];
        for ($c = 3; $c <= $highestCol; $c++) {
            $parsed = SpreadsheetHelper::parsePeriodHeader($ws->getCell([$c, 2])->getValue());
            if ($parsed !== null) {
                $periodCols[$c] = $parsed;
            }
        }

        for ($r = 4; $r <= $highestRow; $r++) {
            $rawKode = SpreadsheetHelper::stringValue($ws->getCell([1, $r]));
            $kabCode = BpsRegionCode::normalizeKab($rawKode);
            if ($kabCode === null || ! BpsRegionCode::isEastJavaKab($kabCode)) {
                continue;
            }
            $nama = BpsRegionCode::cleanName(SpreadsheetHelper::stringValue($ws->getCell([2, $r]))) ?: $kabCode;

            foreach ($periodCols as $c => $p) {
                $val = SpreadsheetHelper::numericValue($ws->getCell([$c, $r]));
                if ($val === null || $val <= 0) {
                    continue;
                }
                $result->rowsTotal++;
                $payload = [
                    'wilayah_level' => 'kab',
                    'wilayah_kode' => $kabCode,
                    'wilayah_nama' => $nama,
                    'indikator' => 'penduduk_jiwa',
                    'komoditas' => 'non_komoditas',
                    'tahun' => $p['tahun'],
                    'periode_jenis' => 'bulan',
                    'periode' => $p['periode'],
                    'nilai' => round($val, 4),
                    'satuan' => 'jiwa',
                    'status_rilis' => BpsRegionalStat::STATUS_ATAP,
                    'data_version' => 'SP2020',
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

    /**
     * Impor rata-rata konsumsi beras per kapita per tahun (kg/kapita/tahun) Provinsi Jawa Timur (35).
     * Sumber: sheet Konsumsi 2023/2024 (kolom C7 = Total Konsumsi per Kapita per Tahun (Kg) = RT + Luar RT).
     * Bila cached value C7 tidak tersedia, fallback ke penjumlahan kolom C10 (RT tahunan) + C12 (Luar RT tahunan).
     */
    private function importKonsumsi(
        Worksheet $ws,
        int $year,
        string $fileName,
        string $sha,
        bool $dryRun,
        ?User $user,
        ImportResult $result,
    ): void {
        $highestRow = $ws->getHighestRow();
        for ($r = 7; $r <= $highestRow; $r++) {
            $kode = SpreadsheetHelper::stringValue($ws->getCell([1, $r]));
            $prov = BpsRegionCode::normalizeProv($kode);
            if ($prov !== '35') {
                continue;
            }

            // C7 = Total Konsumsi per Kapita per Tahun (Kg); fallback C10 + C12 (RT + Luar RT tahunan)
            $totalKgTahun = SpreadsheetHelper::numericValue($ws->getCell([7, $r]));
            if ($totalKgTahun === null || $totalKgTahun <= 0) {
                $rt = SpreadsheetHelper::numericValue($ws->getCell([10, $r]));
                $luarRt = SpreadsheetHelper::numericValue($ws->getCell([12, $r]));
                if ($rt !== null && $luarRt !== null) {
                    $totalKgTahun = $rt + $luarRt;
                }
            }

            if ($totalKgTahun === null || $totalKgTahun <= 0) {
                continue;
            }

            $result->rowsTotal++;
            $payload = [
                'wilayah_level' => 'prov',
                'wilayah_kode' => '35',
                'wilayah_nama' => 'Jawa Timur',
                'indikator' => 'konsumsi_beras_kg_kapita_tahun',
                'komoditas' => 'padi',
                'tahun' => $year,
                'periode_jenis' => 'tahun',
                'periode' => 0,
                'nilai' => round($totalKgTahun, 4),
                'satuan' => 'kg/kapita/tahun',
                'status_rilis' => BpsRegionalStat::STATUS_ATAP,
                'data_version' => 'KONSUMSI '.$year,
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
            break;
        }
    }
}
