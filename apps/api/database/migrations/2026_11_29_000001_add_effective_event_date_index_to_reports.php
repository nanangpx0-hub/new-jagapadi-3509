<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Index ekspresi untuk COALESCE(event_date, report_date) yang dipakai Report::referenceDateSql(). */
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('CREATE INDEX IF NOT EXISTS reports_effective_event_date_idx ON reports ((COALESCE(event_date, report_date)))');
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS reports_effective_event_date_idx');
    }
};
