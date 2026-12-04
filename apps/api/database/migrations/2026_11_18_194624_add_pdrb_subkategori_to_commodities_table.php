<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** J-6: kode subkategori PDRB Lapangan Usaha A pada komoditas. */
    public function up(): void
    {
        Schema::table('commodities', function (Blueprint $table): void {
            $table->string('pdrb_subkategori', 10)->nullable()->after('group');
        });
    }

    public function down(): void
    {
        Schema::table('commodities', function (Blueprint $table): void {
            $table->dropColumn('pdrb_subkategori');
        });
    }
};
