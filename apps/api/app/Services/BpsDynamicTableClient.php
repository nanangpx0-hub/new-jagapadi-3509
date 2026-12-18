<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Klien tabel dinamis WebAPI BPS (webapi.bps.go.id/v1/api), bukan scraping.
 *  - daftar variabel:  list/model/var/lang/ind/domain/{d}/key/{k}/?keyword=…&page=…
 *  - data variabel:    list/model/data/lang/ind/domain/{d}/var/{v}/th/{kode tahun}/key/{k}/
 * Kode tahun BPS = tahun − 1900 (2018 -> 118).
 */
class BpsDynamicTableClient
{
    public function isConfigured(): bool
    {
        return trim((string) config('bps.webapi.key')) !== '';
    }

    /**
     * Cari variabel tabel dinamis berdasarkan kata kunci.
     *
     * @return list<array{var_id: int, title: string, unit: string|null, subject: string|null}>
     */
    public function searchVariables(string $domain, string $keyword, int $maxPages = 5): array
    {
        $out = [];
        for ($page = 1; $page <= $maxPages; $page++) {
            $json = $this->get("list/model/var/lang/ind/domain/{$domain}", ['keyword' => $keyword, 'page' => $page]);
            $data = $json['data'] ?? null;
            if (! is_array($data) || ! isset($data[1]) || ! is_array($data[1])) {
                break;
            }
            foreach ($data[1] as $row) {
                if (is_array($row) && isset($row['var_id'])) {
                    $out[] = [
                        'var_id' => (int) $row['var_id'],
                        'title' => (string) ($row['title'] ?? ''),
                        'unit' => isset($row['unit']) ? (string) $row['unit'] : null,
                        'subject' => isset($row['sub_name']) ? (string) $row['sub_name'] : null,
                    ];
                }
            }
            $pages = (int) ($data[0]['pages'] ?? 1);
            if ($page >= $pages) {
                break;
            }
            $this->throttle();
        }

        return $out;
    }

    /**
     * Data satu variabel untuk satu tahun, diurai dari `datacontent`.
     * Kunci datacontent = vervar.val . var.val . turvar.val . tahun.val . turtahun.val.
     *
     * @return array{var: array{id: int, label: string, unit: string|null}, rows: list<array{vervar: string, vervar_label: string, turvar: string, turvar_label: string, year: int, period: int, period_label: string, value: float}>}
     */
    public function variableData(string $domain, int $varId, int $year): array
    {
        $json = $this->get("list/model/data/lang/ind/domain/{$domain}/var/{$varId}/th/".($year - 1900));
        if (($json['data-availability'] ?? '') === 'list-not-available' || ! isset($json['datacontent'])) {
            return ['var' => ['id' => $varId, 'label' => '', 'unit' => null], 'rows' => []];
        }

        $var = $json['var'][0] ?? [];
        $vervars = $this->labels($json['vervar'] ?? []);
        $turvars = $this->labels($json['turvar'] ?? []) ?: ['0' => ''];
        $tahuns = $this->labels($json['tahun'] ?? []);
        $turtahuns = $this->labels($json['turtahun'] ?? []);
        $content = (array) $json['datacontent'];
        $varVal = (string) ($var['val'] ?? $varId);

        $rows = [];
        foreach ($vervars as $vv => $vvLabel) {
            foreach ($turvars as $tv => $tvLabel) {
                foreach ($tahuns as $th => $thLabel) {
                    foreach ($turtahuns as $tt => $ttLabel) {
                        $key = $vv.$varVal.$tv.$th.$tt;
                        if (! array_key_exists($key, $content) || ! is_numeric($content[$key])) {
                            continue;
                        }
                        $rows[] = [
                            'vervar' => (string) $vv,
                            'vervar_label' => $vvLabel,
                            'turvar' => (string) $tv,
                            'turvar_label' => $tvLabel,
                            'year' => is_numeric($thLabel) ? (int) $thLabel : (int) $th + 1900,
                            'period' => (int) $tt,
                            'period_label' => $ttLabel,
                            'value' => (float) $content[$key],
                        ];
                    }
                }
            }
        }

        return [
            'var' => ['id' => $varId, 'label' => (string) ($var['label'] ?? ''), 'unit' => isset($var['unit']) ? (string) $var['unit'] : null],
            'rows' => $rows,
        ];
    }

    public function throttle(): void
    {
        $ms = (int) config('bps.webapi.request_delay_ms', 1500);
        if ($ms > 0) {
            usleep($ms * 1000);
        }
    }

    /** @return array<string, string> */
    private function labels(mixed $list): array
    {
        $out = [];
        foreach ((array) $list as $item) {
            if (is_array($item) && array_key_exists('val', $item)) {
                $out[(string) $item['val']] = trim((string) ($item['label'] ?? ''));
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function get(string $path, array $query = []): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Kunci WebAPI BPS belum diisi (BPS_WEBAPI_KEY di .env).');
        }
        $url = rtrim((string) config('bps.webapi.base_url'), '/').'/'.trim($path, '/').'/key/'.urlencode((string) config('bps.webapi.key')).'/';

        try {
            $response = $this->request()->get($url, $query);
        } catch (ConnectionException $e) {
            throw new RuntimeException('WebAPI BPS tidak terjangkau: '.$e->getMessage().' — periksa DNS atau BPS_WEBAPI_RESOLVE.', 0, $e);
        }
        if (! $response->successful()) {
            $message = is_array($response->json()) ? (string) ($response->json('message') ?? '') : '';
            throw new RuntimeException('WebAPI BPS: HTTP '.$response->status().($message !== '' ? " — {$message}" : ''));
        }
        $json = $response->json();
        if (! is_array($json)) {
            throw new RuntimeException('WebAPI BPS: respons bukan JSON');
        }
        if (isset($json['status']) && strtoupper((string) $json['status']) !== 'OK') {
            throw new RuntimeException('WebAPI BPS: '.(string) ($json['message'] ?? $json['status']));
        }

        return $json;
    }

    private function request(): PendingRequest
    {
        $request = Http::timeout((int) config('bps.webapi.timeout', 30))
            ->acceptJson()
            ->withUserAgent('JAGAPADI-v3/1.0 (+https://jagapadi.my.id)')
            // Coba ulang hanya untuk gangguan koneksi atau galat server, bukan galat 4xx dari BPS.
            ->retry(2, 3000, fn ($e) => $e instanceof ConnectionException
                || ($e instanceof RequestException && $e->response->serverError()), throw: false);
        $resolve = (array) config('bps.webapi.resolve', []);
        if ($resolve !== []) {
            $request = $request->withOptions(['curl' => [CURLOPT_RESOLVE => $resolve]]);
        }

        return $request;
    }
}
