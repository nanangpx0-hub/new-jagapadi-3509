<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\KsaPhase;
use Illuminate\Database\Seeder;

class KsaPhaseSeeder extends Seeder
{
    /**
     * Daftar awal fase KSA. KODE NUMERIK dan daftar jagung adalah
     * DEFAULT SEMENTARA — wajib dicocokkan dengan pedoman KSA terbaru
     * Fungsi Statistik Produksi BPS Kabupaten Jember (lihat KONFIRMASI-METODOLOGI.md).
     *
     * @var array<string, list<array{code: int, label: string}>>
     */
    private const PHASES = [
        'padi' => [
            ['code' => 1, 'label' => 'Persiapan Lahan'],
            ['code' => 2, 'label' => 'Vegetatif 1'],
            ['code' => 3, 'label' => 'Vegetatif 2'],
            ['code' => 4, 'label' => 'Generatif'],
            ['code' => 5, 'label' => 'Panen'],
            ['code' => 6, 'label' => 'Bera'],
            ['code' => 7, 'label' => 'Puso'],
            ['code' => 8, 'label' => 'Bukan Sawah'],
            ['code' => 9, 'label' => 'Sawah ditanami selain padi'],
        ],
        'jagung' => [
            ['code' => 1, 'label' => 'Persiapan Lahan'],
            ['code' => 2, 'label' => 'Vegetatif 1'],
            ['code' => 3, 'label' => 'Vegetatif 2'],
            ['code' => 4, 'label' => 'Generatif'],
            ['code' => 5, 'label' => 'Panen'],
            ['code' => 6, 'label' => 'Bera'],
            ['code' => 7, 'label' => 'Puso'],
            ['code' => 8, 'label' => 'Bukan Sawah'],
            ['code' => 9, 'label' => 'Sawah ditanami selain padi'],
        ],
    ];

    public function run(): void
    {
        foreach (self::PHASES as $commodity => $phases) {
            foreach ($phases as $index => $phase) {
                KsaPhase::updateOrCreate(
                    ['commodity' => $commodity, 'code' => $phase['code']],
                    [
                        'label' => $phase['label'],
                        'sort_order' => $index + 1,
                        'is_active' => true,
                    ]
                );
            }
        }

        $this->command?->info('Fase KSA termuat: '.KsaPhase::count().' baris.');
    }
}
