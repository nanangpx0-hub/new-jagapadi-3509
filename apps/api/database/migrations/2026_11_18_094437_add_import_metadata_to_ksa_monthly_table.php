<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menambah metadata sumber & status rilis data KSA (P0-1).
     * Baris lama yang sudah ada diasumsikan berasal dari seeder simulasi.
     */
    public function up(): void
    {
        Schema::table('ksa_monthly', function (Blueprint $table): void {
            $table->string('source', 30)->default('seeder_simulasi')->after('estimated_production_ton');
            $table->string('release_status', 20)->default('simulasi')->after('source');
            $table->date('released_at')->nullable()->after('release_status');
            $table->string('data_version', 50)->nullable()->after('released_at');
            $table->foreignId('imported_by')->nullable()->after('data_version')->constrained('users')->nullOnDelete();
            $table->timestamp('imported_at')->nullable()->after('imported_by');

            $table->index(['source', 'release_status']);
            $table->index('data_version');
        });

        // Data yang sudah terisi berasal dari KsaMonthlySeeder (simulasi).
        DB::table('ksa_monthly')->update([
            'source' => 'seeder_simulasi',
            'release_status' => 'simulasi',
        ]);
    }

    public function down(): void
    {
        Schema::table('ksa_monthly', function (Blueprint $table): void {
            $table->dropIndex(['source', 'release_status']);
            $table->dropIndex(['data_version']);
            $table->dropConstrainedForeignId('imported_by');
            $table->dropColumn([
                'source',
                'release_status',
                'released_at',
                'data_version',
                'imported_at',
            ]);
        });
    }
};
