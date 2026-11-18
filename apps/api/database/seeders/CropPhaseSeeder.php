<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\CropPhase;
use Illuminate\Database\Seeder;

class CropPhaseSeeder extends Seeder
{
    /**
     * Daftar fase pertumbuhan tanaman untuk pengamatan OPT.
     * DEFAULT SEMENTARA — perlu dikonfirmasi ke POPT / Dinas Tanaman Pangan,
     * Hortikultura dan Perkebunan Kabupaten Jember.
     *
     * @var array<string, list<array{code: string, label: string}>>
     */
    private const PHASES = [
        'padi' => [
            ['code' => 'persemaian', 'label' => 'Persemaian'],
            ['code' => 'vegetatif_awal', 'label' => 'Vegetatif Awal (Anakan Aktif)'],
            ['code' => 'anakan_maksimum', 'label' => 'Anakan Maksimum'],
            ['code' => 'primordia_bunting', 'label' => 'Primordia / Bunting'],
            ['code' => 'berbunga', 'label' => 'Berbunga'],
            ['code' => 'pemasakan', 'label' => 'Pemasakan (Masak Susu – Kuning)'],
            ['code' => 'panen', 'label' => 'Masak Penuh / Panen'],
        ],
        'jagung' => [
            ['code' => 'vegetatif_awal', 'label' => 'Vegetatif Awal (VE–V6)'],
            ['code' => 'vegetatif_akhir', 'label' => 'Vegetatif Akhir (V7–VT)'],
            ['code' => 'berbunga', 'label' => 'Berbunga / Keluar Rambut (R1)'],
            ['code' => 'pengisian_biji', 'label' => 'Pengisian Biji (R2–R4)'],
            ['code' => 'panen', 'label' => 'Masak Fisiologis / Panen (R5–R6)'],
        ],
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
        }

        $this->command?->info('Fase tanaman termuat: '.CropPhase::count().' baris.');
    }
}
