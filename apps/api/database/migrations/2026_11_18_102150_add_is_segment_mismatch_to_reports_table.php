<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Peringatan ketidaksesuaian prefiks segmen KSA dengan kecamatan (P1-2). */
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table): void {
            $table->boolean('is_segment_mismatch')->default(false)->after('ksa_segment_code');
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table): void {
            $table->dropColumn('is_segment_mismatch');
        });
    }
};
