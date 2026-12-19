<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;
use ZipArchive;

final class PhenomenonXlsxExportTest extends TestCase
{
    use DatabaseTransactions;

    private function spreadsheet(string $content): Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'bps-xlsx-').'.xlsx';
        file_put_contents($path, $content);
        $spreadsheet = IOFactory::load($path);
        unlink($path);

        return $spreadsheet;
    }

    public function test_ekspor_xlsx_memiliki_enam_sheet(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();

        $response = $this->actingAs($admin)
            ->get('/api/phenomena/export-xlsx?year=2026')
            ->assertOk();

        $this->assertStringStartsWith(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $response->headers->get('Content-Type')
        );

        $content = $response->streamedContent();
        $spreadsheet = $this->spreadsheet($content);
        $this->assertSame(
            ['Metadata', 'Grafik', 'Matriks Kecamatan', 'Data Mikro', 'Narasi', 'Anomali KSA', 'Fenomena PDRB'],
            $spreadsheet->getSheetNames()
        );
        $this->assertSame('Sumber', $spreadsheet->getSheetByName('Metadata')?->getCell('A1')->getValue());
        $this->assertSame(
            'Luas Terdampak OPT (Ha)',
            $spreadsheet->getSheetByName('Matriks Kecamatan')?->getCell('E1')->getValue()
        );

        // UI-8: verifikasi ZIP memuat komponen grafik OpenXML native
        $zipPath = tempnam(sys_get_temp_dir(), 'zip-check-').'.xlsx';
        file_put_contents($zipPath, $content);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath));
        $this->assertNotFalse($zip->locateName('xl/charts/chart1.xml'));
        $zip->close();
        @unlink($zipPath);
    }

    public function test_ekspor_xlsx_dengan_data_kosong_tetap_sukses_dan_bergrafik(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();

        $response = $this->actingAs($admin)
            ->get('/api/phenomena/export-xlsx?year=2099')
            ->assertOk();

        $content = $response->streamedContent();
        $zipPath = tempnam(sys_get_temp_dir(), 'zip-empty-').'.xlsx';
        file_put_contents($zipPath, $content);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath));
        $this->assertNotFalse($zip->locateName('xl/charts/chart1.xml'));
        $zip->close();
        @unlink($zipPath);
    }

    public function test_sheet_narasi_memuat_narasi_komparatif_dan_baris_kabupaten(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();
        foreach (['2092-02-10', '2092-04-10', '2092-05-10'] as $date) {
            Report::create([
                'report_type' => 'pest', 'user_id' => $admin->id, 'status' => 'Diverifikasi',
                'report_date' => $date, 'district_id' => $district->id, 'commodity' => 'padi',
            ]);
        }

        $spreadsheet = $this->spreadsheet(
            $this->actingAs($admin)
                ->get('/api/phenomena/export-xlsx?year=2092&quarter=2')
                ->assertOk()->streamedContent()
        );
        $sheet = $spreadsheet->getSheetByName('Narasi');
        $this->assertNotNull($sheet);

        $text = '';
        foreach ($sheet->getRowIterator(2) as $row) {
            foreach ($row->getCellIterator('A', 'C') as $cell) {
                $text .= ' '.(string) $cell->getValue();
            }
        }
        $this->assertStringContainsString('q-to-q', $text);
        $this->assertStringContainsString('Kabupaten Jember', $text);
    }

    public function test_data_mikro_xlsx_dianonimkan_untuk_viewer(): void
    {
        $viewer = User::where('email', 'viewer@jagapadi.test')->firstOrFail();
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();

        $viewerSheet = $this->spreadsheet(
            $this->actingAs($viewer)->get('/api/phenomena/export-xlsx?year=2026')->assertOk()->streamedContent()
        )->getSheetByName('Data Mikro');
        $this->assertStringContainsString(
            'Data mikro tidak tersedia',
            (string) $viewerSheet?->getCell('A2')->getValue()
        );

        $adminSheet = $this->spreadsheet(
            $this->actingAs($admin)->get('/api/phenomena/export-xlsx?year=2026')->assertOk()->streamedContent()
        )->getSheetByName('Data Mikro');
        $this->assertSame('Kode Mitra (anonim)', $adminSheet?->getCell('A1')->getValue());
    }

    public function test_csv_memiliki_opsi_with_metadata_dan_kolom_luas_per_jenis(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();

        $with = $this->actingAs($admin)->get('/api/phenomena/export?year=2026')->assertOk()->streamedContent();
        $this->assertStringContainsString('Periode', $with);
        $this->assertStringContainsString('Luas Terdampak OPT (Ha)', $with);
        $this->assertStringContainsString('Luas Terdampak Cuaca (Ha)', $with);
        $this->assertStringContainsString('Luas Panen (Ha)', $with);

        $without = $this->actingAs($admin)->get('/api/phenomena/export?year=2026&with_metadata=0')->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Periode,', $without);
        $this->assertStringContainsString('Kode Kecamatan', $without);
    }
}
