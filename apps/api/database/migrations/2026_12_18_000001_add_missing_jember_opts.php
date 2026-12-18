<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Menambah OPT penting yang belum ada di master: tungro, wereng hijau,
 * kerdil rumput/hampa, hawar pelepah, penggerek batang padi putih,
 * penggerek batang jagung, kepik polong, karat daun kedelai, dan tiga gulma.
 *
 * Data diambil dari database/data/opts.json. Baris hanya ditambahkan bila
 * kodenya belum ada (termasuk yang sudah dihapus lunak), sehingga suntingan
 * admin di produksi tidak tertimpa. ETL sengaja dikosongkan sampai ada
 * angka resmi dari POPT.
 */
return new class extends Migration
{
    private const CODES = [
        'OPT-PADI-TGR',
        'OPT-PADI-WH',
        'OPT-PADI-KRD',
        'OPT-PADI-HPL',
        'OPT-PADI-PBPP',
        'OPT-JAG-PBJ',
        'OPT-KED-KPL',
        'OPT-KED-KRT',
        'OPT-GUL-JJG',
        'OPT-GUL-ECP',
        'OPT-GUL-TKI',
    ];

    private const FIELDS = [
        'code', 'name', 'scientific_name', 'local_name', 'category', 'danger_level',
        'target_crop', 'description', 'attack_signs', 'management',
    ];

    public function up(): void
    {
        /** @var list<array<string, mixed>> $items */
        $items = json_decode((string) file_get_contents(database_path('data/opts.json')), true);
        $now = now();

        foreach ($items as $item) {
            if (! in_array($item['code'], self::CODES, true)) {
                continue;
            }
            if (DB::table('opts')->where('code', $item['code'])->exists()) {
                continue;
            }

            $row = array_intersect_key($item, array_flip(self::FIELDS));
            DB::table('opts')->insert($row + [
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        $dipakai = DB::table('reports')->whereIn('opt_id', DB::table('opts')->select('id')->whereIn('code', self::CODES))->exists();
        if ($dipakai) {
            return; // jangan hapus OPT yang sudah dirujuk laporan
        }

        DB::table('opts')->whereIn('code', self::CODES)->delete();
    }
};
