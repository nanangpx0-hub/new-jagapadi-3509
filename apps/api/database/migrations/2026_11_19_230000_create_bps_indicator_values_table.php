<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Nilai tabel dinamis WebAPI BPS (mis. inflasi & IHK Kabupaten Jember).
     * period: 1–12 = bulan, 13 = tahunan (sesuai turtahun BPS).
     */
    public function up(): void
    {
        Schema::create('bps_indicator_values', function (Blueprint $table): void {
            $table->id();
            $table->string('domain', 10);              // 3509
            $table->unsignedInteger('var_id');
            $table->string('var_label', 255);
            $table->string('unit', 60)->nullable();
            $table->string('vervar', 20);              // kode baris (wilayah/kelompok)
            $table->string('vervar_label', 255);
            $table->string('turvar', 20)->default('0');
            $table->string('turvar_label', 255)->nullable();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('period');
            $table->string('period_label', 40)->nullable();
            $table->decimal('value', 14, 4);
            $table->unsignedSmallInteger('base_year')->nullable(); // tahun dasar IHK
            $table->timestampTz('fetched_at');
            $table->timestamps();

            $table->unique(['domain', 'var_id', 'vervar', 'turvar', 'year', 'period'], 'bps_ind_unique');
            $table->index(['var_id', 'year', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bps_indicator_values');
    }
};
