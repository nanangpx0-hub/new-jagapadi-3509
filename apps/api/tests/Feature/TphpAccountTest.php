<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Impor akun Dinas TPHP (viewer kabupaten + petugas kecamatan) dan lingkup
 * akses dobel role petugas+viewer: laporan sendiri utuh, laporan resmi orang
 * lain disaring PII, ekspor mikrodata hanya milik sendiri, dan institusi
 * dinas_tphp dikecualikan dari rekap mitra BPS.
 */
final class TphpAccountTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'TEST_SandiAwal_123';

    /** @var list<string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        putenv('TPHP_INITIAL_PASSWORD');
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    /** @param list<list<mixed>> $rows */
    private function tempXlsx(array $rows): string
    {
        $file = sys_get_temp_dir().DIRECTORY_SEPARATOR.'tphp_import_'.uniqid().'.xlsx';
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray($rows, null, 'A1');
        (new Xlsx($spreadsheet))->save($file);
        $spreadsheet->disconnectWorksheets();
        $this->tempFiles[] = $file;

        return $file;
    }

    private function buatPenggunaGanda(): User
    {
        $user = User::create([
            'name' => 'DUMMY_Pengguna Ganda TPHP',
            'email' => 'dummy.ganda.'.uniqid().'@jagapadi.test',
            'password' => 'RahasiaUji123',
            'is_active' => true,
            'must_change_password' => false,
            'institution' => User::INSTITUTION_DINAS_TPHP,
        ]);
        $user->assignRole(['petugas', 'viewer']);

        return $user;
    }

    /** @param array<string, mixed> $overrides */
    private function buatLaporan(User $owner, string $status, string $date, array $overrides = []): Report
    {
        $district = District::query()->where('code', 'like', '3509%')->orderBy('code')->firstOrFail();

        return Report::create(array_merge([
            'report_type' => 'pest',
            'report_number' => 'DUMMY-'.substr(uniqid(), -10),
            'user_id' => $owner->id,
            'status' => $status,
            'report_date' => $date,
            'district_id' => $district->id,
            'commodity' => 'padi',
        ], $overrides));
    }

    private function spreadsheet(string $content): Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'tphp-xlsx-').'.xlsx';
        file_put_contents($path, $content);
        $spreadsheet = IOFactory::load($path);
        @unlink($path);

        return $spreadsheet;
    }

    private function runImport(string $file, array $options = []): void
    {
        putenv('TPHP_INITIAL_PASSWORD='.self::PASSWORD);

        try {
            $this->artisan('tphp:import', array_merge(['file' => $file], $options))->assertSuccessful();
        } finally {
            putenv('TPHP_INITIAL_PASSWORD');
        }
    }

    public function test_impor_dua_tabel_menggabungkan_email_sama_menjadi_dobel_role_dan_district(): void
    {
        $suffix = uniqid();
        $emailGanda = 'dummy.viewer.ganda.'.$suffix.'@jagapadi.test';
        $emailViewer = 'dummy.viewer.murni.'.$suffix.'@jagapadi.test';
        $emailPetugas = 'dummy.petugas.murni.'.$suffix.'@jagapadi.test';

        $file = $this->tempXlsx([
            ['Wilayah Kerja (Kabupaten)'],
            ['No', 'Wilayah Kerja', 'Nama', 'Email', 'No Hp'],
            [1, 'Timker', 'DUMMY_Gabungan TPHP', $emailGanda, '+62 812-3456-7890'],
            [2, 'Dinas', 'DUMMY_Viewer Murni', $emailViewer, '6281234567891'],
            [],
            ['Wilayah Kerja (Kecamatan)'],
            ['No', 'Wilayah Kerja', 'Nama', 'Email', 'No Hp'],
            [1, 'Kec. Gumukmas', 'DUMMY_Gabungan TPHP', strtoupper($emailGanda), '081234567890'],
            [2, 'Kecamatan Puger', 'DUMMY_Petugas Murni', $emailPetugas, '081234567892'],
        ]);

        $this->runImport($file);

        $gumukmas = District::query()->whereRaw('LOWER(name) = ?', ['gumukmas'])->where('code', 'like', '3509%')->firstOrFail();
        $puger = District::query()->whereRaw('LOWER(name) = ?', ['puger'])->where('code', 'like', '3509%')->firstOrFail();

        $ganda = User::query()->where('email', $emailGanda)->firstOrFail();
        $this->assertSame(['petugas', 'viewer'], $ganda->getRoleNames()->sort()->values()->all());
        $this->assertSame($gumukmas->id, $ganda->assigned_district_id);
        $this->assertSame('081234567890', $ganda->phone);
        $this->assertSame(User::INSTITUTION_DINAS_TPHP, $ganda->institution);
        $this->assertTrue($ganda->is_active);
        $this->assertFalse($ganda->must_change_password);
        $this->assertTrue(Hash::check(self::PASSWORD, $ganda->password));

        $viewer = User::query()->where('email', $emailViewer)->firstOrFail();
        $this->assertSame(['viewer'], $viewer->getRoleNames()->all());
        $this->assertNull($viewer->assigned_district_id);
        $this->assertSame('081234567891', $viewer->phone);
        $this->assertSame(User::INSTITUTION_DINAS_TPHP, $viewer->institution);

        $petugas = User::query()->where('email', $emailPetugas)->firstOrFail();
        $this->assertSame(['petugas'], $petugas->getRoleNames()->all());
        $this->assertSame($puger->id, $petugas->assigned_district_id);
        $this->assertSame('081234567892', $petugas->phone);
        $this->assertSame(User::INSTITUTION_DINAS_TPHP, $petugas->institution);
    }

    public function test_dry_run_dan_redact_output_tidak_menulis_akun_dan_menyembunyikan_pii(): void
    {
        $suffix = uniqid();
        $email = 'dummy.dryrun.'.$suffix.'@jagapadi.test';
        $name = 'DUMMY_NamaRahasia_'.$suffix;
        $phone = '081234567890';

        $file = $this->tempXlsx([
            ['Wilayah Kerja (Kecamatan)'],
            ['No', 'Wilayah Kerja', 'Nama', 'Email', 'No Hp'],
            [1, 'Kec. Gumukmas', $name, $email, $phone],
        ]);

        $exit = Artisan::call('tphp:import', [
            'file' => $file,
            '--dry-run' => true,
            '--redact-output' => true,
        ]);
        $output = Artisan::output();

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('[DRY-RUN]', $output);
        $this->assertStringContainsString('[REDACTED]', $output);
        $this->assertStringNotContainsString($email, $output);
        $this->assertStringNotContainsString($name, $output);
        $this->assertStringNotContainsString($phone, $output);
        $this->assertFalse(User::withTrashed()->where('email', $email)->exists());
    }

    public function test_redact_output_menyembunyikan_pii_pada_pesan_galat_validasi(): void
    {
        $suffix = uniqid();
        $emailValid = 'dummy.galat.'.$suffix.'@jagapadi.test';

        $file = $this->tempXlsx([
            ['Wilayah Kerja (Kecamatan)'],
            ['No', 'Wilayah Kerja', 'Nama', 'Email', 'No Hp'],
            [1, 'Kec. Gumukmas', 'DUMMY_NamaGalat_'.$suffix, 'bukan-email-'.$suffix, '081234567890'],
            [2, 'Kec. Gumukmas', 'DUMMY_NamaGalat2_'.$suffix, $emailValid, 'bukan-hp-'.$suffix],
        ]);

        $exit = Artisan::call('tphp:import', [
            'file' => $file,
            '--redact-output' => true,
        ]);
        $output = Artisan::output();

        $this->assertSame(1, $exit);
        $this->assertStringNotContainsString('DUMMY_NamaGalat', $output);
        $this->assertStringNotContainsString('bukan-email-'.$suffix, $output);
        $this->assertStringNotContainsString($emailValid, $output);
        $this->assertStringNotContainsString('bukan-hp-'.$suffix, $output);
        $this->assertFalse(User::withTrashed()->where('email', $emailValid)->exists());
    }

    public function test_kecamatan_tidak_ditemukan_menggagalkan_seluruh_impor(): void
    {
        $suffix = uniqid();
        $emailValid = 'dummy.valid.'.$suffix.'@jagapadi.test';
        $emailInvalid = 'dummy.invalid.'.$suffix.'@jagapadi.test';

        $file = $this->tempXlsx([
            ['Wilayah Kerja (Kecamatan)'],
            ['No', 'Wilayah Kerja', 'Nama', 'Email', 'No Hp'],
            [1, 'Kec. Gumukmas', 'DUMMY_Valid', $emailValid, '081234567890'],
            [2, 'Kec. Tidak Ada', 'DUMMY_Invalid', $emailInvalid, '081234567891'],
        ]);

        putenv('TPHP_INITIAL_PASSWORD='.self::PASSWORD);
        try {
            $this->artisan('tphp:import', ['file' => $file])->assertFailed();
        } finally {
            putenv('TPHP_INITIAL_PASSWORD');
        }

        $this->assertFalse(User::withTrashed()->where('email', $emailValid)->exists());
        $this->assertFalse(User::withTrashed()->where('email', $emailInvalid)->exists());
    }

    public function test_impor_ulang_idempoten_dan_tidak_menimpa_sandi_maupun_kewajiban_ganti_sandi(): void
    {
        $suffix = uniqid();
        $email = 'dummy.idempoten.'.$suffix.'@jagapadi.test';

        $file = $this->tempXlsx([
            ['Wilayah Kerja (Kabupaten)'],
            ['No', 'Wilayah Kerja', 'Nama', 'Email', 'No Hp'],
            [1, 'Timker', 'DUMMY_Idempoten', $email, '081234567890'],
        ]);

        $this->runImport($file);
        $user = User::query()->where('email', $email)->firstOrFail();
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));

        // Pengguna sudah mengganti sandi sendiri; impor ulang tidak boleh menimpanya.
        $user->forceFill([
            'password' => 'SandiMandiriBaru123',
            'must_change_password' => false,
        ])->save();

        putenv('TPHP_INITIAL_PASSWORD=SandiImporBaru123');
        try {
            $this->artisan('tphp:import', ['file' => $file, '--no-force-change' => true])->assertSuccessful();
        } finally {
            putenv('TPHP_INITIAL_PASSWORD');
        }

        $user->refresh();
        $this->assertSame(1, User::withTrashed()->where('email', $email)->count());
        $this->assertTrue(Hash::check('SandiMandiriBaru123', $user->password));
        $this->assertFalse(Hash::check('SandiImporBaru123', $user->password));
        $this->assertFalse($user->must_change_password);
        $this->assertSame(['viewer'], $user->getRoleNames()->all());
    }

    public function test_lingkup_laporan_dobel_role_petugas_dan_viewer(): void
    {
        $dual = $this->buatPenggunaGanda();
        $other = User::query()->where('email', 'petugas@jagapadi.test')->firstOrFail();

        $ownDraft = $this->buatLaporan($dual, Report::STATUS_DRAFT, '2093-06-10', ['notes' => 'CATATAN_SENDIRI']);
        $ownSubmitted = $this->buatLaporan($dual, Report::STATUS_SUBMITTED, '2093-06-11');
        $otherSubmitted = $this->buatLaporan($other, Report::STATUS_SUBMITTED, '2093-06-12');
        $otherDraft = $this->buatLaporan($other, Report::STATUS_DRAFT, '2093-06-13');
        $otherVerified = $this->buatLaporan($other, Report::STATUS_VERIFIED, '2093-06-14', [
            'notes' => 'RAHASIA_CATATAN_PEMILIK',
            'location_name' => 'RAHASIA_LOKASI',
            'address_detail' => 'RAHASIA_ALAMAT',
            'latitude' => -8.1234567,
            'longitude' => 113.1234567,
        ]);

        $list = collect($this->actingAs($dual)
            ->getJson('/api/reports?year=2093&per_page=100')
            ->assertOk()
            ->json('data'))->keyBy('id');

        $this->assertTrue($list->has($ownDraft->id));
        $this->assertTrue($list->has($ownSubmitted->id));
        $this->assertTrue($list->has($otherVerified->id));
        $this->assertFalse($list->has($otherSubmitted->id));
        $this->assertFalse($list->has($otherDraft->id));

        $ownItem = $list->get($ownDraft->id);
        $this->assertArrayHasKey('notes', $ownItem);
        $this->assertSame('CATATAN_SENDIRI', $ownItem['notes']);
        $this->assertSame($dual->id, $ownItem['user_id']);

        $otherItem = $list->get($otherVerified->id);
        $this->assertArrayNotHasKey('user', $otherItem);
        $this->assertArrayNotHasKey('notes', $otherItem);
        $this->assertArrayNotHasKey('location_name', $otherItem);
        $this->assertArrayNotHasKey('address_detail', $otherItem);
        $this->assertSame(-8.123, $otherItem['latitude']);
        $this->assertSame(113.123, $otherItem['longitude']);

        $mineIds = collect($this->actingAs($dual)
            ->getJson('/api/reports?year=2093&mine=1&per_page=100')
            ->assertOk()
            ->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$ownDraft->id, $ownSubmitted->id], $mineIds);

        // Detail milik sendiri utuh.
        $ownDetail = $this->actingAs($dual)->getJson('/api/reports/'.$ownDraft->id)->assertOk()->json('data');
        $this->assertSame('CATATAN_SENDIRI', $ownDetail['notes']);
        $this->assertArrayHasKey('user', $ownDetail);

        // Detail laporan resmi orang lain tampil tersanitasi.
        $otherDetail = $this->actingAs($dual)->getJson('/api/reports/'.$otherVerified->id)->assertOk()->json('data');
        $this->assertArrayNotHasKey('user', $otherDetail);
        $this->assertArrayNotHasKey('notes', $otherDetail);
        $this->assertArrayNotHasKey('location_name', $otherDetail);
        $this->assertSame(-8.123, $otherDetail['latitude']);

        // Laporan belum resmi milik orang lain tetap ditolak.
        $this->actingAs($dual)->getJson('/api/reports/'.$otherSubmitted->id)->assertStatus(403);
        $this->actingAs($dual)->getJson('/api/reports/'.$otherDraft->id)->assertStatus(403);
    }

    public function test_ekspor_mikrodata_csv_dan_xlsx_hanya_memuat_laporan_sendiri(): void
    {
        $dual = $this->buatPenggunaGanda();
        $other = User::query()->where('email', 'petugas@jagapadi.test')->firstOrFail();

        $ownNumber = 'DUMMY-OWN-'.substr(uniqid(), -8);
        $otherNumber = 'DUMMY-OTHER-'.substr(uniqid(), -8);

        $this->buatLaporan($dual, Report::STATUS_VERIFIED, '2093-06-15', ['report_number' => $ownNumber]);
        $this->buatLaporan($other, Report::STATUS_VERIFIED, '2093-06-15', ['report_number' => $otherNumber]);

        $csv = $this->actingAs($dual)
            ->get('/api/phenomena/export?year=2093&commodity=padi')
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('Nomor Laporan', $csv);
        $this->assertStringContainsString($ownNumber, $csv);
        $this->assertStringNotContainsString($otherNumber, $csv);

        $content = $this->actingAs($dual)
            ->get('/api/phenomena/export-xlsx?year=2093&commodity=padi')
            ->assertOk()
            ->streamedContent();
        $sheet = $this->spreadsheet($content)->getSheetByName('Data Mikro');
        $this->assertNotNull($sheet);
        $this->assertSame('Nomor Laporan', $sheet->getCell('F1')->getValue());

        $numbers = [];
        for ($row = 2; $row <= $sheet->getHighestRow(); $row++) {
            $value = $sheet->getCell('F'.$row)->getValue();
            if (is_string($value) && $value !== '') {
                $numbers[] = $value;
            }
        }
        $this->assertContains($ownNumber, $numbers);
        $this->assertNotContains($otherNumber, $numbers);
    }

    public function test_mitra_workload_mengecualikan_akun_institusi_dinas_tphp(): void
    {
        $admin = User::query()->where('email', 'admin@jagapadi.test')->firstOrFail();
        $dual = $this->buatPenggunaGanda();
        $dual->forceFill(['mitra_code' => 'MITRA-DUMMY-TPHP-'.substr(uniqid(), -6)])->save();
        $this->buatLaporan($dual, Report::STATUS_VERIFIED, '2093-06-15');

        $bpsMitra = User::create([
            'name' => 'DUMMY_Mitra BPS',
            'email' => 'dummy.mitra.bps.'.uniqid().'@jagapadi.test',
            'password' => 'RahasiaUji123',
            'is_active' => true,
            'must_change_password' => false,
            'institution' => User::INSTITUTION_BPS,
            'mitra_code' => 'MITRA-DUMMY-BPS-'.substr(uniqid(), -6),
        ]);
        $bpsMitra->assignRole('petugas');
        $this->buatLaporan($bpsMitra, Report::STATUS_VERIFIED, '2093-06-15');

        $codes = collect($this->actingAs($admin)
            ->getJson('/api/v1/analytics/mitra-workload')
            ->assertOk()
            ->json('data'))->pluck('mitra_code')->all();

        $this->assertContains($bpsMitra->mitra_code, $codes);
        $this->assertNotContains($dual->mitra_code, $codes);
    }

    public function test_filter_laporan_berdasarkan_institusi(): void
    {
        $admin = User::query()->where('email', 'admin@jagapadi.test')->firstOrFail();
        $dual = $this->buatPenggunaGanda();

        $bpsUser = User::create([
            'name' => 'DUMMY_Petugas BPS',
            'email' => 'dummy.bps.filter.'.uniqid().'@jagapadi.test',
            'password' => 'RahasiaUji123',
            'is_active' => true,
            'must_change_password' => false,
            'institution' => User::INSTITUTION_BPS,
        ]);
        $bpsUser->assignRole('petugas');

        $tphpReport = $this->buatLaporan($dual, Report::STATUS_VERIFIED, '2093-06-15');
        $bpsReport = $this->buatLaporan($bpsUser, Report::STATUS_VERIFIED, '2093-06-15');

        $items = collect($this->actingAs($admin)
            ->getJson('/api/reports?institution=dinas_tphp&year=2093&per_page=100')
            ->assertOk()
            ->json('data'));
        $ids = $items->pluck('id')->all();

        $this->assertContains($tphpReport->id, $ids);
        $this->assertNotContains($bpsReport->id, $ids);
        $this->assertNotEmpty($items);
        foreach ($items as $item) {
            $this->assertSame(User::INSTITUTION_DINAS_TPHP, $item['user']['institution']);
        }
    }

    public function test_petugas_tphp_murni_hanya_mengekspor_laporan_miliknya_sendiri(): void
    {
        $officer = User::create([
            'name' => 'DUMMY_Petugas TPHP Murni',
            'email' => 'dummy.tphp.pure.'.uniqid().'@jagapadi.test',
            'password' => 'RahasiaUji123',
            'is_active' => true,
            'must_change_password' => false,
            'institution' => User::INSTITUTION_DINAS_TPHP,
        ]);
        $officer->assignRole('petugas');
        $other = User::query()->where('email', 'petugas@jagapadi.test')->firstOrFail();

        $ownNumber = 'DUMMY-TPHP-PURE-'.substr(uniqid(), -8);
        $otherNumber = 'DUMMY-BPS-OTHER-'.substr(uniqid(), -8);

        $this->buatLaporan($officer, Report::STATUS_VERIFIED, '2093-06-15', ['report_number' => $ownNumber]);
        $this->buatLaporan($other, Report::STATUS_VERIFIED, '2093-06-15', ['report_number' => $otherNumber]);

        $csv = $this->actingAs($officer)
            ->get('/api/phenomena/export?year=2093&commodity=padi')
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('Nomor Laporan', $csv);
        $this->assertStringContainsString($ownNumber, $csv);
        $this->assertStringNotContainsString($otherNumber, $csv);
    }
}
