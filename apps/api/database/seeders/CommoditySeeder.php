<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Commodity;
use Illuminate\Database\Seeder;

class CommoditySeeder extends Seeder
{
    /**
     * Kode komoditas dari enum lama. Kelompok `lainnya` ditambahkan di luar
     * tiga kelompok utama untuk menampung `lainnya` & `non_komoditas`.
     * `bps_kbli` masih kosong — perlu dicocokkan dengan klasifikasi BPS (KONFIRMASI).
     *
     * @var list<array{code: string, name: string, group: string}>
     */
    private const COMMODITIES = [
        ['code' => 'padi', 'name' => 'Padi', 'group' => 'pangan'],
        ['code' => 'jagung', 'name' => 'Jagung', 'group' => 'pangan'],
        ['code' => 'kedelai', 'name' => 'Kedelai', 'group' => 'pangan'],
        ['code' => 'edamame', 'name' => 'Edamame', 'group' => 'pangan'],
        ['code' => 'tembakau', 'name' => 'Tembakau', 'group' => 'perkebunan'],
        ['code' => 'tebu', 'name' => 'Tebu', 'group' => 'perkebunan'],
        ['code' => 'cabai', 'name' => 'Cabai', 'group' => 'hortikultura'],
        ['code' => 'hortikultura', 'name' => 'Hortikultura lainnya', 'group' => 'hortikultura'],
        ['code' => 'lainnya', 'name' => 'Lainnya', 'group' => 'lainnya'],
        ['code' => 'non_komoditas', 'name' => 'Non-komoditas', 'group' => 'lainnya'],
    ];

    public function run(): void
    {
        foreach (self::COMMODITIES as $commodity) {
            Commodity::updateOrCreate(
                ['code' => $commodity['code']],
                ['name' => $commodity['name'], 'group' => $commodity['group'], 'is_active' => true]
            );
        }

        $this->command?->info('Komoditas termuat: '.Commodity::count().' baris.');
    }
}
