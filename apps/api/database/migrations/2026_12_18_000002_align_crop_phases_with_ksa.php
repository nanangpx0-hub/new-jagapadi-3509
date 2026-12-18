<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Menyamakan pilihan "Fase tanaman" pada laporan OPT padi dan jagung dengan
 * fase Kerangka Sampel Area (KSA) BPS. Fase KSA non-tanam (Bera, Bukan Sawah,
 * Sawah ditanami selain padi) tidak dipakai karena laporan OPT selalu terkait
 * tanaman yang sedang diamati.
 *
 * Laporan lama dipetakan ke fase KSA terdekat. Kode lama dinonaktifkan,
 * bukan dihapus, agar riwayat tetap terbaca.
 */
return new class extends Migration
{
    /** @var list<array{code: string, label: string}> */
    private const KSA = [
        ['code' => 'persiapan_lahan', 'label' => 'Persiapan Lahan'],
        ['code' => 'vegetatif_1', 'label' => 'Vegetatif 1'],
        ['code' => 'vegetatif_2', 'label' => 'Vegetatif 2'],
        ['code' => 'generatif', 'label' => 'Generatif'],
        ['code' => 'panen', 'label' => 'Panen'],
        ['code' => 'puso', 'label' => 'Puso'],
    ];

    /** @var array<string, array<string, string>> */
    private const PEMETAAN = [
        'padi' => [
            'persemaian' => 'persiapan_lahan',
            'vegetatif_awal' => 'vegetatif_1',
            'anakan_maksimum' => 'vegetatif_2',
            'primordia_bunting' => 'generatif',
            'berbunga' => 'generatif',
            'pemasakan' => 'generatif',
        ],
        'jagung' => [
            'vegetatif_awal' => 'vegetatif_1',
            'vegetatif_akhir' => 'vegetatif_2',
            'berbunga' => 'generatif',
            'pengisian_biji' => 'generatif',
        ],
    ];

    public function up(): void
    {
        $now = now();
        $kodeKsa = array_column(self::KSA, 'code');

        foreach (array_keys(self::PEMETAAN) as $commodity) {
            foreach (self::KSA as $index => $phase) {
                DB::table('crop_phases')->updateOrInsert(
                    ['commodity' => $commodity, 'code' => $phase['code']],
                    ['label' => $phase['label'], 'sort_order' => $index + 1, 'is_active' => true, 'updated_at' => $now, 'created_at' => $now],
                );
            }

            DB::table('crop_phases')
                ->where('commodity', $commodity)
                ->whereNotIn('code', $kodeKsa)
                ->update(['is_active' => false, 'updated_at' => $now]);

            foreach (self::PEMETAAN[$commodity] as $lama => $baru) {
                DB::table('report_pest_details')
                    ->where('crop_type', $commodity)
                    ->where('crop_phase', $lama)
                    ->update(['crop_phase' => $baru]);
            }
        }
    }

    public function down(): void
    {
        // Data laporan yang sudah dipetakan tidak dikembalikan; hanya daftar pilihannya.
        foreach (array_keys(self::PEMETAAN) as $commodity) {
            DB::table('crop_phases')
                ->where('commodity', $commodity)
                ->whereIn('code', array_keys(self::PEMETAAN[$commodity]))
                ->update(['is_active' => true]);

            DB::table('crop_phases')
                ->where('commodity', $commodity)
                ->whereIn('code', ['persiapan_lahan', 'vegetatif_1', 'vegetatif_2', 'generatif', 'puso'])
                ->update(['is_active' => false]);
        }
    }
};
