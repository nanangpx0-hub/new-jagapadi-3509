<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\District;
use App\Models\Village;
use Illuminate\Console\Command;

/** J-9: impor crosswalk kode wilayah BPS -> Kemendagri dari CSV. */
final class BpsImportKemendagriCodes extends Command
{
    protected $signature = 'bps:import-kemendagri-codes {path : Berkas CSV (kode_bps,kode_kemendagri)}';

    protected $description = 'Impor kode Kemendagri untuk kecamatan/desaa BPS 3509.';

    public function handle(): int
    {
        $path = (string) $this->argument('path');
        if (! is_file($path) || ! is_readable($path)) {
            $this->error('Berkas tidak ditemukan: '.$path);

            return self::FAILURE;
        }

        $handle = fopen($path, 'r');
        if ($handle === false) {
            $this->error('Gagal membaca berkas.');

            return self::FAILURE;
        }

        $header = fgetcsv($handle);
        if ($header === false || ! in_array('kode_bps', $header, true) || ! in_array('kode_kemendagri', $header, true)) {
            fclose($handle);
            $this->error('CSV wajib memiliki kolom kode_bps,kode_kemendagri.');

            return self::FAILURE;
        }

        $districtIndex = array_search('kode_bps', $header, true);
        $kemendagriIndex = array_search('kode_kemendagri', $header, true);
        $updated = 0;
        $unmatched = [];

        while (($row = fgetcsv($handle)) !== false) {
            $kodeBps = trim((string) ($row[$districtIndex] ?? ''));
            $kodeKemendagri = trim((string) ($row[$kemendagriIndex] ?? ''));
            if ($kodeBps === '' || $kodeKemendagri === '') {
                continue;
            }

            if (strlen($kodeBps) === 7 && District::where('code', $kodeBps)->update(['kemendagri_code' => $kodeKemendagri])) {
                $updated++;
            } elseif (strlen($kodeBps) === 10 && Village::where('code', $kodeBps)->update(['kemendagri_code' => $kodeKemendagri])) {
                $updated++;
            } else {
                $unmatched[] = $kodeBps;
            }
        }
        fclose($handle);

        $this->info('Kode Kemendagri ter-update: '.$updated);
        if ($unmatched !== []) {
            $this->warn('Kode BPS tidak cocok ('.count($unmatched).'): '.implode(', ', array_slice($unmatched, 0, 20)));
        }

        return self::SUCCESS;
    }
}
