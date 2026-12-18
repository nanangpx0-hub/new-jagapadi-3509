<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('opt_proposals', function (Blueprint $table): void {
            $table->string('photo_path', 255)->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('opt_proposals', function (Blueprint $table): void {
            $table->dropColumn('photo_path');
        });
    }
};
