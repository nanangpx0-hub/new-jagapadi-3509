<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;

/**
 * Impor akun pengawas KSA dari kolom F ("Pengawas") berkas Excel daftar user.
 * Tiap pengawas ditulis dua baris: nama, lalu email di baris berikutnya.
 * Akun mendapat role petugas + operator. Idempoten: sandi akun yang sudah ada tidak diubah.
 */
final class PengawasImportCommand extends Command
{
    private const ROLES = ['petugas', 'operator'];

    private const PASSWORD_ENV = 'PENGAWAS_INITIAL_PASSWORD';

    protected $signature = 'pengawas:import
        {file? : Berkas Excel (default: data/daftar user/Petugas KSA.xlsx)}
        {--sheet=* : Sheet yang dibaca (default: Jagung dan Padi)}
        {--no-force-change : Jangan wajibkan ganti sandi saat login pertama}
        {--dry-run : Tampilkan rencana tanpa menulis ke database}';

    protected $description = 'Impor akun pengawas KSA (role petugas + operator) dari kolom Pengawas di Excel';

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

        if (Role::query()->whereIn('name', self::ROLES)->where('guard_name', 'web')->count() !== count(self::ROLES)) {
            $this->error("Role 'petugas'/'operator' belum ada. Jalankan RolePermissionSeeder terlebih dahulu.");

            return self::FAILURE;
        }

        // Seluruh sumber harus bersih sebelum ada yang ditulis.
        [$entries, $sourceCount, $problems] = $this->readEntries($file);
        foreach ($problems as $problem) {
            $this->error("  {$problem}");
        }
        if ($problems !== [] || $entries === []) {
            $this->error($entries === [] ? 'Tidak ada pengawas yang terbaca.' : 'Perbaiki berkas sumber; tidak ada yang diimpor.');

            return self::FAILURE;
        }

        // Sandi awal hanya dari environment atau prompt: tidak tersimpan di kode maupun riwayat perintah.
        $password = '';
        if (! $dryRun) {
            $password = (string) (getenv(self::PASSWORD_ENV) ?: '');
            if ($password === '' && $this->input->isInteractive()) {
                $password = (string) $this->secret('Sandi awal pengawas');
            }
            if (mb_strlen($password) < 8) {
                $this->error('Sandi awal minimal 8 karakter. Isi environment '.self::PASSWORD_ENV.' atau jalankan interaktif.');

                return self::FAILURE;
            }
        }

        $counts = ['dibuat' => 0, 'diperbarui' => 0, 'tetap' => 0, 'dilewati' => 0];
        DB::transaction(function () use ($entries, $password, $dryRun, &$counts): void {
            foreach ($entries as $email => $name) {
                $result = $this->importOne($email, $name, $password, $dryRun);
                $counts[$result]++;
            }
        });

        $this->info(sprintf(
            '%sSelesai. Baris sumber: %d | pengawas unik: %d | dibuat: %d | role ditambah: %d | sudah lengkap: %d | dilewati: %d',
            $dryRun ? '[DRY-RUN] ' : '',
            $sourceCount,
            count($entries),
            $counts['dibuat'],
            $counts['diperbarui'],
            $counts['tetap'],
            $counts['dilewati'],
        ));

        return self::SUCCESS;
    }

    /** @return 'dibuat'|'diperbarui'|'tetap'|'dilewati' */
    private function importOne(string $email, string $name, string $password, bool $dryRun): string
    {
        $user = User::withTrashed()->whereRaw('lower(email) = ?', [$email])->first();

        if ($user === null) {
            $this->line("  [BARU]     {$email} - {$name}");
            if (! $dryRun) {
                $user = new User;
                $user->forceFill([
                    'name' => $name,
                    'email' => $email,
                    'password' => $password, // di-hash oleh cast 'hashed' pada model
                    'is_active' => true,
                    'must_change_password' => ! $this->option('no-force-change'),
                ])->save();
                $user->assignRole(self::ROLES);
                $this->audit($user, 'created', 'ditambahkan');
            }

            return 'dibuat';
        }

        // Keputusan admin (hapus/nonaktif) tidak dibatalkan diam-diam oleh impor.
        if ($user->trashed() || ! $user->is_active) {
            $this->warn("  [LEWATI]   {$email} - akun ".($user->trashed() ? 'terhapus' : 'nonaktif').'; aktifkan manual bila perlu.');

            return 'dilewati';
        }

        $missing = array_values(array_diff(self::ROLES, $user->getRoleNames()->all()));
        if ($missing === []) {
            $this->line("  [TETAP]    {$email} - {$name}");

            return 'tetap';
        }

        $this->line("  [TAMBAH]   {$email} - {$name}: +".implode(', +', $missing).' (sandi tidak diubah)');
        if (! $dryRun) {
            $user->assignRole($missing);
            $this->audit($user, 'updated', 'mendapat role '.implode(', ', $missing));
        }

        return 'diperbarui';
    }

    private function audit(User $user, string $event, string $what): void
    {
        activity('users')->performedOn($user)->event($event)
            ->log("Pengguna {$user->name} {$what} lewat impor pengawas KSA.");
    }

    /**
     * @return array{0: array<string, string>, 1: int, 2: list<string>} email => nama, jumlah baris sumber, masalah
     */
    private function readEntries(string $file): array
    {
        $reader = IOFactory::createReaderForFile($file);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($file);

        $entries = [];
        $sourceCount = 0;
        $problems = [];
        /** @var list<string> $sheets */
        $sheets = $this->option('sheet') ?: ['Jagung', 'Padi'];
        foreach ($sheets as $sheetName) {
            $sheet = $spreadsheet->getSheetByName($sheetName);
            if ($sheet === null) {
                $problems[] = "Sheet '{$sheetName}' tidak ditemukan.";

                continue;
            }

            if (strcasecmp(trim((string) $sheet->getCell('F1')->getValue()), 'Pengawas') !== 0) {
                $problems[] = "Sheet '{$sheetName}': kolom F bukan kolom 'Pengawas'.";

                continue;
            }

            $name = null;
            for ($row = 2; $row <= $sheet->getHighestDataRow('F'); $row++) {
                $value = trim((string) preg_replace('/\s+/u', ' ', (string) $sheet->getCell("F{$row}")->getValue()));
                if ($value === '') {
                    continue;
                }

                if (! str_contains($value, '@')) {
                    if ($name !== null) {
                        $problems[] = "{$sheetName}!F{$row}: nama '{$name}' tidak diikuti email.";
                    }
                    $name = $value;

                    continue;
                }

                $email = strtolower($value);
                if ($name === null || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    $problems[] = "{$sheetName}!F{$row}: ".($name === null ? 'email tanpa nama' : 'email tidak valid')." ({$value}).";
                    $name = null;

                    continue;
                }

                $sourceCount++;
                if (isset($entries[$email]) && strcasecmp($entries[$email], $name) !== 0) {
                    $problems[] = "{$sheetName}!F{$row}: {$email} dipakai dua nama ('{$entries[$email]}' dan '{$name}').";
                }
                $entries[$email] ??= $name;
                $name = null;
            }

            if ($name !== null) {
                $problems[] = "{$sheetName}: nama '{$name}' di baris terakhir tidak diikuti email.";
            }
        }

        return [$entries, $sourceCount, $problems];
    }
}
