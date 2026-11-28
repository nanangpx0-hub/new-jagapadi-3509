<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Opt;
use App\Models\Sls;
use App\Models\User;
use App\Models\Village;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * RBAC baca laporan (default-deny) & validasi silang hierarki wilayah BPS.
 */
final class ReportAccessScopeTest extends TestCase
{
    use DatabaseTransactions;

    private function seededUser(string $role): User
    {
        return User::where('email', "{$role}@jagapadi.test")->firstOrFail();
    }

    private function newUser(?string $role = null, array $permissions = []): User
    {
        $user = new User;
        $user->forceFill([
            'name' => 'TEST_Akses '.uniqid(),
            'email' => 'test.akses.'.uniqid().'@jagapadi.test',
            'password' => bcrypt('rahasia-uji-123'),
            'is_active' => true,
            'must_change_password' => false,
        ])->save();

        if ($role !== null) {
            $roleModel = Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
            $roleModel->syncPermissions($permissions);
            $user->assignRole($roleModel);
        }

        return $user;
    }

    private function createDraft(User $owner, array $overrides = []): int
    {
        $response = $this->actingAs($owner)->postJson('/api/reports', array_merge([
            'report_type' => 'pest',
            'action' => 'draft',
            'district_id' => District::firstOrFail()->id,
            'pest_detail' => [
                'opt_id' => Opt::firstOrFail()->id,
                'intensity_level' => 'Sedang',
                'affected_area_ha' => 1.0,
            ],
        ], $overrides));
        $response->assertStatus(201);

        return (int) $response->json('data.id');
    }

    public function test_akun_tanpa_permission_reports_view_ditolak(): void
    {
        $noRole = $this->newUser();
        $reportId = $this->createDraft($this->seededUser('petugas'));

        $this->actingAs($noRole)->getJson('/api/reports')->assertStatus(403);
        $this->actingAs($noRole)->getJson('/api/reports/metrics')->assertStatus(403);
        $this->actingAs($noRole)->getJson("/api/reports/{$reportId}")->assertStatus(403);
        $this->actingAs($noRole)->getJson("/api/reports/{$reportId}/followups")->assertStatus(403);
    }

    public function test_role_kustom_dengan_reports_view_hanya_melihat_laporan_sendiri(): void
    {
        $custom = $this->newUser('TEST_role_kustom', ['reports.view', 'reports.create']);
        $othersReport = $this->createDraft($this->seededUser('petugas'));
        $ownReport = $this->createDraft($custom);

        $ids = collect($this->actingAs($custom)->getJson('/api/reports?per_page=100')->assertOk()->json('data'))
            ->pluck('user_id')->unique()->values()->all();
        $this->assertSame([$custom->id], $ids);

        $this->actingAs($custom)->getJson("/api/reports/{$othersReport}")->assertStatus(403);
        $this->actingAs($custom)->getJson("/api/reports/{$ownReport}")->assertOk();
    }

    public function test_peran_pemantau_tetap_melihat_laporan_lintas_pengguna(): void
    {
        $reportId = $this->createDraft($this->seededUser('petugas'));

        foreach (['admin', 'operator', 'statistisi'] as $role) {
            $this->actingAs($this->seededUser($role))->getJson("/api/reports/{$reportId}")->assertOk();
        }
        // Viewer hanya laporan resmi; Draf ditolak.
        $this->actingAs($this->seededUser('viewer'))->getJson("/api/reports/{$reportId}")->assertStatus(403);
    }

    public function test_unggah_foto_butuh_permission_reports_create(): void
    {
        $viewer = $this->seededUser('viewer');
        $reportId = $this->createDraft($this->seededUser('petugas'));

        $this->actingAs($viewer)->postJson("/api/reports/{$reportId}/photos", [])->assertStatus(403);
    }

    public function test_desa_di_luar_kecamatan_ditolak_saat_simpan(): void
    {
        $village = Village::query()->firstOrFail();
        $otherDistrict = District::query()->whereKeyNot($village->district_id)->firstOrFail();

        $this->actingAs($this->seededUser('petugas'))->postJson('/api/reports', [
            'report_type' => 'pest',
            'action' => 'draft',
            'district_id' => $otherDistrict->id,
            'village_id' => $village->id,
            'pest_detail' => [
                'opt_id' => Opt::firstOrFail()->id,
                'intensity_level' => 'Sedang',
                'affected_area_ha' => 1.0,
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('village_id');
    }

    public function test_desa_dan_sls_yang_konsisten_diterima_dan_update_lintas_kecamatan_ditolak(): void
    {
        $sls = Sls::query()->whereNotNull('village_id')->first();
        if ($sls === null) {
            $this->markTestSkipped('Data SLS belum di-seed.');
        }
        $petugas = $this->seededUser('petugas');

        $reportId = $this->createDraft($petugas, [
            'district_id' => $sls->district_id,
            'village_id' => $sls->village_id,
            'sls_id' => $sls->id,
        ]);

        $otherDistrict = District::query()->whereKeyNot($sls->district_id)->firstOrFail();
        $this->actingAs($petugas)->putJson("/api/reports/{$reportId}", [
            'district_id' => $otherDistrict->id,
        ])->assertStatus(422)->assertJsonValidationErrors(['village_id', 'sls_id']);
    }
}
