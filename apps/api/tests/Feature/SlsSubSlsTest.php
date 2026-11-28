<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Sls;
use App\Models\Village;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** Master wilayah berunit sub-SLS (idsubsls) & impor Wilkerstat dengan --replace. */
final class SlsSubSlsTest extends TestCase
{
    use DatabaseTransactions;

    private const PERIOD = '2097-S1';

    /** @param list<array<string, mixed>> $rows */
    private function import(array $rows, array $options = []): string
    {
        $path = tempnam(sys_get_temp_dir(), 'subsls-').'.json';
        file_put_contents($path, json_encode($rows, JSON_UNESCAPED_UNICODE));
        Artisan::call('bps:import-sls', ['path' => $path, '--period' => self::PERIOD] + $options);
        unlink($path);

        return Artisan::output();
    }

    /** @return array<string, mixed> */
    private function row(string $idsls, string $kdsubsls, string $name, int $kk): array
    {
        $village = Village::firstOrFail();

        return [
            'idsls' => $idsls, 'kdsubsls' => $kdsubsls, 'idsubsls' => $idsls.$kdsubsls,
            'code' => substr($idsls, -4), 'name' => $name, 'village_code' => $village->code,
            'kk' => $kk, 'muatan' => $kk * 2, 'luas' => 0.01, 'latitude' => -8.2, 'longitude' => 113.7,
        ];
    }

    public function test_sub_sls_satu_idsls_tersimpan_sebagai_baris_terpisah(): void
    {
        $this->import([
            $this->row('TEST_SLS_00001', '00', 'RT 001', 10),
            $this->row('TEST_SLS_00002', '01', 'RT 002  RW  001', 20),
            $this->row('TEST_SLS_00002', '02', 'RT 002 RW 001', 5),
        ]);

        $rows = Sls::where('period', self::PERIOD)->orderBy('idsubsls')->get();
        $this->assertSame(['TEST_SLS_0000100', 'TEST_SLS_0000201', 'TEST_SLS_0000202'], $rows->pluck('idsubsls')->all());
        $this->assertSame([10, 20, 5], $rows->pluck('kk')->all());
        // Spasi ganda hasil digitasi dirapikan.
        $this->assertSame('RT 002 RW 001', $rows[1]->name);
        $this->assertSame(2, $rows->pluck('idsls')->unique()->count());
    }

    public function test_replace_menghapus_sub_sls_yang_hilang_dan_mencatat_crosswalk(): void
    {
        $this->import([
            $this->row('TEST_SLS_00001', '00', 'RT 001', 10),
            $this->row('TEST_SLS_00002', '00', 'RT 002', 20),
        ]);

        // Dry-run tidak mengubah apa pun.
        $out = $this->import([$this->row('TEST_SLS_00001', '00', 'RT 001', 11)], ['--replace' => true, '--dry-run' => true]);
        $this->assertStringContainsString('DRY-RUN', $out);
        $this->assertSame(2, Sls::where('period', self::PERIOD)->count());
        $this->assertSame(10, Sls::where('idsubsls', 'TEST_SLS_0000100')->value('kk'));

        $this->import([$this->row('TEST_SLS_00001', '00', 'RT 001', 11)], ['--replace' => true]);

        $this->assertSame(['TEST_SLS_0000100'], Sls::where('period', self::PERIOD)->pluck('idsubsls')->all());
        $this->assertSame(11, Sls::where('idsubsls', 'TEST_SLS_0000100')->value('kk'));
        $this->assertDatabaseHas('sls_crosswalk', [
            'old_idsls' => 'TEST_SLS_0000200', 'old_period' => self::PERIOD, 'change_type' => 'penghapusan',
        ]);
    }

    public function test_model_tanpa_idsubsls_dianggap_sub_sls_00(): void
    {
        $base = Sls::firstOrFail();
        $sls = Sls::create([
            'district_id' => $base->district_id, 'village_id' => $base->village_id,
            'idsls' => 'TEST_SLS_00009', 'period' => self::PERIOD, 'code' => '0009', 'name' => 'RT 009',
        ]);

        $this->assertSame('TEST_SLS_0000900', $sls->idsubsls);
        $this->assertSame('00', $sls->kdsubsls);
    }

    public function test_ringkasan_wilayah_dihitung_dari_database(): void
    {
        $period = Sls::activePeriod();
        $expected = Sls::aktif()->where('period', $period)->count();

        $this->getJson('/api/regions/summary')
            ->assertOk()
            ->assertJsonPath('data.total_sls', $expected)
            ->assertJsonPath('data.total_sls_induk', Sls::aktif()->where('period', $period)->distinct()->count('idsls'))
            ->assertJsonPath('data.total_districts', 31)
            ->assertJsonPath('data.period', $period);
    }

    public function test_sub_sls_yang_dipensiunkan_tidak_dihitung(): void
    {
        $period = Sls::activePeriod();
        $before = $this->getJson('/api/regions/summary')->json('data.total_sls');

        Sls::where('period', $period)->firstOrFail()->update(['valid_to' => now()->subDay()->toDateString()]);

        $this->getJson('/api/regions/summary')->assertJsonPath('data.total_sls', $before - 1);
    }
}
