<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Opt;
use App\Models\User;
use App\Services\ReportService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;
use Tests\TestCase;

final class ReportPhotoTransactionTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_failed_submit_transaction_cleans_up_uploaded_photos(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $district = District::firstOrFail();
        $opt = Opt::firstOrFail();

        // createReport() & attachPhotos() berjalan nyata (foto tertulis ke disk 'public'),
        // lalu submitReport() dipaksa gagal ValidationException di dalam DB::transaction.
        $this->partialMock(ReportService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('submitReport')
                ->once()
                ->andThrow(ValidationException::withMessages([
                    'submit' => ['Simulasi gagal validasi submit.'],
                ]));
        });

        $response = $this->actingAs($petugas)->post('/api/reports', [
            'report_type' => 'pest',
            'action' => 'submit',
            'district_id' => $district->id,
            'latitude' => -8.17,
            'longitude' => 113.71,
            'pest_detail' => [
                'opt_id' => $opt->id,
                'intensity_level' => 'Sedang',
                'affected_area_ha' => 1.0,
            ],
            'photos' => [
                UploadedFile::fake()->image('bukti-gagal.jpg', 640, 480),
            ],
        ], ['Accept' => 'application/json']);

        $response->assertStatus(422);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
