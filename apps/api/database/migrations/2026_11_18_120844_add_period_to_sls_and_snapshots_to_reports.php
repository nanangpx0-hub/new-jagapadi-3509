<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Versi master SLS & snapshot pada laporan (P3-3). */
    public function up(): void
    {
        Schema::table('sls', function (Blueprint $table): void {
            $table->string('period', 20)->default('2026-S1')->after('idsls');
            $table->date('valid_from')->nullable()->after('period');
            $table->date('valid_to')->nullable()->after('valid_from');
        });

        // Ganti unique lama (idsls) dengan (idsls, period).
        Schema::table('sls', function (Blueprint $table): void {
            $table->dropUnique(['idsls']);
        });
        Schema::table('sls', function (Blueprint $table): void {
            $table->unique(['idsls', 'period']);
            $table->index(['period', 'valid_from', 'valid_to']);
        });

        Schema::table('reports', function (Blueprint $table): void {
            $table->string('sls_idsls_snapshot', 20)->nullable()->after('sls_id');
            $table->string('sls_period_snapshot', 20)->nullable()->after('sls_idsls_snapshot');
        });

        // Backfill snapshot dari data SLS yang ada (driver-agnostik via Eloquent).
        DB::table('reports')->whereNotNull('sls_id')->orderBy('id')->chunkById(500, static function ($rows): void {
            foreach ($rows as $row) {
                $sls = DB::table('sls')->where('id', $row->sls_id)->first();
                if ($sls === null) {
                    continue;
                }
                DB::table('reports')->where('id', $row->id)->update([
                    'sls_idsls_snapshot' => $sls->idsls,
                    'sls_period_snapshot' => $sls->period,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table): void {
            $table->dropColumn(['sls_idsls_snapshot', 'sls_period_snapshot']);
        });
        Schema::table('sls', function (Blueprint $table): void {
            $table->dropIndex(['period', 'valid_from', 'valid_to']);
            $table->dropUnique(['idsls', 'period']);
            $table->unique('idsls');
            $table->dropColumn(['period', 'valid_from', 'valid_to']);
        });
    }
};
