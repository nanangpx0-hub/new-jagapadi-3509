<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ExtFetchRun;
use App\Models\ExtPriceObservation;
use App\Models\ExtPriceSnapshot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Deret harga bahan pokok eksternal (SISKAPERBAPO, Disperindag Jatim).
 * Rata-rata kab/kota tingkat konsumen; atribusi sumber wajib ditampilkan.
 */
final class ExtPriceController extends Controller
{
    /** Daftar item yang tersedia beserta rentang tanggal. */
    public function items(Request $request): JsonResponse
    {
        $kabkota = (string) $request->query('kabkota', (string) config('siskaperbapo.kabkota'));

        $rows = ExtPriceObservation::query()
            ->where('source', 'siskaperbapo')->where('level', 'konsumen')
            ->where('kabkota', $kabkota)->where('market', '')
            ->groupBy('source_item_id', 'item_name', 'item_group', 'unit', 'kode', 'commodity')
            ->orderBy('item_group')->orderBy('item_name')
            ->get([
                'source_item_id', 'item_name', 'item_group', 'unit', 'kode', 'commodity',
                DB::raw('min(date) as dari'), DB::raw('max(date) as sampai'), DB::raw('count(*) as jumlah_hari'),
            ]);

        return response()->json([
            'status' => 'ok',
            'data' => $rows,
            'meta' => $this->meta($kabkota),
        ]);
    }

    /**
     * Deret harga per hari atau rata-rata bulanan untuk satu/lebih item.
     * `kode` (mis. beras_medium) atau `item_id` (ID SISKAPERBAPO), dipisah koma.
     */
    public function series(Request $request): JsonResponse
    {
        $toRules = ['nullable', 'date'];
        if ($request->filled('from')) {
            $toRules[] = 'after_or_equal:from';
        }

        $validated = $request->validate([
            'kode' => ['nullable', 'string', 'max:500'],
            'item_id' => ['nullable', 'string', 'max:200'],
            'from' => ['nullable', 'date'],
            'to' => $toRules,
            'interval' => ['nullable', 'in:harian,bulanan'],
            'kabkota' => ['nullable', 'string', 'max:40'],
            'termasuk_pencilan' => ['nullable', 'boolean'],
        ]);
        if (empty($validated['kode']) && empty($validated['item_id'])) {
            return response()->json(['message' => 'Isi parameter kode atau item_id.', 'errors' => ['kode' => ['Isi parameter kode atau item_id.']]], 422);
        }

        $kabkota = (string) ($validated['kabkota'] ?? config('siskaperbapo.kabkota'));
        $interval = (string) ($validated['interval'] ?? 'bulanan');
        $kodes = array_values(array_filter(array_map('trim', explode(',', (string) ($validated['kode'] ?? '')))));
        $ids = array_values(array_filter(
            array_map(
                static fn (string $v): int => ctype_digit(trim($v)) ? (int) trim($v) : 0,
                explode(',', (string) ($validated['item_id'] ?? ''))
            ),
            static fn (int $id): bool => $id > 0
        ));

        $query = ExtPriceObservation::query()
            ->where('source', 'siskaperbapo')->where('level', 'konsumen')
            ->where('kabkota', $kabkota)->where('market', '')
            ->where(function ($q) use ($kodes, $ids): void {
                if ($kodes === [] && $ids === []) {
                    $q->whereRaw('1 = 0');

                    return;
                }
                if ($kodes !== []) {
                    $q->orWhereIn('kode', $kodes);
                }
                if ($ids !== []) {
                    $q->orWhereIn('source_item_id', $ids);
                }
            })
            ->when(isset($validated['from']), fn ($q) => $q->where('date', '>=', $validated['from']))
            ->when(isset($validated['to']), fn ($q) => $q->where('date', '<=', $validated['to']));

        // Pencilan (lonjakan singkat yang kembali) dikeluarkan secara bawaan.
        $withOutliers = (bool) ($validated['termasuk_pencilan'] ?? false);
        $excluded = $withOutliers ? 0 : (clone $query)->where('is_outlier', true)->count();
        if (! $withOutliers) {
            $query->where('is_outlier', false);
        }

        if ($interval === 'harian') {
            $rows = $query->orderBy('date')->get(['date', 'source_item_id', 'kode', 'item_name', 'unit', 'price', 'is_outlier', 'outlier_reason'])
                ->map(fn (ExtPriceObservation $r): array => [
                    'periode' => Carbon::parse((string) $r->date)->toDateString(),
                    'item_id' => $r->source_item_id,
                    'kode' => $r->kode,
                    'nama' => $r->item_name,
                    'satuan' => $r->unit,
                    'harga' => $r->price,
                    'pencilan' => (bool) $r->is_outlier,
                    'alasan_pencilan' => $r->outlier_reason,
                ]);
        } else {
            $rows = $query
                ->toBase()
                ->groupBy(DB::raw("to_char(date, 'YYYY-MM')"), 'source_item_id', 'kode', 'item_name', 'unit')
                ->orderBy(DB::raw("to_char(date, 'YYYY-MM')"))
                ->get([
                    DB::raw("to_char(date, 'YYYY-MM') as periode"),
                    'source_item_id', 'kode', 'item_name', 'unit',
                    DB::raw('round(avg(price)::numeric, 0) as harga'),
                    DB::raw('min(price) as harga_min'),
                    DB::raw('max(price) as harga_maks'),
                    DB::raw('count(*) as jumlah_hari'),
                ])
                ->map(fn (object $r): array => [
                    'periode' => $r->periode,
                    'item_id' => (int) $r->source_item_id,
                    'kode' => $r->kode,
                    'nama' => $r->item_name,
                    'satuan' => $r->unit,
                    'harga' => (float) $r->harga,
                    'harga_min' => (float) $r->harga_min,
                    'harga_maks' => (float) $r->harga_maks,
                    'jumlah_hari' => (int) $r->jumlah_hari,
                ]);
        }

        return response()->json([
            'status' => 'ok',
            'data' => $rows->values(),
            'meta' => $this->meta($kabkota) + [
                'interval' => $interval,
                'pencilan_dikeluarkan' => $excluded,
                'catatan_pencilan' => 'Lonjakan singkat yang langsung kembali (kemungkinan salah input di sumber) dikeluarkan; tambahkan termasuk_pencilan=1 untuk menyertakan.',
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private function meta(string $kabkota): array
    {
        $snap = ExtPriceSnapshot::where('source', 'siskaperbapo')->where('kabkota', $kabkota)->where('market', '');
        $lastRun = ExtFetchRun::where('source', 'siskaperbapo')->whereNotNull('finished_at')->latest('finished_at')->first();

        return [
            'sumber' => 'SISKAPERBAPO',
            'atribusi' => (string) config('siskaperbapo.attribution'),
            'tingkat' => 'konsumen',
            'kabkota' => $kabkota,
            'catatan' => 'Rata-rata harga konsumen dari pasar yang dipantau; susunan pasar dapat berubah antartahun.',
            'tanggal_awal' => (clone $snap)->where('status', 'ok')->min('date'),
            'tanggal_akhir' => (clone $snap)->where('status', 'ok')->max('date'),
            'jumlah_tanggal' => (clone $snap)->where('status', 'ok')->count(),
            'penarikan_terakhir' => $lastRun?->finished_at?->toIso8601String(),
        ];
    }
}
