<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BpsIndicatorValue;
use App\Models\ExtFetchRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Deret inflasi & IHK Kabupaten Jember dari tabel dinamis WebAPI BPS.
 * Satu deret = (var_id, vervar, turvar); titik bulanan (period 1–12) atau tahunan (13).
 */
final class BpsIndicatorController extends Controller
{
    public function inflation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'var_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'to' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'tahunan' => ['nullable', 'boolean'],
        ]);
        $domain = (string) config('bps.inflasi.domain');

        $rows = BpsIndicatorValue::query()
            ->where('domain', $domain)
            ->when(isset($validated['var_id']), fn ($q) => $q->where('var_id', (int) $validated['var_id']))
            ->when(isset($validated['from']), fn ($q) => $q->where('year', '>=', (int) $validated['from']))
            ->when(isset($validated['to']), fn ($q) => $q->where('year', '<=', (int) $validated['to']))
            ->when(($validated['tahunan'] ?? false), fn ($q) => $q->where('period', 13), fn ($q) => $q->whereBetween('period', [1, 12]))
            ->orderBy('var_id')->orderBy('vervar')->orderBy('turvar')->orderBy('year')->orderBy('period')
            ->get();

        $series = $rows->groupBy(fn ($r) => $r->var_id.'|'.$r->vervar.'|'.$r->turvar)->map(function ($group) {
            $first = $group->first();

            return [
                'var_id' => $first->var_id,
                'judul' => $first->var_label,
                'satuan' => $first->unit,
                'baris' => $first->vervar_label,
                'turunan' => $first->turvar_label,
                'titik' => $group->map(fn ($r) => [
                    'periode' => $r->period === 13 ? (string) $r->year : sprintf('%04d-%02d', $r->year, $r->period),
                    'nilai' => $r->value,
                    'tahun_dasar' => $r->base_year,
                ])->values(),
            ];
        })->values();

        $lastRun = ExtFetchRun::where('source', 'bps_inflasi')->whereNotNull('finished_at')->latest('finished_at')->first();

        return response()->json([
            'status' => 'ok',
            'data' => $series,
            'meta' => [
                'sumber' => 'BPS',
                'atribusi' => 'Sumber: BPS (WebAPI Badan Pusat Statistik), domain '.$domain,
                'catatan' => 'Tahun dasar IHK berganti (2012=100 s.d. 2019, 2018=100 2020–2023, 2022=100 sejak 2024); angka IHK tidak boleh disambung antartahun dasar — gunakan laju inflasi.',
                'terkonfigurasi' => trim((string) config('bps.webapi.key')) !== '' && (array) config('bps.inflasi.var_ids') !== [],
                'penarikan_terakhir' => $lastRun?->finished_at?->toIso8601String(),
            ],
        ]);
    }
}
