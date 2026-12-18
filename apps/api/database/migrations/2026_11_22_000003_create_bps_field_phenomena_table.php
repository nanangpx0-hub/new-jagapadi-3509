<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bps_field_phenomena', function (Blueprint $table): void {
            $table->id();
            $table->string('sumber', 20); // ksa | ubinan
            $table->date('tanggal_pelaksanaan')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('district_id')->nullable()->constrained('districts')->nullOnDelete();
            $table->string('kecamatan_nama', 100)->nullable();
            $table->string('desa_nama', 100)->nullable();
            $table->string('id_segmen', 30)->nullable();
            $table->string('nks', 30)->nullable();
            $table->string('jenis_sampel', 30)->nullable();
            $table->string('komoditas', 50)->nullable();
            $table->text('fenomena_titik')->nullable();
            $table->text('fenomena_sekitar')->nullable();
            $table->string('source_file', 255);
            $table->char('source_sha256', 64);
            $table->char('row_hash', 64)->unique('bps_field_phenomena_row_hash_unique');
            $table->timestamps();

            $table->index(['sumber', 'tanggal_pelaksanaan'], 'bps_phenomena_sumber_tgl_idx');
            $table->index(['district_id', 'komoditas'], 'bps_phenomena_dist_kom_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bps_field_phenomena');
    }
};
