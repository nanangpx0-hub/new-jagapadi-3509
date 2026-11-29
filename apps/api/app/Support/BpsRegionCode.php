<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Helper normalisasi kode wilayah BPS (Provinsi, Kabupaten/Kota, Kecamatan)
 * tanpa pernah mengubah atau memalsukan kode wilayah BPS.
 */
final class BpsRegionCode
{
    /** 38 kode kabupaten/kota resmi Provinsi Jawa Timur (BPS). */
    public const EAST_JAVA_KAB_CODES = [
        '3501', '3502', '3503', '3504', '3505', '3506', '3507', '3508', '3509', '3510',
        '3511', '3512', '3513', '3514', '3515', '3516', '3517', '3518', '3519', '3520',
        '3521', '3522', '3523', '3524', '3525', '3526', '3527', '3528', '3529',
        '3571', '3572', '3573', '3574', '3575', '3576', '3577', '3578', '3579',
    ];

    /** Peringkat presedensi status rilis: ATAP > ASEM > Sementara > Potensi. */
    public const STATUS_PRECEDENCE = [
        'potensi' => 1,
        'sementara' => 2,
        'asem' => 3,
        'atap' => 4,
    ];

    /**
     * Normalisasi berbagai format kode kabupaten/kota menjadi 4 digit BPS (mis. 3509).
     * Menerima: "3509", "[3509] JEMBER", "35|09", "35.09", atau "09" dengan $provCode="35".
     * Mengembalikan null jika bukan kode kabupaten 4 digit valid (atau jika kode provinsi 3500).
     */
    public static function normalizeKab(mixed $raw, mixed $provCode = null): ?string
    {
        if ($raw === null) {
            return null;
        }
        $text = trim((string) $raw);
        if ($text === '') {
            return null;
        }

        // Format "[3509] Jember"
        if (preg_match('/\[(\d{4})\]/', $text, $m) === 1) {
            $code = $m[1];

            return str_ends_with($code, '00') ? null : $code;
        }

        // Format "35|09" atau "35.09" atau "35 09"
        if (preg_match('/^(\d{2})[\|\.\-\s]+(\d{1,2})\b/', $text, $m) === 1) {
            $kab = str_pad($m[2], 2, '0', STR_PAD_LEFT);

            return $kab === '00' ? null : $m[1].$kab;
        }

        // Ambil digit murni di awal string atau keseluruhan
        $digits = preg_replace('/\D+/', '', $text) ?? '';
        if (strlen($digits) === 4) {
            return str_ends_with($digits, '00') ? null : $digits;
        }

        // Format 1-2 digit (mis. "09" atau "9") dengan kode provinsi pendamping
        if ((strlen($digits) === 1 || strlen($digits) === 2) && $provCode !== null) {
            $provDigits = preg_replace('/\D+/', '', trim((string) $provCode)) ?? '';
            if (strlen($provDigits) === 2) {
                $kab = str_pad($digits, 2, '0', STR_PAD_LEFT);

                return $kab === '00' ? null : $provDigits.$kab;
            }
        }

        return null;
    }

    /**
     * Normalisasi kode kecamatan BPS menjadi 7 digit (mis. 3509010).
     * Menerima: "3509010", "3509.010", atau "010" dengan $kabCode="3509".
     */
    public static function normalizeKec(mixed $raw, ?string $kabCode = null): ?string
    {
        if ($raw === null) {
            return null;
        }
        $text = trim((string) $raw);
        if ($text === '') {
            return null;
        }

        if (preg_match('/\[(\d{7})\]/', $text, $m) === 1) {
            return $m[1];
        }

        $digits = preg_replace('/\D+/', '', $text) ?? '';
        if (strlen($digits) === 7) {
            return $digits;
        }

        if (strlen($digits) >= 1 && strlen($digits) <= 3 && $kabCode !== null) {
            $kab = self::normalizeKab($kabCode);
            if ($kab !== null) {
                return $kab.str_pad($digits, 3, '0', STR_PAD_LEFT);
            }
        }

        return null;
    }

    /**
     * Normalisasi kode desa/kelurahan BPS menjadi 10 digit (mis. 3509010001).
     * Menerima: "3509010001", "[3509010001] PASEBAN", "35.09.010.001", atau "001" dengan $defaultKec="3509010".
     */
    public static function normalizeDesa(string $raw, ?string $defaultKec = null): ?string
    {
        $text = trim($raw);
        if ($text === '') {
            return null;
        }

        if (preg_match('/\[(\d{10})\]/', $text, $m) === 1) {
            return $m[1];
        }

        if (preg_match('/^(\d{10})\b/', $text, $m) === 1) {
            return $m[1];
        }

        if (preg_match('/^(\d{2})[\|\.\-\s]+(\d{2})[\|\.\-\s]+(\d{3})[\|\.\-\s]+(\d{3})\b/', $text, $m) === 1) {
            return $m[1].$m[2].$m[3].$m[4];
        }

        $digits = preg_replace('/\D+/', '', $text) ?? '';
        if (strlen($digits) === 10) {
            return $digits;
        }

        if (strlen($digits) >= 1 && strlen($digits) <= 3 && $defaultKec !== null) {
            $kec = self::normalizeKec($defaultKec);
            if ($kec !== null) {
                return $kec.str_pad($digits, 3, '0', STR_PAD_LEFT);
            }
        }

        return null;
    }

    /**
     * Normalisasi kode provinsi menjadi 2 digit ("35") apabila input adalah "35" atau "3500" atau "[3500] Jawa Timur".
     */
    public static function normalizeProv(mixed $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $text = trim((string) $raw);
        if ($text === '') {
            return null;
        }
        if (preg_match('/\[(\d{2})00\]/', $text, $m) === 1) {
            return $m[1];
        }
        $digits = preg_replace('/\D+/', '', $text) ?? '';
        if (strlen($digits) === 2) {
            return $digits;
        }
        if (strlen($digits) === 4 && str_ends_with($digits, '00')) {
            return substr($digits, 0, 2);
        }

        return null;
    }

    /** Bersihkan prefiks kode wilayah "[3509] Jember" -> "Jember". */
    public static function cleanName(?string $raw): string
    {
        $text = trim((string) $raw);
        $text = (string) preg_replace('/^\[\d+\]\s*/', '', $text);
        $text = (string) preg_replace('/^\d{2,10}\s*[\|\-]\s*/', '', $text);

        return trim((string) preg_replace('/\s+/', ' ', $text));
    }

    public static function isEastJavaKab(string $kabCode): bool
    {
        return in_array($kabCode, self::EAST_JAVA_KAB_CODES, true);
    }

    public static function statusRank(string $status): int
    {
        return self::STATUS_PRECEDENCE[strtolower(trim($status))] ?? 0;
    }

    /**
     * Tentukan apakah nilai baru boleh menimpa nilai lama berdasarkan presedensi status
     * (atap > asem > sementara > potensi) dan vintage versi data untuk status sama.
     */
    public static function shouldOverwrite(
        string $existingStatus,
        string $existingVersion,
        string $incomingStatus,
        string $incomingVersion,
    ): bool {
        $oldRank = self::statusRank($existingStatus);
        $newRank = self::statusRank($incomingStatus);
        if ($newRank > $oldRank) {
            return true;
        }
        if ($newRank < $oldRank) {
            return false;
        }

        // Status sama: bandingkan vintage numerik (YYYY.MM atau YYYY) lintas-importer dulu
        // agar prefiks berbeda (mis. "FASE 2026.09" vs "KSA 2025.12") tidak kalah secara leksikal.
        $incomingVintage = self::extractVintageTuple($incomingVersion);
        $existingVintage = self::extractVintageTuple($existingVersion);
        if ($incomingVintage !== null && $existingVintage !== null && $incomingVintage !== $existingVintage) {
            return $incomingVintage > $existingVintage;
        }

        // Fallback perbandingan alami bila format non-tanggal atau vintage identik
        return strnatcasecmp($incomingVersion, $existingVersion) >= 0;
    }

    /** @return array{0: int, 1: int}|null */
    private static function extractVintageTuple(string $version): ?array
    {
        if (preg_match('/\b(20\d{2})[.\-\/](\d{1,2})\b/', $version, $m)) {
            return [(int) $m[1], (int) $m[2]];
        }
        if (preg_match('/\b(20\d{2})\b/', $version, $m)) {
            return [(int) $m[1], 0];
        }

        return null;
    }
}
