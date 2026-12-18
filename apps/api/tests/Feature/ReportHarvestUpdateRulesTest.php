<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class ReportHarvestUpdateRulesTest extends TestCase
{
    use DatabaseTransactions;

    private function petugas(): User
    {
        return User::where('email', 'petugas@jagapadi.test')->firstOrFail();
    }

    private function createHarvestDraft(User $owner): int
    {
        $district = District::firstOrFail();

        $response = $this->actingAs($owner)->postJson('/api/reports', [
            'report_type' => 'harvest',
            'action' => 'draft',
            'district_id' => $district->id,
            'commodity' => 'padi',
            'harvest_detail' => [
                'harvested_area_ha' => 1.5,
                'yield_type' => 'GKP',
            ],
        ]);
        $response->assertStatus(201);

        return (int) $response->json('data.id');
    }

    public function test_update_harvest_ubinan_without_plot_weight_returns_422(): void
    {
        $petugas = $this->petugas();
        $reportId = $this->createHarvestDraft($petugas);

        $response = $this->actingAs($petugas)->putJson("/api/reports/{$reportId}", [
            'harvest_detail' => [
                'measurement_method' => 'ubinan_2_5x2_5',
            ],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['harvest_detail.plot_weight_kg']);
    }

    public function test_update_harvest_ubinan_with_complete_values_returns_200(): void
    {
        $petugas = $this->petugas();
        $reportId = $this->createHarvestDraft($petugas);

        $response = $this->actingAs($petugas)->putJson("/api/reports/{$reportId}", [
            'harvest_detail' => [
                'measurement_method' => 'ubinan_2_5x2_5',
                'plot_weight_kg' => 4.25,
                'plot_size_m2' => 6.25,
            ],
        ]);

        $response->assertStatus(200);
        $this->assertEquals(4.25, (float) $response->json('data.harvest_detail.plot_weight_kg'));
    }
}
