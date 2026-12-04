<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BmkgAlert;
use App\Models\BmkgFetchRun;
use App\Models\BmkgForecast;
use App\Models\District;
use App\Models\Village;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Ringkasan prakiraan cuaca BMKG per kecamatan per hari (WIB).
 * Data adalah PRAKIRAAN, bukan observasi. Atribusi "Sumber: BMKG" wajib tampil.
 */
final class BmkgController extends Controller
{
    private const TZ = 'Asia/Jakarta';

    /** Kata kunci deskripsi BMKG yang dianggap hujan lebat/berisiko. */
    private const HEAVY = ['lebat', 'petir'];

    public function forecast(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'district_id' => ['nullable', 'integer', 'exists:districts,id'],
            'days' => ['nullable', 'integer', 'min:1', 'max:3'],
        ]);
        $days = (int) ($validated['days'] ?? 3);

        $start = Carbon::now(self::TZ)->startOfDay();
        $end = $start->copy()->addDays($days);

        $rows = BmkgForecast::query()
            ->when(isset($validated['district_id']), fn ($q) => $q->where('district_id', (int) $validated['district_id']))
            ->where('valid_at', '>=', $start->copy()->utc())
            ->where('valid_at', '<', $end->copy()->utc())
            ->orderBy('valid_at')
            ->get(['district_id', 'village_id', 'valid_at', 't_c', 'hu_pct', 'tp_mm', 'weather_desc']);

        // Kelompokkan: kecamatan -> tanggal WIB -> desa -> slot.
        $tree = [];
        foreach ($rows as $row) {
            $date = $row->valid_at->copy()->setTimezone(self::TZ)->toDateString();
            $tree[$row->district_id][$date][$row->village_id][] = $row;
        }

        $districts = District::query()
            ->when(isset($validated['district_id']), fn ($q) => $q->where('id', (int) $validated['district_id']))
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->keyBy('id');
        $villageNames = Village::whereIn('district_id', $districts->keys())->pluck('name', 'id');

        $data = [];
        $kabupaten = [];
        foreach ($districts as $id => $district) {
            $hari = [];
            foreach ($tree[$id] ?? [] as $date => $byVillage) {
                $summary = $this->summarize($byVillage, $villageNames->all());
                $hari[] = ['tanggal' => $date] + $summary;
                foreach ($byVillage as $villageId => $slots) {
                    $kabupaten[$date][$villageId] = $slots;
                }
            }
            $data[] = [
                'district_id' => $id,
                'kode' => $district->code,
                'nama' => $district->name,
                'hari' => $hari,
            ];
        }

        $kabRingkas = [];
        ksort($kabupaten);
        foreach ($kabupaten as $date => $byVillage) {
            $kabRingkas[] = ['tanggal' => $date] + $this->summarize($byVillage, $villageNames->all());
        }

        $lastOk = BmkgFetchRun::where('dataset', 'forecast')
            ->whereIn('status', ['selesai', 'sebagian'])
            ->latest('finished_at')
            ->first();

        return response()->json([
            'status' => 'ok',
            'data' => $data,
            'kabupaten' => $kabRingkas,
            'meta' => [
                'sumber' => 'BMKG',
                'atribusi' => (string) config('bmkg.attribution'),
                'catatan' => 'Prakiraan cuaca BMKG, bukan hasil pengamatan lapangan.',
                'zona_waktu' => self::TZ,
                'hari' => $days,
                'ditarik_pada' => $lastOk?->finished_at?->toIso8601String(),
                'analisis_bmkg' => $lastOk?->analysis_at?->toIso8601String(),
                'status_penarikan' => $lastOk?->status,
                'kedaluwarsa' => $lastOk === null || $lastOk->finished_at === null || $lastOk->finished_at->lt(now()->subHours(18)),
            ],
        ]);
    }

    /**
     * Peringatan dini cuaca BMKG yang mengenai kecamatan di Jember.
     * Default hanya yang masih berlaku; `riwayat=1` untuk 30 hari terakhir.
     */
    public function alerts(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'riwayat' => ['nullable', 'boolean'],
            'district_id' => ['nullable', 'integer', 'exists:districts,id'],
        ]);

        $alerts = BmkgAlert::query()
            ->with('districts:id,code,name')
            ->when(! ($validated['riwayat'] ?? false), fn ($q) => $q->active())
            ->when($validated['riwayat'] ?? false, fn ($q) => $q->where('effective_at', '>=', now()->subDays(30)))
            ->when(isset($validated['district_id']), fn ($q) => $q->whereHas('districts', fn ($d) => $d->where('districts.id', (int) $validated['district_id'])))
            ->orderByDesc('effective_at')
            ->limit(100)
            ->get();

        return response()->json([
            'status' => 'ok',
            'data' => $alerts->map(fn (BmkgAlert $a): array => [
                'id' => $a->id,
                'kode' => $a->cap_code,
                'kejadian' => $a->event,
                'judul' => $a->headline,
                'deskripsi' => $a->description,
                'tingkat' => $a->severity,
                'urgensi' => $a->urgency,
                'kepastian' => $a->certainty,
                'mulai' => $a->effective_at?->toIso8601String(),
                'berakhir' => $a->expires_at?->toIso8601String(),
                'aktif' => $a->expires_at === null || $a->expires_at->isFuture(),
                'infografis' => $a->web,
                'kecamatan' => $a->districts->map(fn (District $d): array => ['id' => $d->id, 'nama' => $d->name])->values(),
            ])->values(),
            'meta' => [
                'sumber' => 'BMKG',
                'atribusi' => (string) config('bmkg.attribution'),
                'catatan' => 'Peringatan dini cuaca (nowcasting) BMKG; kecamatan terdampak ditentukan dari irisan poligon peringatan dengan wilayah Jember.',
            ],
        ]);
    }

    /**
     * @param  array<int, list<BmkgForecast>>  $byVillage
     * @param  array<int, string>  $villageNames
     * @return array<string, mixed>
     */
    private function summarize(array $byVillage, array $villageNames): array
    {
        $totals = [];
        $temps = [];
        $hums = [];
        $descs = [];
        $heavyVillages = 0;

        foreach ($byVillage as $villageId => $slots) {
            $sum = 0.0;
            $heavy = false;
            foreach ($slots as $slot) {
                $sum += (float) ($slot->tp_mm ?? 0);
                if ($slot->t_c !== null) {
                    $temps[] = (float) $slot->t_c;
                }
                if ($slot->hu_pct !== null) {
                    $hums[] = (int) $slot->hu_pct;
                }
                if ($slot->weather_desc) {
                    $descs[] = $slot->weather_desc;
                    $lower = mb_strtolower($slot->weather_desc);
                    foreach (self::HEAVY as $kw) {
                        if (str_contains($lower, $kw)) {
                            $heavy = true;
                        }
                    }
                }
            }
            $totals[$villageId] = $sum;
            if ($heavy) {
                $heavyVillages++;
            }
        }

        $maxVillage = $totals === [] ? null : array_keys($totals, max($totals), true)[0];
        $counts = array_count_values($descs);
        arsort($counts);

        return [
            'jumlah_desa' => count($totals),
            'hujan_rata_mm' => $totals === [] ? null : round(array_sum($totals) / count($totals), 1),
            'hujan_maks_mm' => $maxVillage === null ? null : round($totals[$maxVillage], 1),
            'desa_hujan_maks' => $maxVillage === null ? null : ($villageNames[$maxVillage] ?? null),
            'suhu_min_c' => $temps === [] ? null : min($temps),
            'suhu_maks_c' => $temps === [] ? null : max($temps),
            'kelembapan_rata_pct' => $hums === [] ? null : (int) round(array_sum($hums) / count($hums)),
            'kondisi_dominan' => $counts === [] ? null : (string) array_key_first($counts),
            'desa_hujan_lebat' => $heavyVillages,
        ];
    }
}
