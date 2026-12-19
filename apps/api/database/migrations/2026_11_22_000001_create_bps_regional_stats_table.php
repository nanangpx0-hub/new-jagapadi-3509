<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bps_regional_stats', function (Blueprint $table): void {
            $table->id();
            $table->string('wilayah_level', 10); // prov | kab | kec
            $table->string('wilayah_kode', 10);
            $table->string('wilayah_nama', 120);
            $table->string('indikator', 60);
            $table->string('komoditas', 50);
            $table->smallInteger('tahun');
            $table->string('periode_jenis', 20); // bulan | subround | tahun
            $table->smallInteger('periode'); // 1-12 / 1-3 / 0
            $table->decimal('nilai', 16, 4);
            $table->string('satuan', 30);
            $table->string('status_rilis', 20); // atap | asem | sementara | potensi
            $table->string('data_version', 50);
            $table->string('source_file', 255);
            $table->char('source_sha256', 64);
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(
                ['wilayah_level', 'wilayah_kode', 'indikator', 'komoditas', 'tahun', 'periode_jenis', 'periode'],
                'bps_reg_stats_unique'
            );
            $table->index(['indikator', 'komoditas', 'tahun'], 'bps_reg_stats_ind_kom_thn_idx');
            $table->index(['wilayah_kode', 'tahun'], 'bps_reg_stats_wil_thn_idx');
        });

        // Pastikan komoditas palawija BPS tersedia di master commodities (idempoten).
        $now = now();
        $extraCommodities = [
            ['code' => 'padi_sawah', 'name' => 'Padi Sawah', 'group' => 'pangan', 'pdrb_subkategori' => 'A.1.a'],
            ['code' => 'padi_ladang', 'name' => 'Padi Ladang', 'group' => 'pangan', 'pdrb_subkategori' => 'A.1.a'],
            ['code' => 'ubi_kayu', 'name' => 'Ubi Kayu', 'group' => 'pangan', 'pdrb_subkategori' => 'A.1.a'],
            ['code' => 'kacang_tanah', 'name' => 'Kacang Tanah', 'group' => 'pangan', 'pdrb_subkategori' => 'A.1.a'],
            ['code' => 'ubi_jalar', 'name' => 'Ubi Jalar', 'group' => 'pangan', 'pdrb_subkategori' => 'A.1.a'],
        ];
        foreach ($extraCommodities as $row) {
            if (! DB::table('commodities')->where('code', $row['code'])->exists()) {
                DB::table('commodities')->insert([
                    'code' => $row['code'],
                    'name' => $row['name'],
                    'group' => $row['group'],
                    'pdrb_subkategori' => $row['pdrb_subkategori'],
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bps_regional_stats');
    }
};
