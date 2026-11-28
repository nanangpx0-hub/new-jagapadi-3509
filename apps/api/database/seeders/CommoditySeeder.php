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
        ['code' => 'padi', 'name' => 'Padi', 'group' => 'pangan', 'pdrb' => 'A.1.a'],
        ['code' => 'jagung', 'name' => 'Jagung', 'group' => 'pangan', 'pdrb' => 'A.1.a'],
        ['code' => 'kedelai', 'name' => 'Kedelai', 'group' => 'pangan', 'pdrb' => 'A.1.a'],
        ['code' => 'edamame', 'name' => 'Edamame', 'group' => 'pangan', 'pdrb' => 'A.1.a'],
        ['code' => 'tembakau', 'name' => 'Tembakau', 'group' => 'perkebunan', 'pdrb' => 'A.1.c'],
        ['code' => 'tebu', 'name' => 'Tebu', 'group' => 'perkebunan', 'pdrb' => 'A.1.c'],
        ['code' => 'cabai', 'name' => 'Cabai', 'group' => 'hortikultura', 'pdrb' => 'A.1.b'],
        ['code' => 'hortikultura', 'name' => 'Hortikultura lainnya', 'group' => 'hortikultura', 'pdrb' => 'A.1.d'],
        ['code' => 'lainnya', 'name' => 'Lainnya', 'group' => 'lainnya', 'pdrb' => null],
        ['code' => 'non_komoditas', 'name' => 'Non-komoditas', 'group' => 'lainnya', 'pdrb' => null],
        ['code' => 'cabai_rawit', 'name' => 'Cabai Rawit', 'group' => 'hortikultura', 'pdrb' => 'A.1.b'],
        ['code' => 'cabai_besar', 'name' => 'Cabai Besar', 'group' => 'hortikultura', 'pdrb' => 'A.1.b'],
        ['code' => 'bawang_merah', 'name' => 'Bawang Merah', 'group' => 'hortikultura', 'pdrb' => 'A.1.b'],
        ['code' => 'jeruk', 'name' => 'Jeruk', 'group' => 'hortikultura', 'pdrb' => 'A.1.d'],
        ['code' => 'buah_naga', 'name' => 'Buah Naga', 'group' => 'hortikultura', 'pdrb' => 'A.1.d'],
        ['code' => 'pisang', 'name' => 'Pisang', 'group' => 'hortikultura', 'pdrb' => 'A.1.d'],
        ['code' => 'kopi', 'name' => 'Kopi', 'group' => 'perkebunan', 'pdrb' => 'A.1.e'],
        ['code' => 'kakao', 'name' => 'Kakao', 'group' => 'perkebunan', 'pdrb' => 'A.1.e'],
        ['code' => 'karet', 'name' => 'Karet', 'group' => 'perkebunan', 'pdrb' => 'A.1.e'],
        ['code' => 'kelapa', 'name' => 'Kelapa', 'group' => 'perkebunan', 'pdrb' => 'A.1.e'],
    ];

    public function run(): void
    {
        foreach (self::COMMODITIES as $commodity) {
            Commodity::updateOrCreate(
                ['code' => $commodity['code']],
                [
                    'name' => $commodity['name'],
                    'group' => $commodity['group'],
                    'pdrb_subkategori' => $commodity['pdrb'],
                    'is_active' => true,
                ]
            );
        }

        $this->command?->info('Komoditas termuat: '.Commodity::count().' baris.');
    }
}
