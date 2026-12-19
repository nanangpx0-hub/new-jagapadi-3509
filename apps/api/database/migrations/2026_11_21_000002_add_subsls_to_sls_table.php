<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Satuan terkecil master wilayah = sub-SLS (idsubsls 16 digit = idsls 14 digit + kdsubsls 2 digit).
     * Satu SLS dapat terpecah menjadi beberapa sub-SLS (mis. 3509730005004701 & …02), masing-masing
     * dengan poligon, KK, dan muatan sendiri. Baris lama di-backfill sebagai sub-SLS "00".
     */
    public function up(): void
    {
        Schema::table('sls', function (Blueprint $table): void {
            $table->string('idsubsls', 20)->nullable()->after('idsls');
            $table->string('kdsubsls', 2)->default('00')->after('code');
        });

        DB::table('sls')->whereNull('idsubsls')->update(['idsubsls' => DB::raw("CONCAT(idsls, '00')")]);

        Schema::table('sls', function (Blueprint $table): void {
            $table->string('idsubsls', 20)->nullable(false)->change();
            $table->dropUnique(['idsls', 'period']);
        });
        Schema::table('sls', function (Blueprint $table): void {
            $table->unique(['idsubsls', 'period']);
            $table->index(['idsls', 'period']);
        });
    }

    public function down(): void
    {
        Schema::table('sls', function (Blueprint $table): void {
            $table->dropUnique(['idsubsls', 'period']);
            $table->dropIndex(['idsls', 'period']);
        });
        Schema::table('sls', function (Blueprint $table): void {
            // Gagal bila satu idsls punya >1 sub-SLS pada periode yang sama (data harus dirapikan dulu).
            $table->unique(['idsls', 'period']);
            $table->dropColumn(['idsubsls', 'kdsubsls']);
        });
    }
};
