<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('provinces')) {
            Schema::create('provinces', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 2)->unique();
                $table->string('name', 100);
                $table->string('mfd_period', 20)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('regencies')) {
            Schema::create('regencies', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 4)->unique();
                $table->string('province_code', 2)->index();
                $table->string('name', 120);
                $table->string('mfd_period', 20)->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('districts') && ! Schema::hasColumn('districts', 'mfd_period')) {
            Schema::table('districts', function (Blueprint $table): void {
                $table->string('mfd_period', 20)->nullable()->after('name');
            });
        }

        if (Schema::hasTable('villages') && ! Schema::hasColumn('villages', 'mfd_period')) {
            Schema::table('villages', function (Blueprint $table): void {
                $table->string('mfd_period', 20)->nullable()->after('name');
            });
        }

        if (Schema::hasTable('sls_crosswalk') && Schema::hasColumn('sls_crosswalk', 'new_idsls')) {
            Schema::table('sls_crosswalk', function (Blueprint $table): void {
                $table->string('new_idsls', 20)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('villages') && Schema::hasColumn('villages', 'mfd_period')) {
            Schema::table('villages', function (Blueprint $table): void {
                $table->dropColumn('mfd_period');
            });
        }

        if (Schema::hasTable('districts') && Schema::hasColumn('districts', 'mfd_period')) {
            Schema::table('districts', function (Blueprint $table): void {
                $table->dropColumn('mfd_period');
            });
        }

        Schema::dropIfExists('regencies');
        Schema::dropIfExists('provinces');
    }
};
