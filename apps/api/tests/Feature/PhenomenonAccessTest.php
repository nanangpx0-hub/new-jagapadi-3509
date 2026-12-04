<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class PhenomenonAccessTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array<string, User> */
    private function users(): array
    {
        $result = [];
        foreach (['superadmin', 'admin', 'operator', 'statistisi', 'petugas', 'viewer'] as $role) {
            $result[$role] = User::where('email', $role.'@jagapadi.test')->firstOrFail();
        }

        return $result;
    }

    public function test_ringkasan_dapat_diakses_semua_peran_berhak(): void
    {
        foreach ($this->users() as $role => $user) {
            $this->actingAs($user)
                ->getJson('/api/phenomena/summary?year=2026')
                ->assertOk("Peran {$role} seharusnya bisa melihat ringkasan.");
        }
    }

    public function test_ekspor_mikrodata_hanya_untuk_peran_tertentu(): void
    {
        $roles = $this->users();

        foreach (['superadmin', 'admin', 'operator', 'statistisi'] as $role) {
            $this->actingAs($roles[$role])
                ->get('/api/phenomena/export-microdata?year=2026')
                ->assertOk("Peran {$role} seharusnya bisa mengekspor data mikro.");
        }

        foreach (['petugas', 'viewer'] as $role) {
            $this->actingAs($roles[$role])
                ->get('/api/phenomena/export-microdata?year=2026')
                ->assertForbidden("Peran {$role} tidak boleh mengekspor data mikro.");
        }
    }

    public function test_viewer_mendapat_ekspor_agregat_tanpa_identitas(): void
    {
        $viewer = $this->users()['viewer'];

        $response = $this->actingAs($viewer)
            ->get('/api/phenomena/export?year=2026')
            ->assertOk();

        $content = $response->streamedContent();
        $this->assertStringContainsString('Kode Kecamatan', $content);
        $this->assertStringContainsString('Total Laporan', $content);
        $this->assertStringNotContainsString('Nomor Laporan', $content);
        $this->assertStringNotContainsString('Segmen KSA', $content);
        $this->assertStringNotContainsString('Ringkasan Detail', $content);
    }

    public function test_admin_mendapat_ekspor_mikrodata_lengkap(): void
    {
        $admin = $this->users()['admin'];

        $content = $this->actingAs($admin)
            ->get('/api/phenomena/export?year=2026')
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('Nomor Laporan', $content);
        $this->assertStringContainsString('Segmen KSA', $content);
    }
}
