<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\District;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Sls;
use App\Models\SlsCrosswalk;
use App\Models\Village;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

/**
 * Impor Master File Desa (MFD) BPS dari berkas Excel (.xlsx):
 * Provinsi, Kabupaten/Kota, Kecamatan (3509), Desa (3509), dan SLS (3509).
 *
 * Pemakaian:
 *   php artisan bps:import-mfd --dry-run
 *   php artisan bps:import-mfd --dir=../../data/MFD --mfd-period=2026_1 --sls-period=2026-S1
 */
final class BpsImportMfd extends Command
{
    protected $signature = 'bps:import-mfd
        {--dir= : Direktori berkas MFD (default: base_path(\'../../data/MFD\'))}
        {--mfd-period=2026_1 : Kode periode MFD}
        {--sls-period= : Periode SLS target (default: Sls::activePeriod() ?? \'2026-S1\')}
        {--dry-run : Simulasi tanpa menulis ke database}';

    protected $description = 'Impor Master File Desa (MFD) BPS (Provinsi, Kabupaten, Kecamatan, Desa, dan SLS 3509).';

    private const REGENCY_PREFIX = '3509';

    private const CHUNK = 500;

    public function handle(): int
    {
        $dirOption = $this->option('dir');
        $dir = is_string($dirOption) && trim($dirOption) !== ''
            ? trim($dirOption)
            : base_path('../../data/MFD');

        if (! is_dir($dir)) {
            $this->error('Direktori MFD tidak ditemukan: '.$dir);

            return self::FAILURE;
        }

        $mfdPeriodOption = $this->option('mfd-period');
        $mfdPeriod = is_string($mfdPeriodOption) && trim($mfdPeriodOption) !== ''
            ? trim($mfdPeriodOption)
            : '2026_1';

        $slsPeriodOption = $this->option('sls-period');
        $slsPeriod = is_string($slsPeriodOption) && trim($slsPeriodOption) !== ''
            ? trim($slsPeriodOption)
            : (Sls::activePeriod() ?? '2026-S1');

        $dryRun = (bool) $this->option('dry-run');

        $files = [
            'provinces' => $this->findExcelFile($dir, 'masterprovinsi'),
            'regencies' => $this->findExcelFile($dir, 'masterkabupaten'),
            'districts' => $this->findExcelFile($dir, 'masterkecamatan'),
            'villages' => $this->findExcelFile($dir, 'masterdesa'),
            'sls' => $this->findExcelFile($dir, 'mastersls'),
        ];

        $stats = [
            'provinces' => ['inserted' => 0, 'updated' => 0],
            'regencies' => ['inserted' => 0, 'updated' => 0],
            'districts' => ['inserted' => 0, 'updated' => 0],
            'villages' => ['inserted' => 0, 'updated' => 0, 'skipped' => 0],
            'sls' => ['inserted' => 0, 'updated' => 0, 'retired' => 0, 'skipped' => 0, 'duplicates' => 0],
        ];

        DB::beginTransaction();
        try {
            if ($files['provinces'] !== null) {
                $stats['provinces'] = $this->importProvinces($files['provinces'], $mfdPeriod);
            } else {
                $this->warn('Berkas *MasterProvinsi*.xlsx tidak ditemukan di: '.$dir);
            }

            if ($files['regencies'] !== null) {
                $stats['regencies'] = $this->importRegencies($files['regencies'], $mfdPeriod);
            } else {
                $this->warn('Berkas *MasterKabupaten*.xlsx tidak ditemukan di: '.$dir);
            }

            if ($files['districts'] !== null) {
                $stats['districts'] = $this->importDistricts($files['districts'], $mfdPeriod);
            } else {
                $this->warn('Berkas *MasterKecamatan*.xlsx tidak ditemukan di: '.$dir);
            }

            if ($files['villages'] !== null) {
                $stats['villages'] = $this->importVillages($files['villages'], $mfdPeriod);
            } else {
                $this->warn('Berkas *MasterDesa*.xlsx tidak ditemukan di: '.$dir);
            }

            if ($files['sls'] !== null) {
                $stats['sls'] = $this->importSls($files['sls'], $mfdPeriod, $slsPeriod);
            } else {
                $this->warn('Berkas *MasterSLS*.xlsx tidak ditemukan di: '.$dir);
            }

            if ($dryRun) {
                DB::rollBack();
            } else {
                DB::commit();
            }
        } catch (Throwable $e) {
            DB::rollBack();
            $this->error('Impor MFD dibatalkan: '.$e->getMessage());

            return self::FAILURE;
        }

        $prefix = $dryRun ? '[DRY-RUN] ' : '';
        $this->info(sprintf('%sImpor MFD periode %s (SLS target: %s) selesai:', $prefix, $mfdPeriod, $slsPeriod));
        $this->line(sprintf(
            '  Provinces : %d ditambah, %d diperbarui',
            $stats['provinces']['inserted'],
            $stats['provinces']['updated'],
        ));
        $this->line(sprintf(
            '  Regencies : %d ditambah, %d diperbarui',
            $stats['regencies']['inserted'],
            $stats['regencies']['updated'],
        ));
        $this->line(sprintf(
            '  Districts : %d ditambah, %d diperbarui',
            $stats['districts']['inserted'],
            $stats['districts']['updated'],
        ));
        $this->line(sprintf(
            '  Villages  : %d ditambah, %d diperbarui%s',
            $stats['villages']['inserted'],
            $stats['villages']['updated'],
            $stats['villages']['skipped'] > 0 ? ", {$stats['villages']['skipped']} dilewati" : '',
        ));
        $this->line(sprintf(
            '  SLS       : %d ditambah, %d diperbarui, %d dipensiunkan%s%s',
            $stats['sls']['inserted'],
            $stats['sls']['updated'],
            $stats['sls']['retired'],
            $stats['sls']['skipped'] > 0 ? ", {$stats['sls']['skipped']} dilewati" : '',
            $stats['sls']['duplicates'] > 0 ? " ({$stats['sls']['duplicates']} duplikat idsls dikelompokkan)" : '',
        ));

        return self::SUCCESS;
    }

    /**
     * @return array{inserted: int, updated: int}
     */
    private function importProvinces(string $path, string $mfdPeriod): array
    {
        $rows = $this->readCodeNameRows($path, 1, 2);
        if ($rows === []) {
            return ['inserted' => 0, 'updated' => 0];
        }

        $now = now();
        /** @var array<string, array{code: string, name: string, mfd_period: string, created_at: mixed, updated_at: mixed}> $records */
        $records = [];
        foreach ($rows as [$rawCode, $name]) {
            $digits = self::normalizeDigits($rawCode);
            if ($digits === '' || strlen($digits) > 2) {
                continue;
            }
            $code = str_pad($digits, 2, '0', STR_PAD_LEFT);
            $records[$code] = [
                'code' => $code,
                'name' => $name,
                'mfd_period' => $mfdPeriod,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($records === []) {
            return ['inserted' => 0, 'updated' => 0];
        }

        /** @var array<string, bool> $existing */
        $existing = Province::query()
            ->whereIn('code', array_map('strval', array_keys($records)))
            ->pluck('code')
            ->mapWithKeys(static fn (mixed $code): array => [(string) $code => true])
            ->all();

        $inserted = 0;
        foreach (array_keys($records) as $code) {
            if (! isset($existing[(string) $code])) {
                $inserted++;
            }
        }
        $updated = count($records) - $inserted;

        foreach (array_chunk(array_values($records), self::CHUNK) as $chunk) {
            DB::table('provinces')->upsert($chunk, ['code'], ['name', 'mfd_period', 'updated_at']);
        }

        return ['inserted' => $inserted, 'updated' => $updated];
    }

    /**
     * @return array{inserted: int, updated: int}
     */
    private function importRegencies(string $path, string $mfdPeriod): array
    {
        $rows = $this->readCodeNameRows($path, 1, 2);
        if ($rows === []) {
            return ['inserted' => 0, 'updated' => 0];
        }

        $now = now();
        /** @var array<string, array{code: string, province_code: string, name: string, mfd_period: string, created_at: mixed, updated_at: mixed}> $records */
        $records = [];
        foreach ($rows as [$rawCode, $name]) {
            $digits = self::normalizeDigits($rawCode);
            if ($digits === '' || strlen($digits) > 4) {
                continue;
            }
            $code = str_pad($digits, 4, '0', STR_PAD_LEFT);
            $records[$code] = [
                'code' => $code,
                'province_code' => substr($code, 0, 2),
                'name' => $name,
                'mfd_period' => $mfdPeriod,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($records === []) {
            return ['inserted' => 0, 'updated' => 0];
        }

        /** @var array<string, bool> $existing */
        $existing = Regency::query()
            ->whereIn('code', array_map('strval', array_keys($records)))
            ->pluck('code')
            ->mapWithKeys(static fn (mixed $code): array => [(string) $code => true])
            ->all();

        $inserted = 0;
        foreach (array_keys($records) as $code) {
            if (! isset($existing[(string) $code])) {
                $inserted++;
            }
        }
        $updated = count($records) - $inserted;

        foreach (array_chunk(array_values($records), self::CHUNK) as $chunk) {
            DB::table('regencies')->upsert($chunk, ['code'], ['province_code', 'name', 'mfd_period', 'updated_at']);
        }

        return ['inserted' => $inserted, 'updated' => $updated];
    }

    /**
     * @return array{inserted: int, updated: int}
     */
    private function importDistricts(string $path, string $mfdPeriod): array
    {
        $rows = $this->readCodeNameRows($path, 1, 2);
        if ($rows === []) {
            return ['inserted' => 0, 'updated' => 0];
        }

        /** @var array<string, string> $filtered */
        $filtered = [];
        foreach ($rows as [$rawCode, $name]) {
            $code = self::normalizeDigits($rawCode);
            if (strlen($code) !== 7 || ! str_starts_with($code, self::REGENCY_PREFIX)) {
                continue;
            }
            $filtered[$code] = $name;
        }

        if ($filtered === []) {
            return ['inserted' => 0, 'updated' => 0];
        }

        /** @var array<string, int> $existing */
        $existing = District::query()
            ->whereIn('code', array_map('strval', array_keys($filtered)))
            ->pluck('id', 'code')
            ->mapWithKeys(static fn (mixed $id, mixed $code): array => [(string) $code => (int) $id])
            ->all();

        $inserted = 0;
        $updated = 0;
        foreach ($filtered as $code => $name) {
            $codeStr = (string) $code;
            if (isset($existing[$codeStr])) {
                // WAJIB: hanya perbarui name & mfd_period tanpa menyentuh kemendagri_code, geom, centroid, lbs_ha.
                District::query()
                    ->whereKey($existing[$codeStr])
                    ->update([
                        'name' => $name,
                        'mfd_period' => $mfdPeriod,
                    ]);
                $updated++;
            } else {
                District::query()->create([
                    'code' => $codeStr,
                    'regency_bps_code' => self::REGENCY_PREFIX,
                    'name' => $name,
                    'mfd_period' => $mfdPeriod,
                    'source' => 'BPS MFD '.$mfdPeriod,
                ]);
                $inserted++;
            }
        }

        return ['inserted' => $inserted, 'updated' => $updated];
    }

    /**
     * @return array{inserted: int, updated: int, skipped: int}
     */
    private function importVillages(string $path, string $mfdPeriod): array
    {
        $rows = $this->readCodeNameRows($path, 1, 2);
        if ($rows === []) {
            return ['inserted' => 0, 'updated' => 0, 'skipped' => 0];
        }

        /** @var array<string, string> $filtered */
        $filtered = [];
        foreach ($rows as [$rawCode, $name]) {
            $code = self::normalizeDigits($rawCode);
            if (strlen($code) !== 10 || ! str_starts_with($code, self::REGENCY_PREFIX)) {
                continue;
            }
            $filtered[$code] = $name;
        }

        if ($filtered === []) {
            return ['inserted' => 0, 'updated' => 0, 'skipped' => 0];
        }

        /** @var array<string, int> $districtMap */
        $districtMap = District::query()
            ->pluck('id', 'code')
            ->mapWithKeys(static fn (mixed $id, mixed $code): array => [(string) $code => (int) $id])
            ->all();

        /** @var array<string, int> $existing */
        $existing = Village::query()
            ->whereIn('code', array_map('strval', array_keys($filtered)))
            ->pluck('id', 'code')
            ->mapWithKeys(static fn (mixed $id, mixed $code): array => [(string) $code => (int) $id])
            ->all();

        $inserted = 0;
        $updated = 0;
        $skipped = 0;
        foreach ($filtered as $code => $name) {
            $codeStr = (string) $code;
            if (isset($existing[$codeStr])) {
                // WAJIB: hanya perbarui name & mfd_period tanpa menyentuh kemendagri_code, geom, centroid.
                Village::query()
                    ->whereKey($existing[$codeStr])
                    ->update([
                        'name' => $name,
                        'mfd_period' => $mfdPeriod,
                    ]);
                $updated++;
            } else {
                $districtCode = substr($codeStr, 0, 7);
                $districtId = $districtMap[$districtCode] ?? null;
                if ($districtId === null) {
                    $skipped++;

                    continue;
                }

                Village::query()->create([
                    'district_id' => $districtId,
                    'code' => $codeStr,
                    'name' => $name,
                    'mfd_period' => $mfdPeriod,
                    'source' => 'BPS MFD '.$mfdPeriod,
                ]);
                $inserted++;
            }
        }

        return ['inserted' => $inserted, 'updated' => $updated, 'skipped' => $skipped];
    }

    /**
     * @return array{inserted: int, updated: int, retired: int, skipped: int, duplicates: int}
     */
    private function importSls(string $path, string $mfdPeriod, string $slsPeriod): array
    {
        $rows = $this->readCodeNameRows($path, 1, 2);
        if ($rows === []) {
            return ['inserted' => 0, 'updated' => 0, 'retired' => 0, 'skipped' => 0, 'duplicates' => 0];
        }

        /** @var array<string, string> $mfdSls idsls (14 digit) => nama SLS */
        $mfdSls = [];
        $duplicates = 0;
        foreach ($rows as [$rawCode, $name]) {
            $idsls = self::normalizeDigits($rawCode);
            if (strlen($idsls) !== 14 || ! str_starts_with($idsls, self::REGENCY_PREFIX)) {
                continue;
            }
            if (isset($mfdSls[$idsls])) {
                $duplicates++;

                continue;
            }
            $mfdSls[$idsls] = $name;
        }

        if ($mfdSls === []) {
            return ['inserted' => 0, 'updated' => 0, 'retired' => 0, 'skipped' => 0, 'duplicates' => $duplicates];
        }

        /** @var array<string, array{0: int, 1: int}> $villageMap village_code => [village_id, district_id] */
        $villageMap = Village::query()
            ->get(['id', 'code', 'district_id'])
            ->mapWithKeys(static fn (Village $v): array => [(string) $v->code => [(int) $v->id, (int) $v->district_id]])
            ->all();

        /** @var array<string, list<Sls>> $existingByIdsls */
        $existingByIdsls = [];
        $existingRows = Sls::query()
            ->where('period', $slsPeriod)
            ->get(['id', 'idsls', 'idsubsls', 'name', 'valid_to']);

        foreach ($existingRows as $row) {
            $existingByIdsls[(string) $row->idsls][] = $row;
        }

        $today = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();

        $inserted = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($mfdSls as $idsls => $name) {
            $idslsStr = (string) $idsls;
            if (isset($existingByIdsls[$idslsStr])) {
                foreach ($existingByIdsls[$idslsStr] as $existingRow) {
                    $needsUpdate = (string) $existingRow->name !== $name || $existingRow->valid_to !== null;
                    if (! $needsUpdate) {
                        continue;
                    }

                    // WAJIB: hanya perbarui name & valid_to tanpa menyentuh geom, centroid, kk, luas, muatan, idsubsls.
                    Sls::query()
                        ->whereKey($existingRow->id)
                        ->update([
                            'name' => $name,
                            'valid_to' => null,
                        ]);
                    $updated++;
                }

                continue;
            }

            $villageCode = substr($idslsStr, 0, 10);
            [$villageId, $districtId] = $villageMap[$villageCode] ?? [null, null];
            if ($villageId === null || $districtId === null) {
                $skipped++;

                continue;
            }

            Sls::query()->create([
                'district_id' => $districtId,
                'village_id' => $villageId,
                'idsls' => $idslsStr,
                'idsubsls' => $idslsStr.'00',
                'kdsubsls' => '00',
                'code' => substr($idslsStr, 10, 4),
                'period' => $slsPeriod,
                'valid_from' => $today,
                'valid_to' => null,
                'name' => $name,
            ]);
            $inserted++;
        }

        // Pensiunkan SLS periode aktif (valid_to IS NULL) yang tidak ada di MasterSLS tanpa DELETE.
        $retired = 0;
        foreach ($existingByIdsls as $idsls => $groupRows) {
            if (isset($mfdSls[(string) $idsls])) {
                continue;
            }

            foreach ($groupRows as $row) {
                if ($row->valid_to !== null) {
                    continue;
                }

                Sls::query()
                    ->whereKey($row->id)
                    ->update(['valid_to' => $yesterday]);

                SlsCrosswalk::query()->firstOrCreate([
                    'old_idsls' => (string) $row->idsubsls,
                    'old_period' => $slsPeriod,
                    'new_idsls' => null,
                    'new_period' => $mfdPeriod,
                ], [
                    'change_type' => 'retired_mfd',
                ]);

                $retired++;
            }
        }

        return [
            'inserted' => $inserted,
            'updated' => $updated,
            'retired' => $retired,
            'skipped' => $skipped,
            'duplicates' => $duplicates,
        ];
    }

    /**
     * Cari berkas .xlsx pertama di direktori yang namanya mengandung $needle (case-insensitive).
     */
    private function findExcelFile(string $dir, string $needle): ?string
    {
        $entries = scandir($dir);
        if ($entries === false) {
            return null;
        }

        sort($entries);
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '~$')) {
                continue;
            }
            if (! str_ends_with(strtolower($entry), '.xlsx')) {
                continue;
            }
            if (stripos($entry, $needle) !== false) {
                $fullPath = rtrim($dir, '/\\').DIRECTORY_SEPARATOR.$entry;
                if (is_file($fullPath)) {
                    return $fullPath;
                }
            }
        }

        return null;
    }

    /**
     * Baca pasangan [kode, nama] dari lembar pertama berkas Excel menggunakan IOFactory::load().
     *
     * @return list<array{0: mixed, 1: string}>
     */
    private function readCodeNameRows(string $path, int $codeColIndex, int $nameColIndex): array
    {
        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getActiveSheet();
        $rows = [];
        $isHeader = true;

        foreach ($sheet->getRowIterator() as $row) {
            if ($isHeader) {
                $isHeader = false;

                continue;
            }

            $values = [];
            $colIdx = 0;
            $cellIterator = $row->getCellIterator();
            $cellIterator->setIterateOnlyExistingCells(false);

            foreach ($cellIterator as $cell) {
                $values[$colIdx] = $cell->getValue();
                $colIdx++;
                if ($colIdx > max($codeColIndex, $nameColIndex)) {
                    break;
                }
            }

            $rawCode = $values[$codeColIndex] ?? null;
            $rawName = $values[$nameColIndex] ?? null;
            if ($rawCode === null || $rawCode === '') {
                continue;
            }

            $name = self::cleanName((string) ($rawName ?? ''));
            if ($name === '') {
                continue;
            }

            $rows[] = [$rawCode, $name];
        }

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        return $rows;
    }

    private static function normalizeDigits(mixed $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value)) {
            return sprintf('%.0f', $value);
        }

        return (string) preg_replace('/\D+/', '', trim((string) $value));
    }

    private static function cleanName(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }
}
