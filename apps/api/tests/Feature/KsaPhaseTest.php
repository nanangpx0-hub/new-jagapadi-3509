<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class KsaPhaseTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array<string, mixed> */
    private function payload(District $district, string $phase, string $segment): array
    {
        return [
            'report_type' => 'pest',
            'action' => 'draft',
            'report_date' => '2026-11-04',
            'district_id' => $district->id,
            'commodity' => 'padi',
            'ksa_phase' => $phase,
            'ksa_segment_code' => $segment,
        ];
    }

    public function test_endpoint_fase_ksa_mengembalikan_daftar_per_komoditas(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();

        $padi = $this->actingAs($petugas)
            ->getJson('/api/v1/reference/ksa-phases?commodity=padi')
            ->assertOk()
            ->json('data');
        $this->assertCount(9, $padi);
        $this->assertContains('Sawah ditanami selain padi', array_column($padi, 'label'));

        $jagung = $this->actingAs($petugas)
            ->getJson('/api/v1/reference/ksa-phases?commodity=jagung')
            ->assertOk()
            ->json('data');
        $this->assertCount(9, $jagung);
    }

    public function test_fase_divalidasi_dari_tabel_referensi_dengan_label_lama_diterima(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();
        $segment = substr($district->code, 0, 6).'001-A1';

        $this->actingAs($petugas)->postJson('/api/reports', $this->payload($district, 'Fase Tidak Ada', $segment))
            ->assertUnprocessable()->assertJsonValidationErrors('ksa_phase');

        foreach (['Panen', 'Sawah ditanami selain padi', '5'] as $valid) {
            $this->actingAs($petugas)->postJson('/api/reports', $this->payload($district, $valid, $segment))
                ->assertCreated();
        }
    }

    public function test_kode_segmen_divalidasi_dengan_regex(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();
        $payload = $this->payload($district, 'Panen', 'segmen-bebas');

        $this->actingAs($petugas)->postJson('/api/reports', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('ksa_segment_code');

        $payload['ksa_segment_code'] = substr($district->code, 0, 6).'001-B2';
        $this->actingAs($petugas)->postJson('/api/reports', $payload)->assertCreated();
    }

    public function test_prefiks_segmen_tidak_sesuai_hanya_memberi_peringatan(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();
        $other = District::orderByDesc('code')->firstOrFail();

        // Konvensi 7 digit penuh (FIX-6): district code + 2 digit segmen.
        $cocokTujuh = $this->actingAs($petugas)->postJson('/api/reports',
            $this->payload($district, 'Panen', (string) $district->code.'01-A1'))
            ->assertCreated()->json('data.is_segment_mismatch');
        $this->assertFalse($cocokTujuh);

        // Konvensi 6 digit lama tetap diterima bila kode kecamatan berakhiran 0.
        $cocokEnam = $this->actingAs($petugas)->postJson('/api/reports',
            $this->payload($district, 'Panen', substr($district->code, 0, 6).'001-A1'))
            ->assertCreated()->json('data.is_segment_mismatch');
        $this->assertFalse($cocokEnam);

        $tidakCocok = $this->actingAs($petugas)->postJson('/api/reports',
            $this->payload($district, 'Panen', (string) $other->code.'01-A1'))
            ->assertCreated()->json('data.is_segment_mismatch');
        $this->assertTrue($tidakCocok);
    }
}
