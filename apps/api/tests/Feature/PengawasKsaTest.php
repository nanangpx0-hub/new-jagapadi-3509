<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\District;
use App\Models\Opt;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Pengawas KSA memegang role petugas + operator: membuat laporan sendiri dan
 * memvalidasi laporan orang lain, tetapi tidak laporannya sendiri.
 */
final class PengawasKsaTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'TEST_sandi_awal_1';

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        putenv('PENGAWAS_INITIAL_PASSWORD='.self::PASSWORD);
    }

    protected function tearDown(): void
    {
        putenv('PENGAWAS_INITIAL_PASSWORD');
        array_map('unlink', $this->files);
        parent::tearDown();
    }

    /** @param array<string, list<string|null>> $columns isi kolom F per sheet, tanpa header */
    private function excel(array $columns): string
    {
        $book = new Spreadsheet;
        $book->removeSheetByIndex(0);
        foreach ($columns as $title => $values) {
            $sheet = $book->createSheet()->setTitle($title);
            $sheet->setCellValue('F1', 'Pengawas');
            foreach ($values as $i => $value) {
                $sheet->setCellValue('F'.($i + 2), $value);
            }
        }
        $file = sys_get_temp_dir().DIRECTORY_SEPARATOR.'TEST_pengawas_'.uniqid().'.xlsx';
        (new Xlsx($book))->save($file);

        return $this->files[] = $file;
    }

    /** @param list<string> $roles */
    private function makeUser(string $key, array $roles): User
    {
        $user = new User;
        $user->forceFill([
            'name' => "TEST_{$key}", 'email' => "test_{$key}@example.com", 'password' => 'SandiLama123',
            'is_active' => true, 'must_change_password' => false,
        ])->save();
        $user->assignRole($roles);

        return $user;
    }

    private function submitReport(User $author): int
    {
        $response = $this->actingAs($author)->post('/api/reports', [
            'report_type' => 'pest',
            'action' => 'submit',
            'district_id' => District::firstOrFail()->id,
            'pest_detail' => ['opt_id' => Opt::firstOrFail()->id, 'intensity_level' => 'Sedang', 'affected_area_ha' => 1.0],
            'photos' => [UploadedFile::fake()->image('TEST_bukti.jpg', 640, 480)],
        ], ['Accept' => 'application/json'])->assertStatus(201);

        return (int) $response->json('data.id');
    }

    /** @return list<int> */
    private function ids(string $url, User $actor): array
    {
        return collect($this->actingAs($actor)->getJson($url)->assertOk()->json('data'))
            ->pluck('id')->map(static fn ($id): int => (int) $id)->all();
    }

    public function test_impor_membuat_akun_dua_role_dan_idempoten(): void
    {
        $file = $this->excel([
            'Jagung' => ['TEST Pengawas A', 'TEST_A@example.com', 'TEST Pengawas A', 'test_a@example.com'],
            'Padi' => ['TEST Pengawas A', 'test_a@example.com', 'TEST Pengawas B', 'test_b@example.com'],
        ]);

        $this->artisan('pengawas:import', ['file' => $file, '--dry-run' => true])->assertSuccessful();
        $this->assertFalse(User::where('email', 'test_a@example.com')->exists(), 'Dry-run tidak boleh menulis.');

        $this->artisan('pengawas:import', ['file' => $file])
            ->expectsOutputToContain('Baris sumber: 4 | pengawas unik: 2 | dibuat: 2')->assertSuccessful();

        $user = User::where('email', 'test_a@example.com')->sole();
        $this->assertEqualsCanonicalizing(['petugas', 'operator'], $user->getRoleNames()->all());
        $this->assertTrue($user->is_active);
        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));

        // Pengguna mengganti sandi, lalu impor dijalankan lagi: sandi baru tidak tertimpa.
        $user->forceFill(['password' => 'SandiPribadi99', 'must_change_password' => false])->save();
        $this->artisan('pengawas:import', ['file' => $file])
            ->expectsOutputToContain('dibuat: 0 | role ditambah: 0 | sudah lengkap: 2')->assertSuccessful();
        $user->refresh();
        $this->assertTrue(Hash::check('SandiPribadi99', $user->password));
        $this->assertFalse($user->must_change_password);
    }

    public function test_akun_lama_hanya_ditambah_role_dan_akun_nonaktif_dilewati(): void
    {
        $lama = $this->makeUser('lama', ['petugas']);
        $nonaktif = $this->makeUser('nonaktif', ['petugas']);
        $nonaktif->forceFill(['is_active' => false])->save();
        $file = $this->excel([
            'Jagung' => ['TEST Lama', $lama->email],
            'Padi' => ['TEST Nonaktif', $nonaktif->email],
        ]);

        $this->artisan('pengawas:import', ['file' => $file])
            ->expectsOutputToContain('role ditambah: 1 | sudah lengkap: 0 | dilewati: 1')->assertSuccessful();

        $lama = User::findOrFail($lama->id);
        $this->assertTrue($lama->hasAllRoles(['petugas', 'operator']));
        $this->assertTrue(Hash::check('SandiLama123', $lama->password));
        $this->assertFalse(User::findOrFail($nonaktif->id)->hasRole('operator'));
    }

    public function test_sumber_bermasalah_menggagalkan_seluruh_impor(): void
    {
        $file = $this->excel([
            'Jagung' => ['TEST Pengawas A', 'test_a@example.com'],
            'Padi' => ['TEST Tanpa Email', 'TEST Pengawas B', 'bukan@email'],
        ]);

        $this->artisan('pengawas:import', ['file' => $file])->assertFailed();
        $this->assertFalse(User::where('email', 'test_a@example.com')->exists());
    }

    public function test_impor_petugas_tidak_menimpa_sandi_pengawas(): void
    {
        $pengawas = $this->makeUser('pengawas', ['petugas', 'operator']);
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray([['Email', 'Nama'], [$pengawas->email, 'TEST Pengawas']]);
        $file = $this->files[] = sys_get_temp_dir().DIRECTORY_SEPARATOR.'TEST_petugas_'.uniqid().'.xlsx';
        (new Xlsx($book))->save($file);

        $this->artisan('petugas:import', ['file' => $file])
            ->expectsQuestion('Sandi bersama petugas', 'SandiBersama1')->assertSuccessful();

        $this->assertTrue(Hash::check('SandiLama123', User::findOrFail($pengawas->id)->password));
    }

    public function test_pengawas_membuat_laporan_dan_memvalidasi_laporan_orang_lain(): void
    {
        $pengawas = $this->makeUser('pengawas', ['petugas', 'operator']);
        $petugas = $this->makeUser('petugas', ['petugas']);

        $milikPetugas = $this->submitReport($petugas);
        $milikPengawas = $this->submitReport($pengawas);

        // Pengawas melihat semua laporan; mine=1 hanya miliknya. Petugas murni tetap terbatas.
        $semua = $this->ids('/api/reports?status=Submitted&per_page=100', $pengawas);
        $this->assertContains($milikPetugas, $semua);
        $this->assertContains($milikPengawas, $semua);
        $this->assertSame([$milikPengawas], $this->ids('/api/reports?mine=1', $pengawas));
        $this->assertSame(1, $this->actingAs($pengawas)->getJson('/api/reports/metrics?mine=1')->json('data.total'));
        $this->assertSame([$milikPetugas], $this->ids('/api/reports', $petugas));
        $this->actingAs($petugas)->getJson("/api/reports/{$milikPengawas}")->assertForbidden();

        $this->actingAs($pengawas)->getJson("/api/reports/{$milikPetugas}")->assertOk();
        $this->actingAs($pengawas)->postJson("/api/reports/{$milikPetugas}/verify")->assertOk();
        $this->assertSame(Report::STATUS_VERIFIED, Report::findOrFail($milikPetugas)->status);

        $ditolak = $this->submitReport($petugas);
        $this->actingAs($pengawas)->postJson("/api/reports/{$ditolak}/reject", ['reason' => 'TEST foto kurang jelas'])->assertOk();
        $this->assertSame(Report::STATUS_REJECTED, Report::findOrFail($ditolak)->status);
        // Validator tidak boleh mengubah isi laporan petugas.
        $this->actingAs($pengawas)->putJson("/api/reports/{$ditolak}", ['notes' => 'TEST'])->assertForbidden();
    }

    public function test_pengawas_tidak_dapat_memvalidasi_laporan_sendiri(): void
    {
        $pengawas = $this->makeUser('pengawas', ['petugas', 'operator']);
        $lain = $this->makeUser('pengawas_lain', ['petugas', 'operator']);
        $id = $this->submitReport($pengawas);

        $this->actingAs($pengawas)->postJson("/api/reports/{$id}/verify")->assertStatus(422);
        $this->actingAs($pengawas)->postJson("/api/reports/{$id}/reject", ['reason' => 'TEST alasan'])->assertStatus(422);
        $this->assertSame(Report::STATUS_SUBMITTED, Report::findOrFail($id)->status);

        $notified = AppNotification::where('report_id', $id)->where('type', 'report_submitted')->pluck('user_id');
        $this->assertFalse($notified->contains($pengawas->id), 'Pengirim tidak diminta memvalidasi laporannya sendiri.');
        $this->assertTrue($notified->contains($lain->id));

        $this->actingAs($lain)->postJson("/api/reports/{$id}/verify")->assertOk();
    }
}
