<?php

declare(strict_types=1);

namespace App\Services\DataStrategis;

use App\Models\District;
use App\Models\ReferenceImport;
use App\Models\UbinanSample;
use App\Models\User;
use App\Services\ReferenceImportHistory;
use App\Support\BpsRegionCode;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/**
 * Importer S6: Data mikro Survei Ubinan Kabupaten Jember (raw_ubinan_sr {1,2,3} 2025.xlsx).
 *
 * PENGAMAN PRIVASI: kolom identitas petugas/responden (r111, r112, r113, url, r501a, r501b,
 * r502a, r502b) serta kolom berisi URL FASIH atau nomor HP TIDAK PERNAH disimpan ke DB/log.
 */
final class UbinanImporter
{
    public const IMPORT_TYPE = 'ubinan_bps';

    /** Kolom identitas petugas/responden/URL yang WAJIB dibuang. */
    private const FORBIDDEN_PII_COLUMNS = [
        'r111', 'r112', 'r113', 'url',
        'r501a', 'r501b', 'r502a', 'r502b',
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

        /** @var array<string, int> $districtMap */
        $districtMap = District::pluck('id', 'code')->all();
        $spreadsheet = SpreadsheetHelper::loadSheets($filePath, null);

        try {
            $work = function () use ($spreadsheet, $fileName, $sha, $districtMap, $dryRun, $user, $result): void {
                $ws = $spreadsheet->getSheet(0);
                $highestRow = $ws->getHighestRow();
                $highestCol = Coordinate::columnIndexFromString($ws->getHighestColumn());

                /** @var array<string, int> $cols */
                $cols = [];
                /** @var array<int, string> $colNames */
                $colNames = [];
                for ($c = 1; $c <= $highestCol; $c++) {
                    $h = strtolower(trim(SpreadsheetHelper::stringValue($ws->getCell([$c, 1]))));
                    if ($h !== '') {
                        $cols[$h] = $c;
                        $colNames[$c] = $h;
                    }
                }

                if (! isset($cols['subround'], $cols['kec'], $cols['komoditas'])) {
                    $result->addRejected(1, 'Header wajib (subround, kec, komoditas) tidak ditemukan.');

                    return;
                }

                // Deteksi tahun dari nama file sebagai fallback bila kolom tahun kosong
                $fallbackYear = 2025;
                if (preg_match('/(20\d{2})/', $fileName, $ym) === 1) {
                    $fallbackYear = (int) $ym[1];
                }

                for ($r = 2; $r <= $highestRow; $r++) {
                    $prov = isset($cols['prov']) ? SpreadsheetHelper::stringValue($ws->getCell([$cols['prov'], $r])) : '35';
                    $kabRaw = isset($cols['kab']) ? SpreadsheetHelper::stringValue($ws->getCell([$cols['kab'], $r])) : '09';
                    $kab = BpsRegionCode::normalizeKab($kabRaw, $prov ?: '35');
                    if ($kab !== '3509') {
                        continue;
                    }

                    $kecRaw = SpreadsheetHelper::stringValue($ws->getCell([$cols['kec'], $r]));
                    $kecCode = BpsRegionCode::normalizeKec($kecRaw, '3509');
                    if ($kecCode === null || ! isset($districtMap[$kecCode])) {
                        $result->addRejected($r, 'Kode kecamatan tidak cocok dengan master districts: '.$kecRaw);

                        continue;
                    }

                    $subround = (int) (SpreadsheetHelper::numericValue($ws->getCell([$cols['subround'], $r])) ?? 0);
                    if ($subround < 1 || $subround > 3) {
                        $result->addRejected($r, 'Subround tidak valid.');

                        continue;
                    }

                    $tahun = isset($cols['tahun'])
                        ? (int) (SpreadsheetHelper::numericValue($ws->getCell([$cols['tahun'], $r])) ?? $fallbackYear)
                        : $fallbackYear;
                    if ($tahun < 2015 || $tahun > 2100) {
                        $tahun = $fallbackYear;
                    }

                    $komRaw = SpreadsheetHelper::stringValue($ws->getCell([$cols['komoditas'], $r]));
                    $komoditas = $this->normalizeCommodity($komRaw);
                    if ($komoditas === '') {
                        $result->addRejected($r, 'Komoditas kosong.');

                        continue;
                    }

                    $desSeg = isset($cols['des/seg']) ? SpreadsheetHelper::stringValue($ws->getCell([$cols['des/seg'], $r])) : '';
                    $bsSseg = isset($cols['bs/sseg']) ? SpreadsheetHelper::stringValue($ws->getCell([$cols['bs/sseg'], $r])) : '';
                    if ($desSeg === '') {
                        $desSeg = 'ROW-'.$r;
                    }
                    if ($bsSseg === '') {
                        $bsSseg = '-';
                    }

                    $prioritas = isset($cols['prioritas']) ? strtolower(SpreadsheetHelper::stringValue($ws->getCell([$cols['prioritas'], $r]))) : 'utama';
                    $jenisSampel = str_contains($prioritas, 'cadang') ? 'cadangan' : 'utama';

                    $statusDok = isset($cols['status']) ? SpreadsheetHelper::stringValue($ws->getCell([$cols['status'], $r])) : 'OPEN';
                    $upperStatus = strtoupper($statusDok);
                    $isFinal = str_starts_with($upperStatus, 'APPROVED BY') || $upperStatus === 'COMPLETED';

                    $bulanPanen = isset($cols['bulan_panen'])
                        ? SpreadsheetHelper::parseMonthNumber(SpreadsheetHelper::stringValue($ws->getCell([$cols['bulan_panen'], $r])))
                        : null;

                    $lat = $this->validCoord(
                        isset($cols['r304_latitude']) ? SpreadsheetHelper::numericValue($ws->getCell([$cols['r304_latitude'], $r])) : null,
                        isset($cols['lat']) ? SpreadsheetHelper::numericValue($ws->getCell([$cols['lat'], $r])) : null,
                        -12.0,
                        -5.0
                    );
                    $lon = $this->validCoord(
                        isset($cols['r304_longitude']) ? SpreadsheetHelper::numericValue($ws->getCell([$cols['r304_longitude'], $r])) : null,
                        isset($cols['long']) ? SpreadsheetHelper::numericValue($ws->getCell([$cols['long'], $r])) : null,
                        110.0,
                        117.0
                    );

                    // r701 = berat hasil ubinan (kg); r602_label = ukuran plot (default 2,5m x 2,5m = 6,25 m2)
                    $beratKg = isset($cols['r701']) ? SpreadsheetHelper::numericValue($ws->getCell([$cols['r701'], $r])) : null;
                    $plotLabel = isset($cols['r602_label']) ? SpreadsheetHelper::stringValue($ws->getCell([$cols['r602_label'], $r])) : '';
                    $luasM2 = $this->parsePlotAreaM2($plotLabel);

                    $provitasKuHa = null;
                    if ($beratKg !== null && $beratKg > 0 && $luasM2 > 0) {
                        // Rumus ubinan BPS: (berat_kg / luas_m2) * 10000 m2/ha / 100 kg/ku = (berat_kg / luas_m2) * 100 ku/ha
                        $provitasKuHa = round(($beratKg / $luasM2) * 100.0, 4);
                    }

                    // Kumpulkan raw_payload (hanya kolom r* non-PII)
                    $rawPayload = [];
                    foreach ($colNames as $cIdx => $cName) {
                        if (! str_starts_with($cName, 'r')) {
                            continue;
                        }
                        if (in_array($cName, self::FORBIDDEN_PII_COLUMNS, true)) {
                            continue;
                        }
                        $val = SpreadsheetHelper::stringValue($ws->getCell([$cIdx, $r]));
                        if ($val === '') {
                            continue;
                        }
                        // Pengaman ekstra: jangan simpan nilai yang berbentuk URL FASIH atau nomor HP
                        if (str_contains(strtolower($val), 'http://') || str_contains(strtolower($val), 'https://') || preg_match('/^(\+62|62|0)8\d{7,12}$/', $val) === 1) {
                            continue;
                        }
                        $rawPayload[$cName] = $val;
                    }

                    $result->rowsTotal++;

                    $key = [
                        'tahun' => $tahun,
                        'subround' => $subround,
                        'komoditas_kode' => $komoditas,
                        'kode_desa_segmen' => mb_substr($desSeg, 0, 30),
                        'kode_bs_subsegmen' => mb_substr($bsSseg, 0, 30),
                        'jenis_sampel' => $jenisSampel,
                    ];

                    $attrs = [
                        'district_id' => $districtMap[$kecCode],
                        'status_dokumen' => mb_substr($statusDok, 0, 60),
                        'is_final' => $isFinal,
                        'bulan_panen' => $bulanPanen,
                        'lat' => $lat,
                        'lon' => $lon,
                        'berat_plot_kg' => $beratKg !== null ? round($beratKg, 4) : null,
                        'luas_plot_m2' => $luasM2,
                        'provitas_ku_ha' => $provitasKuHa,
                        'raw_payload' => $rawPayload !== [] ? $rawPayload : null,
                        'source_file' => $fileName,
                        'source_sha256' => $sha,
                    ];

                    if ($dryRun) {
                        $result->inserted++;

                        continue;
                    }

                    $existing = UbinanSample::where($key)->first();
                    if ($existing !== null) {
                        // Jika sudah final, jangan ditimpa oleh baris non-final
                        if ($existing->is_final && ! $isFinal) {
                            $result->skipped++;
                        } else {
                            $existing->fill($attrs)->save();
                            $result->updated++;
                        }
                    } else {
                        UbinanSample::create(array_merge($key, $attrs));
                        $result->inserted++;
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

    private function normalizeCommodity(string $raw): string
    {
        $lower = strtolower(trim($raw));
        if (str_contains($lower, 'padi sawah')) {
            return 'padi_sawah';
        }
        if (str_contains($lower, 'padi ladang')) {
            return 'padi_ladang';
        }
        if (str_contains($lower, 'padi')) {
            return 'padi';
        }
        if (str_contains($lower, 'jagung')) {
            return 'jagung';
        }
        if (str_contains($lower, 'kedelai')) {
            return 'kedelai';
        }
        if (str_contains($lower, 'kacang tanah')) {
            return 'kacang_tanah';
        }
        if (str_contains($lower, 'ubi kayu')) {
            return 'ubi_kayu';
        }
        if (str_contains($lower, 'ubi jalar')) {
            return 'ubi_jalar';
        }

        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '_', (string) preg_replace('/^\d+\s*-\s*/', '', $lower)), '_');

        return mb_substr($slug, 0, 50);
    }

    private function parsePlotAreaM2(string $label): float
    {
        $lower = strtolower($label);
        if (str_contains($lower, '2,5') || str_contains($lower, '2.5')) {
            return (float) config('bps.conversion.ubinan_plot_m2', 6.25);
        }
        if (preg_match('/(\d+(?:[.,]\d+)?)\s*m?\s*[x×]\s*(\d+(?:[.,]\d+)?)/', $lower, $m) === 1) {
            $a = (float) str_replace(',', '.', $m[1]);
            $b = (float) str_replace(',', '.', $m[2]);
            if ($a > 0 && $b > 0) {
                return round($a * $b, 2);
            }
        }

        return (float) config('bps.conversion.ubinan_plot_m2', 6.25);
    }

    private function validCoord(?float $primary, ?float $fallback, float $min, float $max): ?float
    {
        foreach ([$primary, $fallback] as $v) {
            if ($v !== null && $v >= $min && $v <= $max) {
                return round($v, 7);
            }
        }

        return null;
    }
}
