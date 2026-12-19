<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Field panen versi Ubinan (GKP/GKG, ku/ha) — P1-1. */
    public function up(): void
    {
        Schema::table('report_harvest_details', function (Blueprint $table): void {
            $table->string('yield_type', 30)->nullable()->after('volume_unit');
            $table->string('measurement_method', 30)->nullable()->after('yield_type');
            $table->decimal('plot_weight_kg', 10, 2)->nullable()->after('measurement_method');
            $table->decimal('plot_size_m2', 8, 2)->nullable()->after('plot_weight_kg');
            $table->decimal('productivity_ku_ha_gkg', 10, 2)->nullable()->after('productivity_ton_ha');
            $table->decimal('conversion_factor_used', 6, 4)->nullable()->after('productivity_ku_ha_gkg');
        });
    }

    public function down(): void
    {
        Schema::table('report_harvest_details', function (Blueprint $table): void {
            $table->dropColumn([
                'yield_type',
                'measurement_method',
                'plot_weight_kg',
                'plot_size_m2',
                'productivity_ku_ha_gkg',
                'conversion_factor_used',
            ]);
        });
    }
};
