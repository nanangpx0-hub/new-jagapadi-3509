<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tabel referensi fase KSA per komoditas (P1-2). */
    public function up(): void
    {
        Schema::create('ksa_phases', function (Blueprint $table): void {
            $table->id();
            $table->string('commodity', 50);
            $table->unsignedSmallInteger('code');
            $table->string('label', 80);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['commodity', 'code']);
            $table->unique(['commodity', 'label']);
            $table->index(['commodity', 'is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ksa_phases');
    }
};
