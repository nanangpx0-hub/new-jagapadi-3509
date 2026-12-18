<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\AsksAccountPassword;
use App\Models\District;
use App\Models\Report;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Akun DUMMY Dinas TPHP: petugas pelapor (role petugas) dan pegawai kabupaten (role viewer).
 * Email ber-domain .test, sehingga laporannya tidak bisa divalidasi di produksi
 * (ReportService::assertNotTestAccountReport) dan tidak masuk statistik resmi.
 * Idempoten: akun yang sudah ada tidak diubah sandinya kecuali dengan --reset-password.
 */
final class DummyTphpCommand extends Command
{
    use AsksAccountPassword;

    public const PREFIX = 'DUMMY_';

    /** @var array<string, array{name: string, role: string}> email => akun */
    public const ACCOUNTS = [
        'dummy.petugas.tphp@jagapadi.test' => ['name' => 'DUMMY_Petugas Dinas TPHP', 'role' => 'petugas'],
        'dummy.viewer.tphp@jagapadi.test' => ['name' => 'DUMMY_Viewer Dinas TPHP', 'role' => 'viewer'],
    ];

    private const PASSWORD_ENV = 'DUMMY_TPHP_PASSWORD';

    protected $signature = 'akun:dummy-tphp
        {--district= : Kecamatan tugas petugas dummy (kode atau nama)}
        {--reset-password : Atur ulang sandi akun dummy yang sudah ada}
        {--no-force-change : Opsi kompatibilitas (wajib ganti sandi sudah dinonaktifkan)}
        {--purge : Hapus akun dummy beserta laporan, foto, dan tokennya}
        {--dry-run : Tampilkan rencana tanpa menulis ke database}
        {--force : Jalankan di produksi tanpa konfirmasi}';

    protected $description = 'Buat atau hapus akun DUMMY Dinas TPHP (petugas pelapor dan viewer kabupaten)';

    public function handle(): int
    {
        if (app()->environment('production') && ! $this->option('force') && ! $this->option('dry-run')
            && ! $this->confirm('Lingkungan PRODUKSI. Lanjutkan mengubah akun dummy Dinas TPHP?')) {
            $this->warn('Dibatalkan.');

            return self::FAILURE;
        }

        return $this->option('purge') ? $this->purge() : $this->createAccounts();
    }

    private function createAccounts(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $districtId = null;
        if (($district = $this->option('district')) !== null) {
            $found = District::query()->where('code', $district)->orWhereRaw('lower(name) = ?', [strtolower((string) $district)])->first();
            if ($found === null) {
                $this->error("Kecamatan tidak ditemukan: {$district}");

                return self::FAILURE;
            }
            $districtId = $found->id;
        }

        $users = [];
        foreach (self::ACCOUNTS as $email => $account) {
            $user = User::withTrashed()->whereRaw('lower(email) = ?', [$email])->first();
            if ($user !== null && ! str_starts_with((string) $user->name, self::PREFIX)) {
                $this->error("{$email} sudah dipakai akun bukan dummy ({$user->name}); tidak ada yang diubah.");

                return self::FAILURE;
            }
            $users[$email] = $user;
        }

        $needPassword = ! $dryRun && ($this->option('reset-password') || in_array(null, $users, true));
        $password = $needPassword ? $this->accountPassword(self::PASSWORD_ENV, 'Sandi akun dummy') : '';
        if ($password === null) {
            return self::FAILURE;
        }

        DB::transaction(function () use ($users, $password, $districtId, $dryRun): void {
            foreach (self::ACCOUNTS as $email => $account) {
                $user = $users[$email];
                $status = $user === null ? 'BARU' : ($user->trashed() || ! $user->is_active ? 'AKTIFKAN' : 'ADA');
                $this->line(sprintf('  [%-8s] %s - %s (%s)', $status, $email, $account['name'], $account['role']));
                if ($dryRun) {
                    continue;
                }

                $user ??= new User;
                if ($user->trashed()) {
                    $user->restore();
                }
                $fill = ['name' => $account['name'], 'email' => $email, 'is_active' => true, 'institution' => User::INSTITUTION_DINAS_TPHP];
                if ($account['role'] === 'petugas' && $districtId !== null) {
                    $fill['assigned_district_id'] = $districtId;
                }
                if (! $user->exists || $this->option('reset-password')) {
                    $fill['password'] = $password; // di-hash oleh cast 'hashed' pada model
                    $fill['must_change_password'] = false;
                }
                $isNew = ! $user->exists;
                $user->forceFill($fill)->save();
                // Hanya satu role; role lain (mis. operator) tidak boleh menempel pada akun dummy.
                $user->syncRoles([$account['role']]);
                if (isset($fill['password']) && ! $isNew) {
                    $user->tokens()->delete();
                }

                activity('users')->performedOn($user)->event($isNew ? 'created' : 'updated')
                    ->log("Akun dummy {$user->name} ".($isNew ? 'dibuat' : 'diperbarui').' lewat akun:dummy-tphp.');
            }
        });

        $this->info(($dryRun ? '[DRY-RUN] ' : '').'Selesai. Laporan akun dummy tidak dapat divalidasi di produksi.');

        return self::SUCCESS;
    }

    private function purge(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $users = User::withTrashed()->whereIn('email', array_keys(self::ACCOUNTS))
            ->where('name', 'like', self::PREFIX.'%')->get();
        $reports = Report::withTrashed()->with('photos')->whereIn('user_id', $users->pluck('id'))->get();
        $this->line("  Akun: {$users->count()} | laporan: {$reports->count()}");
        if ($dryRun || $users->isEmpty()) {
            $this->info(($dryRun ? '[DRY-RUN] ' : '').'Tidak ada yang dihapus.');

            return self::SUCCESS;
        }

        $files = $reports->flatMap(fn (Report $r) => $r->photos->pluck('file_path'))->all();
        DB::transaction(function () use ($users, $reports): void {
            // Detail, foto, riwayat status, dan notifikasi ikut terhapus lewat cascade.
            $reports->each(fn (Report $r) => $r->forceDelete());
            foreach ($users as $user) {
                $user->tokens()->delete();
                $user->syncRoles([]);
                activity('users')->performedOn($user)->event('deleted')
                    ->log("Akun dummy {$user->name} dihapus permanen lewat akun:dummy-tphp --purge.");
                $user->forceDelete();
            }
        });
        Storage::disk('public')->delete($files);

        $this->info("Dihapus: {$users->count()} akun, {$reports->count()} laporan, ".count($files).' foto.');

        return self::SUCCESS;
    }
}
