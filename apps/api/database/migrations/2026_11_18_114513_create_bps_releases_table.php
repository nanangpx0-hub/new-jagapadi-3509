<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Rilis resmi BPS (ARAM/ATAP) untuk evaluasi akurasi — P2-5. */
    public function up(): void
    {
        Schema::create('bps_releases', function (Blueprint $table): void {
            $table->id();
            $table->string('indicator', 100);
            $table->string('commodity', 50)->default('padi');
            $table->smallInteger('year');
            $table->string('period', 20); // Q1..Q4 atau SR1..SR3
            $table->decimal('value', 15, 4);
            $table->string('status', 10); // ARAM | ATAP
            $table->string('source', 200)->nullable();
            $table->timestamps();

            $table->unique(['indicator', 'commodity', 'year', 'period']);
            $table->index(['year', 'commodity']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bps_releases');
    }
};
