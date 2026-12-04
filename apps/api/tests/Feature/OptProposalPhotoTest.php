<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Opt;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class OptProposalPhotoTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function petugas(): User
    {
        return User::where('email', 'petugas@jagapadi.test')->firstOrFail();
    }

    private function operator(): User
    {
        return User::where('email', 'operator@jagapadi.test')->firstOrFail();
    }

    public function test_usulan_tanpa_foto_ditolak(): void
    {
        $this->actingAs($this->petugas())->post('/api/opt-proposals', [
            'name' => 'Usulan Tanpa Foto',
            'category' => 'hama',
            'target_crop' => 'padi',
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('photo')
            ->assertJsonPath('errors.photo.0', 'Foto OPT wajib diunggah.');
    }

    public function test_berkas_bukan_gambar_ditolak(): void
    {
        $this->actingAs($this->petugas())->post('/api/opt-proposals', [
            'name' => 'Usulan Berkas PDF',
            'category' => 'hama',
            'target_crop' => 'padi',
            'photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('photo');
    }

    public function test_usulan_berfoto_menyimpan_berkas_dan_url(): void
    {
        $response = $this->actingAs($this->petugas())->post('/api/opt-proposals', [
            'name' => 'Usulan Berfoto',
            'category' => 'hama',
            'target_crop' => 'padi',
            'photo' => UploadedFile::fake()->image('opt.jpg', 800, 600),
        ], ['Accept' => 'application/json'])->assertCreated();

        $url = (string) $response->json('data.photo_url');
        $this->assertStringStartsWith('/storage/opt-proposals/', $url);
        Storage::disk('public')->assertExists(
            substr($url, strlen('/storage/'))
        );
    }

    public function test_approve_menyalin_foto_dan_kredit_ke_opt_baru(): void
    {
        $created = $this->actingAs($this->petugas())->post('/api/opt-proposals', [
            'name' => 'Usulan Foto Disetujui',
            'category' => 'hama',
            'target_crop' => 'padi',
            'photo' => UploadedFile::fake()->image('opt.jpg', 800, 600),
        ], ['Accept' => 'application/json'])->assertCreated();

        $proposalId = (int) $created->json('data.id');
        $proposalPhotoUrl = (string) $created->json('data.photo_url');

        $this->actingAs($this->operator())->postJson('/api/opt-proposals/'.$proposalId.'/approve')
            ->assertOk()
            ->assertJsonPath('data.status', 'Disetujui');

        $opt = Opt::where('name', 'Usulan Foto Disetujui')->firstOrFail();

        $this->assertSame($proposalPhotoUrl, $opt->photo_url);
        $this->assertStringStartsWith('Foto lapangan:', (string) $opt->photo_credit);
    }
}
