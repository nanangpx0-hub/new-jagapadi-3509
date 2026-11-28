<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Pembanding narasi & KPI fenomena: q-to-q (periode sebelumnya) vs y-on-y (tahun lalu).
 * Tahun penuh tidak punya q-to-q terpisah; musim tanam dibandingkan dengan musim, bukan tahun penuh.
 */
final class PhenomenonComparisonTest extends TestCase
{
    use DatabaseTransactions;

    private function summary(array $query): array
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();

        return $this->actingAs($admin)
            ->getJson('/api/phenomena/summary?'.http_build_query($query))
            ->assertOk()
            ->json('data');
    }

    public function test_tahun_penuh_tanpa_pembanding_q_to_q(): void
    {
        $data = $this->summary(['year' => 2026]);

        $this->assertNull($data['comparison']['previous']);
        $this->assertNull($data['comparison']['previous_label']);
        $this->assertSame('Tahun 2025', $data['comparison']['year_ago_label']);
        $this->assertNotNull($data['comparison']['year_ago']);

        foreach ($data['narratives'] as $row) {
            $this->assertStringNotContainsString('(q-to-q)', $row['narrative']);
        }
    }

    public function test_triwulan_dibanding_triwulan_sebelumnya_dan_tahun_lalu(): void
    {
        $data = $this->summary(['year' => 2026, 'quarter' => 3]);

        $this->assertSame('Triwulan II 2026', $data['comparison']['previous_label']);
        $this->assertSame('Triwulan III 2025', $data['comparison']['year_ago_label']);
        $this->assertNotNull($data['comparison']['previous']);
    }

    public function test_musim_tanam_dibanding_musim_bukan_tahun_penuh(): void
    {
        $mt1 = $this->summary(['musim_tanam' => 1, 'tahun_musim' => 2026]);
        $this->assertSame('MT III 2026', $mt1['comparison']['previous_label']);
        $this->assertSame('MT I 2025/2026', $mt1['comparison']['year_ago_label']);

        $mt2 = $this->summary(['musim_tanam' => 2, 'tahun_musim' => 2026]);
        $this->assertSame('MT I 2025/2026', $mt2['comparison']['previous_label']);
        $this->assertSame('MT II 2025', $mt2['comparison']['year_ago_label']);
    }
}
