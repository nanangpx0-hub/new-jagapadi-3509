<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BpsRelease;
use App\Models\Commodity;
use App\Models\CropPhase;
use App\Models\District;
use App\Models\KsaMonthly;
use App\Models\KsaPhase;
use App\Models\ReferenceImport;
use App\Models\User;
use App\Services\ReferenceImportHistory;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Data referensi BPS (KSA, dan subsequently LBS/rilis) — P0-1.
 *
 * Pembaca berkas memakai fgetcsv bawaan PHP. XLSX belum didukung karena belum
 * ada library pembaca XLSX di composer.json (dicatat sebagai tugas lanjutan).
 */
final class ReferenceController extends Controller
{
    public function __construct(private readonly ReferenceImportHistory $importHistory) {}

    /** Peta kode kecamatan BPS & Kemendagri -> id (J-9). */
    private function districtCodeMap(): array
    {
        $map = District::pluck('id', 'code')->all();
        foreach (District::whereNotNull('kemendagri_code')->get(['id', 'kemendagri_code']) as $district) {
            $map[(string) $district->kemendagri_code] = (int) $district->id;
        }

        return $map;
    }

    /** Riwayat impor referensi (J-5). */
    public function imports(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'data' => ReferenceImport::with('importedBy:id,name')
                ->orderByDesc('created_at')
                ->limit(100)
                ->get(),
        ]);
    }

    /** Kolom wajib pada berkas impor KSA. */
    private const KSA_COLUMNS = [
        'kode_kecamatan', 'tahun', 'bulan', 'komoditas',
        'luas_panen_ha', 'luas_puso_ha', 'luas_bera_ha', 'luas_tanam_ha',
        'produksi_ton', 'status_rilis', 'tanggal_rilis', 'versi',
    ];

    public function ksaIndex(Request $request): JsonResponse
    {
        $query = KsaMonthly::with('district')->orderBy('year')->orderBy('month')->orderBy('commodity');

        if ($request->filled('tahun')) {
            $query->where('year', (int) $request->query('tahun'));
        }
        if ($request->filled('bulan')) {
            $query->where('month', (int) $request->query('bulan'));
        }
        if ($request->filled('komoditas')) {
            $query->where('commodity', (string) $request->query('komoditas'));
        }
        if ($request->filled('kecamatan')) {
            $code = (string) $request->query('kecamatan');
            $districtIds = District::where('code', $code)->pluck('id');
            $query->whereIn('district_id', $districtIds);
        }

        $rows = $query->get()->map(static function (KsaMonthly $row): array {
            $data = $row->toArray();
            $data['kode_kecamatan'] = $row->district?->code;
            $data['is_simulated'] = $row->isSimulated();
            unset($data['district']);

            return $data;
        })->values()->all();

        return response()->json([
            'status' => 'ok',
            'data' => $rows,
            'meta' => ['total' => count($rows)],
        ]);
    }

    /** Impor rilis resmi BPS (ARAM/ATAP) dari CSV (P2-5). */
    public function bpsReleasesImport(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'extensions:csv,txt', 'max:5120'],
        ]);

        /** @var User $user */
        $user = $request->user();
        /** @var UploadedFile $file */
        $file = $validated['file'];
        $importHash = $this->importHistory->start($file, $request->boolean('force'));
        $handle = fopen($file->getRealPath(), 'r');
        if ($handle === false) {
            throw ValidationException::withMessages(['file' => ['Berkas tidak dapat dibaca.']]);
        }

        $inserted = 0;
        $updated = 0;
        /** @var list<array{baris: int, alasan: string}> $rejected */
        $rejected = [];
        try {
            $header = fgetcsv($handle);
            if ($header === false) {
                throw ValidationException::withMessages(['file' => ['Berkas CSV kosong.']]);
            }
            $header = array_map(
                static fn ($h): string => strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))),
                $header
            );
            $expected = ['indikator', 'komoditas', 'tahun', 'periode', 'nilai', 'status', 'sumber'];
            if (count(array_diff($expected, $header)) > 0) {
                throw ValidationException::withMessages(['file' => ['Kolom wajib: '.implode(', ', $expected)]]);
            }

            $line = 1;
            while (($row = fgetcsv($handle)) !== false) {
                $line++;
                if (count(array_filter($row, static fn ($v): bool => trim((string) $v) !== '')) === 0) {
                    continue;
                }
                $data = [];
                foreach ($header as $index => $column) {
                    $data[$column] = trim((string) ($row[$index] ?? ''));
                }
                $year = filter_var($data['tahun'], FILTER_VALIDATE_INT);
                $value = filter_var($data['nilai'], FILTER_VALIDATE_FLOAT);
                if ($data['indikator'] === '' || $data['periode'] === ''
                    || $year === false || $year < 2000 || $year > 2100
                    || $value === false || ! in_array(strtoupper($data['status']), ['ARAM', 'ATAP'], true)) {
                    $rejected[] = ['baris' => $line, 'alasan' => 'Data rilis BPS tidak valid.'];

                    continue;
                }

                $attributes = [
                    'indicator' => strtolower($data['indikator']),
                    'commodity' => strtolower($data['komoditas'] !== '' ? $data['komoditas'] : 'padi'),
                    'year' => (int) $year,
                    'period' => strtoupper($data['periode']),
                ];
                $exists = BpsRelease::where($attributes)->exists();
                BpsRelease::updateOrCreate($attributes, [
                    'value' => (float) $value,
                    'status' => strtoupper($data['status']),
                    'source' => $data['sumber'] !== '' ? $data['sumber'] : null,
                ]);
                if ($exists) {
                    $updated++;
                } else {
                    $inserted++;
                }
            }
        } finally {
            fclose($handle);
        }

        activity('reference-data')
            ->causedBy($user)
            ->withProperties(['inserted' => $inserted, 'updated' => $updated, 'rejected' => count($rejected)])
            ->log('Impor rilis BPS (ARAM/ATAP) dari CSV.');
        $this->importHistory->finish('bps_release', $file->getClientOriginalName(), $importHash, $inserted + $updated + count($rejected), $inserted, $updated, $rejected, $user);

        return response()->json([
            'status' => 'ok',
            'data' => ['inserted' => $inserted, 'updated' => $updated, 'rejected' => $rejected],
        ]);
    }

    /** Impor Luas Baku Sawah (LBS) per kecamatan dari CSV (P1-3). */
    public function lbsImport(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'extensions:csv,txt', 'max:5120'],
        ]);

        /** @var User $user */
        $user = $request->user();
        /** @var UploadedFile $file */
        $file = $validated['file'];
        $importHash = $this->importHistory->start($file, $request->boolean('force'));
        $handle = fopen($file->getRealPath(), 'r');
        if ($handle === false) {
            throw ValidationException::withMessages(['file' => ['Berkas tidak dapat dibaca.']]);
        }

        $inserted = 0;
        $rejected = [];
        try {
            $header = fgetcsv($handle);
            if ($header === false) {
                throw ValidationException::withMessages(['file' => ['Berkas CSV kosong.']]);
            }
            $header = array_map(
                static fn ($h): string => strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))),
                $header
            );
            $expected = ['kode_kecamatan', 'luas_baku_ha', 'sumber', 'tahun'];
            if (count(array_diff($expected, $header)) > 0) {
                throw ValidationException::withMessages([
                    'file' => ['Kolom wajib: '.implode(', ', $expected)],
                ]);
            }

            $districts = collect($this->districtCodeMap());
            $line = 1;
            while (($row = fgetcsv($handle)) !== false) {
                $line++;
                if (count(array_filter($row, static fn ($v): bool => trim((string) $v) !== '')) === 0) {
                    continue;
                }
                $data = [];
                foreach ($header as $index => $column) {
                    $data[$column] = trim((string) ($row[$index] ?? ''));
                }
                if (! $districts->has($data['kode_kecamatan'])
                    || ! is_numeric($data['luas_baku_ha'])
                    || (float) $data['luas_baku_ha'] < 0
                    || ! is_numeric($data['tahun'])) {
                    $rejected[] = ['baris' => $line, 'alasan' => 'Data LBS tidak valid.'];

                    continue;
                }

                District::where('id', $districts[$data['kode_kecamatan']])->update([
                    'lbs_ha' => (float) $data['luas_baku_ha'],
                    'lbs_source' => $data['sumber'] !== '' ? $data['sumber'] : null,
                    'lbs_year' => (int) $data['tahun'],
                ]);
                $inserted++;
            }
        } finally {
            fclose($handle);
        }

        activity('reference-data')
            ->causedBy($user)
            ->withProperties(['updated' => $inserted, 'rejected' => count($rejected)])
            ->log('Impor Luas Baku Sawah (LBS) dari CSV.');
        $this->importHistory->finish('lbs', $file->getClientOriginalName(), $importHash, $inserted + count($rejected), 0, $inserted, $rejected, $user);

        return response()->json([
            'status' => 'ok',
            'data' => ['updated' => $inserted, 'rejected' => $rejected],
        ]);
    }

    /** Metadata SDI (read-only) dari konfigurasi (P3-1). */
    public function metadata(): JsonResponse
    {
        /** @var array<string, mixed> $metadata */
        $metadata = config('sdi', []);

        return response()->json([
            'status' => 'ok',
            'data' => $metadata,
        ]);
    }

    /** Daftar komoditas aktif — satu sumber kebenaran (P1-5). */
    public function commodities(): JsonResponse
    {
        $rows = Commodity::where('is_active', true)->orderBy('group')->orderBy('code')->get([
            'code', 'name', 'group', 'bps_kbli',
        ]);

        return response()->json([
            'status' => 'ok',
            'data' => $rows,
            'meta' => ['total' => $rows->count()],
        ]);
    }

    /** Daftar fase KSA yang aktif untuk satu komoditas (P1-2). */
    public function ksaPhases(Request $request): JsonResponse
    {
        $commodity = strtolower(trim((string) $request->query('commodity', 'padi')));
        $rows = KsaPhase::where('commodity', $commodity)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['code', 'label', 'sort_order']);

        return response()->json([
            'status' => 'ok',
            'data' => $rows,
            'meta' => ['commodity' => $commodity, 'total' => $rows->count()],
        ]);
    }

    /** Daftar fase tanaman (pertumbuhan OPT) yang aktif untuk satu komoditas. */
    public function cropPhases(Request $request): JsonResponse
    {
        $commodity = strtolower(trim((string) $request->query('commodity', 'padi')));
        if ($commodity === '') {
            $commodity = 'padi';
        }

        $rows = CropPhase::where('commodity', $commodity)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['code', 'label', 'sort_order']);

        $fallback = false;
        if ($rows->isEmpty()) {
            $rows = CropPhase::where('commodity', 'lainnya')
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->get(['code', 'label', 'sort_order']);
            $fallback = true;
        }

        $meta = [
            'commodity' => $commodity,
            'total' => $rows->count(),
        ];
        if ($fallback) {
            $meta['fallback'] = true;
        }

        return response()->json([
            'status' => 'ok',
            'data' => $rows,
            'meta' => $meta,
        ]);
    }

    public function ksaImport(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'extensions:csv,txt', 'max:5120'],
        ]);

        /** @var User $user */
        $user = $request->user();
        /** @var UploadedFile $file */
        $file = $validated['file'];
        $importHash = $this->importHistory->start($file, $request->boolean('force'));

        $handle = fopen($file->getRealPath(), 'r');
        if ($handle === false) {
            throw ValidationException::withMessages(['file' => ['Berkas tidak dapat dibaca.']]);
        }

        $inserted = 0;
        $updated = 0;
        /** @var list<array{baris: int, alasan: string}> $rejected */
        $rejected = [];

        try {
            $header = fgetcsv($handle);
            if ($header === false) {
                throw ValidationException::withMessages(['file' => ['Berkas CSV kosong.']]);
            }
            $header = array_map(static fn ($h): string => strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $header);

            foreach ($header as $column) {
                if (! in_array($column, self::KSA_COLUMNS, true)) {
                    throw ValidationException::withMessages([
                        'file' => ['Kolom tidak dikenal: '.$column.'. Kolom wajib: '.implode(', ', self::KSA_COLUMNS)],
                    ]);
                }
            }

            $districtCodes = $this->districtCodeMap();
            $line = 1;

            DB::transaction(function () use ($handle, $header, $districtCodes, $user, &$line, &$inserted, &$updated, &$rejected): void {
                while (($row = fgetcsv($handle)) !== false) {
                    $line++;
                    if (count(array_filter($row, static fn ($v): bool => trim((string) $v) !== '')) === 0) {
                        continue;
                    }

                    $data = [];
                    foreach ($header as $index => $column) {
                        $data[$column] = trim((string) ($row[$index] ?? ''));
                    }

                    $alasan = $this->validateRow($data, $districtCodes);
                    if ($alasan !== null) {
                        $rejected[] = ['baris' => $line, 'alasan' => $alasan];

                        continue;
                    }

                    $districtId = (int) $districtCodes[$data['kode_kecamatan']];
                    $attributes = [
                        'district_id' => $districtId,
                        'year' => (int) $data['tahun'],
                        'month' => (int) $data['bulan'],
                        'commodity' => strtolower($data['komoditas']),
                    ];
                    $statusRilis = $data['status_rilis'] !== '' ? $data['status_rilis'] : 'sementara';
                    $values = [
                        'harvest_area_ha' => (float) $data['luas_panen_ha'],
                        'puso_area_ha' => (float) $data['luas_puso_ha'],
                        'bera_area_ha' => (float) $data['luas_bera_ha'],
                        'planted_area_ha' => (float) $data['luas_tanam_ha'],
                        'estimated_production_ton' => (float) $data['produksi_ton'],
                        'source' => 'impor_bps',
                        'release_status' => $statusRilis,
                        'released_at' => $data['tanggal_rilis'] !== '' ? Carbon::parse($data['tanggal_rilis'])->toDateString() : null,
                        'data_version' => $data['versi'] !== '' ? $data['versi'] : null,
                        'imported_by' => $user->id,
                        'imported_at' => now(),
                    ];

                    $existing = KsaMonthly::where($attributes)->exists();
                    KsaMonthly::updateOrCreate($attributes, $values);
                    if ($existing) {
                        $updated++;
                    } else {
                        $inserted++;
                    }
                }
            });
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw ValidationException::withMessages([
                'file' => ['Gagal memproses berkas CSV: '.$e->getMessage()],
            ]);
        } finally {
            fclose($handle);
        }

        activity('reference-data')
            ->causedBy($user)
            ->withProperties([
                'inserted' => $inserted,
                'updated' => $updated,
                'rejected' => count($rejected),
                'filename' => $file->getClientOriginalName(),
            ])
            ->log('Impor data KSA bulanan dari CSV.');
        $this->importHistory->finish('ksa', $file->getClientOriginalName(), $importHash, $inserted + $updated + count($rejected), $inserted, $updated, $rejected, $user);

        return response()->json([
            'status' => 'ok',
            'data' => [
                'inserted' => $inserted,
                'updated' => $updated,
                'rejected' => $rejected,
            ],
        ]);
    }

    /**
     * Validasi satu baris. Mengembalikan null bila valid, atau teks alasan.
     *
     * @param  array<string, int>  $districtCodes
     */
    private function validateRow(array $data, array $districtCodes): ?string
    {
        foreach (self::KSA_COLUMNS as $column) {
            if (! array_key_exists($column, $data)) {
                return 'Kolom '.$column.' tidak ditemukan pada baris.';
            }
        }

        if ($data['kode_kecamatan'] === '' || ! array_key_exists($data['kode_kecamatan'], $districtCodes)) {
            return 'Kode kecamatan tidak ditemukan: '.$data['kode_kecamatan'];
        }

        $year = filter_var($data['tahun'], FILTER_VALIDATE_INT);
        if ($year === false || $year < 2000 || $year > 2100) {
            return 'Tahun tidak wajar: '.$data['tahun'];
        }

        $month = filter_var($data['bulan'], FILTER_VALIDATE_INT);
        if ($month === false || $month < 1 || $month > 12) {
            return 'Bulan harus 1–12: '.$data['bulan'];
        }

        if ($data['komoditas'] === '') {
            return 'Komoditas wajib diisi.';
        }

        foreach (['luas_panen_ha', 'luas_puso_ha', 'luas_bera_ha', 'luas_tanam_ha', 'produksi_ton'] as $numeric) {
            if (! is_numeric($data[$numeric]) || (float) $data[$numeric] < 0) {
                return $numeric.' harus berupa angka ≥ 0: '.$data[$numeric];
            }
        }

        if ($data['status_rilis'] !== '' && ! in_array($data['status_rilis'], ['sementara', 'tetap', 'simulasi'], true)) {
            return 'Status rilis tidak dikenal: '.$data['status_rilis'];
        }

        if ($data['tanggal_rilis'] !== '') {
            try {
                Carbon::parse($data['tanggal_rilis']);
            } catch (Throwable) {
                return 'Tanggal rilis tidak valid: '.$data['tanggal_rilis'];
            }
        }

        return null;
    }
}
