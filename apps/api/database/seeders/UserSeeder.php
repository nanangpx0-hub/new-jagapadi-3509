<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        // Sandi 'password' HANYA untuk lingkungan local/testing (CI & dev).
        // Lingkungan lain (production/staging): pakai SEED_DEFAULT_PASSWORD bila diset,
        // atau sandi acak yang dicetak sekali ke konsol. Akun baru di lingkungan non-dev
        // selalu wajib mengganti sandi saat login pertama.
        $isDevEnv = app()->environment(['local', 'testing']);
        $plainPassword = (string) env('SEED_DEFAULT_PASSWORD', '');
        if ($plainPassword === '') {
            $plainPassword = $isDevEnv ? 'password' : Str::password(16, symbols: false);
            if (! $isDevEnv) {
                $this->command?->warn("Sandi awal akun seed (catat sekarang, tidak ditampilkan lagi): {$plainPassword}");
            }
        }
        $defaultPassword = Hash::make($plainPassword);
        $mustChange = ! $isDevEnv;

        $users = [
            [
                'name' => 'Super Administrator BPS 3509',
                'email' => 'superadmin@jagapadi.test',
                'phone' => '081234567800',
                'nip' => '198001012005011000',
                'role' => 'superadmin',
            ],
            [
                'name' => 'Administrator Jember',
                'email' => 'admin@jagapadi.test',
                'phone' => '081234567890',
                'nip' => '198501012010011001',
                'role' => 'admin',
            ],
            [
                'name' => 'Operator Data Pertanian',
                'email' => 'operator@jagapadi.test',
                'phone' => '081234567891',
                'nip' => '198702022012021002',
                'role' => 'operator',
            ],
            [
                'name' => 'Statistisi Ahli Pertama',
                'email' => 'statistisi@jagapadi.test',
                'phone' => '081234567892',
                'nip' => '199003032014031003',
                'role' => 'statistisi',
            ],
            [
                'name' => 'Petugas Lapangan (POPT)',
                'email' => 'petugas@jagapadi.test',
                'phone' => '081234567893',
                'nip' => '199204042016041004',
                'mitra_code' => 'MITRA-3509-001',
                'role' => 'petugas',
            ],
            [
                'name' => 'Pimpinan Dinas / Eksekutif',
                'email' => 'viewer@jagapadi.test',
                'phone' => '081234567894',
                'nip' => '197505051998031005',
                'role' => 'viewer',
            ],
        ];

        foreach ($users as $data) {
            $role = $data['role'];
            unset($data['role']);

            // Akun yang sudah ada: perbarui profil saja tanpa menimpa kata sandi
            // maupun status wajib ganti sandi.
            $user = User::where('email', $data['email'])->first();
            if ($user) {
                $user->update($data);
            } else {
                $user = new User;
                $user->forceFill(array_merge($data, [
                    'password' => $defaultPassword,
                    'is_active' => true,
                    'must_change_password' => $mustChange,
                ]))->save();
            }

            $user->syncRoles([$role]);
        }
    }
}
