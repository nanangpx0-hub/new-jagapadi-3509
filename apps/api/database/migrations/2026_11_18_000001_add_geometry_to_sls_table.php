<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE sls ADD COLUMN geom geometry(MultiPolygon, 4326)');
            DB::statement('ALTER TABLE sls ADD COLUMN centroid geometry(Point, 4326)');
            DB::statement('CREATE INDEX IF NOT EXISTS sls_geom_gist ON sls USING gist (geom)');
        } else {
            // Fallback non-spasial: kolom tetap ada agar query tidak gagal di driver lain.
            DB::statement('ALTER TABLE sls ADD COLUMN geom GEOMETRY NULL');
            DB::statement('ALTER TABLE sls ADD COLUMN centroid POINT NULL');
        }
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS sls_geom_gist');
        }

        Schema::table('sls', function ($table): void {
            $table->dropColumn(['geom', 'centroid']);
        });
    }
};
