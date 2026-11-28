<?php

declare(strict_types=1);

namespace App\Services\DataStrategis;

use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Throwable;

/**
 * Helper pembaca spreadsheet hemat memori dan parser label periode/angka BPS.
 */
final class SpreadsheetHelper
{
    /** Peta nama bulan Indonesia/Inggris (singkatan & penuh) -> nomor bulan 1..12. */
    private const MONTH_MAP = [
        'jan' => 1, 'januari' => 1, 'january' => 1,
        'feb' => 2, 'februari' => 2, 'february' => 2, 'peb' => 2,
        'mar' => 3, 'maret' => 3, 'march' => 3,
        'apr' => 4, 'april' => 4,
        'mei' => 5, 'may' => 5,
        'jun' => 6, 'juni' => 6, 'june' => 6,
        'jul' => 7, 'juli' => 7, 'july' => 7,
        'ags' => 8, 'agu' => 8, 'agus' => 8, 'agst' => 8, 'agustus' => 8, 'aug' => 8, 'august' => 8,
        'sep' => 9, 'sept' => 9, 'september' => 9,
        'okt' => 10, 'oktober' => 10, 'oct' => 10, 'october' => 10,
        'nov' => 11, 'nop' => 11, 'november' => 11, 'nopember' => 11,
        'des' => 12, 'desember' => 12, 'dec' => 12, 'december' => 12,
    ];

    /**
     * Muat spreadsheet dalam mode read-only & hanya sheet tertentu untuk hemat memori.
     *
     * @param  list<string>|null  $sheets
     */
    public static function loadSheets(string $path, ?array $sheets = null): Spreadsheet
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        if ($sheets !== null && $sheets !== []) {
            $reader->setLoadSheetsOnly($sheets);
        }

        return $reader->load($path);
    }

    /** @return list<string> */
    public static function listSheets(string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        if (method_exists($reader, 'listWorksheetNames')) {
            /** @var list<string> $names */
            $names = array_values($reader->listWorksheetNames($path));

            return $names;
        }

        return [];
    }

    /**
     * Baca angka dari sel dengan aman (menangani formula cached value & format angka).
     * Mengembalikan null untuk sel kosong, tanda '-', atau error Excel (#N/A, #REF!, dll).
     */
    public static function numericValue(Cell $cell): ?float
    {
        $raw = $cell->getValue();
        if ($raw === null || $raw === '') {
            return null;
        }
        if (is_int($raw) || is_float($raw)) {
            return (float) $raw;
        }

        $str = trim((string) $raw);
        if ($str === '' || $str === '-' || $str === '—' || str_starts_with($str, '#')) {
            return null;
        }

        if (str_starts_with($str, '=')) {
            $cached = $cell->getOldCalculatedValue();
            if (is_numeric($cached)) {
                return (float) $cached;
            }
            try {
                $calc = $cell->getCalculatedValue();
                if (is_numeric($calc)) {
                    return (float) $calc;
                }
            } catch (Throwable) {
                return null;
            }

            return null;
        }

        // Bersihkan spasi; bila format "1.234,56" ubah ke float standar
        $clean = str_replace(' ', '', $str);
        if (preg_match('/^-?\d{1,3}(\.\d{3})+,\d+$/', $clean) === 1) {
            $clean = str_replace(['.', ','], ['', '.'], $clean);
        } elseif (preg_match('/^-?\d+,\d+$/', $clean) === 1) {
            $clean = str_replace(',', '.', $clean);
        } else {
            $clean = str_replace(',', '', $clean);
        }

        return is_numeric($clean) ? (float) $clean : null;
    }

    public static function stringValue(Cell $cell): string
    {
        $raw = $cell->getValue();
        if ($raw === null) {
            return '';
        }
        $str = trim((string) $raw);
        if (str_starts_with($str, '=')) {
            $cached = $cell->getOldCalculatedValue();
            if ($cached !== null && ! is_array($cached)) {
                return trim((string) $cached);
            }
        }

        return $str;
    }

    /**
     * Parse label kolom periode BPS (S1/S2/S3):
     * - "Jan 18", "Juni 18", "Agus 18", "Jan-25", "Sep-26*" -> bulan
     * - "Jan-Apr 18", "Mei-Ags 18", "Sep-Des 18" -> subround (1/2/3)
     * - "Jan-Des 18", "Jan-Des 2025", "2024" -> tahun (periode=0)
     * - Excel serial date (44927 -> 2023-01-01) -> bulan
     *
     * @return array{tahun: int, periode_jenis: string, periode: int, is_potensi: bool}|null
     */
    public static function parsePeriodHeader(mixed $raw): ?array
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        // Excel serial date (angka 35000..60000 = tahun ~1995..2064)
        if (is_numeric($raw)) {
            $num = (float) $raw;
            if ($num >= 35000 && $num <= 60000) {
                try {
                    $dt = ExcelDate::excelToDateTimeObject($num);

                    return [
                        'tahun' => (int) $dt->format('Y'),
                        'periode_jenis' => 'bulan',
                        'periode' => (int) $dt->format('n'),
                        'is_potensi' => false,
                    ];
                } catch (Throwable) {
                    return null;
                }
            }
            // Format YYYYMM (mis. 202401)
            $intStr = (string) (int) $num;
            if ((float) (int) $num === $num && preg_match('/^(20\d{2})(0[1-9]|1[0-2])$/', $intStr, $m) === 1) {
                return [
                    'tahun' => (int) $m[1],
                    'periode_jenis' => 'bulan',
                    'periode' => (int) $m[2],
                    'is_potensi' => false,
                ];
            }
            // Format tahun 4 digit (mis. 2024 atau "2024")
            if ((float) (int) $num === $num && preg_match('/^(?:19|20)\d{2}$/', $intStr) === 1) {
                return [
                    'tahun' => (int) $intStr,
                    'periode_jenis' => 'tahun',
                    'periode' => 0,
                    'is_potensi' => false,
                ];
            }

            return null;
        }

        $text = trim(preg_replace('/\s+/', ' ', (string) $raw) ?? '');
        if ($text === '') {
            return null;
        }

        $isPotensi = str_contains($text, '*');
        $clean = trim(str_replace('*', '', $text));
        $lower = strtolower($clean);

        // Rentang subround / tahunan: "Jan-Apr 18", "Mei-Ags 2024", "Sep-Des 25", "Jan-Des 2025"
        if (preg_match('/^([a-z]+)\s*[-–]\s*([a-z]+)\s*[-–\s]+(\d{2,4})$/i', $lower, $m) === 1) {
            $m1 = self::MONTH_MAP[$m[1]] ?? null;
            $m2 = self::MONTH_MAP[$m[2]] ?? null;
            $year = self::expandYear($m[3]);
            if ($m1 === 1 && $m2 === 4) {
                return ['tahun' => $year, 'periode_jenis' => 'subround', 'periode' => 1, 'is_potensi' => $isPotensi];
            }
            if ($m1 === 5 && $m2 === 8) {
                return ['tahun' => $year, 'periode_jenis' => 'subround', 'periode' => 2, 'is_potensi' => $isPotensi];
            }
            if ($m1 === 9 && $m2 === 12) {
                return ['tahun' => $year, 'periode_jenis' => 'subround', 'periode' => 3, 'is_potensi' => $isPotensi];
            }
            if ($m1 === 1 && $m2 === 12) {
                return ['tahun' => $year, 'periode_jenis' => 'tahun', 'periode' => 0, 'is_potensi' => $isPotensi];
            }

            return null;
        }

        // Bulanan: "Jan 18", "Juni 18", "Jan-25", "Ags-26", "Sep 2026"
        if (preg_match('/^([a-z]+)[\s\-]+(\d{2,4})$/i', $lower, $m) === 1) {
            $month = self::MONTH_MAP[$m[1]] ?? null;
            if ($month !== null) {
                return [
                    'tahun' => self::expandYear($m[2]),
                    'periode_jenis' => 'bulan',
                    'periode' => $month,
                    'is_potensi' => $isPotensi,
                ];
            }
        }

        // Format ISO YYYY-MM-DD
        if (preg_match('/^(20\d{2})-(\d{2})(?:-\d{2})?$/', $clean, $m) === 1) {
            return [
                'tahun' => (int) $m[1],
                'periode_jenis' => 'bulan',
                'periode' => (int) $m[2],
                'is_potensi' => $isPotensi,
            ];
        }

        // Format tahun 4 digit (mis. "2024*")
        if (preg_match('/^(?:19|20)\d{2}$/', $clean) === 1) {
            return [
                'tahun' => (int) $clean,
                'periode_jenis' => 'tahun',
                'periode' => 0,
                'is_potensi' => $isPotensi,
            ];
        }

        return null;
    }

    public static function expandYear(string $rawYear): int
    {
        $y = (int) $rawYear;

        return $y < 100 ? 2000 + $y : $y;
    }

    public static function parseMonthNumber(string $raw): ?int
    {
        $lower = strtolower(trim($raw));
        if (preg_match('/^(\d{1,2})\b/', $lower, $m) === 1) {
            $n = (int) $m[1];

            return ($n >= 1 && $n <= 12) ? $n : null;
        }
        foreach (self::MONTH_MAP as $name => $num) {
            if (str_contains($lower, $name)) {
                return $num;
            }
        }

        return null;
    }
}
