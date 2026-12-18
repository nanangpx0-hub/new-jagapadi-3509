<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('institution', 32)->default('bps')->after('mitra_code');
            $table->index('institution');
        });

        // Backfill dummy accounts to dinas_tphp
        User::whereIn('email', [
            'dummy.petugas.tphp@jagapadi.test',
            'dummy.viewer.tphp@jagapadi.test',
        ])->update(['institution' => 'dinas_tphp']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['institution']);
            $table->dropColumn('institution');
        });
    }
};
