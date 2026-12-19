<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cuaca/iklim harian per kecamatan dari sumber eksternal (era5, chirps, bmkg_station).
     * Estimasi reanalisis/satelit; bukan isian petugas dan bukan angka resmi.
     */
    public function up(): void
    {
        Schema::create('climate_daily', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('district_id')->constrained('districts')->cascadeOnDelete();
            $table->date('date');
            $table->string('source', 20); // era5 | chirps | bmkg_station
            $table->decimal('rain_mm', 7, 2)->nullable();
            $table->decimal('t_max_c', 5, 2)->nullable();
            $table->decimal('t_min_c', 5, 2)->nullable();
            $table->decimal('t_mean_c', 5, 2)->nullable();
            $table->decimal('rh_mean_pct', 5, 2)->nullable();
            $table->decimal('wind_max_kmh', 6, 2)->nullable();
            $table->decimal('et0_mm', 6, 2)->nullable();
            $table->decimal('grid_lat', 9, 6)->nullable();
            $table->decimal('grid_lon', 9, 6)->nullable();
            $table->timestamps();

            $table->unique(['district_id', 'date', 'source']);
            $table->index(['source', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('climate_daily');
    }
};
