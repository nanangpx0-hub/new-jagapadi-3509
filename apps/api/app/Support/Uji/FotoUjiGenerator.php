<?php

declare(strict_types=1);

namespace App\Support\Uji;

use RuntimeException;

/**
 * Pembuat foto ilustrasi uji dengan PHP GD (tanpa mengunduh dari internet).
 *
 * Semua gambar diberi baris keterangan `[UJI-DUMMY] …` di bagian bawah agar
 * mudah dikenali sebagai data uji. RNG bersifat lokal (tanpa menyentuh mt_*
 * global) supaya hasil tetap deterministik mengikuti `$seed`.
 */
final class FotoUjiGenerator
{
    /**
     * Hasilkan berkas gambar sementara sesuai domain.
     *
     * @param  string  $domain  pest|irrigation|fertilizer|harvest|weather|equipment (alias ID juga diterima)
     * @param  string  $format  jpg|jpeg|png|webp
     * @return string Path berkas sementara (tanpa jaminan ekstensi).
     */
    public static function make(
        string $domain,
        int $seed,
        string $format = 'jpg',
        int $width = 1280,
        int $height = 960,
        ?string $caption = null,
    ): string {
        if (! extension_loaded('gd')) {
            throw new RuntimeException('Ekstensi GD tidak aktif.');
        }

        $width = max(64, $width);
        $height = max(64, $height);

        $img = imagecreatetruecolor($width, $height);
        if ($img === false) {
            throw new RuntimeException('Gagal membuat kanvas gambar.');
        }

        $rand = self::rng($seed);
        $domainKey = self::normalizeDomain($domain);

        match ($domainKey) {
            'pest' => self::drawPest($img, $width, $height, $rand, $seed),
            'irrigation' => self::drawIrrigation($img, $width, $height, $rand, $seed),
            'fertilizer' => self::drawFertilizer($img, $width, $height, $rand, $seed),
            'harvest' => self::drawHarvest($img, $width, $height, $rand, $seed),
            'weather' => self::drawWeather($img, $width, $height, $rand, $seed),
            'equipment' => self::drawEquipment($img, $width, $height, $rand, $seed),
            default => self::drawPest($img, $width, $height, $rand, $seed),
        };

        self::drawCaption($img, $width, $height, $caption ?? self::defaultCaption($domainKey, $seed));

        $tmp = tempnam(sys_get_temp_dir(), 'fotouji_');
        if ($tmp === false) {
            imagedestroy($img);
            throw new RuntimeException('Gagal membuat berkas sementara.');
        }

        $ok = match (strtolower($format)) {
            'png' => imagepng($img, $tmp, 6),
            'webp' => imagewebp($img, $tmp, 82),
            default => imagejpeg($img, $tmp, 85),
        };
        imagedestroy($img);

        if ($ok === false) {
            @unlink($tmp);
            throw new RuntimeException('Gagal menyimpan gambar uji ('.$format.').');
        }

        return $tmp;
    }

    private static function normalizeDomain(string $domain): string
    {
        return match (strtolower(trim($domain))) {
            'hama', 'pest', 'opt' => 'pest',
            'irigasi', 'irrigation' => 'irrigation',
            'pupuk', 'fertilizer' => 'fertilizer',
            'panen', 'harvest' => 'harvest',
            'cuaca', 'weather' => 'weather',
            'alsintan', 'equipment' => 'equipment',
            default => 'pest',
        };
    }

    private static function defaultCaption(string $domainKey, int $seed): string
    {
        $label = match ($domainKey) {
            'pest' => 'HAMA',
            'irrigation' => 'IRIGASI',
            'fertilizer' => 'PUPUK',
            'harvest' => 'PANEN',
            'weather' => 'CUACA',
            'equipment' => 'ALSINTAN',
            default => 'LAPORAN',
        };

        return sprintf('[UJI-DUMMY] %s #%d — %s', $label, $seed, date('Y-m-d'));
    }

    /** Generator acak deterministik (LCG) — tidak mengubah status mt_rand global. */
    private static function rng(int $seed): callable
    {
        $state = $seed % 2147483647;
        if ($state <= 0) {
            $state += 2147483646;
        }

        return static function () use (&$state): float {
            $state = ($state * 16807) % 2147483647;

            return $state / 2147483647;
        };
    }

    private static function drawCaption(\GdImage $img, int $width, int $height, string $caption): void
    {
        $barHeight = 34;
        $bar = imagecolorallocate($img, 15, 23, 42);
        imagefilledrectangle($img, 0, $height - $barHeight, $width, $height, $bar);
        $white = imagecolorallocate($img, 255, 255, 255);
        imagestring($img, 5, 10, $height - $barHeight + 9, $caption, $white);
    }

    /** @param callable():float $rand */
    private static function drawPest(\GdImage $img, int $width, int $height, callable $rand, int $seed): void
    {
        $green = imagecolorallocate($img, 46, 125, 50);
        $green2 = imagecolorallocate($img, 102, 168, 60);
        imagefilledrectangle($img, 0, 0, $width, $height, $green);

        // Rumpun padi
        $leaf = imagecolorallocate($img, 139, 195, 74);
        for ($i = 0; $i < 14; $i++) {
            $x = (int) ($rand() * $width);
            $y = (int) ($rand() * ($height - 60));
            $w = 18 + (int) ($rand() * 26);
            $h = 90 + (int) ($rand() * 120);
            imagefilledellipse($img, $x, $y, $w, $h, $leaf);
        }

        // Bercak blas (cokelat) & titik wereng (hitam) sesuai intensitas
        $brown = imagecolorallocate($img, 109, 76, 42);
        $black = imagecolorallocate($img, 20, 20, 20);
        $spots = 6 + ($seed % 22);
        for ($i = 0; $i < $spots; $i++) {
            $x = (int) ($rand() * $width);
            $y = (int) ($rand() * ($height - 60));
            $d = 8 + (int) ($rand() * 22);
            imagefilledellipse($img, $x, $y, $d, $d, $brown);
        }
        $dots = 20 + ($seed % 60);
        for ($i = 0; $i < $dots; $i++) {
            $x = (int) ($rand() * $width);
            $y = (int) ($rand() * ($height - 60));
            imagefilledellipse($img, $x, $y, 5, 5, $black);
        }

        $green2 = $green2; // no-op agar warna tetap terpakai pada variasi
    }

    /** @param callable():float $rand */
    private static function drawIrrigation(\GdImage $img, int $width, int $height, callable $rand, int $seed): void
    {
        $earth = imagecolorallocate($img, 121, 92, 63);
        imagefilledrectangle($img, 0, 0, $width, $height, $earth);

        $variant = $seed % 3;

        // Tanggul atas & bawah
        $bank = imagecolorallocate($img, 96, 70, 45);
        imagefilledrectangle($img, 0, 0, $width, (int) ($height * 0.28), $bank);
        imagefilledrectangle($img, 0, (int) ($height * 0.72), $width, $height, $bank);

        if ($variant === 1) {
            // Kering: dasar saluran cokelat retak
            $dry = imagecolorallocate($img, 150, 118, 82);
            imagefilledrectangle($img, 0, (int) ($height * 0.28), $width, (int) ($height * 0.72), $dry);
            $crack = imagecolorallocate($img, 70, 50, 30);
            for ($i = 0; $i < 12; $i++) {
                $x = (int) ($rand() * $width);
                $y = (int) ($height * 0.3);
                $y2 = (int) ($height * 0.7);
                imageline($img, $x, $y, $x + (int) ($rand() * 60 - 30), $y2, $crack);
            }
        } else {
            // Saluran air biru
            $water = imagecolorallocate($img, 41, 121, 190);
            $waterLight = imagecolorallocate($img, 96, 165, 220);
            imagefilledrectangle($img, 0, (int) ($height * 0.28), $width, (int) ($height * 0.72), $water);
            for ($i = 0; $i < 18; $i++) {
                $y = (int) ($height * 0.3) + (int) ($rand() * ($height * 0.38));
                imageline($img, 0, $y, $width, $y, $waterLight);
            }
            if ($variant === 2) {
                // Rusak: retakan pada tanggul
                $crack = imagecolorallocate($img, 40, 40, 40);
                for ($i = 0; $i < 8; $i++) {
                    $x = (int) ($rand() * $width);
                    imageline($img, $x, (int) ($height * 0.2), $x + (int) ($rand() * 40 - 20), (int) ($height * 0.32), $crack);
                }
            }
        }
    }

    /** @param callable():float $rand */
    private static function drawFertilizer(\GdImage $img, int $width, int $height, callable $rand, int $seed): void
    {
        $bg = imagecolorallocate($img, 222, 226, 214);
        imagefilledrectangle($img, 0, 0, $width, $height, $bg);

        $sackColors = [
            imagecolorallocate($img, 214, 214, 214),
            imagecolorallocate($img, 190, 205, 225),
            imagecolorallocate($img, 225, 205, 175),
        ];
        $types = ['UREA', 'NPK PHONSKA', 'ZA', 'SP-36', 'ORGANIK'];
        $label = $types[$seed % count($types)];
        $outline = imagecolorallocate($img, 60, 60, 60);
        $text = imagecolorallocate($img, 30, 30, 30);

        $rows = 2;
        $cols = 3;
        $sackW = (int) ($width * 0.22);
        $sackH = (int) ($height * 0.28);
        for ($r = 0; $r < $rows; $r++) {
            for ($c = 0; $c < $cols; $c++) {
                $x = (int) (40 + $c * ($sackW + 24) + $rand() * 6);
                $y = (int) ($height * 0.34 + $r * ($sackH + 18));
                $color = $sackColors[($r + $c) % count($sackColors)];
                imagefilledrectangle($img, $x, $y, $x + $sackW, $y + $sackH, $color);
                imagerectangle($img, $x, $y, $x + $sackW, $y + $sackH, $outline);
                imagestring($img, 5, $x + 8, $y + (int) ($sackH / 2) - 8, $label, $text);
            }
        }
    }

    /** @param callable():float $rand */
    private static function drawHarvest(\GdImage $img, int $width, int $height, callable $rand, int $seed): void
    {
        $sky = imagecolorallocate($img, 174, 214, 241);
        $field = imagecolorallocate($img, 224, 187, 62);
        $field2 = imagecolorallocate($img, 205, 162, 40);
        imagefilledrectangle($img, 0, 0, $width, (int) ($height * 0.3), $sky);
        imagefilledrectangle($img, 0, (int) ($height * 0.3), $width, $height, $field);
        for ($i = 0; $i < 10; $i++) {
            $y = (int) ($height * 0.34) + $i * (int) ($height * 0.05);
            imagefilledrectangle($img, 0, $y, $width, $y + 8, $field2);
        }

        // Tumpukan karung gabah
        $sack = imagecolorallocate($img, 245, 232, 190);
        $outline = imagecolorallocate($img, 120, 96, 40);
        $baseY = (int) ($height * 0.62);
        for ($i = 0; $i < 3; $i++) {
            $x = (int) (60 + $i * 120);
            imagefilledellipse($img, $x, $baseY, 110, 90, $sack);
            imageellipse($img, $x, $baseY, 110, 90, $outline);
        }
        $sun = imagecolorallocate($img, 250, 214, 120);
        imagefilledellipse($img, (int) ($width * 0.85), (int) ($height * 0.12), 90, 90, $sun);
    }

    /** @param callable():float $rand */
    private static function drawWeather(\GdImage $img, int $width, int $height, callable $rand, int $seed): void
    {
        $variant = $seed % 3;
        $sky = $variant === 2
            ? imagecolorallocate($img, 226, 199, 140) // kekeringan: langit kuning pucat
            : imagecolorallocate($img, 110, 125, 145); // hujan: langit gelap
        imagefilledrectangle($img, 0, 0, $width, (int) ($height * 0.62), $sky);

        if ($variant === 1) {
            // Banjir: air menutup sawah
            $flood = imagecolorallocate($img, 56, 110, 150);
            $floodLight = imagecolorallocate($img, 96, 150, 190);
            imagefilledrectangle($img, 0, (int) ($height * 0.5), $width, $height, $flood);
            for ($i = 0; $i < 10; $i++) {
                $y = (int) ($height * 0.55) + (int) ($rand() * ($height * 0.4));
                imageline($img, 0, $y, $width, $y, $floodLight);
            }
        } elseif ($variant === 2) {
            // Kekeringan: tanah retak
            $soil = imagecolorallocate($img, 168, 130, 84);
            imagefilledrectangle($img, 0, (int) ($height * 0.62), $width, $height, $soil);
            $crack = imagecolorallocate($img, 90, 66, 40);
            for ($i = 0; $i < 16; $i++) {
                $x = (int) ($rand() * $width);
                imageline($img, $x, (int) ($height * 0.62), $x + (int) ($rand() * 80 - 40), $height, $crack);
            }
        } else {
            // Hujan ringan/lebat: garis miring biru
            $field = imagecolorallocate($img, 74, 138, 74);
            imagefilledrectangle($img, 0, (int) ($height * 0.62), $width, $height, $field);
            $rain = imagecolorallocate($img, 150, 190, 220);
            for ($i = 0; $i < 220; $i++) {
                $x = (int) ($rand() * $width);
                $y = (int) ($rand() * ($height * 0.8));
                imageline($img, $x, $y, $x + 8, $y + 22, $rain);
            }
        }
    }

    /** @param callable():float $rand */
    private static function drawEquipment(\GdImage $img, int $width, int $height, callable $rand, int $seed): void
    {
        $bg = imagecolorallocate($img, 200, 214, 205);
        imagefilledrectangle($img, 0, 0, $width, $height, $bg);

        $body = imagecolorallocate($img, 200, 70, 55);
        $body2 = imagecolorallocate($img, 40, 90, 160);
        $tire = imagecolorallocate($img, 30, 30, 30);
        $hub = imagecolorallocate($img, 170, 170, 170);
        $paint = $seed % 2 === 0 ? $body : $body2;

        // Badan traktor
        $bx = (int) ($width * 0.22);
        $by = (int) ($height * 0.42);
        $bw = (int) ($width * 0.5);
        $bh = (int) ($height * 0.24);
        imagefilledrectangle($img, $bx, $by, $bx + $bw, $by + $bh, $paint);
        imagefilledrectangle($img, $bx + $bw - 40, $by - 70, $bx + $bw, $by + 10, $paint);

        // Roda besar & kecil
        imagefilledellipse($img, $bx + $bw - 60, $by + $bh + 20, 170, 170, $tire);
        imagefilledellipse($img, $bx + $bw - 60, $by + $bh + 20, 70, 70, $hub);
        imagefilledellipse($img, $bx + 50, $by + $bh + 30, 100, 100, $tire);
        imagefilledellipse($img, $bx + 50, $by + $bh + 30, 40, 40, $hub);

        $names = ['TRAKTOR RODA 2', 'TRAKTOR RODA 4', 'POMPA AIR', 'COMBINE HARVESTER', 'SPRAYER'];
        imagestring($img, 5, $bx, $by - 110, $names[$seed % count($names)], imagecolorallocate($img, 25, 25, 25));
    }
}
