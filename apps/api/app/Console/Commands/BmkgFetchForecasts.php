<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\BmkgFetchRun;
use App\Models\BmkgForecast;
use App\Models\Village;
use App\Services\BmkgClient;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tarik prakiraan cuaca BMKG untuk seluruh desa berkode Kemendagri.
 * ±248 desa x 1 permintaan, dijeda sesuai batas laju (±5 menit).
 * Dijadwalkan 2x sehari di routes/console.php.
 */
class BmkgFetchForecasts extends Command
{
    protected $signature = 'bmkg:fetch-forecasts
        {--district= : Hanya kecamatan dengan id ini}
        {--limit= : Batasi jumlah desa (uji coba)}';

    protected $description = 'Tarik prakiraan cuaca BMKG per desa (adm4) dan simpan ke bmkg_forecasts';

    public function handle(BmkgClient $client): int
    {
        if (! config('bmkg.enabled')) {
            $this->warn('Integrasi BMKG dinonaktifkan (BMKG_ENABLED=false).');

            return self::SUCCESS;
        }

        $query = Village::query()
            ->whereNotNull('kemendagri_code')
            ->where('kemendagri_code', 'like', '35.09.%.%')
            ->orderBy('code');
        if ($this->option('district')) {
            $query->where('district_id', (int) $this->option('district'));
        }
        if ($this->option('limit')) {
            $query->limit((int) $this->option('limit'));
        }
        $villages = $query->get(['id', 'district_id', 'kemendagri_code', 'name']);

        $run = BmkgFetchRun::create([
            'dataset' => 'forecast',
            'started_at' => now(),
            'villages_total' => $villages->count(),
            'status' => 'berjalan',
        ]);

        if ($villages->isEmpty()) {
            $run->update(['finished_at' => now(), 'status' => 'gagal', 'message' => 'Tidak ada desa berkode Kemendagri.']);
            $this->error('Tidak ada desa berkode Kemendagri. Jalankan KemendagriCodeSeeder.');

            return self::FAILURE;
        }

        $ok = $notFound = $failed = $saved = 0;
        $errors = [];
        $latestAnalysis = null;

        foreach ($villages->values() as $i => $village) {
            if ($i > 0) {
                $client->throttle();
            }

            try {
                $slots = $client->forecast((string) $village->kemendagri_code);
            } catch (Throwable $e) {
                $failed++;
                $errors[] = $e->getMessage();

                continue;
            }

            if ($slots === null) {
                $notFound++;
                $errors[] = "{$village->kemendagri_code} ({$village->name}): tidak ditemukan di BMKG";

                continue;
            }

            // Simpan sebagai ISO-8601 berzona agar kolom timestamptz tidak bergantung zona sesi.
            $now = now()->toIso8601String();
            $rows = [];
            foreach ($slots as $slot) {
                $rows[] = [
                    'district_id' => $village->district_id,
                    'village_id' => $village->id,
                    'adm4' => $village->kemendagri_code,
                    'valid_at' => $slot['valid_at']->toIso8601String(),
                    'analysis_at' => $slot['analysis_at']?->toIso8601String(),
                    't_c' => $slot['t_c'],
                    'hu_pct' => $slot['hu_pct'],
                    'tp_mm' => $slot['tp_mm'],
                    'weather_code' => $slot['weather_code'],
                    'weather_desc' => $slot['weather_desc'],
                    'ws_kmh' => $slot['ws_kmh'],
                    'wd' => $slot['wd'],
                    'tcc_pct' => $slot['tcc_pct'],
                    'fetched_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                if ($slot['analysis_at'] instanceof Carbon && ($latestAnalysis === null || $slot['analysis_at']->gt($latestAnalysis))) {
                    $latestAnalysis = $slot['analysis_at'];
                }
            }

            if ($rows !== []) {
                // Prakiraan terbaru menimpa prakiraan lama untuk slot yang sama.
                BmkgForecast::upsert($rows, ['village_id', 'valid_at'], [
                    'district_id', 'adm4', 'analysis_at', 't_c', 'hu_pct', 'tp_mm', 'weather_code',
                    'weather_desc', 'ws_kmh', 'wd', 'tcc_pct', 'fetched_at', 'updated_at',
                ]);
            }
            $ok++;
            $saved += count($rows);
        }

        $pruned = BmkgForecast::where('valid_at', '<', now()->subDays((int) config('bmkg.retention_days', 30)))->delete();

        $status = $ok === 0 ? 'gagal' : (($failed + $notFound) > 0 ? 'sebagian' : 'selesai');
        $run->update([
            'finished_at' => now(),
            'villages_ok' => $ok,
            'villages_not_found' => $notFound,
            'villages_failed' => $failed,
            'slots_saved' => $saved,
            // Lewat Eloquent, waktu diformat tanpa zona: konversi ke zona aplikasi dulu.
            'analysis_at' => $latestAnalysis?->copy()->setTimezone((string) config('app.timezone')),
            'status' => $status,
            'message' => $errors === [] ? null : mb_substr(implode("\n", array_slice($errors, 0, 50)), 0, 5000),
        ]);

        $summary = "BMKG prakiraan: {$ok}/{$villages->count()} desa ok, {$notFound} tidak ditemukan, {$failed} gagal, {$saved} slot disimpan, {$pruned} slot lama dihapus.";
        Log::info($summary);
        $this->info($summary);

        return $ok === 0 ? self::FAILURE : self::SUCCESS;
    }
}
