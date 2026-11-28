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

final class ReportSoftDeletePrivacyTest extends TestCase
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
        $district = District::firstOrFail();
        $opt = Opt::firstOrFail();

        $response = $this->actingAs($owner)->postJson('/api/reports', [
            'report_type' => 'pest',
            'action' => 'draft',
            'district_id' => $district->id,
            'pest_detail' => [
                'opt_id' => $opt->id,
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

    public function test_soft_delete_removes_photo_file_and_pii(): void
    {
        $petugas = $this->user('petugas');

        $reportId = $this->createDraft($petugas);
        $this->uploadPhoto($petugas, $reportId)->assertStatus(201);

        $photoPath = Report::findOrFail($reportId)->photos()->firstOrFail()->file_path;
        $this->assertTrue(Storage::disk('public')->exists($photoPath));

        $otherReportId = $this->createDraft($petugas);

        $this->actingAs($petugas)->deleteJson("/api/reports/{$reportId}")->assertStatus(200);

        $this->assertFalse(Storage::disk('public')->exists($photoPath));
        $this->assertNull(Report::withTrashed()->findOrFail($reportId)->submitted_ip);

        $data = $this->actingAs($petugas)->getJson("/api/reports/{$otherReportId}")->assertOk()->json('data');
        $this->assertArrayNotHasKey('submitted_ip', $data);
    }
}
