<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Klien Open-Meteo Historical Weather API (reanalisis ERA5), data harian satu titik. */
class OpenMeteoArchiveClient
{
    /**
     * @return array{grid_lat: float|null, grid_lon: float|null, days: list<array<string, mixed>>}
     *                                                                                             days: ['date' => 'Y-m-d', kolom => nilai|null] sesuai config climate.era5.daily
     *
     * @throws RuntimeException
     */
    public function daily(float $lat, float $lon, string $from, string $to): array
    {
        /** @var array<string, string> $vars */
        $vars = (array) config('climate.era5.daily');
        $attempts = max(1, (int) config('climate.era5.retries', 3) + 1);
        $lastError = 'tidak diketahui';

        for ($i = 0; $i < $attempts; $i++) {
            if ($i > 0) {
                $this->pause((int) config('climate.era5.retry_base_ms', 5000) * (2 ** ($i - 1)));
            }
            try {
                $response = Http::timeout((int) config('climate.era5.timeout', 60))
                    ->withUserAgent((string) config('climate.user_agent'))
                    ->acceptJson()
                    ->get((string) config('climate.era5.url'), [
                        'latitude' => round($lat, 4),
                        'longitude' => round($lon, 4),
                        'start_date' => $from,
                        'end_date' => $to,
                        'daily' => implode(',', array_keys($vars)),
                        'timezone' => 'Asia/Jakarta',
                    ]);
            } catch (ConnectionException $e) {
                $lastError = 'koneksi: '.$e->getMessage();

                continue;
            }

            if ($response->status() === 429 || $response->serverError()) {
                $lastError = 'HTTP '.$response->status();

                continue;
            }
            if (! $response->successful()) {
                $reason = (string) ($response->json('reason') ?? '');
                throw new RuntimeException("Open-Meteo: HTTP {$response->status()} {$reason}");
            }

            $payload = $response->json();
            $daily = is_array($payload) ? ($payload['daily'] ?? null) : null;
            if (! is_array($daily) || ! isset($daily['time']) || ! is_array($daily['time'])) {
                throw new RuntimeException('Open-Meteo: respons tanpa data harian');
            }

            $days = [];
            foreach ($daily['time'] as $idx => $date) {
                $row = ['date' => (string) $date];
                foreach ($vars as $apiKey => $column) {
                    $value = $daily[$apiKey][$idx] ?? null;
                    $row[$column] = is_numeric($value) ? (float) $value : null;
                }
                $days[] = $row;
            }

            return [
                'grid_lat' => isset($payload['latitude']) ? (float) $payload['latitude'] : null,
                'grid_lon' => isset($payload['longitude']) ? (float) $payload['longitude'] : null,
                'days' => $days,
            ];
        }

        throw new RuntimeException("Open-Meteo: gagal setelah {$attempts} percobaan ({$lastError})");
    }

    public function throttle(): void
    {
        $this->pause((int) config('climate.era5.request_delay_ms', 1000));
    }

    protected function pause(int $ms): void
    {
        if ($ms > 0) {
            usleep($ms * 1000);
        }
    }
}
