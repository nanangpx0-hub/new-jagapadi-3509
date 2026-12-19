<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Report;
use App\Models\ReportPhoto;
use App\Models\ReportStatusHistory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Throwable;

/**
 * Menguji command `jagapadi:uji-dummy` end-to-end pada lingkungan testing.
 *
 * Command membuat data dummy lewat alur API asli (validasi → ReportService →
 * ImageProcessor), lalu menjalankan verifikasi otomatis. Test ini menegaskan
 * beberapa pemeriksaan yang sama seperti pada laporan hasil uji.
 *
 * Catatan: command dijalankan dengan `--fresh` karena `client_uuid` yang
 * dihasilkan bersifat deterministik (berdasarkan urutan, bukan seed) sehingga
 * run tanpa purge akan bertabrakan dengan data uji yang sudah ada dan membuat
 * endpoint idempotensi mengembalikan laporan lama (bukan 422/403 yang diuji).
 * Seluruh perubahan DB dibungkus transaksi, sedangkan berkas foto dicadangkan
 * penuh sebelum uji dan dipulihkan setelah uji agar data dev tetap utuh.
 */
final class UjiDummyCommandTest extends TestCase
{
    use DatabaseTransactions;

    private const UUID_PREFIX = 'e0000000-0000-4000-8000-';

    private ?string $storageBackupDir = null;

    private ?string $reportDocBackup = null;

    private bool $reportDocExisted = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (! $this->postgisAvailable()) {
            $this->markTestSkipped('Database test tidak mendukung fungsi PostGIS (ST_GeomFromText tidak tersedia).');
        }

        if (! extension_loaded('gd')) {
            $this->markTestSkipped('Ekstensi GD tidak aktif sehingga foto dummy tidak dapat dibuat.');
        }

        // Cadangkan seluruh berkas foto agar dapat dipulihkan setelah uji.
        $this->storageBackupDir = storage_path('framework/testing/uji-dummy-reports-backup');
        File::deleteDirectory($this->storageBackupDir);
        $reportsDir = Storage::disk('public')->path('reports');
        if (is_dir($reportsDir)) {
            File::copyDirectory($reportsDir, $this->storageBackupDir);
        }

        $doc = $this->reportDocPath();
        if (is_file($doc)) {
            $this->reportDocExisted = true;
            $this->reportDocBackup = (string) file_get_contents($doc);
        }
    }

    protected function tearDown(): void
    {
        // Pulihkan berkas foto persis seperti sebelum uji.
        $reportsDir = Storage::disk('public')->path('reports');
        File::deleteDirectory($reportsDir);
        if ($this->storageBackupDir !== null && is_dir($this->storageBackupDir)) {
            File::copyDirectory($this->storageBackupDir, $reportsDir);
            File::deleteDirectory($this->storageBackupDir);
        }

        // Kembalikan dokumen hasil uji agar tidak tertimpa oleh run test.
        $doc = $this->reportDocPath();
        if ($this->reportDocExisted && $this->reportDocBackup !== null) {
            file_put_contents($doc, $this->reportDocBackup);
        } elseif (! $this->reportDocExisted && is_file($doc)) {
            @unlink($doc);
        }

        parent::tearDown();
    }

    public function test_command_membuat_data_dummy_dua_domain_dan_lulus_pemeriksaan(): void
    {
        $exit = Artisan::call('jagapadi:uji-dummy', [
            '--fresh' => true,
            '--only' => 'pest,harvest',
            '--seed' => 1,
        ]);

        $this->assertSame(0, $exit, "Command uji-dummy harus selesai tanpa pemeriksaan FAIL.\n".Artisan::output());

        $dummy = Report::query()->where('client_uuid', 'like', self::UUID_PREFIX.'%');
        $this->assertGreaterThan(0, (clone $dummy)->count(), 'Laporan dummy harus tercipta.');

        // Hanya domain yang diminta (pest & harvest) yang dibuat.
        $types = (clone $dummy)->distinct()->pluck('report_type')->all();
        $this->assertEmpty(array_diff($types, ['pest', 'harvest']), 'Command --only=pest,harvest tidak boleh membuat domain lain.');

        // Harus ada laporan Draf DAN laporan yang sudah diproses.
        $this->assertTrue((clone $dummy)->where('status', Report::STATUS_DRAFT)->exists(), 'Harus ada laporan Draf.');
        $this->assertTrue(
            (clone $dummy)->whereIn('status', [Report::STATUS_SUBMITTED, Report::STATUS_VERIFIED, Report::STATUS_REJECTED, Report::STATUS_ARCHIVED])->exists(),
            'Harus ada laporan yang sudah diproses.'
        );

        // Setiap laporan non-Draf wajib punya minimal 1 foto.
        $this->assertSame(
            0,
            (clone $dummy)->where('status', '!=', Report::STATUS_DRAFT)->whereDoesntHave('photos')->count(),
            'Setiap laporan non-Draf harus memiliki minimal 1 foto.'
        );

        // Foto tersimpan sebagai WebP dan lebarnya dibatasi ImageProcessor (<=1280px).
        $photoQuery = ReportPhoto::query()->whereIn('report_id', (clone $dummy)->select('id'));
        $this->assertGreaterThan(0, (clone $photoQuery)->count(), 'Foto dummy harus tercipta.');
        $this->assertSame(0, (clone $photoQuery)->where('mime_type', '!=', 'image/webp')->count(), 'Semua foto harus di-reencode ke WebP.');
        $this->assertSame(0, (clone $photoQuery)->where('width', '>', 1280)->count(), 'Lebar foto tidak boleh melebihi 1280px.');

        // Draf tidak boleh punya nomor laporan.
        $this->assertSame(
            0,
            (clone $dummy)->where('status', Report::STATUS_DRAFT)->whereNotNull('report_number')->count(),
            'Draf tidak boleh memiliki nomor laporan.'
        );

        // Laporan non-Draf wajib punya nomor dengan format {PREFIX}-{YYYYMMDD}-{NNNN}.
        $numbers = (clone $dummy)
            ->where('status', '!=', Report::STATUS_DRAFT)
            ->whereNotNull('report_number')
            ->pluck('report_number')
            ->all();

        $this->assertNotEmpty($numbers, 'Laporan tersubmit harus memiliki nomor laporan.');
        $this->assertCount(count($numbers), array_unique($numbers), 'Nomor laporan harus unik.');
        foreach ($numbers as $number) {
            $this->assertMatchesRegularExpression('/^(LH|LPA)-\d{8}-\d{4}$/', (string) $number, "Format nomor laporan tidak valid: {$number}");
        }

        // Riwayat status terbentuk untuk laporan yang melewati siklus.
        $this->assertGreaterThan(
            0,
            ReportStatusHistory::query()->whereIn('report_id', (clone $dummy)->select('id'))->count(),
            'Riwayat status harus terbentuk untuk laporan yang melewati siklus status.'
        );
    }

    private function reportDocPath(): string
    {
        return dirname(base_path(), 2).'/docs/uji/HASIL-UJI-DUMMY-'.now('Asia/Jakarta')->format('Y-m-d').'.md';
    }

    private function postgisAvailable(): bool
    {
        try {
            DB::selectOne("select ST_AsText(ST_GeomFromText('POINT(0 0)')) as g");

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
