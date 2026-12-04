<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Harga eksternal (SISKAPERBAPO, dll.) — data referensi, bukan isian petugas.
     */
    public function up(): void
    {
        // Satu baris per (sumber, tingkat, tanggal, kab/kota, pasar): daftar pasar & status.
        Schema::create('ext_price_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->string('source', 30);           // siskaperbapo
            $table->string('level', 20);            // konsumen | produsen
            $table->date('date');
            $table->string('kabkota', 40);          // jemberkab
            $table->string('market', 80)->default(''); // '' = rata-rata kab/kota
            $table->json('markets')->nullable();    // pasar yang tercakup pada rata-rata
            $table->unsignedSmallInteger('item_count')->default(0);
            $table->string('status', 20);           // ok | kosong | gagal
            $table->string('raw_path')->nullable();
            $table->text('message')->nullable();
            $table->timestampTz('fetched_at');
            $table->timestamps();

            $table->unique(['source', 'level', 'date', 'kabkota', 'market']);
        });

        Schema::create('ext_price_observations', function (Blueprint $table): void {
            $table->id();
            $table->string('source', 30);
            $table->string('level', 20);
            $table->date('date');
            $table->string('kabkota', 40);
            $table->string('market', 80)->default('');
            $table->unsignedInteger('source_item_id');  // data-commodity-id SISKAPERBAPO
            $table->string('item_name', 120);
            $table->string('item_group', 80)->nullable();
            $table->string('unit', 30)->nullable();
            $table->string('kode', 50)->nullable();      // kode analisis (config commodity_map)
            $table->string('commodity', 50)->nullable(); // kode tabel commodities bila relevan
            $table->decimal('price', 14, 2);
            $table->timestamps();

            $table->unique(['source', 'level', 'date', 'kabkota', 'market', 'source_item_id'], 'ext_price_obs_unique');
            $table->index(['kode', 'date']);
            $table->index(['commodity', 'date']);
        });

        Schema::create('ext_fetch_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('source', 30);
            $table->date('range_from')->nullable();
            $table->date('range_to')->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('finished_at')->nullable();
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('ok')->default(0);
            $table->unsignedInteger('empty')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->unsignedInteger('rows_saved')->default(0);
            $table->string('status', 20)->default('berjalan'); // berjalan | selesai | sebagian | gagal
            $table->text('message')->nullable();
            $table->timestamps();

            $table->index(['source', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ext_fetch_runs');
        Schema::dropIfExists('ext_price_observations');
        Schema::dropIfExists('ext_price_snapshots');
    }
};
