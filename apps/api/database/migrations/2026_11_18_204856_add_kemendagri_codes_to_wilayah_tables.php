<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** J-9: crosswalk kode wilayah BPS <-> Kemendagri. */
    public function up(): void
    {
        Schema::table('districts', function (Blueprint $table): void {
            $table->string('kemendagri_code', 20)->nullable()->unique()->after('code');
        });
        Schema::table('villages', function (Blueprint $table): void {
            $table->string('kemendagri_code', 30)->nullable()->index()->after('code');
        });
    }

    public function down(): void
    {
        Schema::table('villages', function (Blueprint $table): void {
            $table->dropIndex(['kemendagri_code']);
            $table->dropColumn('kemendagri_code');
        });
        Schema::table('districts', function (Blueprint $table): void {
            $table->dropUnique(['kemendagri_code']);
            $table->dropColumn('kemendagri_code');
        });
    }
};
