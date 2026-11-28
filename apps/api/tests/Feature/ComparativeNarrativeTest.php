<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class ComparativeNarrativeTest extends TestCase
{
    use DatabaseTransactions;

    private function laporan(User $user, District $district, string $date): void
    {
        Report::create([
            'report_type' => 'pest', 'user_id' => $user->id, 'status' => 'Diverifikasi',
            'report_date' => $date, 'district_id' => $district->id, 'commodity' => 'padi',
        ]);
    }

    public function test_narasi_ringkasan_bersifat_komparatif(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();

        $this->laporan($admin, $district, '2091-04-10');
        $this->laporan($admin, $district, '2091-05-10');
        $this->laporan($admin, $district, '2091-02-10');
        $this->laporan($admin, $district, '2090-05-10');

        $data = $this->actingAs($admin)
            ->getJson('/api/phenomena/summary?year=2091&quarter=2')
            ->assertOk()->json('data');

        $narrative = collect($data['narratives'])->firstWhere('district_id', $district->id)['narrative'];
        $this->assertStringContainsString('q-to-q', $narrative);
        $this->assertStringContainsString('y-on-y', $narrative);
        $this->assertStringContainsString('Jumlah laporan naik 1', $narrative);

        // FIX-7: matriks memuat narasi komparatif yang sama.
        $matrixNarrative = collect($data['matrix'])->firstWhere('district_id', $district->id)['narrative'];
        $this->assertStringContainsString('q-to-q', $matrixNarrative);
        $this->assertStringContainsString('y-on-y', $matrixNarrative);
    }
}
