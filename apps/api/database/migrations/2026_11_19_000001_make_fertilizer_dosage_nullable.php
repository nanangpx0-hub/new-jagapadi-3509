<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kolom takaran/satuan/cara aplikasi pupuk tidak lagi wajib diisi dari form.
     * Kolom dipertahankan untuk data lama; dibuat nullable (tanpa default palsu).
     */
    public function up(): void
    {
        Schema::table('report_fertilizer_details', function (Blueprint $table): void {
            $table->decimal('dosage_amount', 10, 2)->nullable()->default(null)->change();
            $table->string('dosage_unit', 50)->nullable()->change();
            // application_method sudah nullable; tidak diubah.
        });
    }

    public function down(): void
    {
        // Isi nilai null agar kolom dapat dikembalikan ke NOT NULL.
        DB::table('report_fertilizer_details')
            ->whereNull('dosage_amount')
            ->update(['dosage_amount' => 0]);

        DB::table('report_fertilizer_details')
            ->where(function ($q): void {
                $q->whereNull('dosage_unit')->orWhere('dosage_unit', '');
            })
            ->update(['dosage_unit' => 'kg/ha']);

        Schema::table('report_fertilizer_details', function (Blueprint $table): void {
            $table->decimal('dosage_amount', 10, 2)->default(0)->nullable(false)->change();
            $table->string('dosage_unit', 50)->nullable(false)->change();
        });
    }
};
