<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Luas Baku Sawah (LBS) ATR/BPN per kecamatan — P1-3. */
    public function up(): void
    {
        Schema::table('districts', function (Blueprint $table): void {
            $table->decimal('lbs_ha', 12, 2)->nullable()->after('source_feature_id');
            $table->string('lbs_source', 100)->nullable()->after('lbs_ha');
            $table->smallInteger('lbs_year')->nullable()->after('lbs_source');
        });
    }

    public function down(): void
    {
        Schema::table('districts', function (Blueprint $table): void {
            $table->dropColumn(['lbs_ha', 'lbs_source', 'lbs_year']);
        });
    }
};
