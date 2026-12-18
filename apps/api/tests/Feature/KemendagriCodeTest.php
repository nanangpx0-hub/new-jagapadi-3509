<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Village;
use Database\Seeders\KemendagriCodeSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Data kode Kemendagri Jember (prasyarat integrasi BMKG adm4). */
final class KemendagriCodeTest extends TestCase
{
    use DatabaseTransactions;

    /** @return list<array<string, string>> */
    private function rows(): array
    {
        $handle = fopen(database_path('data/kemendagri-codes-3509.csv'), 'r');
        $this->assertNotFalse($handle);
        $header = fgetcsv($handle);
        $rows = [];
        while (($row = fgetcsv($handle)) !== false) {
            $rows[] = array_combine($header, $row);
        }
        fclose($handle);

        return $rows;
    }

    public function test_csv_memuat_31_kecamatan_dan_248_desa_dengan_kode_unik(): void
    {
        $rows = $this->rows();
        $kecamatan = array_filter($rows, fn ($r) => strlen($r['kode_bps']) === 7);
        $desa = array_filter($rows, fn ($r) => strlen($r['kode_bps']) === 10);

        $this->assertCount(31, $kecamatan);
        $this->assertCount(248, $desa);
        $this->assertSame(count($rows), count(array_unique(array_column($rows, 'kode_bps'))));
        $this->assertSame(count($rows), count(array_unique(array_column($rows, 'kode_kemendagri'))));

        foreach ($kecamatan as $r) {
            $this->assertMatchesRegularExpression('/^35\.09\.\d{2}$/', $r['kode_kemendagri']);
        }
        foreach ($desa as $r) {
            $this->assertMatchesRegularExpression('/^35\.09\.\d{2}\.[12]\d{3}$/', $r['kode_kemendagri']);
        }
    }

    public function test_kode_desa_berada_di_bawah_kode_kecamatannya(): void
    {
        $rows = $this->rows();
        $kecamatanByBps = [];
        foreach ($rows as $r) {
            if (strlen($r['kode_bps']) === 7) {
                $kecamatanByBps[$r['kode_bps']] = $r['kode_kemendagri'];
            }
        }

        $districtCode = District::pluck('code', 'id')->all();
        $villageDistrict = Village::pluck('district_id', 'code')->all();

        foreach ($rows as $r) {
            if (strlen($r['kode_bps']) !== 10) {
                continue;
            }
            $kecBps = $districtCode[$villageDistrict[$r['kode_bps']] ?? 0] ?? null;
            $this->assertNotNull($kecBps, "desa {$r['kode_bps']} tidak ada di master");
            $this->assertStringStartsWith($kecamatanByBps[$kecBps].'.', $r['kode_kemendagri'], "desa {$r['nama_bps']}");
        }
    }

    public function test_seeder_mengisi_seluruh_wilayah(): void
    {
        District::query()->update(['kemendagri_code' => null]);
        Village::query()->update(['kemendagri_code' => null]);

        $this->seed(KemendagriCodeSeeder::class);

        $this->assertSame(0, District::whereNull('kemendagri_code')->count());
        $this->assertSame(0, Village::whereNull('kemendagri_code')->count());
    }
}
