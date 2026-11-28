<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ubinan_samples', function (Blueprint $table): void {
            $table->id();
            $table->smallInteger('tahun');
            $table->smallInteger('subround'); // 1 | 2 | 3
            $table->string('komoditas_kode', 50);
            $table->foreignId('district_id')->constrained('districts')->cascadeOnDelete();
            $table->string('kode_desa_segmen', 30);
            $table->string('kode_bs_subsegmen', 30);
            $table->string('jenis_sampel', 20); // utama | cadangan
            $table->string('status_dokumen', 60);
            $table->boolean('is_final')->default(false);
            $table->smallInteger('bulan_panen')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lon', 10, 7)->nullable();
            $table->decimal('berat_plot_kg', 10, 4)->nullable();
            $table->decimal('luas_plot_m2', 8, 2)->nullable();
            $table->decimal('provitas_ku_ha', 10, 4)->nullable();
            $table->jsonb('raw_payload')->nullable();
            $table->string('source_file', 255);
            $table->char('source_sha256', 64);
            $table->timestamps();

            $table->unique(
                ['tahun', 'subround', 'komoditas_kode', 'kode_desa_segmen', 'kode_bs_subsegmen', 'jenis_sampel'],
                'ubinan_samples_unique'
            );
            $table->index(['tahun', 'subround', 'komoditas_kode', 'is_final'], 'ubinan_samples_filter_idx');
            $table->index(['district_id', 'komoditas_kode'], 'ubinan_samples_dist_kom_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ubinan_samples');
    }
};
