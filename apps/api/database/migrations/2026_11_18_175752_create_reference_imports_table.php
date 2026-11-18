<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** J-5: riwayat impor data referensi BPS. */
    public function up(): void
    {
        Schema::create('reference_imports', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 30); // ksa | lbs | bps_release
            $table->string('file_name', 255);
            $table->string('file_sha256', 64);
            $table->unsignedInteger('rows_total')->default(0);
            $table->unsignedInteger('inserted')->default(0);
            $table->unsignedInteger('updated')->default(0);
            $table->unsignedInteger('rejected')->default(0);
            $table->json('rejected_rows');
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reference_imports');
    }
};
