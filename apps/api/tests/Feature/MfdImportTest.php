<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Sls;
use App\Models\SlsCrosswalk;
use App\Models\Village;
use App\Support\BpsRegionCode;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

final class MfdImportTest extends TestCase
{
    use DatabaseTransactions;

    /** @var list<string> */
    private array $tempDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->tempDirs as $dir) {
            if (! is_dir($dir)) {
                continue;
            }
            $files = glob($dir.DIRECTORY_SEPARATOR.'*') ?: [];
            foreach ($files as $f) {
                if (is_file($f)) {
                    @unlink($f);
                }
            }
            @rmdir($dir);
        }
        parent::tearDown();
    }

    private function writeXlsx(string $dir, string $name, array $rows): void
    {
        $ss = new Spreadsheet;
        $ws = $ss->getActiveSheet();
        $ws->fromArray($rows);
        (new Xlsx($ss))->save($dir.DIRECTORY_SEPARATOR.$name);
        $ss->disconnectWorksheets();
    }

    public function test_import_mfd_dry_run_upsert_dan_proteksi_kemendagri_serta_crosswalk(): void
    {
        $district = District::where('code', '3509010')->firstOrFail();
        $village = Village::where('district_id', $district->id)->orderBy('code')->firstOrFail();
        $origDistrictKemendagri = $district->kemendagri_code;
        $origVillageKemendagri = $village->kemendagri_code;

        $existingSls = Sls::where('village_id', $village->id)->aktif()->orderBy('idsubsls')->firstOrFail();
        // Dibuat sendiri: fixture CI hanya memuat 1 SLS per desa, jadi SLS kedua tidak selalu ada.
        $retiredIdsls = $village->code.'9998';
        $retiredCandidate = $existingSls->replicate();
        $retiredCandidate->forceFill([
            'idsls' => $retiredIdsls,
            'idsubsls' => $retiredIdsls.'00',
            'kdsubsls' => '00',
            'code' => '9998',
            'name' => 'RT 098 RW 098 DUSUN LAMA',
        ])->save();
        $retiredCandidate->refresh();

        // Pastikan seluruh SLS lain di desa selain retiredCandidate tetap ada di MasterSLS atau pakai subset terkontrol:
        // Di sini kita masukkan seluruh SLS aktif KECUALI $retiredCandidate, ditambah 1 SLS baru 9999.
        $slsRows = [
            ['No', 'Kode', 'SLS', 'kode SLS', 'Desa', 'Kecamatan', 'Kabupaten/Kota', 'Provinsi'],
        ];
        $no = 1;
        $activeSls = Sls::where('period', (string) $existingSls->period)->aktif()->get(['idsls', 'name']);
        foreach ($activeSls as $row) {
            if ((string) $row->idsls === (string) $retiredCandidate->idsls) {
                continue;
            }
            $slsName = (string) $row->idsls === (string) $existingSls->idsls
                ? 'RT 001 RW 001 MFD BARU'
                : (string) $row->name;
            $slsRows[] = [$no++, (string) $row->idsls, $slsName, $no, $village->name, $district->name, 'JEMBER', 'JAWA TIMUR'];
        }
        $newIdsls = $village->code.'9999';
        $slsRows[] = [$no, $newIdsls, 'RT 099 RW 099 DUSUN BARU', 9999, $village->name, $district->name, 'JEMBER', 'JAWA TIMUR'];

        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mfd_test_'.uniqid();
        mkdir($dir, 0777, true);
        $this->tempDirs[] = $dir;

        $this->writeXlsx($dir, 'Rekap MasterProvinsi2026_1.xlsx', [
            ['No', 'Kode', 'Provinsi'],
            [1, '99', 'PROVINSI UJI MFD'],
        ]);
        $this->writeXlsx($dir, 'Rekap MasterKabupaten(2026135,2026_1).xlsx', [
            ['No', 'Kode', 'Kabupaten/Kota', 'Provinsi'],
            [1, '9901', 'KABUPATEN UJI MFD', 'PROVINSI UJI MFD'],
        ]);
        $this->writeXlsx($dir, 'Rekap MasterKecamatan(2026135,2026_1).xlsx', [
            ['No', 'Kode', 'Kecamatan', 'Kabupaten/Kota', 'Provinsi'],
            [1, $district->code, 'KENCONG UJI', 'JEMBER', 'JAWA TIMUR'],
        ]);
        $this->writeXlsx($dir, 'Rekap MasterDesa(2026135,2026_1).xlsx', [
            ['No', 'Kode', 'Desa', 'Kecamatan', 'Kabupaten/Kota', 'Provinsi'],
            [1, $village->code, 'PASEBAN UJI', 'KENCONG UJI', 'JEMBER', 'JAWA TIMUR'],
        ]);
        $this->writeXlsx($dir, 'Rekap MasterSLS(2026135,2026_1).xlsx', $slsRows);

        // 1. Dry-run tidak menulis perubahan
        $this->artisan('bps:import-mfd', [
            '--dir' => $dir,
            '--mfd-period' => '2099_1',
            '--sls-period' => (string) $existingSls->period,
            '--dry-run' => true,
        ])->assertExitCode(0);

        $this->assertDatabaseMissing('provinces', ['code' => '99']);
        $this->assertDatabaseMissing('regencies', ['code' => '9901']);
        $this->assertDatabaseMissing('sls', ['idsls' => $newIdsls]);

        // 2. Live import: upsert, lindungi kemendagri_code, tambah SLS baru, pensiunkan retiredCandidate
        $this->artisan('bps:import-mfd', [
            '--dir' => $dir,
            '--mfd-period' => '2099_1',
            '--sls-period' => (string) $existingSls->period,
        ])->assertExitCode(0);

        $this->assertSame('PROVINSI UJI MFD', Province::where('code', '99')->value('name'));
        $this->assertSame('KABUPATEN UJI MFD', Regency::where('code', '9901')->value('name'));

        $district->refresh();
        $village->refresh();
        $this->assertSame('KENCONG UJI', $district->name);
        $this->assertSame('2099_1', $district->mfd_period);
        $this->assertSame($origDistrictKemendagri, $district->kemendagri_code);

        $this->assertSame('PASEBAN UJI', $village->name);
        $this->assertSame('2099_1', $village->mfd_period);
        $this->assertSame($origVillageKemendagri, $village->kemendagri_code);

        $this->assertDatabaseHas('sls', [
            'idsls' => $newIdsls,
            'idsubsls' => $newIdsls.'00',
            'kdsubsls' => '00',
            'name' => 'RT 099 RW 099 DUSUN BARU',
        ]);
        $this->assertSame('RT 001 RW 001 MFD BARU', Sls::whereKey($existingSls->id)->value('name'));

        $retiredCandidate->refresh();
        $this->assertNotNull($retiredCandidate->valid_to);
        $this->assertTrue(SlsCrosswalk::where([
            'old_idsls' => (string) $retiredCandidate->idsubsls,
            'old_period' => (string) $existingSls->period,
            'new_period' => '2099_1',
            'change_type' => 'retired_mfd',
        ])->exists());
    }

    public function test_normalisasi_kode_desa_bps(): void
    {
        $this->assertSame('3509010001', BpsRegionCode::normalizeDesa('3509010001'));
        $this->assertSame('3509010001', BpsRegionCode::normalizeDesa('[3509010001] PASEBAN'));
        $this->assertSame('3509010001', BpsRegionCode::normalizeDesa('35.09.010.001'));
        $this->assertSame('3509010001', BpsRegionCode::normalizeDesa('1', '3509010'));
        $this->assertNull(BpsRegionCode::normalizeDesa('999'));
    }
}
