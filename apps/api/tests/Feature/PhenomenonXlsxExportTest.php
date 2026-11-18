<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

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
        $spreadsheet = $this->spreadsheet($response->streamedContent());
        $this->assertSame(
            ['Metadata', 'Matriks Kecamatan', 'Data Mikro', 'Narasi', 'Anomali KSA', 'Fenomena PDRB'],
            $spreadsheet->getSheetNames()
        );
        $this->assertSame('Sumber', $spreadsheet->getSheetByName('Metadata')?->getCell('A1')->getValue());
        $this->assertSame(
            'Luas Terdampak OPT (Ha)',
            $spreadsheet->getSheetByName('Matriks Kecamatan')?->getCell('E1')->getValue()
        );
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
