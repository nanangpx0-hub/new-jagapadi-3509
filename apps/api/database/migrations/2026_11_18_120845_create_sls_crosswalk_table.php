<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Pemetaan perubahan SLS antar periode (P3-3). */
    public function up(): void
    {
        Schema::create('sls_crosswalk', function (Blueprint $table): void {
            $table->id();
            $table->string('old_idsls', 20);
            $table->string('old_period', 20);
            $table->string('new_idsls', 20);
            $table->string('new_period', 20);
            $table->string('change_type', 30); // pemekaran | penggabungan | perubahan_nama
            $table->timestamps();

            $table->index(['old_idsls', 'old_period']);
            $table->index(['new_idsls', 'new_period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sls_crosswalk');
    }
};
