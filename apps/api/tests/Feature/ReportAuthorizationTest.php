<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Opt;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Otorisasi aksi laporan yang tidak dijaga middleware peran secara penuh:
 * unggah foto, submit, dan akses detail oleh viewer.
 */
final class ReportAuthorizationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function user(string $role): User
    {
        return User::where('email', "{$role}@jagapadi.test")->firstOrFail();
    }

    private function createDraft(User $owner): int
    {
        $response = $this->actingAs($owner)->postJson('/api/reports', [
            'report_type' => 'pest',
            'action' => 'draft',
            'district_id' => District::firstOrFail()->id,
            'pest_detail' => [
                'opt_id' => Opt::firstOrFail()->id,
                'intensity_level' => 'Sedang',
                'affected_area_ha' => 1.0,
            ],
        ]);
        $response->assertStatus(201);

        return (int) $response->json('data.id');
    }

    private function uploadPhoto(User $actor, int $reportId): TestResponse
    {
        return $this->actingAs($actor)->post("/api/reports/{$reportId}/photos", [
            'photo' => UploadedFile::fake()->image('bukti.jpg', 640, 480),
        ], ['Accept' => 'application/json']);
    }

    public function test_non_owner_roles_cannot_upload_photo_to_others_report(): void
    {
        $reportId = $this->createDraft($this->user('petugas'));

        foreach (['viewer', 'statistisi', 'operator', 'admin', 'superadmin'] as $role) {
            $this->uploadPhoto($this->user($role), $reportId)->assertStatus(403);
        }

        $this->uploadPhoto($this->user('petugas'), $reportId)->assertStatus(201);
    }

    public function test_photo_cannot_be_added_after_submit(): void
    {
        $petugas = $this->user('petugas');
        $reportId = $this->createDraft($petugas);
        $this->uploadPhoto($petugas, $reportId)->assertStatus(201);
        $this->actingAs($petugas)->postJson("/api/reports/{$reportId}/submit")->assertStatus(200);

        $this->uploadPhoto($petugas, $reportId)->assertStatus(422);
        $this->uploadPhoto($this->user('admin'), $reportId)->assertStatus(403);
        $this->assertSame(1, Report::findOrFail($reportId)->photos()->count());
    }

    public function test_foto_laporan_ditolak_dapat_diganti_pemilik(): void
    {
        $petugas = $this->user('petugas');
        $reportId = $this->createDraft($petugas);
        $lama = $this->uploadPhoto($petugas, $reportId)->assertStatus(201)->json('data');
        $url = "/api/reports/{$reportId}/photos/{$lama['id']}";
        $this->actingAs($petugas)->postJson("/api/reports/{$reportId}/submit")->assertStatus(200);

        // Sudah dikirim: bukti terkunci.
        $this->actingAs($petugas)->deleteJson($url)->assertStatus(422);
        Storage::disk('public')->assertExists($lama['file_path']);

        $this->actingAs($this->user('operator'))
            ->postJson("/api/reports/{$reportId}/reject", ['reason' => 'Foto buram'])->assertStatus(200);
        foreach (['viewer', 'operator'] as $role) {
            $this->actingAs($this->user($role))->deleteJson($url)->assertStatus(403);
        }

        // Foto hanya bisa dihapus lewat laporannya sendiri.
        $lain = $this->createDraft($petugas);
        $this->actingAs($petugas)->deleteJson("/api/reports/{$lain}/photos/{$lama['id']}")->assertStatus(404);

        $this->actingAs($petugas)->deleteJson($url)->assertStatus(200);
        Storage::disk('public')->assertMissing($lama['file_path']);
        $this->actingAs($petugas)->postJson("/api/reports/{$reportId}/submit")->assertStatus(422);

        $baru = $this->uploadPhoto($petugas, $reportId)->assertStatus(201)->json('data.id');
        $this->actingAs($petugas)->postJson("/api/reports/{$reportId}/submit")->assertStatus(200);
        $this->assertSame([$baru], $this->actingAs($petugas)->getJson("/api/reports/{$reportId}")->json('data.photos.*.id'));
    }

    public function test_only_owner_or_admin_can_submit_report(): void
    {
        $petugas = $this->user('petugas');
        $reportId = $this->createDraft($petugas);
        $this->uploadPhoto($petugas, $reportId)->assertStatus(201);

        foreach (['viewer', 'statistisi', 'operator'] as $role) {
            $this->actingAs($this->user($role))
                ->postJson("/api/reports/{$reportId}/submit")
                ->assertStatus(403);
        }
        $this->assertSame(Report::STATUS_DRAFT, Report::findOrFail($reportId)->status);

        $this->actingAs($this->user('admin'))
            ->postJson("/api/reports/{$reportId}/submit")
            ->assertStatus(200);
    }

    public function test_viewer_hanya_dapat_melihat_laporan_yang_sudah_divalidasi(): void
    {
        $petugas = $this->user('petugas');
        $viewer = $this->user('viewer');
        $reportId = $this->createDraft($petugas);

        $this->actingAs($viewer)->getJson("/api/reports/{$reportId}")->assertStatus(403);

        $this->uploadPhoto($petugas, $reportId)->assertStatus(201);
        $this->actingAs($petugas)->postJson("/api/reports/{$reportId}/submit")->assertStatus(200);

        // Submitted = belum divalidasi -> viewer belum boleh melihat.
        $this->actingAs($viewer)->getJson("/api/reports/{$reportId}")->assertStatus(403);

        $this->actingAs($this->user('operator'))->postJson("/api/reports/{$reportId}/verify")->assertStatus(200);
        $this->assertSame(Report::STATUS_VERIFIED, Report::findOrFail($reportId)->status);

        $this->actingAs($viewer)->getJson("/api/reports/{$reportId}")->assertStatus(200);
    }

    public function test_followup_dan_opt_proposal_terjaga_otorisasinya(): void
    {
        $petugas = $this->user('petugas');
        $admin = $this->user('admin');
        $viewer = $this->user('viewer');

        $otherPetugas = User::create([
            'name' => 'Petugas Lain',
            'email' => 'petugas.lain.'.uniqid().'@jagapadi.test',
            'password' => bcrypt('password123'),
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $otherPetugas->assignRole('petugas');

        $reportId = $this->createDraft($petugas);
        $this->uploadPhoto($petugas, $reportId)->assertStatus(201);
        $this->actingAs($petugas)->postJson("/api/reports/{$reportId}/submit")->assertStatus(200);
        $this->actingAs($admin)->postJson("/api/reports/{$reportId}/verify")->assertStatus(200);

        $payload = [
            'action_date' => now()->toDateString(),
            'control_method' => 'Mekanis',
            'outcome_status' => 'Terkendali',
        ];

        // Petugas lain tidak boleh mencatat tindak lanjut di laporan milik petugas pertama.
        $this->actingAs($otherPetugas)
            ->postJson("/api/reports/{$reportId}/followups", $payload)
            ->assertStatus(403);

        // Pemilik laporan boleh mencatat tindak lanjut.
        $this->actingAs($petugas)
            ->postJson("/api/reports/{$reportId}/followups", $payload)
            ->assertStatus(201);

        // Viewer ditolak mengakses followups dan daftar usulan OPT.
        $this->actingAs($viewer)->getJson("/api/reports/{$reportId}/followups")->assertStatus(403);
        $this->actingAs($viewer)->getJson('/api/opt-proposals')->assertStatus(403);
    }
}
