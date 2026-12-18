<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Klien integrasi WebAPI BPS (webapi.bps.go.id) — P3-5.
 * Tidak melakukan scraping HTML. Kunci dibaca dari `.env` (BPS_WEBAPI_KEY).
 */
final class BpsWebApiClient
{
    public function isConfigured(): bool
    {
        return trim((string) config('bps.webapi.key')) !== '';
    }

    /**
     * Ambil seri rilis terpublikasi untuk satu tahun.
     * Format respons WebAPI dapat berbeda antar deployed; parser menerima
     * `data` sebagai list atau `data.content`/`data.list`.
     *
     * @return list<array{indikator: string, komoditas: string, tahun: int, periode: string, nilai: float, status: string, sumber: string|null}>
     */
    public function fetchReleases(int $year): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $url = rtrim((string) config('bps.webapi.base_url'), '/').'/statistic';
        try {
            /** @var Response $response */
            $response = Http::timeout(20)->get($url, [
                'key' => (string) config('bps.webapi.key'),
                'year' => $year,
            ]);
        } catch (Throwable) {
            return [];
        }
        if (! $response->successful()) {
            return [];
        }

        $payload = $response->json();
        if (! is_array($payload)) {
            return [];
        }
        $data = $payload['data'] ?? [];
        if (is_array($data) && isset($data['content']) && is_array($data['content'])) {
            $data = $data['content'];
        } elseif (is_array($data) && isset($data['list']) && is_array($data['list'])) {
            $data = $data['list'];
        }
        if (! is_array($data)) {
            return [];
        }

        /** @var list<array{indikator: string, komoditas: string, tahun: int, periode: string, nilai: float, status: string, sumber: string|null}> $rows */
        $rows = [];
        foreach ($data as $item) {
            if (! is_array($item)) {
                continue;
            }
            $nilai = filter_var($item['nilai'] ?? $item['value'] ?? null, FILTER_VALIDATE_FLOAT);
            $tahun = filter_var($item['tahun'] ?? $item['year'] ?? $year, FILTER_VALIDATE_INT);
            if ($nilai === false || $tahun === false) {
                continue;
            }
            $status = strtoupper((string) ($item['status'] ?? 'ATAP'));
            if (! in_array($status, ['ARAM', 'ATAP'], true)) {
                $status = 'ATAP';
            }
            $rows[] = [
                'indikator' => strtolower((string) ($item['indikator'] ?? $item['indicator'] ?? '')),
                'komoditas' => strtolower((string) ($item['komoditas'] ?? $item['commodity'] ?? 'padi')),
                'tahun' => (int) $tahun,
                'periode' => strtoupper((string) ($item['periode'] ?? $item['period'] ?? '')),
                'nilai' => (float) $nilai,
                'status' => $status,
                'sumber' => isset($item['sumber']) ? (string) $item['sumber'] : null,
            ];
        }

        return $rows;
    }
}
