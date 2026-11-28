<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Koreksi isi katalog OPT pada database yang sudah berjalan:
 * - Wereng Batang Coklat: pasangan nama virus tertukar
 *   (grassy stunt = kerdil rumput, ragged stunt = kerdil hampa).
 * - Bulai Jagung: Oomycota bukan jamur sejati.
 * Hanya mengganti potongan teks yang salah, sehingga suntingan lain tidak tertimpa.
 */
return new class extends Migration
{
    /** @var array<string, array{0: string, 1: string}> */
    private const FIXES = [
        'OPT-PADI-WBC' => [
            'vektor virus Kerdil Hampa (grassy stunt) dan Kerdil Rumput (ragged stunt)',
            'vektor virus Kerdil Rumput (grassy stunt) dan Kerdil Hampa (ragged stunt)',
        ],
        'OPT-JAG-BLB' => [
            'Jamur patogen (Oomycota: Peronosporaceae)',
            'Patogen mirip jamur (Oomycota: Peronosporaceae)',
        ],
    ];

    public function up(): void
    {
        foreach (self::FIXES as $code => [$wrong, $right]) {
            DB::table('opts')
                ->where('code', $code)
                ->update(['description' => DB::raw('REPLACE(description, '.DB::getPdo()->quote($wrong).', '.DB::getPdo()->quote($right).')')]);
        }
    }

    public function down(): void
    {
        foreach (self::FIXES as $code => [$wrong, $right]) {
            DB::table('opts')
                ->where('code', $code)
                ->update(['description' => DB::raw('REPLACE(description, '.DB::getPdo()->quote($right).', '.DB::getPdo()->quote($wrong).')')]);
        }
    }
};
