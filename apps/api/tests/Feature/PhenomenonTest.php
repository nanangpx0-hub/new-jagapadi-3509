<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class PhenomenonTest extends TestCase
{
    use DatabaseTransactions;

    public function test_ringkasan_membutuhkan_autentikasi(): void
    {
        $this->getJson('/api/phenomena/summary')->assertUnauthorized();
    }

    public function test_ringkasan_memiliki_cakupan_matriks_dan_narasi(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();

        $response = $this->actingAs($petugas)
            ->getJson('/api/phenomena/summary?year=2026&subround=3')
            ->assertOk()
            ->assertJsonPath('status', 'ok');

        $data = $response->json('data');
        $this->assertSame(31, $data['coverage']['total_districts']);
        $this->assertCount(31, $data['matrix']);
        $this->assertSame(31, $data['coverage']['reporting_districts'] + count($data['coverage']['blank_spot_districts']));
        $this->assertStringContainsString('Subround III', $data['period_label']);
        $this->assertNotEmpty($data['narratives']);
        $this->assertStringContainsString('Kabupaten Jember', end($data['narratives'])['narrative']);

        // UI-8: metrik pembanding (previous & year_ago)
        $this->assertArrayHasKey('comparison', $data);
        $this->assertNotNull($data['comparison']);
        $this->assertArrayHasKey('previous_label', $data['comparison']);
        $this->assertArrayHasKey('year_ago_label', $data['comparison']);
        $this->assertArrayHasKey('previous', $data['comparison']);
        $this->assertArrayHasKey('year_ago', $data['comparison']);
        $this->assertArrayHasKey('total_reports', $data['comparison']['previous']);
        $this->assertArrayHasKey('verified_reports', $data['comparison']['previous']);
        $this->assertArrayHasKey('reporting_districts', $data['comparison']['previous']);
    }

    public function test_viewer_mendapat_supresi_pada_comparison_bila_di_bawah_ambang(): void
    {
        $viewer = User::where('email', 'viewer@jagapadi.test')->firstOrFail();
        $response = $this->actingAs($viewer)
            ->getJson('/api/phenomena/summary?year=2026')
            ->assertOk();

        $comparison = $response->json('data.comparison');
        $this->assertNotNull($comparison);
        if (isset($comparison['previous']['total_reports']) && is_numeric($comparison['previous']['total_reports'])) {
            $this->assertTrue((int) $comparison['previous']['total_reports'] === 0 || (int) $comparison['previous']['total_reports'] >= 3);
        }
    }

    public function test_ekspor_csv_memiliki_bom_dan_kolom_bps(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();

        $response = $this->actingAs($petugas)
            ->get('/api/phenomena/export?year=2026')
            ->assertOk();

        $this->assertStringStartsWith('text/csv', (string) $response->headers->get('Content-Type'));
        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString('Kode Kecamatan', $content);
        $this->assertStringContainsString('Segmen KSA', $content);
        $this->assertStringContainsString('Dampak Statistik', $content);
        $this->assertStringContainsString('Narasi', $content);
    }

    public function test_label_indikatif_ksa_tersedia_di_summary_dan_ekspor(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();

        $note = $this->actingAs($petugas)
            ->getJson('/api/phenomena/summary?year=2026')
            ->assertOk()
            ->json('data.ksa_level_note');
        $this->assertSame('Estimasi KSA tingkat kecamatan bersifat indikatif, bukan angka resmi BPS.', $note);

        $content = $this->actingAs($petugas)
            ->get('/api/phenomena/export?year=2026')
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('Catatan KSA', $content);
        $this->assertStringContainsString('bukan angka resmi BPS', $content);
    }
}
