<?php

namespace App\Support;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use InvalidArgumentException;

/**
 * Akses ke kamus nilai sah (config/kamus.php) — satu sumber kebenaran untuk
 * variabel berpilihan pada validasi API, formulir web, dan Buku Pedoman.
 */
final class Kamus
{
    /**
     * Kode-kode sah untuk satu variabel (kunci di config/kamus.php).
     *
     * @return list<string>
     */
    public static function kode(string $variabel): array
    {
        // Kunci variabel memakai titik (mis. `pest_detail.intensity_level`),
        // jadi tidak bisa lewat notasi titik config() secara langsung.
        /** @var array<string, array<string, mixed>> $semua */
        $semua = config('kamus.variabel', []);
        $nilai = $semua[$variabel]['nilai'] ?? null;

        if (! is_array($nilai) || $nilai === []) {
            throw new InvalidArgumentException("Variabel kamus tidak dikenal: {$variabel}");
        }

        return array_map('strval', array_keys($nilai));
    }

    /** Aturan validasi `in:` untuk satu variabel. */
    public static function in(string $variabel): In
    {
        return Rule::in(self::kode($variabel));
    }

    /**
     * Bentuk kamus yang diekspor ke frontend & lampiran pedoman.
     *
     * @return array{versi: string, variabel: array<string, array{label: string, domain: string, kolom: string, status: string, catatan: string|null, nilai: list<array{kode: string, label: string}>}>}
     */
    public static function ekspor(): array
    {
        /** @var array<string, array<string, mixed>> $variabel */
        $variabel = config('kamus.variabel', []);
        $hasil = [];

        foreach ($variabel as $kunci => $def) {
            /** @var array<string, string> $nilai */
            $nilai = $def['nilai'] ?? [];
            $hasil[$kunci] = [
                'label' => (string) ($def['label'] ?? $kunci),
                'domain' => (string) ($def['domain'] ?? 'umum'),
                'kolom' => (string) ($def['kolom'] ?? ''),
                'status' => (string) ($def['status'] ?? 'aktif'),
                'catatan' => isset($def['catatan']) ? (string) $def['catatan'] : null,
                'nilai' => array_map(
                    fn ($kode, $label): array => ['kode' => (string) $kode, 'label' => (string) $label],
                    array_keys($nilai),
                    array_values($nilai),
                ),
            ];
        }

        return [
            'versi' => (string) config('kamus.versi', ''),
            'variabel' => $hasil,
        ];
    }
}
