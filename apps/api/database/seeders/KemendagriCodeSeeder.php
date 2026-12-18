<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

/**
 * Mengisi kode Kemendagri (Kepmendagri 300.2.2-2138/2025) untuk 31 kecamatan
 * dan 248 desa/kelurahan Jember. Kode ini dipakai API BMKG (parameter adm4)
 * dan impor KSA berkode Kemendagri.
 *
 * Sumber CSV: database/data/kemendagri-codes-3509.csv (kode_bps, kode_kemendagri,
 * nama_bps, nama_kemendagri), dicocokkan berdasarkan nama per kecamatan.
 */
class KemendagriCodeSeeder extends Seeder
{
    public function run(): void
    {
        Artisan::call('bps:import-kemendagri-codes', [
            'path' => database_path('data/kemendagri-codes-3509.csv'),
        ]);
    }
}
