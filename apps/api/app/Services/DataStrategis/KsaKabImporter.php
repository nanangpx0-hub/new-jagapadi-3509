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
 * Importer S2: KSA Padi Bulanan Jatim level Kab/Kota (<yyyy>.<mm> KSA Jatim.xlsx).
 *
 * Membaca header bertingkat per blok di baris 1 (Luas Panen / Produksi Padi / Produksi Beras)
 * dan label bulan di baris 2. Kolom bertanda '*' disimpan dengan status_rilis='potensi',
 * sedangkan lainnya 'sementara'. Aturan presedensi mencegah menimpa ATAP atau vintage lebih baru.
 */
final class KsaKabImporter
{
    public const IMPORT_TYPE = 'bps_ksa_kab';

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

        $sheets = SpreadsheetHelper::listSheets($filePath);
        $targetSheet = null;
        foreach ($sheets as $s) {
            if (strtolower(trim($s)) === 'level kabkot') {
                $targetSheet = $s;
                break;
            }
        }
        // Fallback: sheet dengan nama mengandung "ksa" (mis. "KSA Jatim Feb 23") atau "Sheet1"
        if ($targetSheet === null) {
            foreach ($sheets as $s) {
                $ls = strtolower(trim($s));
                if (str_contains($ls, 'ksa') || str_contains($ls, 'kab') || $ls === 'sheet1') {
                    $targetSheet = $s;
                    break;
                }
            }
        }

        if ($targetSheet === null) {
            $result->addRejected(0, 'Sheet "Level KABKOT" tidak ditemukan pada berkas KSA bulanan.');

            return $result;
        }

        $vintage = $this->extractVintage($fileName);
        $spreadsheet = SpreadsheetHelper::loadSheets($filePath, [$targetSheet]);

        try {
            $work = function () use ($spreadsheet, $targetSheet, $fileName, $sha, $vintage, $dryRun, $user, $result): void {
                $ws = $spreadsheet->getSheetByName($targetSheet);
                if ($ws === null) {
                    return;
                }

                $highestRow = $ws->getHighestRow();
                $highestCol = Coordinate::columnIndexFromString($ws->getHighestColumn());

                // Temukan baris header blok (baris yang memuat "Kode Kab" atau "Kode Kabupaten")
                $blockRow = null;
                $kabCol = null;
                $namaCol = null;
                $provCol = null;

                for ($r = 1; $r <= min(8, $highestRow); $r++) {
                    for ($c = 1; $c <= min(8, $highestCol); $c++) {
                        $txt = strtolower((string) preg_replace('/\s+/', ' ', SpreadsheetHelper::stringValue($ws->getCell([$c, $r]))));
                        if (str_contains($txt, 'kode prov')) {
                            $provCol = $c;
                        } elseif (str_contains($txt, 'kode kab')) {
                            $blockRow = $r;
                            $kabCol = $c;
                        } elseif (str_contains($txt, 'nama kab')) {
                            $namaCol = $c;
                        }
                    }
                    if ($blockRow !== null) {
                        break;
                    }
                }

                if ($blockRow === null || $kabCol === null) {
                    $result->addRejected($targetSheet, 'Header "Kode Kab" tidak ditemukan pada sheet.');

                    return;
                }

                $periodRow = $blockRow + 1;

                // Petakan blok indikator dari baris $blockRow (carry-forward untuk sel merged)
                /** @var array<int, array{indikator: string, satuan: string, tahun: int, periode_jenis: string, periode: int, is_potensi: bool}> $colMeta */
                $colMeta = [];
                $currentBlock = null;
                for ($c = 1; $c <= $highestCol; $c++) {
                    $bText = strtolower((string) preg_replace('/\s+/', ' ', SpreadsheetHelper::stringValue($ws->getCell([$c, $blockRow]))));
                    if ($bText !== '') {
                        if (str_contains($bText, 'luas panen')) {
                            $currentBlock = ['indikator' => 'luas_panen_ha', 'satuan' => 'ha'];
                        } elseif (str_contains($bText, 'produksi beras') || str_contains($bText, 'prod beras') || str_contains($bText, 'beras')) {
                            $currentBlock = ['indikator' => 'produksi_beras_ton', 'satuan' => 'ton_beras'];
                        } elseif (str_contains($bText, 'produksi padi') || str_contains($bText, 'gabah') || str_contains($bText, 'gkg')) {
                            $currentBlock = ['indikator' => 'produksi_gkg_ton', 'satuan' => 'ton_gkg'];
                        } elseif (str_contains($bText, 'produktivitas') || str_contains($bText, 'provitas')) {
                            $currentBlock = ['indikator' => 'provitas_ku_ha', 'satuan' => 'ku/ha_gkg'];
                        }
                    }

                    if ($currentBlock === null) {
                        continue;
                    }

                    $parsed = SpreadsheetHelper::parsePeriodHeader($ws->getCell([$c, $periodRow])->getValue());
                    if ($parsed !== null) {
                        $colMeta[$c] = array_merge($currentBlock, $parsed);
                    }
                }

                if ($colMeta === []) {
                    $result->addRejected($targetSheet, 'Tidak ada kolom periode valid yang dikenali di baris header.');

                    return;
                }

                for ($r = $periodRow + 1; $r <= $highestRow; $r++) {
                    $rawKab = SpreadsheetHelper::stringValue($ws->getCell([$kabCol, $r]));
                    $rawProv = $provCol !== null ? SpreadsheetHelper::stringValue($ws->getCell([$provCol, $r])) : '35';
                    $rawNama = $namaCol !== null ? SpreadsheetHelper::stringValue($ws->getCell([$namaCol, $r])) : $rawKab;

                    if ($rawKab === '' && $rawNama === '') {
                        continue;
                    }
                    $lowerNama = strtolower($rawNama);
                    if (str_contains($lowerNama, 'jumlah') || str_contains($lowerNama, 'total') || str_starts_with($lowerNama, 'sumber')) {
                        continue;
                    }

                    $kabCode = BpsRegionCode::normalizeKab($rawKab, $rawProv ?: '35');
                    if ($kabCode === null) {
                        // Lewati baris provinsi/catatan non-kabupaten
                        if (str_contains($lowerNama, 'jawa timur') || $rawKab === '3500' || $rawKab === '35') {
                            continue;
                        }
                        $result->addRejected("{$targetSheet}:{$r}", "Kode kabupaten tidak valid: {$rawKab}");

                        continue;
                    }
                    if (! BpsRegionCode::isEastJavaKab($kabCode)) {
                        $result->addRejected("{$targetSheet}:{$r}", "Kode kabupaten di luar Jawa Timur: {$kabCode}");

                        continue;
                    }

                    $nama = BpsRegionCode::cleanName($rawNama) ?: $kabCode;

                    foreach ($colMeta as $c => $m) {
                        $val = SpreadsheetHelper::numericValue($ws->getCell([$c, $r]));
                        if ($val === null) {
                            continue;
                        }
                        $result->rowsTotal++;

                        $status = $m['is_potensi']
                            ? BpsRegionalStat::STATUS_POTENSI
                            : BpsRegionalStat::STATUS_SEMENTARA;

                        $payload = [
                            'wilayah_level' => 'kab',
                            'wilayah_kode' => $kabCode,
                            'wilayah_nama' => $nama,
                            'indikator' => $m['indikator'],
                            'komoditas' => 'padi',
                            'tahun' => $m['tahun'],
                            'periode_jenis' => $m['periode_jenis'],
                            'periode' => $m['periode'],
                            'nilai' => round($val, 4),
                            'satuan' => $m['satuan'],
                            'status_rilis' => $status,
                            'data_version' => $vintage,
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

    private function extractVintage(string $fileName): string
    {
        if (preg_match('/(20\d{2})[\.\-_](\d{2})/', $fileName, $m) === 1) {
            return 'KSA '.$m[1].'.'.$m[2];
        }

        return 'KSA '.substr($fileName, 0, 30);
    }
}
