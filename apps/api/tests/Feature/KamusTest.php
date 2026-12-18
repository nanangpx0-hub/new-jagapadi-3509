<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Console\Commands\KamusExport;
use App\Models\District;
use App\Models\User;
use App\Support\Kamus;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use InvalidArgumentException;
use Tests\TestCase;

final class KamusTest extends TestCase
{
    use DatabaseTransactions;

    public function test_setiap_variabel_kamus_punya_struktur_lengkap(): void
    {
        $data = Kamus::ekspor();

        $this->assertNotEmpty($data['versi']);
        $this->assertNotEmpty($data['variabel']);

        foreach ($data['variabel'] as $kunci => $v) {
            $this->assertNotSame('', $v['label'], "label kosong: {$kunci}");
            $this->assertContains($v['status'], ['aktif', 'usang', 'menunggu_konfirmasi'], "status tidak sah: {$kunci}");
            $this->assertNotEmpty($v['nilai'], "nilai kosong: {$kunci}");
            $kode = array_column($v['nilai'], 'kode');
            $this->assertSame($kode, array_values(array_unique($kode)), "kode ganda: {$kunci}");
        }
    }

    public function test_variabel_tidak_dikenal_melempar_galat(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Kamus::kode('tidak_ada');
    }

    public function test_berkas_ekspor_frontend_dan_lampiran_sinkron_dengan_config(): void
    {
        $json = KamusExport::defaultJsonPath();
        $md = KamusExport::defaultMarkdownPath();

        if (! is_file($json) || ! is_file($md)) {
            $this->markTestSkipped('Berkas ekspor kamus tidak tersedia di lingkungan ini.');
        }

        $pesan = 'Berkas kamus usang — jalankan `php artisan kamus:export`.';
        $this->assertSame(KamusExport::renderJson(), str_replace("\r\n", "\n", (string) file_get_contents($json)), $pesan);
        $this->assertSame(KamusExport::renderMarkdown(), str_replace("\r\n", "\n", (string) file_get_contents($md)), $pesan);
    }

    /**
     * Sebelumnya aturan update hanya `string` untuk variabel-variabel ini,
     * sehingga nilai di luar kamus bisa masuk lewat edit.
     *
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function nilaiDiLuarKamusProvider(): array
    {
        return [
            'jenis pupuk' => ['fertilizer', ['fertilizer_detail' => ['fertilizer_type' => 'Pupuk Ajaib']]],
            'ketersediaan pupuk' => ['fertilizer', ['fertilizer_detail' => ['availability_status' => 'Melimpah']]],
            'satuan volume panen' => ['harvest', ['harvest_detail' => ['volume_unit' => 'karung']]],
            'kondisi cuaca' => ['weather', ['weather_detail' => ['weather_condition' => 'Badai Salju']]],
            'kategori alsintan' => ['equipment', ['equipment_detail' => ['equipment_category' => 'Drone']]],
            'kondisi alsintan' => ['equipment', ['equipment_detail' => ['condition_status' => 'Lumayan']]],
        ];
    }

    /**
     * @param  array<string, mixed>  $detail
     *
     * @dataProvider nilaiDiLuarKamusProvider
     */
    public function test_update_menolak_nilai_di_luar_kamus(string $type, array $detail): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();

        $created = $this->actingAs($petugas)->postJson('/api/reports', [
            'report_type' => $type,
            'action' => 'draft',
            'district_id' => District::firstOrFail()->id,
        ])->assertCreated();

        $field = array_key_first($detail).'.'.array_key_first(reset($detail));

        $this->actingAs($petugas)
            ->putJson('/api/reports/'.(int) $created->json('data.id'), $detail)
            ->assertStatus(422)
            ->assertJsonValidationErrors([$field]);
    }

    public function test_update_menerima_nilai_dari_kamus(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();

        $created = $this->actingAs($petugas)->postJson('/api/reports', [
            'report_type' => 'weather',
            'action' => 'draft',
            'district_id' => District::firstOrFail()->id,
        ])->assertCreated();

        $this->actingAs($petugas)
            ->putJson('/api/reports/'.(int) $created->json('data.id'), [
                'weather_detail' => ['weather_condition' => Kamus::kode('weather_detail.weather_condition')[3]],
            ])
            ->assertOk();
    }
}
