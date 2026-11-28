<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClimateDaily;
use App\Models\ExtFetchRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Deret cuaca harian/bulanan per kecamatan atau rata-rata kabupaten.
 * Sumber `era5` = estimasi reanalisis (Open-Meteo/ECMWF ERA5); `chirps` = curah hujan
 * satelit+pos hujan per poligon kecamatan. Keduanya estimasi, bukan pengamatan BMKG.
 */
final class ClimateController extends Controller
{
    public function series(Request $request): JsonResponse
    {
        $toRules = ['nullable', 'date'];
        if ($request->filled('from')) {
            $toRules[] = 'after_or_equal:from';
        }

        $validated = $request->validate([
            'district_id' => ['nullable', 'integer', 'exists:districts,id'],
            'from' => ['nullable', 'date'],
            'to' => $toRules,
            'interval' => ['nullable', 'in:harian,bulanan'],
            'source' => ['nullable', 'in:era5,chirps'],
        ]);
        $source = (string) ($validated['source'] ?? 'era5');
        $interval = (string) ($validated['interval'] ?? 'bulanan');
        $districtId = isset($validated['district_id']) ? (int) $validated['district_id'] : null;

        // Harian per kecamatan, atau rata-rata seluruh kecamatan (kabupaten) per hari.
        $daily = ClimateDaily::query()
            ->where('source', $source)
            ->when($districtId !== null, fn ($q) => $q->where('district_id', $districtId))
            ->groupBy('date')
            ->select([
                'date',
                DB::raw('avg(rain_mm) as rain_mm'),
                DB::raw('avg(t_max_c) as t_max_c'),
                DB::raw('avg(t_min_c) as t_min_c'),
                DB::raw('avg(t_mean_c) as t_mean_c'),
                DB::raw('avg(rh_mean_pct) as rh_mean_pct'),
                DB::raw('avg(et0_mm) as et0_mm'),
            ]);

        if ($interval === 'harian') {
            $rows = (clone $daily)
                ->when(isset($validated['from']), fn ($q) => $q->where('date', '>=', $validated['from']))
                ->when(isset($validated['to']), fn ($q) => $q->where('date', '<=', $validated['to']))
                ->orderBy('date')
                ->get()
                ->map(fn ($r) => [
                    'periode' => substr((string) $r->date, 0, 10),
                    'hujan_mm' => self::r($r->rain_mm),
                    'suhu_maks_c' => self::r($r->t_max_c),
                    'suhu_min_c' => self::r($r->t_min_c),
                    'suhu_rata_c' => self::r($r->t_mean_c),
                    'kelembapan_pct' => self::r($r->rh_mean_pct, 0),
                    'et0_mm' => self::r($r->et0_mm),
                ]);
        } else {
            $monthly = DB::query()->fromSub($daily, 'd')
                ->groupBy(DB::raw("to_char(date, 'YYYY-MM')"))
                ->orderBy(DB::raw("to_char(date, 'YYYY-MM')"))
                ->get([
                    DB::raw("to_char(date, 'YYYY-MM') as periode"),
                    DB::raw('sum(rain_mm) as hujan_mm'),
                    DB::raw('sum(case when rain_mm >= 1 then 1 else 0 end) as hari_hujan'),
                    DB::raw('max(rain_mm) as hujan_harian_maks_mm'),
                    DB::raw('avg(t_max_c) as suhu_maks_c'),
                    DB::raw('avg(t_min_c) as suhu_min_c'),
                    DB::raw('avg(rh_mean_pct) as kelembapan_pct'),
                    DB::raw('sum(et0_mm) as et0_mm'),
                    DB::raw('count(*) as jumlah_hari'),
                ]);

            // Normal bulanan = rata-rata total hujan bulan kalender yang sama (bulan lengkap saja).
            $normal = [];
            foreach ($monthly as $m) {
                $daysInMonth = (int) date('t', strtotime($m->periode.'-01'));
                if ((int) $m->jumlah_hari >= $daysInMonth) {
                    $normal[substr($m->periode, 5, 2)][] = (float) $m->hujan_mm;
                }
            }
            $normal = array_map(fn ($v) => array_sum($v) / count($v), $normal);

            $rows = $monthly
                ->filter(fn ($m) => (! isset($validated['from']) || $m->periode >= substr((string) $validated['from'], 0, 7))
                    && (! isset($validated['to']) || $m->periode <= substr((string) $validated['to'], 0, 7)))
                ->map(function ($m) use ($normal) {
                    $norm = $normal[substr($m->periode, 5, 2)] ?? null;
                    $hujan = (float) $m->hujan_mm;

                    return [
                        'periode' => $m->periode,
                        'hujan_mm' => self::r($hujan),
                        'hujan_normal_mm' => self::r($norm),
                        'anomali_hujan_pct' => $norm !== null && $norm > 0 ? self::r(($hujan - $norm) / $norm * 100, 0) : null,
                        'hari_hujan' => (int) $m->hari_hujan,
                        'hujan_harian_maks_mm' => self::r($m->hujan_harian_maks_mm),
                        'suhu_maks_c' => self::r($m->suhu_maks_c),
                        'suhu_min_c' => self::r($m->suhu_min_c),
                        'kelembapan_pct' => self::r($m->kelembapan_pct, 0),
                        'et0_mm' => self::r($m->et0_mm),
                        'jumlah_hari' => (int) $m->jumlah_hari,
                    ];
                });
        }

        $range = ClimateDaily::where('source', $source)->toBase()->selectRaw('min(date) as dari, max(date) as sampai')->first();
        $lastRun = ExtFetchRun::where('source', $source)->whereNotNull('finished_at')->latest('finished_at')->first();

        return response()->json([
            'status' => 'ok',
            'data' => $rows->values(),
            'meta' => [
                'sumber' => $source,
                'atribusi' => (string) config("climate.{$source}.attribution"),
                'catatan' => $source === 'chirps'
                    ? 'Estimasi curah hujan satelit+pos hujan, rata-rata poligon kecamatan; rata-rata kabupaten = rata-rata kecamatan. Bukan pengamatan stasiun BMKG. Hanya curah hujan.'
                    : 'Estimasi reanalisis pada titik pusat kecamatan; rata-rata kabupaten = rata-rata kecamatan. Bukan pengamatan stasiun BMKG.',
                'cakupan' => $districtId === null ? 'kabupaten' : 'kecamatan',
                'district_id' => $districtId,
                'interval' => $interval,
                'tanggal_awal' => $range?->dari,
                'tanggal_akhir' => $range?->sampai,
                'penarikan_terakhir' => $lastRun?->finished_at?->toIso8601String(),
            ],
        ]);
    }

    private static function r(mixed $v, int $digits = 1): ?float
    {
        return $v === null ? null : round((float) $v, $digits);
    }
}
