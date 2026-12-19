<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Hasil pemeriksaan kewajaran otomatis saat submit (P1-6). */
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table): void {
            $table->json('quality_flags')->nullable()->after('is_segment_mismatch');
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table): void {
            $table->dropColumn('quality_flags');
        });
    }
};
