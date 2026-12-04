<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Opt;
use App\Services\ImageProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

final class OptController extends Controller
{
    public function __construct(
        private readonly ImageProcessor $imageProcessor,
    ) {}

    /**
     * Menampilkan daftar Master OPT aktif untuk referensi formulir laporan.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Opt::query();

        if ($request->has('category') && $request->filled('category')) {
            $query->where('category', $request->query('category'));
        }

        if ($request->has('target_crop') && $request->filled('target_crop')) {
            $query->where('target_crop', $request->query('target_crop'));
        }

        if ($request->has('search') && $request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('code', 'ilike', "%{$search}%")
                    ->orWhere('scientific_name', 'ilike', "%{$search}%")
                    ->orWhere('local_name', 'ilike', "%{$search}%")
                    ->orWhere('attack_signs', 'ilike', "%{$search}%");
            });
        }

        // Default hanya yang aktif kecuali diminta semua oleh admin
        if (! $request->boolean('all')) {
            $query->where('is_active', true);
        }

        $opts = $query->orderBy('name')->get();

        return response()->json([
            'status' => 'ok',
            'data' => $opts,
        ]);
    }

    /**
     * Detail satu OPT.
     */
    public function show(Opt $opt): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'data' => $opt,
        ]);
    }

    /** Komoditas sasaran yang dikenal katalog OPT pangan (selaras tab komoditas di web). */
    public const TARGET_CROPS = ['padi', 'jagung', 'kedelai', 'ubi_kayu', 'ubi_jalar'];

    /**
     * Aturan validasi bersama untuk tambah/edit OPT dan persetujuan usulan.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function optRules(bool $creating, ?Opt $opt = null): array
    {
        $required = $creating ? 'required' : 'sometimes';

        return [
            'code' => [$required, 'string', 'max:50', Rule::unique('opts', 'code')->ignore($opt?->id)],
            'name' => [$required, 'string', 'max:150'],
            'scientific_name' => ['nullable', 'string', 'max:200'],
            'local_name' => ['nullable', 'string', 'max:200'],
            'category' => [$required, 'string', Rule::in(['hama', 'penyakit', 'gulma'])],
            'danger_level' => ['nullable', 'string', Rule::in(['Rendah', 'Sedang', 'Tinggi'])],
            'target_crop' => [$required, 'string', Rule::in(self::TARGET_CROPS)],
            'etl_reference' => ['nullable', 'numeric', 'min:0'],
            'etl_unit' => ['nullable', 'required_with:etl_reference', 'string', 'max:30'],
            'description' => ['nullable', 'string'],
            'attack_signs' => ['nullable', 'string'],
            'management' => ['nullable', 'string'],
            'recommendations' => ['nullable', 'string'],
            'references' => ['nullable', 'string'],
            'photo_credit' => ['nullable', 'string', 'max:200'],
            'photo_license' => ['nullable', 'string', 'max:60'],
            'photo_license_url' => ['nullable', 'url', 'max:300'],
            'photo_source_url' => ['nullable', 'url', 'max:300'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * Tambah OPT baru (khusus admin/operator).
     */
    public function store(Request $request): JsonResponse
    {
        $opt = Opt::create($request->validate(self::optRules(true)));

        return response()->json([
            'status' => 'ok',
            'message' => 'Master OPT berhasil ditambahkan.',
            'data' => $opt,
        ], 201);
    }

    /**
     * Perbarui OPT (khusus admin/operator).
     */
    public function update(Request $request, Opt $opt): JsonResponse
    {
        $opt->update($request->validate(self::optRules(false, $opt)));

        return response()->json([
            'status' => 'ok',
            'message' => 'Master OPT berhasil diperbarui.',
            'data' => $opt->fresh(),
        ]);
    }

    /**
     * Unggah / ganti foto OPT (WebP ≤1280 px). Atribusi wajib diisi agar sumber foto jelas.
     */
    public function uploadPhoto(Request $request, Opt $opt): JsonResponse
    {
        $validated = $request->validate([
            'photo' => ['required', 'file', 'max:8192'],
            'photo_credit' => ['required', 'string', 'max:200'],
            'photo_license' => ['nullable', 'string', 'max:60'],
            'photo_license_url' => ['nullable', 'url', 'max:300'],
            'photo_source_url' => ['nullable', 'url', 'max:300'],
        ]);

        $stored = $this->imageProcessor->storeAsWebp($request->file('photo'), 'opts');

        // Hapus foto unggahan lama (foto bawaan di /opt/foto/ tidak disentuh).
        $old = (string) $opt->photo_url;
        if (str_starts_with($old, '/storage/opts/')) {
            Storage::disk('public')->delete(substr($old, strlen('/storage/')));
        }

        $opt->update([
            'photo_url' => '/storage/'.$stored['path'],
            'photo_credit' => $validated['photo_credit'],
            'photo_license' => $validated['photo_license'] ?? null,
            'photo_license_url' => $validated['photo_license_url'] ?? null,
            'photo_source_url' => $validated['photo_source_url'] ?? null,
        ]);

        return response()->json([
            'status' => 'ok',
            'message' => 'Foto OPT berhasil diunggah.',
            'data' => $opt->fresh(),
        ]);
    }

    /**
     * Hapus OPT (soft delete, khusus admin).
     */
    public function destroy(Opt $opt): JsonResponse
    {
        $opt->delete();

        return response()->json([
            'status' => 'ok',
            'message' => 'Master OPT berhasil dihapus.',
        ]);
    }
}
