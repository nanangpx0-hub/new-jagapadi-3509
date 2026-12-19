<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Opt;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class ReportMapFilterTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * @param  array<string, mixed>  $extra
     */
    private function createDraft(User $user, District $district, array $extra): int
    {
        $response = $this->actingAs($user)->postJson('/api/reports', [
            'report_type' => 'pest',
            'action' => 'draft',
            'report_date' => '2026-11-04',
            'district_id' => $district->id,
            ...$extra,
        ])->assertCreated();

        return (int) $response->json('data.id');
    }

    public function test_filter_has_coordinates_dan_intensity_level(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $district = District::query()->orderBy('code')->firstOrFail();
        $opt = Opt::query()->firstOrFail();

        $withGpsBerat = $this->createDraft($petugas, $district, [
            'latitude' => -8.17,
            'longitude' => 113.70,
            'pest_detail' => ['opt_id' => $opt->id, 'crop_type' => 'padi', 'intensity_level' => 'Berat'],
        ]);
        $withGpsRingan = $this->createDraft($petugas, $district, [
            'latitude' => -8.18,
            'longitude' => 113.71,
            'pest_detail' => ['opt_id' => $opt->id, 'crop_type' => 'padi', 'intensity_level' => 'Ringan'],
        ]);
        $withoutGps = $this->createDraft($petugas, $district, [
            'pest_detail' => ['opt_id' => $opt->id, 'crop_type' => 'padi', 'intensity_level' => 'Berat'],
        ]);

        $ids = collect($this->actingAs($petugas)
            ->getJson('/api/reports?has_coordinates=1&district_id='.$district->id)
            ->assertOk()
            ->json('data'))->pluck('id')->all();

        $this->assertContains($withGpsBerat, $ids);
        $this->assertContains($withGpsRingan, $ids);
        $this->assertNotContains($withoutGps, $ids);

        $beratIds = collect($this->actingAs($petugas)
            ->getJson('/api/reports?has_coordinates=1&intensity_level=Berat')
            ->assertOk()
            ->json('data'))->pluck('id')->all();

        $this->assertContains($withGpsBerat, $beratIds);
        $this->assertNotContains($withGpsRingan, $beratIds);
        $this->assertNotContains($withoutGps, $beratIds);
    }

    public function test_petugas_hanya_melihat_titik_peta_miliknya_sendiri_sedangkan_role_lain_tetap_semua(): void
    {
        $petugasA = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $petugasB = User::factory()->create([
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $petugasB->assignRole('petugas');
        $petugasB->refresh();
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();

        $district = District::query()->orderBy('code')->firstOrFail();
        $opt = Opt::query()->firstOrFail();

        $reportA = $this->createDraft($petugasA, $district, [
            'latitude' => -8.17,
            'longitude' => 113.70,
            'pest_detail' => ['opt_id' => $opt->id, 'crop_type' => 'padi', 'intensity_level' => 'Sedang'],
        ]);
        $reportB = $this->createDraft($petugasB, $district, [
            'latitude' => -8.19,
            'longitude' => 113.72,
            'pest_detail' => ['opt_id' => $opt->id, 'crop_type' => 'padi', 'intensity_level' => 'Berat'],
        ]);

        // Petugas A hanya melihat titik miliknya sendiri
        $idsPetugasA = collect($this->actingAs($petugasA)
            ->getJson('/api/reports?has_coordinates=1&per_page=100')
            ->assertOk()
            ->json('data'))->pluck('id')->all();

        $this->assertContains($reportA, $idsPetugasA);
        $this->assertNotContains($reportB, $idsPetugasA);

        // Role lain (admin) tetap melihat titik dari kedua petugas
        $idsAdmin = collect($this->actingAs($admin)
            ->getJson('/api/reports?has_coordinates=1&per_page=100')
            ->assertOk()
            ->json('data'))->pluck('id')->all();

        $this->assertContains($reportA, $idsAdmin);
        $this->assertContains($reportB, $idsAdmin);
    }
}
