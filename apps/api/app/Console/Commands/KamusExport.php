<?php

namespace App\Console\Commands;

use App\Support\Kamus;
use Illuminate\Console\Command;

/**
 * Mengekspor kamus nilai sah (config/kamus.php) ke:
 *  - apps/web/src/lib/kamus.generated.json  (dipakai formulir web, juga offline)
 *  - docs/pedoman/LAMPIRAN-KODE-BAKU.md      (lampiran Buku Pedoman)
 *
 * Jalankan ulang setiap kali config/kamus.php berubah; KamusTest memastikan
 * berkas hasil ekspor tidak tertinggal.
 */
class KamusExport extends Command
{
    protected $signature = 'kamus:export
        {--json= : Path keluaran JSON (default apps/web/src/lib/kamus.generated.json)}
        {--md= : Path keluaran Markdown (default docs/pedoman/LAMPIRAN-KODE-BAKU.md)}';

    protected $description = 'Ekspor kamus nilai sah ke JSON frontend dan lampiran Markdown Buku Pedoman';

    public static function defaultJsonPath(): string
    {
        return base_path('../web/src/lib/kamus.generated.json');
    }

    public static function defaultMarkdownPath(): string
    {
        return base_path('../../docs/pedoman/LAMPIRAN-KODE-BAKU.md');
    }

    public static function renderJson(): string
    {
        return json_encode(Kamus::ekspor(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
    }

    public static function renderMarkdown(): string
    {
        $data = Kamus::ekspor();
        $domainLabel = [
            'umum' => 'Umum',
            'pest' => 'Hama/OPT',
            'irrigation' => 'Irigasi',
            'fertilizer' => 'Pupuk',
            'harvest' => 'Panen & Ubinan',
            'weather' => 'Cuaca/Iklim',
            'equipment' => 'Alsintan',
        ];

        $out = "# Lampiran — Kode Baku Variabel Berpilihan JAGAPADI v3\n\n";
        $out .= "> Dihasilkan otomatis oleh `php artisan kamus:export` dari `apps/api/config/kamus.php` (versi {$data['versi']}). Jangan disunting manual.\n\n";
        $out .= "Kode = nilai yang tersimpan di database dan dikirim API. Label = teks yang ditampilkan di aplikasi.\n";

        $perDomain = [];
        foreach ($data['variabel'] as $kunci => $v) {
            $perDomain[$v['domain']][$kunci] = $v;
        }

        foreach ($domainLabel as $domain => $judul) {
            if (! isset($perDomain[$domain])) {
                continue;
            }
            $out .= "\n## {$judul}\n";
            foreach ($perDomain[$domain] as $kunci => $v) {
                $out .= "\n### {$v['label']} (`{$kunci}`)\n\n";
                $out .= "Kolom: `{$v['kolom']}` · Status: **{$v['status']}**";
                if ($v['catatan'] !== null) {
                    $out .= " — {$v['catatan']}";
                }
                $out .= "\n\n| Kode | Label |\n|---|---|\n";
                foreach ($v['nilai'] as $n) {
                    $kode = str_replace('|', '\\|', $n['kode']);
                    $label = str_replace('|', '\\|', $n['label']);
                    $out .= "| `{$kode}` | {$label} |\n";
                }
            }
        }

        return $out;
    }

    public function handle(): int
    {
        $jsonPath = (string) ($this->option('json') ?: self::defaultJsonPath());
        $mdPath = (string) ($this->option('md') ?: self::defaultMarkdownPath());

        foreach ([$jsonPath => self::renderJson(), $mdPath => self::renderMarkdown()] as $path => $isi) {
            $dir = dirname($path);
            if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
                $this->error("Gagal membuat direktori {$dir}");

                return self::FAILURE;
            }
            file_put_contents($path, $isi);
            $this->info("Ditulis: {$path}");
        }

        return self::SUCCESS;
    }
}
