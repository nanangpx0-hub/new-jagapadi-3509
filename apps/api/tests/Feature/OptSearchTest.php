<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Opt;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class OptSearchTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * @return list<string>
     */
    private function searchCodes(string $term): array
    {
        return collect($this->getJson('/api/opts?search='.urlencode($term))->assertOk()->json('data'))
            ->pluck('code')
            ->all();
    }

    public function test_pencarian_mencakup_gejala_dan_nama_lokal(): void
    {
        Opt::where('code', 'OPT-PADI-WBC')->update([
            'local_name' => 'Wereng coklat, wereng padi',
            'attack_signs' => 'Daun menguning (hopperburn) dari pangkal batang.',
        ]);

        $this->assertContains('OPT-PADI-WBC', $this->searchCodes('hopperburn'));
        $this->assertContains('OPT-PADI-WBC', $this->searchCodes('wereng padi'));
        $this->assertContains('OPT-PADI-WBC', $this->searchCodes('Nilaparvata'));
        $this->assertNotContains('OPT-PADI-WBC', $this->searchCodes('tongkol'));
    }

    public function test_teks_wereng_dan_bulai_sudah_dikoreksi(): void
    {
        $wereng = (string) Opt::where('code', 'OPT-PADI-WBC')->value('description');
        $bulai = (string) Opt::where('code', 'OPT-JAG-BLB')->value('description');

        $this->assertStringContainsString('Kerdil Rumput (grassy stunt)', $wereng);
        $this->assertStringContainsString('Kerdil Hampa (ragged stunt)', $wereng);
        $this->assertStringNotContainsString('Jamur patogen (Oomycota', $bulai);
    }
}
