<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Peringatan dini cuaca BMKG (CAP) yang mengenai kecamatan di Jember. */
    public function up(): void
    {
        Schema::create('bmkg_alerts', function (Blueprint $table): void {
            $table->id();
            $table->string('identifier', 120)->unique(); // CAP <identifier>
            $table->string('cap_code', 40)->index();     // mis. CJT20261119006
            $table->string('event', 120);
            $table->string('headline', 255)->nullable();
            $table->text('description')->nullable();
            $table->string('severity', 20)->nullable();
            $table->string('urgency', 20)->nullable();
            $table->string('certainty', 20)->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('effective_at')->nullable();
            $table->timestampTz('expires_at')->nullable()->index();
            $table->string('web', 255)->nullable();
            $table->timestampTz('fetched_at');
            $table->timestamps();
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE bmkg_alerts ADD COLUMN area_geom geometry(MultiPolygon, 4326)');
            DB::statement('CREATE INDEX IF NOT EXISTS bmkg_alerts_area_gist ON bmkg_alerts USING gist (area_geom)');
        }

        Schema::create('bmkg_alert_districts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bmkg_alert_id')->constrained('bmkg_alerts')->cascadeOnDelete();
            $table->foreignId('district_id')->constrained('districts')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['bmkg_alert_id', 'district_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bmkg_alert_districts');
        Schema::dropIfExists('bmkg_alerts');
    }
};
