<?php

declare(strict_types=1);

use Database\Seeders\CropPhaseSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabel referensi fase tanaman untuk pengamatan OPT per komoditas.
     */
    public function up(): void
    {
        Schema::create('crop_phases', function (Blueprint $table): void {
            $table->id();
            $table->string('commodity', 50);
            $table->string('code', 50);
            $table->string('label', 80);
            $table->unsignedSmallInteger('sort_order');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['commodity', 'code']);
            $table->index(['commodity', 'is_active', 'sort_order']);
        });

        // Isi data awal di sini juga: validasi pest_detail.crop_phase menolak
        // semua kode baru bila tabel kosong, sedangkan panduan deploy hanya
        // menjalankan seeder tertentu. Seeder idempoten (updateOrCreate).
        (new CropPhaseSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('crop_phases');
    }
};
