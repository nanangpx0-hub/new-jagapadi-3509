<?php

declare(strict_types=1);

namespace App\Services\DataStrategis;

use App\Models\BpsFieldPhenomenon;
use App\Models\District;
use App\Models\ReferenceImport;
use App\Models\User;
use App\Services\ReferenceImportHistory;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * Importer S7: Arsip Fenomena KSA & Fenomena Ubinan (Google Form se-Jatim -> filter Jember 3509).
 *
 * PENGAMAN PRIVASI: Kolom Nama PCS, Nomor HP PCS, Nama PMS, Nomor HP PMS TIDAK PERNAH dibaca
 * ataupun ditulis ke DB/log. Baris uji/sampah ditolak dengan alasan generik tanpa menyalin teksnya.
 */
final class FenomenaImporter
{
    public const IMPORT_TYPE = 'fenomena_bps';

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

        $sumber = str_contains(strtolower($fileName), 'ubinan') ? 'ubinan' : 'ksa';

        /** @var array<string, int> $districtByName */
        $districtByName = [];
        foreach (District::get(['id', 'name']) as $d) {
            $districtByName[$this->normName((string) $d->name)] = (int) $d->id;
        }

        $sheets = SpreadsheetHelper::listSheets($filePath);
        $spreadsheet = SpreadsheetHelper::loadSheets($filePath, [$sheets[0]]);

        try {
            $work = function () use ($spreadsheet, $sumber, $fileName, $sha, $districtByName, $dryRun, $user, $result): void {
                $ws = $spreadsheet->getSheet(0);
                $highestRow = $ws->getHighestRow();
                $highestCol = Coordinate::columnIndexFromString($ws->getHighestColumn());

                /** @var array<string, int> $cols */
                $cols = [];
                for ($c = 1; $c <= $highestCol; $c++) {
                    $h = strtolower(trim(SpreadsheetHelper::stringValue($ws->getCell([$c, 1]))));
                    // Abaikan kolom PII sejak pembacaan header!
                    if ($h === '' || str_contains($h, 'nama pcs') || str_contains($h, 'nama pms') || str_contains($h, 'nomor hp') || str_contains($h, 'no hp')) {
                        continue;
                    }
                    $cols[$h] = $c;
                }

                $kabCol = $this->findCol($cols, ['kabupaten/kota', 'kabupaten']);
                if ($kabCol === null) {
                    $result->addRejected(1, 'Kolom Kabupaten/Kota tidak ditemukan.');

                    return;
                }

                $tsCol = $this->findCol($cols, ['timestamp']);
                $kecCol = $this->findCol($cols, ['kecamatan']);
                $desaCol = $this->findCol($cols, ['desa']);
                $segCol = $this->findCol($cols, ['id segmen']);
                $nksCol = $this->findCol($cols, ['nks']);
                $jenisCol = $this->findCol($cols, ['jenis sampel']);
                $komCol = $this->findCol($cols, ['komoditas']);
                $tglCol = $this->findCol($cols, ['tanggal pelaksanaan']);
                $titikCol = $this->findCol($cols, ['fenomena pada titik', 'fenomena pada sampel']);
                $sekitarCol = $this->findCol($cols, ['fenomena di sekitar']);

                for ($r = 2; $r <= $highestRow; $r++) {
                    $kabRaw = SpreadsheetHelper::stringValue($ws->getCell([$kabCol, $r]));
                    if (! str_starts_with($kabRaw, '3509') && ! str_contains(strtolower($kabRaw), 'jember')) {
                        continue;
                    }

                    $result->rowsTotal++;

                    $kecRaw = $kecCol !== null ? SpreadsheetHelper::stringValue($ws->getCell([$kecCol, $r])) : '';
                    $desaRaw = $desaCol !== null ? SpreadsheetHelper::stringValue($ws->getCell([$desaCol, $r])) : '';
                    $idSegmen = $segCol !== null ? trim(SpreadsheetHelper::stringValue($ws->getCell([$segCol, $r]))) : '';
                    $nks = $nksCol !== null ? trim(SpreadsheetHelper::stringValue($ws->getCell([$nksCol, $r]))) : '';
                    $jenisSampel = $jenisCol !== null ? trim(SpreadsheetHelper::stringValue($ws->getCell([$jenisCol, $r]))) : '';
                    $komRaw = $komCol !== null ? trim(SpreadsheetHelper::stringValue($ws->getCell([$komCol, $r]))) : '';
                    $titik = $titikCol !== null ? trim(SpreadsheetHelper::stringValue($ws->getCell([$titikCol, $r]))) : '';
                    $sekitar = $sekitarCol !== null ? trim(SpreadsheetHelper::stringValue($ws->getCell([$sekitarCol, $r]))) : '';

                    $submittedAt = $tsCol !== null ? $this->parseDateTime($ws->getCell([$tsCol, $r])->getValue()) : null;
                    $tglPelaksanaan = $tglCol !== null ? $this->parseDate($ws->getCell([$tglCol, $r])->getValue()) : null;

                    // Validasi heuristik penolakan baris uji / sampah (tanpa menyalin teks ke alasan)
                    $rejectReason = $this->detectTestRow($sumber, $kecRaw, $idSegmen, $titik, $sekitar, $submittedAt);
                    if ($rejectReason !== null) {
                        $result->addRejected($r, $rejectReason);

                        continue;
                    }

                    $districtId = $districtByName[$this->normName($kecRaw)] ?? null;
                    $komoditas = $this->normalizeCommodity($komRaw, $sumber);

                    $rowHash = hash('sha256', implode('|', [
                        $sumber,
                        $submittedAt?->toIso8601String() ?? '',
                        $tglPelaksanaan ?? '',
                        $this->normName($kecRaw),
                        $idSegmen,
                        $nks,
                        $titik,
                        $sekitar,
                    ]));

                    $attrs = [
                        'sumber' => $sumber,
                        'tanggal_pelaksanaan' => $tglPelaksanaan,
                        'submitted_at' => $submittedAt,
                        'district_id' => $districtId,
                        'kecamatan_nama' => $kecRaw !== '' ? mb_substr($kecRaw, 0, 100) : null,
                        'desa_nama' => $desaRaw !== '' ? mb_substr($desaRaw, 0, 100) : null,
                        'id_segmen' => $idSegmen !== '' ? mb_substr($idSegmen, 0, 30) : null,
                        'nks' => $nks !== '' ? mb_substr($nks, 0, 30) : null,
                        'jenis_sampel' => $jenisSampel !== '' ? mb_substr($jenisSampel, 0, 30) : null,
                        'komoditas' => $komoditas,
                        'fenomena_titik' => $titik !== '' ? $titik : null,
                        'fenomena_sekitar' => $sekitar !== '' ? $sekitar : null,
                        'source_file' => $fileName,
                        'source_sha256' => $sha,
                    ];

                    if ($dryRun) {
                        $result->inserted++;

                        continue;
                    }

                    $existing = BpsFieldPhenomenon::where('row_hash', $rowHash)->first();
                    if ($existing !== null) {
                        $existing->fill($attrs)->save();
                        $result->updated++;
                    } else {
                        BpsFieldPhenomenon::create(array_merge(['row_hash' => $rowHash], $attrs));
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

    /**
     * Deteksi baris uji / tidak valid. Alasan dikembalikan generik tanpa menyalin teks asli.
     */
    private function detectTestRow(
        string $sumber,
        string $kec,
        string $idSegmen,
        string $titik,
        string $sekitar,
        ?Carbon $submittedAt,
    ): ?string {
        // Tanggal uji coba form Google Form (2024-08-29)
        if ($submittedAt !== null && $submittedAt->toDateString() === '2024-08-29') {
            return 'Baris uji coba (tanggal 2024-08-29).';
        }

        if (preg_match('/^(.)\1{2,}$/i', trim($kec)) === 1) {
            return 'Nama kecamatan tidak valid (pola uji coba).';
        }

        $combined = trim($titik.' '.$sekitar);
        $lettersOnly = preg_replace('/\s+/', '', $combined) ?? '';
        if ($combined === '' || (mb_strlen($lettersOnly) < 15 && ! str_contains($combined, ' '))) {
            return 'Narasi fenomena kosong atau terlalu pendek (<15 huruf tanpa spasi).';
        }

        if (preg_match('/(.)\1{3,}/i', $combined) === 1 || preg_match('/\b(hshs|bsbs|nxnd|aaaa|bbbb|cccc|dddd|test|tes)\b/i', $combined) === 1) {
            return 'Narasi fenomena terdeteksi sebagai teks uji coba / karakter berulang.';
        }

        if ($sumber === 'ksa' && $idSegmen !== '') {
            $digits = preg_replace('/\D+/', '', $idSegmen) ?? '';
            if (strlen($digits) < 9 || strlen($digits) > 10) {
                return 'ID segmen KSA tidak 9-10 digit.';
            }
        }

        return null;
    }

    /**
     * @param  array<string, int>  $cols
     * @param  list<string>  $needles
     */
    private function findCol(array $cols, array $needles): ?int
    {
        foreach ($needles as $needle) {
            foreach ($cols as $header => $idx) {
                if (str_contains($header, $needle)) {
                    return $idx;
                }
            }
        }

        return null;
    }

    private function normName(string $raw): string
    {
        $s = strtolower(trim($raw));
        $s = (string) preg_replace('/^\d+\s*[\.\-\|]?\s*/', '', $s);
        $s = (string) preg_replace('/^kecamatan\s+/i', '', $s);

        return trim((string) preg_replace('/\s+/', ' ', $s));
    }

    private function normalizeCommodity(string $raw, string $sumber): ?string
    {
        $lower = strtolower(trim($raw));
        if ($lower === '') {
            return $sumber === 'ksa' ? 'padi' : null;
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

        return mb_substr($lower, 0, 50);
    }

    private function parseDateTime(mixed $raw): ?Carbon
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        try {
            if (is_numeric($raw) && (float) $raw > 30000) {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $raw));
            }

            return Carbon::parse((string) $raw);
        } catch (Throwable) {
            return null;
        }
    }

    private function parseDate(mixed $raw): ?string
    {
        return $this->parseDateTime($raw)?->toDateString();
    }
}
