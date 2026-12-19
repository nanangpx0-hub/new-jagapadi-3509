<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\District;
use App\Models\Opt;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Kebijakan validasi laporan: setiap laporan masuk (Submitted) wajib divalidasi
 * oleh operator/admin/superadmin (pemegang reports.verify) sebelum tampil di
 * dashboard, peta, klaster, dan metrik agregat. Viewer hanya membaca data tervalidasi.
 */
final class ReportValidationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function user(string $role): User
    {
        return User::where('email', "{$role}@jagapadi.test")->firstOrFail();
    }

    private function submitReport(User $petugas): int
    {
        $response = $this->actingAs($petugas)->postJson('/api/reports', [
            'report_type' => 'pest',
            'action' => 'draft',
            'district_id' => District::firstOrFail()->id,
            'pest_detail' => [
                'opt_id' => Opt::firstOrFail()->id,
                'intensity_level' => 'Sedang',
                'affected_area_ha' => 1.0,
            ],
        ])->assertStatus(201);
        $id = (int) $response->json('data.id');

        $this->actingAs($petugas)->post("/api/reports/{$id}/photos", [
            'photo' => UploadedFile::fake()->image('TEST_bukti.jpg', 640, 480),
        ], ['Accept' => 'application/json'])->assertStatus(201);
        $this->actingAs($petugas)->postJson("/api/reports/{$id}/submit")->assertOk();

        return $id;
    }

    /** @return list<int> */
    private function ids(string $url, User $actor): array
    {
        return collect($this->actingAs($actor)->getJson($url)->assertOk()->json('data'))
            ->pluck('id')->map(static fn ($id): int => (int) $id)->all();
    }

    public function test_operator_admin_dan_superadmin_dapat_memvalidasi_laporan(): void
    {
        $petugas = $this->user('petugas');
        foreach (['operator', 'admin', 'superadmin'] as $role) {
            $id = $this->submitReport($petugas);
            $this->actingAs($this->user($role))->postJson("/api/reports/{$id}/verify")->assertOk();
            $this->assertSame(Report::STATUS_VERIFIED, Report::findOrFail($id)->status, $role);
        }
    }

    public function test_petugas_viewer_dan_statistisi_tidak_dapat_memvalidasi(): void
    {
        $id = $this->submitReport($this->user('petugas'));
        foreach (['petugas', 'viewer', 'statistisi'] as $role) {
            $this->actingAs($this->user($role))->postJson("/api/reports/{$id}/verify")->assertForbidden();
        }
        $this->assertSame(Report::STATUS_SUBMITTED, Report::findOrFail($id)->status);
    }

    public function test_laporan_masuk_memberi_notifikasi_ke_semua_validator(): void
    {
        $id = $this->submitReport($this->user('petugas'));

        foreach (['superadmin', 'admin', 'operator'] as $role) {
            $this->assertTrue(
                AppNotification::where('user_id', $this->user($role)->id)
                    ->where('type', 'report_submitted')->where('report_id', $id)->exists(),
                "Validator {$role} harus menerima notifikasi laporan masuk."
            );
        }
        foreach (['viewer', 'statistisi'] as $role) {
            $this->assertFalse(
                AppNotification::where('user_id', $this->user($role)->id)->where('report_id', $id)->exists(),
                "Role {$role} bukan validator."
            );
        }
    }

    public function test_laporan_belum_tervalidasi_tidak_masuk_dashboard_dan_peta(): void
    {
        $operator = $this->user('operator');
        $id = $this->submitReport($this->user('petugas'));

        // Validator tetap melihatnya di antrean verifikasi (daftar laporan biasa).
        $this->assertContains($id, $this->ids('/api/reports?status=Submitted&per_page=100', $operator));
        // Sumber data dashboard/peta (verified_only) tidak memuatnya.
        $this->assertNotContains($id, $this->ids('/api/reports?verified_only=1&per_page=100', $operator));
        // Viewer sama sekali tidak melihat laporan belum tervalidasi.
        $viewer = $this->user('viewer');
        $this->assertNotContains($id, $this->ids('/api/reports?per_page=100', $viewer));

        $this->actingAs($operator)->postJson("/api/reports/{$id}/verify")->assertOk();

        $this->assertContains($id, $this->ids('/api/reports?verified_only=1&per_page=100', $operator));
        $this->assertContains($id, $this->ids('/api/reports?per_page=100', $viewer));
    }

    public function test_metrik_luas_terdampak_hanya_dari_laporan_tervalidasi(): void
    {
        $admin = $this->user('admin');
        $before = (float) $this->actingAs($admin)->getJson('/api/reports/metrics')->assertOk()->json('data.affected_area_ha');

        $id = $this->submitReport($this->user('petugas'));
        $pending = (float) $this->actingAs($admin)->getJson('/api/reports/metrics')->assertOk()->json('data.affected_area_ha');
        $this->assertEqualsWithDelta($before, $pending, 0.001);

        $this->actingAs($admin)->postJson("/api/reports/{$id}/verify")->assertOk();
        $after = (float) $this->actingAs($admin)->getJson('/api/reports/metrics')->assertOk()->json('data.affected_area_ha');
        $this->assertEqualsWithDelta($before + 1.0, $after, 0.001);
    }

    public function test_statistisi_tetap_dapat_memantau_verifikasi(): void
    {
        $statistisi = $this->user('statistisi');
        $this->actingAs($statistisi)->getJson('/api/v1/analytics/monitoring')->assertOk();
        $this->actingAs($statistisi)->getJson('/api/v1/analytics/mitra-workload')->assertOk();
        $this->actingAs($this->user('viewer'))->getJson('/api/v1/analytics/monitoring')->assertForbidden();
    }

    public function test_viewer_read_only_tidak_dapat_membuat_atau_mengubah_laporan(): void
    {
        $viewer = $this->user('viewer');
        $this->assertFalse($viewer->can('reports.create'));
        $this->assertFalse($viewer->can('reports.update'));
        $this->assertFalse($viewer->can('reports.verify'));
        $this->assertTrue($viewer->can('dashboard.view'));

        $this->actingAs($viewer)->postJson('/api/reports', [
            'report_type' => 'pest',
            'action' => 'draft',
            'district_id' => District::firstOrFail()->id,
        ])->assertForbidden();
    }
}
