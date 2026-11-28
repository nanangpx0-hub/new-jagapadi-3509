<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Sls;
use App\Models\SlsCrosswalk;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

final class SlsVersioningTest extends TestCase
{
    use DatabaseTransactions;

    public function test_idsls_dapat_berulang_pada_periode_berbeda(): void
    {
        $base = Sls::firstOrFail();
        $copy = $base->replicate();
        $copy->period = '2097-S1';
        $copy->save();

        $this->assertSame(2, Sls::where('idsls', $base->idsls)->count());

        $this->expectException(QueryException::class);
        $duplicate = $base->replicate();
        $duplicate->period = $base->period;
        $duplicate->save();
    }

    public function test_laporan_menyimpan_snapshot_sls(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $sls = Sls::firstOrFail();

        $response = $this->actingAs($petugas)->postJson('/api/reports', [
            'report_type' => 'pest',
            'action' => 'draft',
            'report_date' => '2026-11-04',
            'district_id' => $sls->district_id,
            'village_id' => $sls->village_id,
            'sls_id' => $sls->id,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.sls_idsls_snapshot', $sls->idsls)
            ->assertJsonPath('data.sls_period_snapshot', $sls->period);
        $this->assertDatabaseHas('reports', [
            'id' => $response->json('data.id'),
            'sls_idsls_snapshot' => $sls->idsls,
        ]);
    }

    public function test_reverse_geocoding_hanya_memakai_sls_periode_aktif(): void
    {
        $base = Sls::whereNotNull('latitude')->whereNotNull('longitude')->firstOrFail();
        $new = $base->replicate();
        $new->period = '2099-S1';
        $new->valid_from = '2020-01-01';
        $new->valid_to = null;
        $new->save();

        $data = $this->getJson('/api/regions/locate?latitude='.$base->latitude.'&longitude='.$base->longitude)
            ->assertOk()->json('data');

        $this->assertNotNull($data['sls']);
        $this->assertSame('2099-S1', $data['sls']['period']);
    }

    public function test_perintah_impor_sls_menambah_periode_baru(): void
    {
        $base = Sls::firstOrFail();
        $path = tempnam(sys_get_temp_dir(), 'bps-sls-').'.json';
        file_put_contents($path, json_encode([[
            'idsls' => 'TEST-SLS-2098',
            'code' => '9999',
            'name' => 'SLS Uji Impor',
            'village_code' => $base->village->code,
            'district_code' => $base->district->code,
            'kk' => 10, 'muatan' => 5, 'luas' => 0.05,
            'latitude' => -8.2, 'longitude' => 113.2,
        ]], JSON_UNESCAPED_UNICODE));

        Artisan::call('bps:import-sls', ['path' => $path, '--period' => '2098-S1']);
        unlink($path);

        $imported = Sls::where('idsls', 'TEST-SLS-2098')->where('period', '2098-S1')->firstOrFail();
        $this->assertSame('SLS Uji Impor', $imported->name);
    }

    public function test_tabel_crosswalk_tersedia(): void
    {
        SlsCrosswalk::create([
            'old_idsls' => '35090100010001', 'old_period' => '2026-S1',
            'new_idsls' => '35090100010002', 'new_period' => '2026-S2',
            'change_type' => 'pemekaran',
        ]);

        $this->assertDatabaseHas('sls_crosswalk', ['change_type' => 'pemekaran']);
    }
}
