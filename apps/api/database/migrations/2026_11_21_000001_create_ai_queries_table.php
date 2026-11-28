<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Log tanya-jawab asisten AI (P0): pertanyaan, jawaban, agen terpilih,
     * jejak tool yang dipanggil, dan durasi — untuk audit & evaluasi kualitas.
     */
    public function up(): void
    {
        Schema::create('ai_queries', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('question');
            $table->string('status', 20)->default('pending'); // pending | running | done | failed
            $table->text('answer')->nullable();
            $table->string('agent_id', 60)->nullable();
            $table->string('agent_name', 120)->nullable();
            $table->decimal('confidence', 4, 3)->nullable();
            $table->string('classifier', 20)->nullable(); // keyword | llm | fallback
            $table->jsonb('tool_calls')->nullable();
            // Angka di jawaban yang tidak ditemukan pada data sumber (verifikasi deterministik sidecar).
            $table->jsonb('unverified_numbers')->nullable();
            $table->unsignedSmallInteger('llm_calls')->nullable();
            $table->string('model', 120)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->text('error')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_queries');
    }
};
