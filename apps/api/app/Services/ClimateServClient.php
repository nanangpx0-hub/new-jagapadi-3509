<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Klien ClimateSERV (NASA/USAID SERVIR): rata-rata CHIRPS harian untuk satu poligon.
 * Alur asinkron: submitDataRequest -> getDataRequestProgress (0..100) -> getDataFromRequest.
 */
class ClimateServClient
{
    /**
     * @param  string  $geojson  Geometri GeoJSON (Polygon/MultiPolygon, EPSG:4326)
     * @return array<string, float> tanggal Y-m-d => curah hujan rata-rata (mm)
     *
     * @throws RuntimeException
     */
    public function chirpsDailyAverage(string $geojson, string $from, string $to): array
    {
        $base = rtrim((string) config('climate.chirps.url'), '/');
        $id = $this->submit($base, $geojson, $from, $to);
        $this->waitUntilDone($base, $id);

        $response = $this->get($base.'/getDataFromRequest/', ['id' => $id]);
        $data = $response['data'] ?? null;
        if (! is_array($data)) {
            throw new RuntimeException('ClimateSERV: hasil tanpa data');
        }

        $out = [];
        foreach ($data as $row) {
            if (! is_array($row)) {
                continue;
            }
            $value = $row['value']['avg'] ?? $row['raw_value'] ?? null;
            if (! is_numeric($value) || (float) $value < -9000) { // -9999 = tanpa data
                continue;
            }
            $date = isset($row['year'], $row['month'], $row['day'])
                ? sprintf('%04d-%02d-%02d', (int) $row['year'], (int) $row['month'], (int) $row['day'])
                : (isset($row['date']) ? Carbon::createFromFormat('m/d/Y', (string) $row['date'])->toDateString() : null);
            if ($date !== null) {
                $out[$date] = max(0.0, (float) $value);
            }
        }
        ksort($out);

        return $out;
    }

    private function submit(string $base, string $geojson, string $from, string $to): string
    {
        $response = $this->get($base.'/submitDataRequest/', [
            'datatype' => (int) config('climate.chirps.datatype', 0),
            'begintime' => Carbon::parse($from)->format('m/d/Y'),
            'endtime' => Carbon::parse($to)->format('m/d/Y'),
            'intervaltype' => 0,  // harian
            'operationtype' => 5, // rata-rata
            'geometry' => $geojson,
        ]);
        $id = is_array($response) ? ($response[0] ?? null) : null;
        if (! is_string($id) || $id === '') {
            throw new RuntimeException('ClimateSERV: gagal membuat permintaan');
        }

        return $id;
    }

    private function waitUntilDone(string $base, string $id): void
    {
        $deadline = microtime(true) + (int) config('climate.chirps.max_wait_seconds', 900);
        while (true) {
            $progress = $this->get($base.'/getDataRequestProgress/', ['id' => $id]);
            $value = is_array($progress) ? ($progress[0] ?? null) : $progress;
            if (is_numeric($value) && (float) $value >= 100) {
                return;
            }
            if (is_numeric($value) && (float) $value < 0) {
                throw new RuntimeException("ClimateSERV: permintaan {$id} gagal diproses");
            }
            if (microtime(true) > $deadline) {
                throw new RuntimeException("ClimateSERV: permintaan {$id} melewati batas waktu");
            }
            $this->pause((int) config('climate.chirps.poll_interval_ms', 5000));
        }
    }

    /** @return mixed */
    private function get(string $url, array $query)
    {
        try {
            $response = Http::timeout((int) config('climate.chirps.timeout', 60))
                ->withUserAgent((string) config('climate.user_agent'))
                ->retry(3, 5000, throw: false)
                ->get($url, $query);
        } catch (ConnectionException $e) {
            throw new RuntimeException('ClimateSERV: koneksi gagal: '.$e->getMessage(), 0, $e);
        }
        if (! $response->successful()) {
            throw new RuntimeException('ClimateSERV: HTTP '.$response->status());
        }

        return $response->json();
    }

    public function throttle(): void
    {
        $this->pause((int) config('climate.chirps.request_delay_ms', 3000));
    }

    protected function pause(int $ms): void
    {
        if ($ms > 0) {
            usleep($ms * 1000);
        }
    }
}
