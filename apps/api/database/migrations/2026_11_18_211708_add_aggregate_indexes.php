<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

return new class extends Migration
{
    /** J-10: index komposit untuk agregasi (report index dari J-2 sudah ada). */
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table): void {
            foreach ([
                ['reports_status_event_date_index', ['status', 'event_date']],
                ['reports_district_event_date_index', ['district_id', 'event_date']],
                ['reports_commodity_event_date_index', ['commodity', 'event_date']],
            ] as [$name, $columns]) {
                if (! $this->indexExists('reports', $name)) {
                    $table->index($columns, $name);
                }
            }
        });

        Schema::table('ksa_monthly', function (Blueprint $table): void {
            if (! $this->indexExists('ksa_monthly', 'ksa_monthly_aggregate_index')) {
                $table->index(['year', 'month', 'commodity', 'district_id'], 'ksa_monthly_aggregate_index');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ksa_monthly', function (Blueprint $table): void {
            $table->dropIndex('ksa_monthly_aggregate_index');
        });
    }

    private function indexExists(string $table, string $name): bool
    {
        try {
            if (DB::connection()->getDriverName() === 'pgsql') {
                $rows = DB::select('SELECT indexname FROM pg_indexes WHERE tablename = ? AND indexname = ?', [$table, $name]);

                return $rows !== [];
            }
            $rows = DB::select("SELECT name FROM sqlite_master WHERE type = 'index' AND name = ?", [$name]);

            return $rows !== [];
        } catch (Throwable) {
            return false;
        }
    }
};
