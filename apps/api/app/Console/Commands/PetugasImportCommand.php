<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\AsksAccountPassword;
use App\Models\Report;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;

/**
 * Impor akun petugas dari berkas Excel "daftar user" KSA (kolom A: Email, B: Nama),
 * lalu samakan sandi seluruh akun ber-peran petugas. Idempoten: aman dijalankan ulang.
 */
final class PetugasImportCommand extends Command
{
    use AsksAccountPassword;

    private const PASSWORD_ENV = 'PETUGAS_SHARED_PASSWORD';

    protected $signature = 'petugas:import
        {file? : Berkas Excel daftar user (default: data/daftar user/Petugas KSA.xlsx)}
        {--dry-run : Tampilkan rencana tanpa menulis ke database}';

    protected $description = 'Impor akun petugas dari daftar user Excel dan samakan sandi semua akun petugas';

    public function handle(): int
    {
        $file = (string) ($this->argument('file')
            ?? dirname(base_path(), 2).DIRECTORY_SEPARATOR.'data'
            .DIRECTORY_SEPARATOR.'daftar user'.DIRECTORY_SEPARATOR.'Petugas KSA.xlsx');
        $dryRun = (bool) $this->option('dry-run');

        if (! is_file($file)) {
            $this->error("Berkas tidak ditemukan: {$file}");

            return self::FAILURE;
        }

        $petugasRole = Role::query()->where('name', 'petugas')->where('guard_name', 'web')->first();
        if ($petugasRole === null) {
            $this->error("Role 'petugas' belum ada. Jalankan RolePermissionSeeder terlebih dahulu.");

            return self::FAILURE;
        }

        $entries = $this->readEntries($file);
        if ($entries === []) {
            $this->warn('Tidak ada baris Email + Nama yang bisa diimpor.');

            return self::SUCCESS;
        }

        $password = $dryRun ? '' : $this->accountPassword(self::PASSWORD_ENV, 'Sandi bersama petugas');
        if ($password === null) {
            return self::FAILURE;
        }

        if ($dryRun) {
            $this->warn('[DRY-RUN] Tidak ada perubahan yang ditulis ke database.');
        }

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $synced = 0;

        DB::transaction(function () use ($entries, $password, $dryRun, $petugasRole, &$created, &$updated, &$skipped, &$synced): void {
            foreach ($entries as $email => $name) {
                $user = User::withTrashed()->where('email', $email)->first();

                if ($user === null) {
                    $this->line("  [BARU]    {$email} - {$name}");
                    $created++;
                    if (! $dryRun) {
                        $user = new User;
                        $user->forceFill([
                            'name' => $name,
                            'email' => $email,
                            'password' => $password,
                            'is_active' => true,
                            'must_change_password' => false,
                            'institution' => User::INSTITUTION_BPS,
                        ])->save();
                        $user->assignRole($petugasRole);
                    }

                    continue;
                }

                // Lewati akun yang sudah ber-institusi non-BPS
                if (($user->institution ?? User::INSTITUTION_BPS) !== User::INSTITUTION_BPS) {
                    $this->warn("  [LEWATI]  {$email} institusi ".($user->institution ?? User::INSTITUTION_BPS).' - tidak diubah.');
                    $skipped++;

                    continue;
                }

                if ($user->trashed() && ! $dryRun) {
                    $user->restore();
                }

                $otherRoles = $user->roles()->where('name', '!=', 'petugas')->pluck('name')->all();
                // Pengawas (petugas + operator) atau dobel role viewer punya sandi sendiri: jangan ditimpa sandi bersama petugas.
                if ($otherRoles !== [] && (! $user->hasRole('petugas') || $user->hasAnyRole(Report::VALIDATOR_ROLES) || $user->hasRole('viewer'))) {
                    $this->warn("  [LEWATI]  {$email} sudah berperan ".implode(', ', $otherRoles).' - tidak diubah.');
                    $skipped++;

                    continue;
                }

                $this->line("  [PERBARUI] {$email} - {$name}");
                $updated++;
                if (! $dryRun) {
                    $user->forceFill([
                        'name' => $name,
                        'password' => $password,
                        'is_active' => true,
                        'must_change_password' => false,
                    ])->save();
                    if (! $user->hasRole('petugas')) {
                        $user->assignRole($petugasRole);
                    }
                }
            }

            // Permintaan pengguna: sandi SEMUA akun petugas disamakan, kecuali yang juga validator (pengawas).
            foreach (User::role('petugas')->where('institution', User::INSTITUTION_BPS)->withoutRole(Report::VALIDATOR_ROLES)->withoutRole('viewer')->get() as $petugas) {
                $synced++;
                if (! $dryRun) {
                    $petugas->forceFill([
                        'password' => $password,
                        'must_change_password' => false,
                    ])->save();
                }
            }
        });

        $this->newLine();
        $this->info(sprintf(
            '%sSelesai. Baru: %d | diperbarui: %d | dilewati: %d | sandi petugas disamakan: %d',
            $dryRun ? '[DRY-RUN] ' : '',
            $created,
            $updated,
            $skipped,
            $synced
        ));

        return self::SUCCESS;
    }

    /**
     * Baca semua sheet; baris dianggap user bila kolom A berisi email dan kolom B berisi nama.
     * Email ganda (mis. petugas yang tercatat di sheet Jagung dan Padi) digabung satu akun.
     *
     * @return array<string, string> email (lowercase) => nama
     */
    private function readEntries(string $file): array
    {
        $reader = IOFactory::createReaderForFile($file);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($file);

        $entries = [];
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            $rows = $sheet->toArray(null, true, false, false);
            foreach ($rows as $index => $row) {
                if ($index === 0) {
                    continue; // header: Email | Nama | ...
                }

                $email = strtolower(trim((string) ($row[0] ?? '')));
                $name = trim((string) preg_replace('/\s+/', ' ', (string) ($row[1] ?? '')));

                if ($email === '' || $name === '') {
                    continue;
                }

                if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    $this->warn("  [ABAIKAN] Email tidak valid: {$email} ({$name})");

                    continue;
                }

                if (isset($entries[$email]) && strcasecmp($entries[$email], $name) !== 0) {
                    $this->warn("  [CATATAN] {$email} muncul dengan nama berbeda: '{$entries[$email]}' vs '{$name}' - memakai yang pertama.");

                    continue;
                }

                $entries[$email] ??= $name;
            }
        }

        return $entries;
    }
}
