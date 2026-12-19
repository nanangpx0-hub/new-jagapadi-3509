<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Perintah petugas:import membaca daftar user Excel (kolom Email & Nama),
 * membuat akun ber-role petugas, dan menyamakan sandi semua akun petugas.
 */
final class PetugasImportCommandTest extends TestCase
{
    use DatabaseTransactions;

    public function test_import_membuat_akun_petugas_dan_menyamakan_sandi(): void
    {
        $file = sys_get_temp_dir().DIRECTORY_SEPARATOR.'test_petugas_import_'.uniqid().'.xlsx';

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['Email', 'Nama', 'Kabupaten'],
            ['test_petugas.a@example.com', 'Petugas A', 'JEMBER'],
            [null, null, 'baris info pengawas'],          // tanpa email/nama -> diabaikan
            ['test_petugas.b@example.com', 'Petugas B', 'JEMBER'],
            ['test_petugas.a@example.com', 'Petugas A', 'JEMBER'], // duplikat -> satu akun
        ]);
        (new Xlsx($spreadsheet))->save($file);

        try {
            // Tanpa sandi: ditolak, tidak ada sandi bawaan dan tidak ada akun yang dibuat.
            $this->artisan('petugas:import', ['file' => $file, '--no-interaction' => true])->assertFailed();
            $this->assertFalse(User::where('email', 'test_petugas.a@example.com')->exists());

            // Dijalankan dua kali untuk membuktikan idempoten (tidak menggandakan akun):
            // sekali lewat prompt, sekali lewat environment.
            $this->artisan('petugas:import', ['file' => $file])
                ->expectsQuestion('Sandi bersama petugas', 'Rahasia123')->assertSuccessful();
            putenv('PETUGAS_SHARED_PASSWORD=Rahasia123');
            $this->artisan('petugas:import', ['file' => $file])->assertSuccessful();
        } finally {
            putenv('PETUGAS_SHARED_PASSWORD');
            @unlink($file);
        }

        foreach (['test_petugas.a@example.com', 'test_petugas.b@example.com'] as $email) {
            $users = User::where('email', $email)->get();
            $this->assertCount(1, $users, "Akun {$email} harus tunggal.");
            $user = $users->first();
            $this->assertTrue($user->hasRole('petugas'));
            $this->assertTrue($user->is_active);
            $this->assertFalse($user->must_change_password);
            $this->assertTrue(Hash::check('Rahasia123', $user->password));
        }

        // Akun petugas lama ikut disamakan sandinya.
        $lama = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $this->assertTrue(Hash::check('Rahasia123', $lama->password));
    }

    public function test_petugas_dinas_tphp_tidak_berubah_sandi_dan_kewajibannya_saat_petugas_import_dijalankan(): void
    {
        // Buat akun dinas_tphp dengan role petugas
        $tphpUser = User::create([
            'name' => 'Petugas TPHP',
            'email' => 'petugas.tphp@jagapadi.test',
            'password' => bcrypt('SandiTPHP123'),
            'is_active' => true,
            'must_change_password' => false,
            'institution' => User::INSTITUTION_DINAS_TPHP,
        ]);
        $tphpUser->assignRole('petugas');

        // Buat file Excel untuk petugas:import
        $file = sys_get_temp_dir().DIRECTORY_SEPARATOR.'test_petugas_import_'.uniqid().'.xlsx';
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['Email', 'Nama', 'Kabupaten'],
            ['petugas.tphp@jagapadi.test', 'Petugas TPHP', 'JEMBER'],
            ['petugas.baru@example.com', 'Petugas Baru', 'JEMBER'],
        ]);
        (new Xlsx($spreadsheet))->save($file);

        try {
            putenv('PETUGAS_SHARED_PASSWORD=Rahasia123');
            $this->artisan('petugas:import', ['file' => $file])->assertSuccessful();
        } finally {
            putenv('PETUGAS_SHARED_PASSWORD');
            @unlink($file);
        }

        $tphpUser->refresh();
        $this->assertTrue(Hash::check('SandiTPHP123', $tphpUser->password), 'Sandi akun dinas_tphp tidak boleh diubah oleh petugas:import');
        $this->assertFalse($tphpUser->must_change_password, 'must_change_password akun dinas_tphp tidak boleh diubah');
        $this->assertSame(User::INSTITUTION_DINAS_TPHP, $tphpUser->institution);

        // Akun baru tetap dibuat dengan sandi bersama
        $baru = User::where('email', 'petugas.baru@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('Rahasia123', $baru->password));
        $this->assertFalse($baru->must_change_password);
    }

    public function test_petugas_dinas_tphp_tidak_berubah_sandi_ketika_email_ada_di_file_ksa(): void
    {
        // Simulasi: akun dinas_tphp sudah ada dari pengawas:import/ksa sebelumnya
        $tphpUser = User::create([
            'name' => 'Petugas TPHP dari KSA',
            'email' => 'petugas.tphp@jagapadi.test',
            'password' => bcrypt('SandiLama123'),
            'is_active' => true,
            'must_change_password' => false,
            'institution' => User::INSTITUTION_DINAS_TPHP,
        ]);
        $tphpUser->assignRole('petugas');

        // Buat file Excel untuk petugas:import dengan email yang sudah ada
        $file = sys_get_temp_dir().DIRECTORY_SEPARATOR.'test_petugas_import_'.uniqid().'.xlsx';
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['Email', 'Nama', 'Kabupaten'],
            ['petugas.tphp@jagapadi.test', 'Petugas TPHP', 'JEMBER'],
        ]);
        (new Xlsx($spreadsheet))->save($file);

        try {
            putenv('PETUGAS_SHARED_PASSWORD=Rahasia123');
            $this->artisan('petugas:import', ['file' => $file])->assertSuccessful();
        } finally {
            putenv('PETUGAS_SHARED_PASSWORD');
            @unlink($file);
        }

        // Sandi dan kewajibannya harus tetap unchanged
        $tphpUser->refresh();
        $this->assertTrue(Hash::check('SandiLama123', $tphpUser->password), 'Sandi akun dinas_tphp tidak boleh diubah meskipun email ada di file petugas:import');
        $this->assertFalse($tphpUser->must_change_password, 'must_change_password akun dinas_tphp tidak boleh diubah');
        $this->assertSame(User::INSTITUTION_DINAS_TPHP, $tphpUser->institution);
        $this->assertTrue($tphpUser->hasRole('petugas'), 'role petugas harus tetap ada');
    }

    public function test_petugas_bps_dobel_role_viewer_tidak_berubah_sandi_saat_petugas_import(): void
    {
        $dualBps = User::create([
            'name' => 'DUMMY_Petugas Viewer BPS',
            'email' => 'dummy.bps.dual.'.uniqid().'@jagapadi.test',
            'password' => bcrypt('SandiDualBPS123'),
            'is_active' => true,
            'must_change_password' => true,
            'institution' => User::INSTITUTION_BPS,
        ]);
        $dualBps->syncRoles(['petugas', 'viewer']);

        $file = sys_get_temp_dir().DIRECTORY_SEPARATOR.'test_petugas_import_'.uniqid().'.xlsx';
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['Email', 'Nama', 'Kabupaten'],
            [$dualBps->email, 'DUMMY_Petugas Viewer BPS', 'JEMBER'],
        ]);
        (new Xlsx($spreadsheet))->save($file);

        try {
            putenv('PETUGAS_SHARED_PASSWORD=Rahasia123');
            $this->artisan('petugas:import', ['file' => $file])->assertSuccessful();
        } finally {
            putenv('PETUGAS_SHARED_PASSWORD');
            @unlink($file);
        }

        $dualBps->refresh();
        $this->assertTrue(Hash::check('SandiDualBPS123', $dualBps->password));
        $this->assertTrue($dualBps->must_change_password);
        $this->assertTrue($dualBps->hasAllRoles(['petugas', 'viewer']));
    }
}
