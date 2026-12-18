<?php

declare(strict_types=1);

namespace App\Services\Siskaperbapo;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Klien sopan untuk tabel harga SISKAPERBAPO (tidak ada API resmi). */
class SiskaperbapoClient
{
    /**
     * HTML tabel harga konsumen untuk satu tanggal (rata-rata kab/kota bila $pasar kosong).
     *
     * @throws RuntimeException bila gagal setelah percobaan ulang
     */
    public function consumerTableHtml(string $tanggal, string $kabkota, string $pasar = ''): string
    {
        $url = rtrim((string) config('siskaperbapo.base_url'), '/').'/harga/tabel.nodesign';
        $attempts = max(1, (int) config('siskaperbapo.retries', 3) + 1);
        $lastError = 'tidak diketahui';

        for ($i = 0; $i < $attempts; $i++) {
            if ($i > 0) {
                $this->pause((int) config('siskaperbapo.retry_base_ms', 5000) * (2 ** ($i - 1)));
            }
            try {
                $response = Http::asForm()
                    ->timeout((int) config('siskaperbapo.timeout', 30))
                    ->withUserAgent((string) config('siskaperbapo.user_agent'))
                    ->post($url, ['tanggal' => $tanggal, 'kabkota' => $kabkota, 'pasar' => $pasar]);
            } catch (ConnectionException $e) {
                $lastError = 'koneksi: '.$e->getMessage();

                continue;
            }

            if ($response->status() === 429 || $response->serverError()) {
                $lastError = 'HTTP '.$response->status();

                continue;
            }
            if (! $response->successful()) {
                throw new RuntimeException("SISKAPERBAPO {$tanggal}: HTTP {$response->status()}");
            }

            return $response->body();
        }

        throw new RuntimeException("SISKAPERBAPO {$tanggal}: gagal setelah {$attempts} percobaan ({$lastError})");
    }

    public function throttle(): void
    {
        $this->pause((int) config('siskaperbapo.request_delay_ms', 2000));
    }

    protected function pause(int $ms): void
    {
        if ($ms > 0) {
            usleep($ms * 1000);
        }
    }
}
