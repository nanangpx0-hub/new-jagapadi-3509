<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** J-3: penutupan periode & snapshot rekap yang sudah dikirim ke BPS. */
    public function up(): void
    {
        Schema::create('period_closures', function (Blueprint $table): void {
            $table->id();
            $table->smallInteger('year');
            $table->string('period_type', 20); // month | quarter | subround | year
            $table->string('period_value', 20);
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('closed_at')->nullable();
            $table->foreignId('reopened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reopened_at')->nullable();
            $table->text('note')->nullable();
            $table->json('snapshot_payload');
            $table->string('snapshot_hash', 64);
            $table->timestamps();

            $table->unique(['year', 'period_type', 'period_value'], 'period_closures_unique');
            $table->index(['closed_at', 'reopened_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('period_closures');
    }
};
