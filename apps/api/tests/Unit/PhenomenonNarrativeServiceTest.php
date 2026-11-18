<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\PhenomenonNarrativeService;
use PHPUnit\Framework\TestCase;

final class PhenomenonNarrativeServiceTest extends TestCase
{
    /** @return array<string, mixed> */
    private function row(int $total = 10): array
    {
        return [
            'district_id' => 1,
            'district_code' => '3509010',
            'district_name' => 'Sumbersari',
            'total_reports' => $total,
            'pest_count' => 2,
            'weather_count' => 1,
            'harvest_count' => 1,
            'affected_pest_ha' => 12.5,
            'impacted_weather_ha' => 3.0,
            'above_etl_count' => 1,
            'harvest_area_ha' => 8.0,
            'avg_productivity_ton_ha' => 6.0,
            'avg_productivity_ku_ha_gkg' => 60.0,
            'avg_farmer_price_rp' => 5200.0,
            'raw_sum_ha' => 20.0,
            'dedup_ha' => 10.0,
        ];
    }

    public function test_narasi_menyebut_arah_dan_besaran_perubahan(): void
    {
        $service = new PhenomenonNarrativeService;
        $text = $service->generate(
            $this->row(15),
            'Triwulan II 2026',
            ['total_reports' => 10],
            ['total_reports' => 5],
            [],
            false,
            'Triwulan I 2026',
            'Triwulan II 2025 (y-on-y)'
        );

        $this->assertStringContainsString('Jumlah laporan naik 5 (50,0%) dibanding Triwulan I 2026 (q-to-q)', $text);
        $this->assertStringContainsString('Jumlah laporan naik 10 (200,0%) dibanding Triwulan II 2025 (y-on-y)', $text);
        $this->assertStringContainsString('60,00 ku/ha GKG', $text);
    }

    public function test_narasi_membandingkan_luas_panen_dan_luas_terdampak(): void
    {
        $service = new PhenomenonNarrativeService;
        $text = $service->generate(
            $this->row(15),
            'Triwulan II 2026',
            ['total_reports' => 10, 'harvest_area_ha' => 5, 'affected_pest_ha' => 10, 'impacted_weather_ha' => 0],
            ['total_reports' => 5, 'harvest_area_ha' => 4, 'affected_pest_ha' => 8, 'impacted_weather_ha' => 0],
            [],
            false,
            'Triwulan I 2026',
            'Triwulan II 2025 (y-on-y)'
        );

        $this->assertStringContainsString('Luas panen naik 3 (60,0%) dibanding Triwulan I 2026 (q-to-q)', $text);
        $this->assertStringContainsString('Luas panen naik 4 (100,0%) dibanding Triwulan II 2025 (y-on-y)', $text);
        $this->assertStringContainsString('Luas terdampak naik 6', $text);
    }

    public function test_narasi_menurun_didanalkan_deterministik(): void
    {
        $service = new PhenomenonNarrativeService;
        $text = $service->generate($this->row(5), 'Bulan Juni 2026', ['total_reports' => 10], null, [], false, 'Bulan Mei 2026');

        $this->assertStringContainsString('Jumlah laporan turun 5 (50,0%)', $text);
        $this->assertSame($text, $service->generate($this->row(5), 'Bulan Juni 2026', ['total_reports' => 10], null, [], false, 'Bulan Mei 2026'));
    }

    public function test_narasi_mengaitkan_anomali_dan_deduplikasi(): void
    {
        $service = new PhenomenonNarrativeService;
        $text = $service->generate($this->row(), 'Tahun 2026', null, null, [
            ['type' => 'under_reporting'],
            ['type' => 'under_reporting'],
            ['type' => 'harvest_deviation'],
        ]);

        $this->assertStringContainsString('Luas setelah deduplikasi 10,00 Ha dari total mentah 20,00 Ha', $text);
        $this->assertStringContainsString('3 anomali KSA (under_reporting, harvest_deviation)', $text);
    }
}
