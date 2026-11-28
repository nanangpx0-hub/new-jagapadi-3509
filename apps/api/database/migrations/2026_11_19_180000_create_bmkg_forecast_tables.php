<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Prakiraan cuaca BMKG per desa (slot 3 jam) dan riwayat penarikan.
     * Prakiraan BUKAN observasi; jangan digabung dengan luas terdampak laporan.
     */
    public function up(): void
    {
        Schema::create('bmkg_forecasts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('district_id')->constrained('districts')->cascadeOnDelete();
            $table->foreignId('village_id')->constrained('villages')->cascadeOnDelete();
            $table->string('adm4', 20);
            $table->timestampTz('valid_at');          // awal slot, UTC
            $table->timestampTz('analysis_at')->nullable(); // waktu produksi prakiraan BMKG, UTC
            $table->decimal('t_c', 5, 1)->nullable();
            $table->unsignedTinyInteger('hu_pct')->nullable();
            $table->decimal('tp_mm', 7, 2)->nullable();
            $table->unsignedSmallInteger('weather_code')->nullable();
            $table->string('weather_desc', 60)->nullable();
            $table->decimal('ws_kmh', 5, 1)->nullable();
            $table->string('wd', 5)->nullable();
            $table->unsignedTinyInteger('tcc_pct')->nullable();
            $table->timestampTz('fetched_at');
            $table->timestamps();

            $table->unique(['village_id', 'valid_at']);
            $table->index(['district_id', 'valid_at']);
            $table->index('valid_at');
        });

        Schema::create('bmkg_fetch_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('dataset', 30)->default('forecast');
            $table->timestampTz('started_at');
            $table->timestampTz('finished_at')->nullable();
            $table->unsignedInteger('villages_total')->default(0);
            $table->unsignedInteger('villages_ok')->default(0);
            $table->unsignedInteger('villages_not_found')->default(0);
            $table->unsignedInteger('villages_failed')->default(0);
            $table->unsignedInteger('slots_saved')->default(0);
            $table->timestampTz('analysis_at')->nullable();
            $table->string('status', 20)->default('berjalan'); // berjalan | selesai | sebagian | gagal
            $table->text('message')->nullable();
            $table->timestamps();

            $table->index(['dataset', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bmkg_fetch_runs');
        Schema::dropIfExists('bmkg_forecasts');
    }
};
