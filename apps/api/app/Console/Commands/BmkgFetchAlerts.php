<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AppNotification;
use App\Models\BmkgAlert;
use App\Models\District;
use App\Models\ExtFetchRun;
use App\Models\User;
use App\Services\BmkgAlertClient;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tarik peringatan dini cuaca BMKG (nowcasting CAP). Hanya peringatan provinsi
 * pada config bmkg.alerts.province_codes yang poligonnya beririsan dengan poligon
 * SLS Jember yang disimpan; petugas di kecamatan terdampak diberi notifikasi.
 */
class BmkgFetchAlerts extends Command
{
    protected $signature = 'bmkg:fetch-alerts {--no-notify : Simpan tanpa mengirim notifikasi}';

    protected $description = 'Tarik peringatan dini cuaca BMKG (CAP) yang mengenai kecamatan di Jember';

    public function handle(BmkgAlertClient $client): int
    {
        if (! config('bmkg.enabled') || ! config('bmkg.alerts.enabled')) {
            $this->warn('Peringatan dini BMKG dinonaktifkan.');

            return self::SUCCESS;
        }

        // Catat setiap penarikan agar pemantauan tidak bergantung pada level log.
        $run = ExtFetchRun::create(['source' => 'bmkg_alerts', 'started_at' => now(), 'status' => 'berjalan']);

        try {
            $items = $client->feed();
        } catch (Throwable $e) {
            Log::warning('BMKG peringatan: '.$e->getMessage());
            $run->update(['finished_at' => now(), 'status' => 'gagal', 'failed' => 1, 'message' => mb_substr($e->getMessage(), 0, 1000)]);
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $codes = (array) config('bmkg.alerts.province_codes', ['CJT']);
        $items = array_values(array_filter($items, fn ($i) => in_array(substr($i['code'], 0, 3), $codes, true)));

        $stored = $skipped = $outside = $failed = 0;
        $first = true;
        foreach ($items as $item) {
            if (BmkgAlert::where('cap_code', $item['code'])->exists() || Cache::has('bmkg_alert_seen_'.$item['code'])) {
                $skipped++;

                continue;
            }
            if (! $first) {
                $client->throttle();
            }
            $first = false;

            try {
                $cap = $client->detail($item['link']);
            } catch (Throwable $e) {
                $failed++;
                Log::warning("BMKG peringatan {$item['code']}: ".$e->getMessage());

                continue;
            }

            $wkt = $cap['polygons_wkt'] === [] ? null : 'MULTIPOLYGON('.implode(', ', $cap['polygons_wkt']).')';
            $districtIds = $wkt === null ? [] : $this->affectedDistricts($wkt);
            if ($districtIds === []) {
                // Tidak mengenai Jember: ingat 2 hari agar tidak diunduh ulang.
                Cache::put('bmkg_alert_seen_'.$item['code'], true, now()->addDays(2));
                $outside++;

                continue;
            }

            $alert = DB::transaction(function () use ($cap, $item, $wkt, $districtIds): BmkgAlert {
                $alert = BmkgAlert::updateOrCreate(['identifier' => $cap['identifier']], [
                    'cap_code' => $item['code'],
                    'event' => mb_substr($cap['event'], 0, 120),
                    'headline' => $cap['headline'] !== null ? mb_substr($cap['headline'], 0, 255) : null,
                    'description' => $cap['description'],
                    'severity' => $cap['severity'],
                    'urgency' => $cap['urgency'],
                    'certainty' => $cap['certainty'],
                    'sent_at' => $this->time($cap['sent']),
                    'effective_at' => $this->time($cap['effective']),
                    'expires_at' => $this->time($cap['expires']),
                    'web' => $cap['web'] !== null ? mb_substr($cap['web'], 0, 255) : null,
                    'fetched_at' => now(),
                ]);
                DB::statement(
                    'UPDATE bmkg_alerts SET area_geom = ST_Multi(ST_CollectionExtract(ST_MakeValid(ST_GeomFromText(?, 4326)), 3)) WHERE id = ?',
                    [$wkt, $alert->id]
                );
                $alert->districts()->sync($districtIds);

                return $alert;
            });
            $stored++;

            if (! $this->option('no-notify')) {
                $this->notify($alert, $districtIds);
            }
        }

        $summary = "BMKG peringatan: {$stored} baru untuk Jember, {$outside} di luar Jember, {$skipped} sudah ada, {$failed} gagal (".count($items).' item provinsi).';
        Log::info($summary);
        $run->update([
            'finished_at' => now(),
            'total' => count($items),
            'ok' => $stored,
            'empty' => $outside,
            'skipped' => $skipped,
            'failed' => $failed,
            'status' => $failed > 0 ? 'sebagian' : 'selesai',
            'message' => $summary,
        ]);
        $this->info($summary);

        return self::SUCCESS;
    }

    /** @return list<int> */
    private function affectedDistricts(string $wkt): array
    {
        return array_map('intval', DB::table('sls')
            ->whereRaw('geom && ST_GeomFromText(?, 4326)', [$wkt])
            ->whereRaw('ST_Intersects(geom, ST_MakeValid(ST_GeomFromText(?, 4326)))', [$wkt])
            ->distinct()
            ->pluck('district_id')
            ->all());
    }

    /** @param list<int> $districtIds */
    private function notify(BmkgAlert $alert, array $districtIds): void
    {
        $names = District::whereIn('id', $districtIds)->orderBy('name')->pluck('name')->implode(', ');
        $until = $alert->expires_at?->copy()->setTimezone('Asia/Jakarta')->format('d M H:i');
        $from = $alert->effective_at?->copy()->setTimezone('Asia/Jakarta')->format('d M H:i');

        $users = User::query()
            ->where('is_active', true)
            ->whereIn('assigned_district_id', $districtIds)
            ->whereHas('roles', fn ($q) => $q->whereIn('name', (array) config('bmkg.alerts.notify_roles', ['petugas'])))
            ->pluck('id');

        foreach ($users as $userId) {
            AppNotification::create([
                'user_id' => $userId,
                'type' => 'bmkg_peringatan',
                'title' => mb_substr('Peringatan BMKG: '.$alert->event, 0, 200),
                'body' => "Kecamatan terdampak: {$names}. Berlaku {$from}–{$until} WIB. Pantau lapangan dan laporkan dampaknya (domain Cuaca). Sumber: BMKG.",
            ]);
        }
    }

    private function time(?string $value): ?Carbon
    {
        return $value === null ? null : Carbon::parse($value)->setTimezone((string) config('app.timezone'));
    }
}
