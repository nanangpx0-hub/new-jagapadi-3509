<?php

declare(strict_types=1);

namespace App\Services\DataStrategis;

use App\Models\BpsRegionalStat;
use App\Models\BpsRelease;
use App\Models\ReferenceImport;
use App\Models\User;
use App\Services\ReferenceImportHistory;
use App\Support\BpsRegionCode;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/**
 * Importer S1: Luas Panen dan Produksi Padi 2018-2025 (Angka Tetap / ATAP).
 *
 * Mengisi:
 * - bps_regional_stats (38 kab/kota Jatim + prov 35 bila ada, status_rilis='atap')
 * - bps_releases turunan khusus Kabupaten Jember (3509) untuk periode SR1/SR2/SR3
 *   (luas_panen_ha, produksi_ton [GKG], produktivitas_ton_ha) agar Evaluasi Akurasi berfungsi.
 */
final class AtapPadiImporter
{
    public const IMPORT_TYPE = 'bps_atap_padi';

    private const SHEET_INDICATOR_MAP = [
        'luas panen' => ['indikator' => 'luas_panen_ha', 'satuan' => 'ha'],
        'prod gabah' => ['indikator' => 'produksi_gkg_ton', 'satuan' => 'ton_gkg'],
        'prod beras' => ['indikator' => 'produksi_beras_ton', 'satuan' => 'ton_beras'],
    ];

    public function __construct(private readonly ReferenceImportHistory $history) {}

    public function import(string $filePath, bool $dryRun = false, bool $force = false, ?User $user = null): ImportResult
    {
        $fileName = basename($filePath);
        $sha = (string) hash_file('sha256', $filePath);
        $result = new ImportResult(self::IMPORT_TYPE, $fileName, $sha);

        if (! $force && ReferenceImport::where('file_sha256', $sha)->where('type', self::IMPORT_TYPE)->exists()) {
            $result->duplicateSkipped = true;
            $result->note = 'Berkas identik sudah pernah diimpor (sha256 sama). Gunakan --force untuk impor ulang.';

            return $result;
        }

        $availableSheets = SpreadsheetHelper::listSheets($filePath);
        $targetSheets = [];
        foreach ($availableSheets as $sheetName) {
            $lower = strtolower(trim($sheetName));
            if (isset(self::SHEET_INDICATOR_MAP[$lower])) {
                $targetSheets[] = $sheetName;
            }
        }
        if ($targetSheets === []) {
            $result->addRejected(0, 'Sheet ATAP (luas panen / prod gabah / prod beras) tidak ditemukan.');

            return $result;
        }

        $spreadsheet = SpreadsheetHelper::loadSheets($filePath, $targetSheets);
        /** @var array<string, array{luas?: float, gkg?: float, status?: string}> $jemberSubrounds */
        $jemberSubrounds = [];
        $maxYear = null;

        try {
            $work = function () use ($spreadsheet, $targetSheets, $fileName, $sha, $dryRun, $user, $result, &$jemberSubrounds, &$maxYear): void {
                foreach ($targetSheets as $sheetName) {
                    $meta = self::SHEET_INDICATOR_MAP[strtolower(trim($sheetName))];
                    $ws = $spreadsheet->getSheetByName($sheetName);
                    if ($ws === null) {
                        continue;
                    }

                    $highestRow = $ws->getHighestRow();
                    $highestCol = Coordinate::columnIndexFromString($ws->getHighestColumn());

                    // Cari baris header (yang memiliki teks "Kab/Kota" atau "Kabupaten")
                    $headerRow = null;
                    $regionCol = null;
                    for ($r = 1; $r <= min(10, $highestRow); $r++) {
                        for ($c = 1; $c <= min(5, $highestCol); $c++) {
                            $txt = strtolower(SpreadsheetHelper::stringValue($ws->getCell([$c, $r])));
                            if (str_contains($txt, 'kab') || str_contains($txt, 'wilayah')) {
                                $headerRow = $r;
                                $regionCol = $c;
                                break 2;
                            }
                        }
                    }

                    if ($headerRow === null || $regionCol === null) {
                        $result->addRejected($sheetName, 'Baris header Kab/Kota tidak ditemukan.');

                        continue;
                    }

                    // Petakan kolom periode dari baris header
                    /** @var array<int, array{tahun: int, periode_jenis: string, periode: int, is_potensi: bool}> $periodCols */
                    $periodCols = [];
                    for ($c = $regionCol + 1; $c <= $highestCol; $c++) {
                        $parsed = SpreadsheetHelper::parsePeriodHeader($ws->getCell([$c, $headerRow])->getValue());
                        if ($parsed !== null) {
                            $periodCols[$c] = $parsed;
                            $maxYear = $maxYear === null ? $parsed['tahun'] : max($maxYear, $parsed['tahun']);
                        }
                    }

                    $dataVersion = 'ATAP '.($maxYear ?? (int) now()->year);

                    for ($r = $headerRow + 1; $r <= $highestRow; $r++) {
                        $rawRegion = SpreadsheetHelper::stringValue($ws->getCell([$regionCol, $r]));
                        if ($rawRegion === '') {
                            continue;
                        }
                        $lowerReg = strtolower($rawRegion);
                        if (str_starts_with($lowerReg, 'catatan') || str_starts_with($lowerReg, 'sumber') || str_starts_with($lowerReg, 'keterangan')) {
                            break;
                        }

                        $kabCode = BpsRegionCode::normalizeKab($rawRegion);
                        $provCode = $kabCode === null ? BpsRegionCode::normalizeProv($rawRegion) : null;
                        if ($kabCode === null && $provCode === null) {
                            // Lewati baris total "Jawa Timur" bila tanpa kode 3500, atau tandai sebagai prov 35
                            if (str_contains($lowerReg, 'jawa timur')) {
                                $provCode = '35';
                            } else {
                                $result->addRejected("{$sheetName}:{$r}", 'Kode wilayah tidak valid: '.mb_substr($rawRegion, 0, 40));

                                continue;
                            }
                        }

                        if ($kabCode !== null && ! BpsRegionCode::isEastJavaKab($kabCode)) {
                            $result->addRejected("{$sheetName}:{$r}", "Kode kabupaten bukan master Jawa Timur: {$kabCode}");

                            continue;
                        }

                        $level = $kabCode !== null ? 'kab' : 'prov';
                        $kode = $kabCode ?? (string) $provCode;
                        $nama = BpsRegionCode::cleanName($rawRegion);
                        if ($nama === '') {
                            $nama = $level === 'prov' ? 'Jawa Timur' : $kode;
                        }

                        foreach ($periodCols as $c => $p) {
                            $val = SpreadsheetHelper::numericValue($ws->getCell([$c, $r]));
                            if ($val === null) {
                                continue;
                            }
                            $result->rowsTotal++;

                            $payload = [
                                'wilayah_level' => $level,
                                'wilayah_kode' => $kode,
                                'wilayah_nama' => $nama,
                                'indikator' => $meta['indikator'],
                                'komoditas' => 'padi',
                                'tahun' => $p['tahun'],
                                'periode_jenis' => $p['periode_jenis'],
                                'periode' => $p['periode'],
                                'nilai' => round($val, 4),
                                'satuan' => $meta['satuan'],
                                'status_rilis' => BpsRegionalStat::STATUS_ATAP,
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

                            // Kumpulkan turunan bps_releases khusus Jember (3509) per subround (SR1..SR3)
                            if ($kode === '3509' && $p['periode_jenis'] === 'subround') {
                                $srKey = $p['tahun'].'-SR'.$p['periode'];
                                $releaseStatus = $p['is_potensi'] ? 'ARAM' : 'ATAP';
                                $prevStatus = $jemberSubrounds[$srKey]['status'] ?? null;
                                if ($prevStatus === null || $this->releaseStatusRank($releaseStatus) >= $this->releaseStatusRank($prevStatus)) {
                                    $jemberSubrounds[$srKey]['status'] = $releaseStatus;
                                }
                                if ($meta['indikator'] === 'luas_panen_ha') {
                                    $jemberSubrounds[$srKey]['luas'] = $val;
                                } elseif ($meta['indikator'] === 'produksi_gkg_ton') {
                                    $jemberSubrounds[$srKey]['gkg'] = $val;
                                }
                            }
                        }
                    }
                }

                // Tulis turunan bps_releases untuk Jember (SR1..SR3) dengan presedensi status (ATAP tidak ditimpa ARAM)
                if (! $dryRun) {
                    foreach ($jemberSubrounds as $srKey => $vals) {
                        [$yearStr, $period] = explode('-', $srKey);
                        $year = (int) $yearStr;
                        $releaseStatus = $vals['status'] ?? 'ATAP';
                        if (isset($vals['luas'])) {
                            $this->upsertBpsRelease('luas_panen_ha', $year, $period, round($vals['luas'], 4), $releaseStatus, $fileName);
                        }
                        if (isset($vals['gkg'])) {
                            $this->upsertBpsRelease('produksi_ton', $year, $period, round($vals['gkg'], 4), $releaseStatus, $fileName);
                        }
                        if (isset($vals['luas'], $vals['gkg']) && $vals['luas'] > 0) {
                            $this->upsertBpsRelease('produktivitas_ton_ha', $year, $period, round($vals['gkg'] / $vals['luas'], 4), $releaseStatus, $fileName);
                        }
                    }

                    $this->history->finish(
                        self::IMPORT_TYPE,
                        $fileName,
                        $sha,
                        $result->rowsTotal,
                        $result->inserted,
                        $result->updated,
                        $result->rejected,
                        $user,
                        $result->rejectedTotal(),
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
     * Tulis/perbarui bps_releases tanpa menurunkan presedensi status (mis. ATAP tidak boleh ditimpa ARAM).
     */
    private function upsertBpsRelease(
        string $indicator,
        int $year,
        string $period,
        float $value,
        string $incomingStatus,
        string $source,
    ): void {
        $existing = BpsRelease::query()
            ->where('indicator', $indicator)
            ->where('commodity', 'padi')
            ->where('year', $year)
            ->where('period', $period)
            ->first();

        if ($existing !== null) {
            if ($this->releaseStatusRank($incomingStatus) < $this->releaseStatusRank((string) $existing->status)) {
                return;
            }

            $existing->update([
                'value' => $value,
                'status' => $incomingStatus,
                'source' => $source,
            ]);

            return;
        }

        BpsRelease::create([
            'indicator' => $indicator,
            'commodity' => 'padi',
            'year' => $year,
            'period' => $period,
            'value' => $value,
            'status' => $incomingStatus,
            'source' => $source,
        ]);
    }

    private function releaseStatusRank(string $status): int
    {
        return match (strtoupper(trim($status))) {
            'POTENSI' => 1,
            'SEMENTARA', 'ARAM', 'ARAM I', 'ARAM II', 'ARAM III' => 2,
            'ASEM' => 3,
            'ATAP' => 4,
            default => BpsRegionCode::statusRank($status),
        };
    }
}
