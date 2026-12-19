<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Kode mitra statistik untuk peran petugas (P3-4). */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('mitra_code', 50)->nullable()->unique()->after('nip');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['mitra_code']);
            $table->dropColumn('mitra_code');
        });
    }
};
