<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Report;
use App\Models\ReportStatusHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class MitraWorkloadTest extends TestCase
{
    use DatabaseTransactions;

    private function laporan(User $petugas, User $admin, District $district, string $status, int $jamVerifikasi): void
    {
        $report = Report::create([
            'report_type' => 'pest', 'user_id' => $petugas->id, 'status' => $status,
            'report_date' => '2026-06-15', 'district_id' => $district->id, 'commodity' => 'padi',
        ]);
        ReportStatusHistory::create([
            'report_id' => $report->id, 'from_status' => 'Draf', 'to_status' => 'Submitted',
            'actor_id' => $petugas->id, 'created_at' => now()->subHours($jamVerifikasi + 1),
        ]);
        if ($status === 'Diverifikasi') {
            ReportStatusHistory::create([
                'report_id' => $report->id, 'from_status' => 'Submitted', 'to_status' => 'Diverifikasi',
                'actor_id' => $admin->id, 'created_at' => now()->subHours(1),
            ]);
        }
    }

    public function test_rekap_beban_kerja_mitra_tanpa_data_pribadi(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $petugas = User::create([
            'name' => 'Mitra Uji',
            'email' => 'mitra-uji-'.uniqid().'@jagapadi.test',
            'password' => bcrypt('password'),
            'is_active' => true,
            'mitra_code' => 'MITRA-UJI-'.substr(uniqid(), -6),
        ]);
        $petugas->assignRole('petugas');
        $district = District::firstOrFail();

        $this->laporan($petugas, $admin, $district, 'Diverifikasi', 2);
        $this->laporan($petugas, $admin, $district, 'Diverifikasi', 4);
        $this->laporan($petugas, $admin, $district, 'Ditolak', 1);

        $data = $this->actingAs($admin)
            ->getJson('/api/v1/analytics/mitra-workload')
            ->assertOk()->json('data');
        $row = collect($data)->firstWhere('mitra_code', $petugas->mitra_code);
        $this->assertNotNull($row);
        $this->assertArrayNotHasKey('name', $row);
        $this->assertArrayNotHasKey('email', $row);
        $this->assertSame(3, $row['total_laporan']);
        $this->assertSame(3, $row['laporan_per_bulan']['2026-06']);
        $this->assertEquals(33.33, $row['tingkat_penolakan_pct']);
        $this->assertEquals(3, $row['median_verifikasi_jam']);
    }

    public function test_jumlah_query_tidak_bergantung_jumlah_laporan(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $district = District::firstOrFail();

        for ($i = 0; $i < 8; $i++) {
            $this->laporan($petugas, $admin, $district, 'Diverifikasi', $i + 1);
        }

        // Pemanasan cache permission Spatie agar tidak ikut terhitung.
        $this->actingAs($admin)->getJson('/api/v1/analytics/mitra-workload')->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($admin)->getJson('/api/v1/analytics/mitra-workload')->assertOk();
        $jumlahQuery = count(DB::getQueryLog());
        DB::disableQueryLog();
        DB::flushQueryLog();

        $this->assertLessThanOrEqual(6, $jumlahQuery, 'Endpoint mitra-workload melakukan query N+1.');
    }

    public function test_akses_dibatasi_untuk_petugas_dan_viewer(): void
    {
        foreach (['petugas', 'viewer'] as $role) {
            $user = User::where('email', $role.'@jagapadi.test')->firstOrFail();
            $this->actingAs($user)->getJson('/api/v1/analytics/mitra-workload')->assertForbidden();
        }
    }
}
