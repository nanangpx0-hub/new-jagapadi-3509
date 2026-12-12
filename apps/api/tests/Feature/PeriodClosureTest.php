<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Opt;
use App\Models\Report;
use App\Models\User;
use App\Services\PrivacyService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class PeriodClosureTest extends TestCase
{
    use DatabaseTransactions;

    private function laporan(User $user, District $district, string $date): Report
    {
        return Report::create([
            'report_type' => 'pest', 'user_id' => $user->id, 'status' => Report::STATUS_VERIFIED,
            'report_date' => $date, 'district_id' => $district->id, 'commodity' => 'padi',
        ]);
    }

    public function test_close_snapshot_dan_live_delta(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::firstOrFail();
        $this->laporan($admin, $district, '2089-05-10');

        $close = $this->actingAs($admin)->postJson('/api/v1/periods/close', [
            'year' => 2089, 'period_type' => 'quarter', 'period_value' => 'Q2',
            'note' => 'Rekonsiliasi triwulan selesai',
        ])->assertCreated();
        $this->assertSame(64, strlen((string) $close->json('data.snapshot_hash')));

        $this->laporan($admin, $district, '2089-06-15');
        $summary = $this->actingAs($admin)
            ->getJson('/api/phenomena/summary?year=2089&quarter=2')->assertOk()->json('data');

        $this->assertTrue($summary['period_closed']);
        $this->assertEquals(1, $summary['regency']['total_reports']);
        $this->assertEquals(1, $summary['live_delta']['total_laporan']);
        $this->assertSame($close->json('data.snapshot_hash'), $summary['snapshot_hash']);

        $live = $this->actingAs($admin)
            ->getJson('/api/phenomena/summary?year=2089&quarter=2&live=1')->assertOk()->json('data');
        $this->assertEquals(2, $live['regency']['total_reports']);
    }

    public function test_reopen_wajib_note_dan_akses_terbatas(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();

        $this->actingAs($petugas)->postJson('/api/v1/periods/close', [
            'year' => 2089, 'period_type' => 'quarter', 'period_value' => 'Q2',
        ])->assertForbidden();

        $closure = $this->actingAs($admin)->postJson('/api/v1/periods/close', [
            'year' => 2089, 'period_type' => 'quarter', 'period_value' => 'Q2',
        ])->assertCreated()->json('data');

        $this->actingAs($admin)->postJson('/api/v1/periods/'.$closure['id'].'/reopen', ['note' => 'singkat'])
            ->assertUnprocessable()->assertJsonValidationErrors('note');

        $this->actingAs($admin)->postJson('/api/v1/periods/'.$closure['id'].'/reopen', [
            'note' => 'Dibuka karena revisi BPS Provinsi',
        ])->assertOk();

        $this->assertDatabaseHas('period_closures', ['id' => $closure['id'], 'reopened_by' => $admin->id]);
    }

    public function test_laporan_susulan_bertanda_late_for_closed_period(): void
    {
        Storage::fake('public');
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $operator = User::where('email', 'operator@jagapadi.test')->firstOrFail();
        $district = District::firstOrFail();

        $this->actingAs($admin)->postJson('/api/v1/periods/close', [
            'year' => 2090, 'period_type' => 'quarter', 'period_value' => 'Q1',
        ])->assertCreated();

        $response = $this->actingAs($operator)->post('/api/reports', [
            'report_type' => 'pest', 'action' => 'submit',
            'report_date' => '2090-04-03', 'event_date' => '2090-03-28',
            'district_id' => $district->id, 'commodity' => 'padi',
            'pest_detail' => [
                'opt_id' => Opt::firstOrFail()->id,
                'intensity_level' => 'Sedang',
                'affected_area_ha' => 1,
            ],
            'photos' => [UploadedFile::fake()->image('bukti.jpg', 800, 600)],
        ]);

        $response->assertCreated();
        $kode = array_column($response->json('data.quality_flags') ?? [], 'kode');
        $this->assertContains('late_for_closed_period', $kode);
    }

    public function test_viewer_tetap_disupresi_pada_periode_tertutup_dan_snapshot_tersembunyi(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $viewer = User::where('email', 'viewer@jagapadi.test')->firstOrFail();
        $district = District::firstOrFail();
        $this->laporan($admin, $district, '2088-05-10');

        $this->actingAs($admin)->postJson('/api/v1/periods/close', [
            'year' => 2088, 'period_type' => 'quarter', 'period_value' => 'Q2',
            'note' => 'Uji privasi periode tertutup',
        ])->assertCreated();

        $this->actingAs($viewer)->getJson('/api/v1/periods?year=2088')
            ->assertOk()
            ->assertJsonMissingPath('data.0.snapshot_payload');

        $summary = $this->actingAs($viewer)
            ->getJson('/api/phenomena/summary?year=2088&quarter=2')
            ->assertOk()
            ->json('data');

        $this->assertTrue($summary['period_closed']);
        $row = collect($summary['matrix'])->firstWhere('district_id', $district->id);
        $this->assertNotNull($row);
        $this->assertTrue($row['suppressed']);
        $this->assertSame('<3', $row['total_reports']);

        $narrative = collect($summary['narratives'])->firstWhere('district_id', $district->id);
        $this->assertNotNull($narrative);
        $this->assertSame(PrivacyService::SUPPRESSED_NARRATIVE, $narrative['narrative']);
    }
}
