<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Kualitas gabah & pembeli — Survei Harga Produsen (P2-4). */
    public function up(): void
    {
        Schema::table('report_harvest_details', function (Blueprint $table): void {
            $table->string('price_quality', 30)->nullable()->after('yield_type');
            $table->string('buyer_type', 30)->nullable()->after('price_quality');
        });
    }

    public function down(): void
    {
        Schema::table('report_harvest_details', function (Blueprint $table): void {
            $table->dropColumn(['price_quality', 'buyer_type']);
        });
    }
};
