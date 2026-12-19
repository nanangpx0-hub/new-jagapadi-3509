<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\CropPhase;
use Illuminate\Database\Seeder;

class CropPhaseSeeder extends Seeder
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

    /**
     * Daftar fase pertumbuhan tanaman untuk pengamatan OPT.
     * Padi dan jagung memakai fase KSA; komoditas lain memakai fase agronomis.
     *
     * @var array<string, list<array{code: string, label: string}>>
     */
    private const PHASES = [
        // Padi dan jagung mengikuti fase KSA BPS (tanpa fase non-tanam).
        'padi' => self::KSA,
        'jagung' => self::KSA,
        'kedelai' => [
            ['code' => 'vegetatif', 'label' => 'Vegetatif (VE–Vn)'],
            ['code' => 'berbunga', 'label' => 'Berbunga (R1–R2)'],
            ['code' => 'pembentukan_polong', 'label' => 'Pembentukan Polong (R3–R4)'],
            ['code' => 'pengisian_biji', 'label' => 'Pengisian Biji (R5–R6)'],
            ['code' => 'panen', 'label' => 'Pemasakan / Panen (R7–R8)'],
        ],
        'cabai' => [
            ['code' => 'persemaian', 'label' => 'Persemaian'],
            ['code' => 'vegetatif', 'label' => 'Vegetatif'],
            ['code' => 'berbunga', 'label' => 'Berbunga'],
            ['code' => 'pembentukan_buah', 'label' => 'Pembentukan Buah'],
            ['code' => 'panen', 'label' => 'Panen'],
        ],
        'lainnya' => [
            ['code' => 'vegetatif', 'label' => 'Vegetatif'],
            ['code' => 'generatif', 'label' => 'Generatif'],
            ['code' => 'panen', 'label' => 'Panen'],
        ],
    ];

    public function run(): void
    {
        foreach (self::PHASES as $commodity => $phases) {
            foreach ($phases as $index => $phase) {
                CropPhase::updateOrCreate(
                    ['commodity' => $commodity, 'code' => $phase['code']],
                    [
                        'label' => $phase['label'],
                        'sort_order' => $index + 1,
                        'is_active' => true,
                    ]
                );
            }

            CropPhase::where('commodity', $commodity)
                ->whereNotIn('code', array_column($phases, 'code'))
                ->update(['is_active' => false]);
        }

        $this->command?->info('Fase tanaman termuat: '.CropPhase::count().' baris.');
    }
}
