<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Penanda pencilan harga (lonjakan singkat yang langsung kembali, kemungkinan
     * salah input di sumber). Nilai asli tetap disimpan; pencilan dikeluarkan dari
     * rata-rata dan grafik secara bawaan.
     */
    public function up(): void
    {
        Schema::table('ext_price_observations', function (Blueprint $table): void {
            $table->boolean('is_outlier')->default(false)->after('price');
            $table->string('outlier_reason', 160)->nullable()->after('is_outlier');
            $table->index(['is_outlier']);
        });
    }

    public function down(): void
    {
        Schema::table('ext_price_observations', function (Blueprint $table): void {
            $table->dropIndex(['is_outlier']);
            $table->dropColumn(['is_outlier', 'outlier_reason']);
        });
    }
};
