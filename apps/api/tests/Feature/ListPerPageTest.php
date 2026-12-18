<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Ukuran halaman daftar (pilihan tabel 5/10/100 baris di web):
 * default tetap 15, nilai klien dijepit ke rentang 5–100.
 */
final class ListPerPageTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(): User
    {
        return User::where('email', 'admin@jagapadi.test')->firstOrFail();
    }

    public function test_daftar_laporan_default_15_per_halaman(): void
    {
        $this->actingAs($this->admin())->getJson('/api/reports')
            ->assertOk()->assertJsonPath('meta.per_page', 15);
    }

    public function test_daftar_laporan_menerima_per_page_dan_dijepit(): void
    {
        $admin = $this->admin();
        foreach ([5 => 5, 10 => 10, 100 => 100, 1 => 5, 500 => 100] as $asked => $expected) {
            $this->actingAs($admin)->getJson("/api/reports?per_page={$asked}")
                ->assertOk()->assertJsonPath('meta.per_page', $expected);
        }
    }

    public function test_daftar_pengguna_menerima_per_page_hingga_100(): void
    {
        $admin = $this->admin();
        foreach ([5 => 5, 10 => 10, 100 => 100, 500 => 100] as $asked => $expected) {
            $this->actingAs($admin)->getJson("/api/users?per_page={$asked}")
                ->assertOk()->assertJsonPath('meta.per_page', $expected);
        }
    }
}
