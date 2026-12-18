<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Akun DUMMY Dinas TPHP: dibuat/dihapus lewat akun:dummy-tphp, dan laporannya
 * tidak bisa divalidasi di produksi agar tidak masuk statistik resmi.
 */
final class DummyTphpCommandTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'TEST_sandi_dummy_1';

    private const PETUGAS = 'dummy.petugas.tphp@jagapadi.test';

    private const VIEWER = 'dummy.viewer.tphp@jagapadi.test';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        putenv('DUMMY_TPHP_PASSWORD='.self::PASSWORD);
        User::withTrashed()->whereIn('email', [self::PETUGAS, self::VIEWER])->forceDelete();
    }

    protected function tearDown(): void
    {
        putenv('DUMMY_TPHP_PASSWORD');
        parent::tearDown();
    }

    public function test_institution_dinas_tphp_pastikan_role_dummy(): void
    {
        $this->artisan('akun:dummy-tphp')->assertSuccessful();
        $petugas = $this->account(self::PETUGAS);
        $viewer = $this->account(self::VIEWER);
        $this->assertSame('dinas_tphp', $petugas->institution);
        $this->assertSame('dinas_tphp', $viewer->institution);
    }

    private function account(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function submitReport(User $author): int
    {
        $author->forceFill(['must_change_password' => false])->save();
        $id = (int) $this->actingAs($author)->postJson('/api/reports', [
            'report_type' => 'weather', 'action' => 'draft', 'district_id' => District::firstOrFail()->id,
            'notes' => 'TEST_ laporan dummy', 'weather_detail' => ['weather_condition' => 'Hujan Lebat'],
        ])->assertStatus(201)->json('data.id');
        $this->actingAs($author)->post("/api/reports/{$id}/photos", [
            'photo' => UploadedFile::fake()->image('bukti.jpg', 640, 480),
        ], ['Accept' => 'application/json'])->assertStatus(201);
        $this->actingAs($author)->postJson("/api/reports/{$id}/submit")->assertStatus(200);

        return $id;
    }

    public function test_membuat_dua_akun_dummy_dengan_satu_role_dan_tanpa_mengubah_sandi_saat_diulang(): void
    {
        $district = District::firstOrFail();
        $this->artisan('akun:dummy-tphp', ['--district' => $district->code])->assertSuccessful();

        $petugas = $this->account(self::PETUGAS);
        $viewer = $this->account(self::VIEWER);
        $this->assertSame(['petugas'], $petugas->getRoleNames()->all());
        $this->assertSame(['viewer'], $viewer->getRoleNames()->all());
        $this->assertSame($district->id, $petugas->assigned_district_id);
        $this->assertNull($viewer->assigned_district_id);
        $this->assertTrue(Hash::check(self::PASSWORD, $petugas->password));
        $this->assertFalse($petugas->must_change_password);
        $this->assertStringStartsWith('DUMMY_', $petugas->name);
        $this->assertSame(User::INSTITUTION_DINAS_TPHP, $petugas->institution);
        $this->assertSame(User::INSTITUTION_DINAS_TPHP, $viewer->institution);

        $petugas->forceFill(['password' => 'SandiSendiri123', 'must_change_password' => false])->save();
        $petugas->assignRole('operator');
        putenv('DUMMY_TPHP_PASSWORD');
        $this->artisan('akun:dummy-tphp')->assertSuccessful();
        $petugas->refresh();
        $this->assertTrue(Hash::check('SandiSendiri123', $petugas->password));
        $this->assertSame(['petugas'], $petugas->getRoleNames()->all());
    }

    public function test_menolak_bila_email_dipakai_akun_bukan_dummy(): void
    {
        $user = new User;
        $user->forceFill(['name' => 'Pegawai Asli', 'email' => self::VIEWER, 'password' => 'SandiAsli123', 'is_active' => true])->save();

        $this->artisan('akun:dummy-tphp')->assertFailed();
        $this->assertSame('Pegawai Asli', $user->fresh()->name);
        $this->assertNull(User::where('email', self::PETUGAS)->first());
    }

    public function test_laporan_akun_dummy_tidak_bisa_divalidasi_di_produksi_tetapi_bisa_ditolak(): void
    {
        $this->artisan('akun:dummy-tphp')->assertSuccessful();
        $petugas = $this->account(self::PETUGAS);
        $operator = User::where('email', 'operator@jagapadi.test')->firstOrFail();
        $first = $this->submitReport($petugas);
        $second = $this->submitReport($petugas);

        $this->app['env'] = 'production';
        $this->actingAs($operator)->postJson("/api/reports/{$first}/verify")->assertStatus(422)
            ->assertJsonPath('errors.report.0', fn (string $m) => str_contains($m, 'akun uji/dummy'));
        $this->assertSame(Report::STATUS_SUBMITTED, Report::findOrFail($first)->status);
        $this->actingAs($operator)->postJson("/api/reports/{$second}/reject", ['reason' => 'Laporan uji'])->assertStatus(200);

        config(['bps.quality.allow_test_account_verification' => true]);
        $this->actingAs($operator)->postJson("/api/reports/{$first}/verify")->assertStatus(200);
    }

    public function test_purge_menghapus_akun_laporan_dan_foto_dummy_saja(): void
    {
        $this->artisan('akun:dummy-tphp')->assertSuccessful();
        $reportId = $this->submitReport($this->account(self::PETUGAS));
        $photo = Report::findOrFail($reportId)->photos()->firstOrFail()->file_path;
        $others = Report::withTrashed()->count() - 1;

        $this->artisan('akun:dummy-tphp', ['--purge' => true, '--dry-run' => true])->assertSuccessful();
        $this->assertNotNull(User::where('email', self::PETUGAS)->first());

        $this->artisan('akun:dummy-tphp', ['--purge' => true])->assertSuccessful();
        $this->assertSame(0, User::withTrashed()->whereIn('email', [self::PETUGAS, self::VIEWER])->count());
        $this->assertNull(Report::withTrashed()->find($reportId));
        $this->assertSame($others, Report::withTrashed()->count());
        Storage::disk('public')->assertMissing($photo);
    }
}
