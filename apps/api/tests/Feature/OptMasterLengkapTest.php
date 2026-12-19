<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Opt;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class OptMasterLengkapTest extends TestCase
{
    use DatabaseTransactions;

    private const KODE_BARU = [
        'OPT-PADI-TGR', 'OPT-PADI-WH', 'OPT-PADI-KRD', 'OPT-PADI-HPL', 'OPT-PADI-PBPP',
        'OPT-JAG-PBJ', 'OPT-KED-KPL', 'OPT-KED-KRT', 'OPT-GUL-JJG', 'OPT-GUL-ECP', 'OPT-GUL-TKI',
    ];

    public function test_opt_penting_jember_tersedia_dan_lengkap(): void
    {
        $opts = Opt::whereIn('code', self::KODE_BARU)->get();

        $this->assertCount(count(self::KODE_BARU), $opts);
        foreach ($opts as $opt) {
            $this->assertTrue($opt->is_active, $opt->code);
            $this->assertContains($opt->category, ['hama', 'penyakit', 'gulma'], $opt->code);
            $this->assertNotEmpty($opt->scientific_name, $opt->code);
            $this->assertNotEmpty($opt->description, $opt->code);
            $this->assertNotEmpty($opt->attack_signs, $opt->code);
            $this->assertNotEmpty($opt->management, $opt->code);
        }
    }

    public function test_master_opt_sama_dengan_berkas_sumber(): void
    {
        /** @var list<array{code: string}> $sumber */
        $sumber = json_decode((string) file_get_contents(database_path('data/opts.json')), true);
        $kodeSumber = array_column($sumber, 'code');

        $this->assertSame(count($kodeSumber), count(array_unique($kodeSumber)), 'Kode OPT di opts.json harus unik');
        $this->assertSame(
            [],
            array_values(array_diff($kodeSumber, Opt::pluck('code')->all())),
            'Semua OPT di opts.json harus ada di database'
        );
    }

    public function test_foto_opt_ada_berkasnya_dan_beratribusi(): void
    {
        $berfoto = Opt::whereNotNull('photo_url')->get();
        $this->assertGreaterThanOrEqual(23, $berfoto->count());

        foreach ($berfoto as $opt) {
            $this->assertFileExists(base_path('../web/public'.$opt->photo_url), $opt->code);
            $this->assertNotEmpty($opt->photo_credit, $opt->code);
            $this->assertNotEmpty($opt->photo_license, $opt->code);
            $this->assertStringStartsWith('https://commons.wikimedia.org/', (string) $opt->photo_source_url, $opt->code);
        }
    }

    public function test_tungro_dan_gulma_bisa_dicari(): void
    {
        $this->getJson('/api/opts?search=tungro')
            ->assertOk()
            ->assertJsonFragment(['code' => 'OPT-PADI-TGR']);

        $this->getJson('/api/opts?search=teki')
            ->assertOk()
            ->assertJsonFragment(['code' => 'OPT-GUL-TKI']);
    }
}
