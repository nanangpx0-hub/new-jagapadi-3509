<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Report;
use App\Models\User;
use App\Services\PrivacyService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class PrivacyTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array<string, mixed> */
    private function buatLaporan(District $district, User $admin): array
    {
        return [
            'report_type' => 'pest', 'user_id' => $admin->id, 'status' => 'Diverifikasi',
            'report_date' => (int) now()->year.'-06-15', 'district_id' => $district->id,
            'commodity' => 'padi', 'latitude' => -8.1234567, 'longitude' => 113.1234567,
            'location_name' => 'Blok Rahasia', 'address_detail' => 'Patokan petani Budi',
            'notes' => 'Nama pemilik lahan: Budi, telepon 08123456789',
        ];
    }

    public function test_viewer_tidak_menerima_identitas_dan_koordinat_presisi(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $viewer = User::where('email', 'viewer@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();
        $report = Report::create($this->buatLaporan($district, $admin));

        $adminData = $this->actingAs($admin)->getJson('/api/reports/'.$report->id)->assertOk()->json('data');
        $this->assertArrayHasKey('user', $adminData);
        $this->assertSame(-8.1234567, $adminData['latitude']);

        $viewerData = $this->actingAs($viewer)->getJson('/api/reports/'.$report->id)->assertOk()->json('data');
        $this->assertArrayNotHasKey('user', $viewerData);
        $this->assertArrayNotHasKey('notes', $viewerData);
        $this->assertArrayNotHasKey('location_name', $viewerData);
        $this->assertArrayNotHasKey('submitted_ip', $viewerData);
        $this->assertSame(-8.123, $viewerData['latitude']);
        $this->assertSame(113.123, $viewerData['longitude']);

        $list = $this->actingAs($viewer)
            ->getJson('/api/reports?report_type=pest&district_id='.$district->id)
            ->assertOk()->json('data');
        $first = collect($list)->firstWhere('id', $report->id);
        $this->assertNotNull($first);
        $this->assertArrayNotHasKey('user', $first);
        $this->assertSame(-8.123, $first['latitude']);
    }

    public function test_ambang_agregasi_minimum_diterapkan_untuk_viewer(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $viewer = User::where('email', 'viewer@jagapadi.test')->firstOrFail();
        $districts = District::orderBy('code')->limit(3)->get()->all();

        foreach ([1 => 1, 2 => 2] as $districtIndex => $jumlah) {
            for ($i = 0; $i < $jumlah; $i++) {
                $data = $this->buatLaporan($districts[$districtIndex], $admin);
                $data['report_date'] = '2078-06-1'.($i + 1);
                Report::create($data);
            }
        }

        $data = $this->actingAs($viewer)
            ->getJson('/api/phenomena/summary?year=2078')
            ->assertOk()->json('data');

        $rowSatu = collect($data['matrix'])->firstWhere('district_id', $districts[1]->id);
        $rowDua = collect($data['matrix'])->firstWhere('district_id', $districts[2]->id);
        $rowNol = collect($data['matrix'])->firstWhere('district_id', $districts[0]->id);

        // n = 1 dan n = 2 harus identik — tidak membocorkan angka eksak.
        $this->assertSame('<3', $rowSatu['total_reports']);
        $this->assertSame('<3', $rowDua['total_reports']);
        $this->assertTrue($rowSatu['suppressed']);
        $this->assertTrue($rowDua['suppressed']);
        $this->assertNull($rowSatu['affected_pest_ha']);

        // n = 0 bukan data rahasia.
        $this->assertSame(0, $rowNol['total_reports']);
        $this->assertArrayNotHasKey('suppressed', $rowNol);

        // Narasi kecamatan yang disupresi juga disembunyikan.
        $narasiSatu = collect($data['narratives'])->firstWhere('district_id', $districts[1]->id);
        $this->assertNotNull($narasiSatu);
        $this->assertSame(
            PrivacyService::SUPPRESSED_NARRATIVE,
            $narasiSatu['narrative']
        );
    }
}
