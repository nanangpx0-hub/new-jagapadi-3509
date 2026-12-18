<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** J-2: tanggal kejadian dipisahkan dari tanggal laporan. */
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table): void {
            $table->date('event_date')->nullable()->after('report_date');
        });

        // Backfill data lama: tanggal kejadian = tanggal laporan.
        DB::table('reports')->whereNull('event_date')->update(['event_date' => DB::raw('report_date')]);

        Schema::table('reports', function (Blueprint $table): void {
            $table->index(['status', 'event_date'], 'reports_status_event_date_index');
            $table->index(['district_id', 'event_date'], 'reports_district_event_date_index');
            $table->index(['commodity', 'event_date'], 'reports_commodity_event_date_index');
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table): void {
            $table->dropIndex('reports_status_event_date_index');
            $table->dropIndex('reports_district_event_date_index');
            $table->dropIndex('reports_commodity_event_date_index');
            $table->dropColumn('event_date');
        });
    }
};
