<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Opt;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class ReportCreateRbacTest extends TestCase
{
    use DatabaseTransactions;

    private function user(string $role): User
    {
        return User::where('email', "{$role}@jagapadi.test")->firstOrFail();
    }

    private function pestDraftPayload(): array
    {
        return [
            'report_type' => 'pest',
            'action' => 'draft',
            'district_id' => District::firstOrFail()->id,
            'pest_detail' => [
                'opt_id' => Opt::firstOrFail()->id,
                'intensity_level' => 'Sedang',
                'affected_area_ha' => 1.0,
            ],
        ];
    }

    public function test_operator_and_petugas_can_create_report_and_have_permission(): void
    {
        foreach (['operator', 'petugas'] as $role) {
            $user = $this->user($role);

            $this->assertTrue($user->can('reports.create'));

            $this->actingAs($user)
                ->postJson('/api/reports', $this->pestDraftPayload())
                ->assertStatus(201);
        }
    }

    public function test_admin_superadmin_statistisi_and_viewer_cannot_create_report_or_upload_photo(): void
    {
        Storage::fake('public');

        $owner = $this->user('petugas');
        $reportId = $this->actingAs($owner)
            ->postJson('/api/reports', $this->pestDraftPayload())
            ->assertStatus(201)
            ->json('data.id');

        foreach (['admin', 'superadmin', 'statistisi', 'viewer'] as $role) {
            $user = $this->user($role);

            $this->assertFalse($user->can('reports.create'));

            $this->actingAs($user)
                ->postJson('/api/reports', $this->pestDraftPayload())
                ->assertStatus(403);

            $this->actingAs($user)
                ->post("/api/reports/{$reportId}/photos", [
                    'photo' => UploadedFile::fake()->image('bukti.jpg', 640, 480),
                ], ['Accept' => 'application/json'])
                ->assertStatus(403);
        }
    }
}
