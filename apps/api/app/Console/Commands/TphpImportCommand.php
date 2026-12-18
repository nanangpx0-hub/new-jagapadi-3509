<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\AsksAccountPassword;
use App\Models\District;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;

/**
 * Impor akun Dinas TPHP dari berkas Excel/CSV "Pengolah Data" (dua tabel:
 * Wilayah Kerja (Kabupaten) -> role viewer, Wilayah Kerja (Kecamatan) -> role petugas
 * + assigned_district_id). Idempoten: sandi akun yang sudah ada tidak diubah.
 */
final class TphpImportCommand extends Command
{
    use AsksAccountPassword;

    private const ROLES_KABUPATEN = ['viewer'];

    private const ROLES_KECAMATAN = ['petugas'];

    private const PASSWORD_ENV = 'TPHP_INITIAL_PASSWORD';

    protected $signature = 'tphp:import
        {file? : Berkas Excel/CSV (default: data/TPHP/Pengolah Data.xlsx)}
        {--dry-run : Tampilkan rencana tanpa menulis ke database}
        {--no-force-change : Opsi kompatibilitas (wajib ganti sandi sudah dinonaktifkan)}
        {--redact-output : Jangan cetak nama, email, atau nomor HP ke output}';

    protected $description = 'Impor akun Dinas TPHP (viewer kabupaten + petugas kecamatan) dari Excel/CSV';

    public function handle(): int
    {
        $file = (string) ($this->argument('file')
            ?? base_path('../../data/TPHP/Pengolah Data.xlsx'));
        $dryRun = (bool) $this->option('dry-run');
        $redactOutput = (bool) $this->option('redact-output');

        if (! is_file($file)) {
            $this->error("Berkas tidak ditemukan: {$file}");

            return self::FAILURE;
        }

        $requiredRoles = array_values(array_unique(array_merge(self::ROLES_KABUPATEN, self::ROLES_KECAMATAN)));
        if (Role::query()->whereIn('name', $requiredRoles)
            ->where('guard_name', 'web')->count() !== count($requiredRoles)) {
            $this->error("Role 'viewer'/'petugas' belum ada. Jalankan RolePermissionSeeder terlebih dahulu.");

            return self::FAILURE;
        }

        // Seluruh sumber harus bersih sebelum ada yang ditulis.
        [$entries, $sourceCount, $problems] = $this->readEntries($file, $redactOutput);
        foreach ($problems as $problem) {
            $this->error("  {$problem}");
        }
        if ($problems !== [] || $entries === []) {
            $this->error($entries === [] ? 'Tidak ada akun yang terbaca.' : 'Perbaiki berkas sumber; tidak ada yang diimpor.');

            return self::FAILURE;
        }

        $password = $dryRun
            ? ''
            : $this->accountPassword(self::PASSWORD_ENV, 'Kata sandi awal akun Dinas TPHP (minimal 8 karakter)');
        if ($password === null) {
            return self::FAILURE;
        }

        $counts = ['dibuat' => 0, 'diperbarui' => 0, 'tetap' => 0, 'dilewati' => 0];
        DB::transaction(function () use ($entries, $password, $dryRun, $redactOutput, &$counts): void {
            foreach ($entries as $email => $data) {
                $result = $this->importOne(
                    $email,
                    $data['name'],
                    $data['roles'],
                    $data['assigned_district_id'],
                    $data['phone'],
                    $password,
                    $dryRun,
                    $redactOutput,
                );
                $counts[$result]++;
            }
        });

        $this->info(sprintf(
            '%sSelesai. Baris sumber: %d | akun unik: %d | dibuat: %d | role ditambah: %d | sudah lengkap: %d | dilewati: %d',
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

    /**
     * @param  list<string>  $roles
     * @return 'dibuat'|'diperbarui'|'tetap'|'dilewati'
     */
    private function importOne(
        string $email,
        string $name,
        array $roles,
        ?int $assignedDistrictId,
        ?string $phone,
        string $password,
        bool $dryRun,
        bool $redactOutput,
    ): string {
        $user = User::withTrashed()->whereRaw('lower(email) = ?', [$email])->first();

        if ($user === null) {
            $this->line($this->formatOutput('[BARU]', $email, $name, $phone, $redactOutput));
            if (! $dryRun) {
                $fill = [
                    'name' => $name,
                    'email' => $email,
                    'password' => $password, // di-hash oleh cast 'hashed' pada model
                    'phone' => $phone,
                    'is_active' => true,
                    'must_change_password' => false,
                    'institution' => User::INSTITUTION_DINAS_TPHP,
                ];
                if ($assignedDistrictId !== null) {
                    $fill['assigned_district_id'] = $assignedDistrictId;
                }
                $user = new User;
                $user->forceFill($fill)->save();
                $user->assignRole($roles);
                $this->audit($user, 'tphp_imported', 'ditambahkan');
            }

            return 'dibuat';
        }

        // Keputusan admin (hapus/nonaktif) tidak dibatalkan diam-diam oleh impor.
        if ($user->trashed() || ! $user->is_active) {
            $this->warn($this->formatOutput(
                '[LEWATI]',
                $email,
                $name,
                $phone,
                $redactOutput,
                ' - akun '.($user->trashed() ? 'terhapus' : 'nonaktif').'; aktifkan manual bila perlu.',
            ));

            return 'dilewati';
        }

        $missing = array_values(array_diff($roles, $user->getRoleNames()->all()));
        $hasBpsRole = $user->hasAnyRole(User::ROLES_VIEW_ALL_REPORTS);

        $needsPhone = $phone !== null && trim((string) $user->phone) === '';
        $needsDistrict = $assignedDistrictId !== null && $user->assigned_district_id === null;
        $needsInstitution = ! $hasBpsRole && ($user->institution ?? User::INSTITUTION_BPS) !== User::INSTITUTION_DINAS_TPHP;

        if ($missing === [] && ! $needsPhone && ! $needsDistrict && ! $needsInstitution) {
            $this->line($this->formatOutput('[TETAP]', $email, $name, $phone, $redactOutput));

            return 'tetap';
        }

        $details = [];
        if ($missing !== []) {
            $details[] = '+'.implode(', +', $missing).' (sandi tidak diubah)';
        }
        if ($needsPhone) {
            $details[] = 'phone diisi';
        }
        if ($needsDistrict) {
            $details[] = 'district diisi';
        }
        if ($needsInstitution) {
            $details[] = 'institution=dinas_tphp';
        }

        $this->line($this->formatOutput(
            '[TAMBAH]',
            $email,
            $name,
            $phone,
            $redactOutput,
            ': '.implode(', ', $details),
        ));

        if (! $dryRun) {
            if ($missing !== []) {
                $user->assignRole($missing);
            }
            $fill = [];
            if ($needsPhone) {
                $fill['phone'] = $phone;
            }
            if ($needsDistrict) {
                $fill['assigned_district_id'] = $assignedDistrictId;
            }
            if ($needsInstitution) {
                $fill['institution'] = User::INSTITUTION_DINAS_TPHP;
            }
            if ($fill !== []) {
                $user->forceFill($fill)->save();
            }
            $this->audit($user, 'tphp_imported', 'mendapat '.implode(', ', $details));
        }

        return 'diperbarui';
    }

    private function audit(User $user, string $event, string $what): void
    {
        activity('users')->performedOn($user)->event($event)
            ->log("Pengguna {$user->name} {$what} lewat impor TPHP.");
    }

    /**
     * @return array{0: array<string, array{name: string, roles: list<string>, assigned_district_id: int|null, phone: string|null}>, 1: int, 2: list<string>}
     */
    private function readEntries(string $file, bool $redact): array
    {
        $spreadsheet = IOFactory::load($file);

        $entries = [];
        $sourceCount = 0;
        $problems = [];

        foreach ($spreadsheet->getAllSheets() as $sheet) {
            $rows = $sheet->toArray(null, true, false, false);
            if ($rows === []) {
                continue;
            }

            $sheetTitle = strtolower((string) $sheet->getTitle());
            $section = str_contains($sheetTitle, 'wilayah kerja (kabupaten)') || str_contains($sheetTitle, 'wilayah kerja kabupaten')
                ? 'kabupaten'
                : (str_contains($sheetTitle, 'wilayah kerja (kecamatan)') || str_contains($sheetTitle, 'wilayah kerja kecamatan')
                    ? 'kecamatan'
                    : null);

            $headerRow = -1;
            $nameCol = -1;
            $emailCol = -1;
            $phoneCol = -1;
            $wilayahCol = -1;

            foreach ($rows as $rowIndex => $row) {
                $rowNumber = $rowIndex + 1;
                $row = is_array($row) ? $row : [];

                $rowText = trim(implode(' ', array_map(static fn ($cell): string => trim((string) $cell), $row)));
                if ($rowText === '') {
                    continue;
                }

                // Judul tabel/seksi dapat berada di sel mana pun (sering sel merge di kolom pertama).
                $lowerRow = strtolower($rowText);
                if (str_contains($lowerRow, 'wilayah kerja (kabupaten)')) {
                    $section = 'kabupaten';
                    $headerRow = -1;
                    $nameCol = $emailCol = $phoneCol = $wilayahCol = -1;

                    continue;
                }
                if (str_contains($lowerRow, 'wilayah kerja (kecamatan)')) {
                    $section = 'kecamatan';
                    $headerRow = -1;
                    $nameCol = $emailCol = $phoneCol = $wilayahCol = -1;

                    continue;
                }

                if ($section === null) {
                    continue;
                }

                $headerMap = $this->headerColumns($row);
                if ($headerMap !== null) {
                    $headerRow = $rowIndex;
                    $nameCol = $headerMap['name'];
                    $emailCol = $headerMap['email'];
                    $phoneCol = $headerMap['phone'];
                    $wilayahCol = $headerMap['wilayah'];

                    continue;
                }

                if ($headerRow === -1) {
                    continue;
                }

                $name = $nameCol !== -1
                    ? trim((string) preg_replace('/\s+/u', ' ', (string) ($row[$nameCol] ?? '')))
                    : '';
                $email = $emailCol !== -1 ? strtolower(trim((string) ($row[$emailCol] ?? ''))) : '';
                $rawPhone = $phoneCol !== -1 ? trim((string) ($row[$phoneCol] ?? '')) : '';
                $wilayah = $wilayahCol !== -1
                    ? trim((string) preg_replace('/\s+/u', ' ', (string) ($row[$wilayahCol] ?? '')))
                    : '';

                if ($name === '' && $email === '' && $rawPhone === '' && $wilayah === '') {
                    continue;
                }

                if ($name === '') {
                    $problems[] = "Baris {$rowNumber}: nama wajib diisi.";

                    continue;
                }

                if ($email === '') {
                    $problems[] = "Baris {$rowNumber}: email wajib diisi.";

                    continue;
                }

                if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    $problems[] = "Baris {$rowNumber}: email tidak valid"
                        .($redact ? '.' : " ({$email}).");

                    continue;
                }

                $phone = null;
                if ($rawPhone !== '') {
                    $phone = $this->normalizePhone($rawPhone);
                    if ($phone === null) {
                        $problems[] = "Baris {$rowNumber}: nomor HP tidak valid"
                            .($redact ? '; format harus 08xxxxxxxxxx.' : " ({$rawPhone}); format harus 08xxxxxxxxxx.");

                        continue;
                    }
                }

                $roles = $section === 'kabupaten' ? self::ROLES_KABUPATEN : self::ROLES_KECAMATAN;
                $assignedDistrictId = null;
                if ($section === 'kecamatan') {
                    if ($wilayah === '') {
                        $problems[] = "Baris {$rowNumber}: Wilayah Kerja (Kecamatan) wajib diisi untuk role petugas.";

                        continue;
                    }
                    $district = $this->findDistrict($wilayah);
                    if ($district === null) {
                        $problems[] = "Baris {$rowNumber}: Kecamatan '{$wilayah}' tidak ditemukan di kode 3509*.";

                        continue;
                    }
                    $assignedDistrictId = (int) $district->id;
                }

                $sourceCount++;

                if (isset($entries[$email])) {
                    $existing = $entries[$email];
                    if ($existing['assigned_district_id'] !== null
                        && $assignedDistrictId !== null
                        && $existing['assigned_district_id'] !== $assignedDistrictId) {
                        $problems[] = $redact
                            ? "Baris {$rowNumber}: email yang sama muncul di dua kecamatan berbeda."
                            : "Baris {$rowNumber}: {$email} muncul di dua kecamatan berbeda.";

                        continue;
                    }

                    $mergedRoles = array_values(array_unique(array_merge($existing['roles'], $roles)));
                    if (in_array('viewer', $mergedRoles, true) && in_array('petugas', $mergedRoles, true)) {
                        $mergedRoles = ['viewer', 'petugas'];
                    }

                    $entries[$email] = [
                        'name' => $existing['name'],
                        'roles' => $mergedRoles,
                        'assigned_district_id' => $assignedDistrictId ?? $existing['assigned_district_id'],
                        'phone' => $existing['phone'] ?? $phone,
                    ];
                } else {
                    $entries[$email] = [
                        'name' => $name,
                        'roles' => $roles,
                        'assigned_district_id' => $assignedDistrictId,
                        'phone' => $phone,
                    ];
                }
            }
        }

        return [$entries, $sourceCount, $problems];
    }

    /**
     * Kenali baris header tabel. Null bila baris bukan header.
     *
     * @param  array<int, mixed>  $row
     * @return array{name: int, email: int, phone: int, wilayah: int}|null
     */
    private function headerColumns(array $row): ?array
    {
        $nameCol = -1;
        $emailCol = -1;
        $phoneCol = -1;
        $wilayahCol = -1;

        foreach ($row as $colIndex => $cell) {
            $key = strtolower((string) preg_replace('/[^a-z0-9]+/i', '', trim((string) $cell)));
            if ($key === '') {
                continue;
            }

            if (in_array($key, ['nama', 'namalengkap', 'namapetugas', 'namapegawai', 'namaakun'], true)) {
                $nameCol = $colIndex;
            } elseif (in_array($key, ['email', 'surel', 'alamatemail', 'emailaddress'], true)) {
                $emailCol = $colIndex;
            } elseif (in_array($key, ['nohp', 'nomorhp', 'hp', 'notelp', 'nomortelepon', 'telepon', 'nowa', 'whatsapp', 'nohandphone', 'phone', 'kontak'], true)) {
                $phoneCol = $colIndex;
            } elseif (in_array($key, ['wilayahkerja', 'kecamatan', 'wilayah', 'kec', 'kecamatantugas', 'wilayahkerjakecamatan'], true)) {
                $wilayahCol = $colIndex;
            }
        }

        if ($nameCol !== -1 && $emailCol !== -1) {
            return [
                'name' => $nameCol,
                'email' => $emailCol,
                'phone' => $phoneCol,
                'wilayah' => $wilayahCol,
            ];
        }

        return null;
    }

    private function findDistrict(string $wilayah): ?District
    {
        $stripped = trim((string) preg_replace('/^\s*Kec(?:amatan)?\.?\s*/i', '', $wilayah));
        $normTarget = (string) preg_replace('/[^a-z0-9]+/', '', mb_strtolower($stripped));
        if ($normTarget === '') {
            return null;
        }

        $districts = District::query()->where('code', 'like', '3509%')->get();
        foreach ($districts as $district) {
            $normName = (string) preg_replace('/[^a-z0-9]+/', '', mb_strtolower((string) $district->name));
            if ($normName === $normTarget) {
                return $district;
            }
        }

        return null;
    }

    private function normalizePhone(string $phone): ?string
    {
        $digits = (string) preg_replace('/\D+/', '', $phone);
        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '62')) {
            $digits = ltrim(substr($digits, 2), '0');
            $digits = '0'.$digits;
        } elseif (str_starts_with($digits, '8')) {
            $digits = '0'.$digits;
        } elseif (! str_starts_with($digits, '0')) {
            return null;
        }

        return preg_match('/^08\d{7,13}$/', $digits) === 1 ? $digits : null;
    }

    private function formatOutput(
        string $prefix,
        string $email,
        string $name,
        ?string $phone,
        bool $redact,
        string $suffix = '',
    ): string {
        if ($redact) {
            return "  {$prefix} [REDACTED]{$suffix}";
        }

        $parts = [$prefix, $email, $name];
        if ($phone !== null && $phone !== '') {
            $parts[] = $phone;
        }

        return '  '.implode(' - ', $parts).$suffix;
    }
}
