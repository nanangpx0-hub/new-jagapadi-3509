<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Klien API data terbuka BMKG (bukan scraping HTML).
 * Prakiraan cuaca per desa: GET {forecast_url}?adm4={kode Kemendagri desa}.
 */
class BmkgClient
{
    /**
     * Ambil prakiraan untuk satu desa.
     *
     * @return list<array{valid_at: Carbon, analysis_at: Carbon|null, t_c: float|null, hu_pct: int|null, tp_mm: float|null, weather_code: int|null, weather_desc: string|null, ws_kmh: float|null, wd: string|null, tcc_pct: int|null}>|null
     *                                                                                                                                                                                                                                       null bila BMKG tidak mengenal kode (HTTP 404)
     *
     * @throws RuntimeException bila gagal setelah seluruh percobaan ulang
     */
    public function forecast(string $adm4): ?array
    {
        $attempts = max(1, (int) config('bmkg.retries', 3) + 1);
        $lastError = 'tidak diketahui';

        for ($i = 0; $i < $attempts; $i++) {
            if ($i > 0) {
                $this->pause((int) config('bmkg.retry_base_ms', 2000) * (2 ** ($i - 1)));
            }

            try {
                $response = Http::timeout((int) config('bmkg.timeout', 20))
                    ->withUserAgent((string) config('bmkg.user_agent'))
                    ->acceptJson()
                    ->get((string) config('bmkg.forecast_url'), ['adm4' => $adm4]);
            } catch (ConnectionException $e) {
                $lastError = 'koneksi: '.$e->getMessage();

                continue;
            }

            if ($response->status() === 404) {
                return null;
            }
            if ($response->status() === 429 || $response->serverError()) {
                $lastError = 'HTTP '.$response->status();

                continue;
            }
            if (! $response->successful()) {
                throw new RuntimeException("BMKG {$adm4}: HTTP {$response->status()}");
            }

            $payload = $response->json();
            if (! is_array($payload)) {
                throw new RuntimeException("BMKG {$adm4}: respons bukan JSON");
            }

            return $this->parseSlots($payload);
        }

        throw new RuntimeException("BMKG {$adm4}: gagal setelah {$attempts} percobaan ({$lastError})");
    }

    /**
     * @param  array<mixed>  $payload
     * @return list<array{valid_at: Carbon, analysis_at: Carbon|null, t_c: float|null, hu_pct: int|null, tp_mm: float|null, weather_code: int|null, weather_desc: string|null, ws_kmh: float|null, wd: string|null, tcc_pct: int|null}>
     */
    public function parseSlots(array $payload): array
    {
        $days = $payload['data'][0]['cuaca'] ?? [];
        if (! is_array($days)) {
            return [];
        }

        $slots = [];
        foreach ($days as $day) {
            if (! is_array($day)) {
                continue;
            }
            foreach ($day as $slot) {
                if (! is_array($slot)) {
                    continue;
                }
                // `datetime` berformat ISO dengan akhiran Z (UTC); `utc_datetime` cadangan.
                $when = $slot['datetime'] ?? $slot['utc_datetime'] ?? null;
                if (! is_string($when) || $when === '') {
                    continue;
                }
                $validAt = Carbon::parse($when, 'UTC')->utc();
                $analysis = $slot['analysis_date'] ?? null;

                $slots[] = [
                    'valid_at' => $validAt,
                    'analysis_at' => is_string($analysis) && $analysis !== '' ? Carbon::parse($analysis, 'UTC')->utc() : null,
                    't_c' => self::num($slot['t'] ?? null),
                    'hu_pct' => self::int($slot['hu'] ?? null),
                    'tp_mm' => self::num($slot['tp'] ?? null),
                    'weather_code' => self::int($slot['weather'] ?? null),
                    'weather_desc' => isset($slot['weather_desc']) ? mb_substr((string) $slot['weather_desc'], 0, 60) : null,
                    'ws_kmh' => self::num($slot['ws'] ?? null),
                    'wd' => isset($slot['wd']) ? mb_substr((string) $slot['wd'], 0, 5) : null,
                    'tcc_pct' => self::int($slot['tcc'] ?? null),
                ];
            }
        }

        return $slots;
    }

    /** Jeda antar-permintaan sesuai batas laju BMKG. */
    public function throttle(): void
    {
        $this->pause((int) config('bmkg.request_delay_ms', 1100));
    }

    protected function pause(int $ms): void
    {
        if ($ms > 0) {
            usleep($ms * 1000);
        }
    }

    private static function num(mixed $v): ?float
    {
        return is_numeric($v) ? (float) $v : null;
    }

    private static function int(mixed $v): ?int
    {
        return is_numeric($v) ? (int) round((float) $v) : null;
    }
}
