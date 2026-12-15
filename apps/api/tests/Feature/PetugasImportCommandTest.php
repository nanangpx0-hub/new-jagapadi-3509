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
}
