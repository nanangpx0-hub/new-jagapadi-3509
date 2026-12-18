<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Opt;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Edit draf parsial (aturan update selaras dengan store) dan token login per jenis klien.
 */
final class ReportDraftEditAndSessionTest extends TestCase
{
    use DatabaseTransactions;

    private function petugas(): User
    {
        return User::where('email', 'petugas@jagapadi.test')->firstOrFail();
    }

    private function createDraft(User $owner): int
    {
        $response = $this->actingAs($owner)->postJson('/api/reports', [
            'report_type' => 'pest',
            'action' => 'draft',
            'district_id' => District::firstOrFail()->id,
        ]);
        $response->assertStatus(201);

        return (int) $response->json('data.id');
    }

    public function test_draf_dapat_diedit_dengan_detail_domain_parsial(): void
    {
        $petugas = $this->petugas();
        $id = $this->createDraft($petugas);

        $this->actingAs($petugas)->putJson("/api/reports/{$id}", [
            'location_name' => 'Sawah uji',
            'pest_detail' => ['opt_id' => null, 'intensity_level' => null, 'affected_area_ha' => null, 'crop_type' => 'padi'],
        ])->assertOk();

        $report = Report::findOrFail($id);
        $this->assertSame('Sawah uji', $report->location_name);
        $this->assertSame(Report::STATUS_DRAFT, $report->status);
        // Detail belum lengkap tidak disimpan, jadi laporan belum bisa dikirim.
        $this->assertFalse($report->pestDetail()->exists());
    }

    public function test_laporan_ditolak_tetap_wajib_detail_lengkap_saat_diedit(): void
    {
        $petugas = $this->petugas();
        $id = $this->createDraft($petugas);
        Report::whereKey($id)->update(['status' => Report::STATUS_REJECTED]);

        $this->actingAs($petugas)->putJson("/api/reports/{$id}", [
            'pest_detail' => ['opt_id' => null, 'intensity_level' => null, 'affected_area_ha' => null],
        ])->assertStatus(422)->assertJsonValidationErrors([
            'pest_detail.opt_id', 'pest_detail.intensity_level', 'pest_detail.affected_area_ha',
        ]);

        $this->actingAs($petugas)->putJson("/api/reports/{$id}", [
            'pest_detail' => ['opt_id' => Opt::firstOrFail()->id, 'intensity_level' => 'Sedang', 'affected_area_ha' => 1.5],
        ])->assertOk();
    }

    public function test_login_android_tidak_mencabut_token_web_dan_sebaliknya(): void
    {
        $user = $this->petugas();
        $kredensial = ['email' => 'petugas@jagapadi.test', 'password' => 'password'];

        $this->postJson('/api/auth/login', $kredensial)->assertOk();
        $this->postJson('/api/auth/login', $kredensial + ['client' => 'android'])->assertOk();
        $this->postJson('/api/auth/login', $kredensial)->assertOk();

        $this->assertSame(1, $user->tokens()->where('name', 'jagapadi-auth-token')->count());
        $this->assertSame(1, $user->tokens()->where('name', 'jagapadi-android')->count());

        // Login ulang di Android tetap mengganti token Android lama (satu sesi per jenis klien).
        $this->postJson('/api/auth/login', $kredensial + ['client' => 'android'])->assertOk();
        $this->assertSame(1, $user->tokens()->where('name', 'jagapadi-android')->count());
    }

    public function test_jenis_klien_tidak_dikenal_ditolak(): void
    {
        $this->postJson('/api/auth/login', [
            'email' => 'petugas@jagapadi.test', 'password' => 'password', 'client' => 'lainnya',
        ])->assertStatus(422)->assertJsonValidationErrors(['client']);
    }
}
