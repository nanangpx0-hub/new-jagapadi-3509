<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Opt;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class OptManagementTest extends TestCase
{
    use DatabaseTransactions;

    private function operator(): User
    {
        return User::where('email', 'operator@jagapadi.test')->firstOrFail();
    }

    public function test_tambah_opt_menyimpan_gejala_pht_dan_ambang_kendali(): void
    {
        $response = $this->actingAs($this->operator())->postJson('/api/opts', [
            'code' => 'OPT-PADI-TES1',
            'name' => 'Hama Uji Lengkap',
            'category' => 'hama',
            'target_crop' => 'padi',
            'danger_level' => 'Tinggi',
            'attack_signs' => 'Daun berlubang.',
            'management' => 'Langkah satu; langkah dua',
            'etl_reference' => 3,
            'etl_unit' => 'ekor/rumpun',
        ])->assertCreated();

        $opt = Opt::findOrFail($response->json('data.id'));
        $this->assertSame('Daun berlubang.', $opt->attack_signs);
        $this->assertSame('Langkah satu; langkah dua', $opt->management);
        $this->assertSame(3.0, $opt->etl_reference);
        $this->assertSame('ekor/rumpun', $opt->etl_unit);
    }

    public function test_komoditas_sasaran_harus_dari_daftar(): void
    {
        Storage::fake('public');

        $this->actingAs($this->operator())->postJson('/api/opts', [
            'code' => 'OPT-PADI-TES2',
            'name' => 'Hama Uji Salah Komoditas',
            'category' => 'hama',
            'target_crop' => 'Padi Sawah',
        ])->assertStatus(422)->assertJsonValidationErrors('target_crop');

        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $this->actingAs($petugas)->post('/api/opt-proposals', [
            'name' => 'Usulan Salah Komoditas',
            'target_crop' => 'singkong',
            'photo' => UploadedFile::fake()->image('opt.jpg', 800, 600),
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('target_crop');
    }

    public function test_edit_opt_dan_hapus(): void
    {
        $opt = Opt::where('code', 'OPT-PADI-WBC')->firstOrFail();

        $this->actingAs($this->operator())->putJson('/api/opts/'.$opt->id, [
            'management' => 'Varietas tahan; pengamatan rutin',
            'etl_reference' => 5,
            'etl_unit' => 'ekor/rumpun',
        ])->assertOk()->assertJsonPath('data.management', 'Varietas tahan; pengamatan rutin');

        $this->actingAs($this->operator())->deleteJson('/api/opts/'.$opt->id)->assertOk();
        $this->assertSoftDeleted('opts', ['id' => $opt->id]);
    }

    public function test_setujui_usulan_dengan_koreksi(): void
    {
        Storage::fake('public');

        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $proposalId = $this->actingAs($petugas)->post('/api/opt-proposals', [
            'name' => 'Usulan Kepinding Tanah',
            'category' => 'hama',
            'target_crop' => 'padi',
            'photo' => UploadedFile::fake()->image('opt.jpg', 800, 600),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        $this->actingAs($this->operator())->postJson('/api/opt-proposals/'.$proposalId.'/approve', [
            'code' => 'OPT-PADI-KPT',
            'name' => 'Kepinding Tanah',
            'scientific_name' => 'Scotinophara coarctata',
            'danger_level' => 'Tinggi',
            'etl_reference' => 5,
            'etl_unit' => 'ekor/rumpun',
            'management' => 'Pengeringan petak; tanam serempak',
        ])->assertOk()->assertJsonPath('data.status', 'Disetujui');

        $opt = Opt::where('code', 'OPT-PADI-KPT')->firstOrFail();
        $this->assertSame('Kepinding Tanah', $opt->name);
        $this->assertSame('Tinggi', $opt->danger_level);
        $this->assertSame('Pengeringan petak; tanam serempak', $opt->management);
        $this->assertSame('hama', $opt->category);
    }

    public function test_unggah_foto_opt_wajib_kredit(): void
    {
        Storage::fake('public');
        $opt = Opt::where('code', 'OPT-PADI-KM')->firstOrFail();
        $photo = UploadedFile::fake()->image('keong.jpg', 1600, 1200);

        $this->actingAs($this->operator())->post('/api/opts/'.$opt->id.'/photo', ['photo' => $photo], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('photo_credit');

        $response = $this->actingAs($this->operator())->post('/api/opts/'.$opt->id.'/photo', [
            'photo' => UploadedFile::fake()->image('keong.jpg', 1600, 1200),
            'photo_credit' => 'POPT Jember',
            'photo_license' => 'CC BY 4.0',
        ], ['Accept' => 'application/json'])->assertOk();

        $url = (string) $response->json('data.photo_url');
        $this->assertStringStartsWith('/storage/opts/', $url);
        Storage::disk('public')->assertExists(substr($url, strlen('/storage/')));
        $this->assertSame('POPT Jember', $opt->fresh()?->photo_credit);
    }

    public function test_petugas_tidak_boleh_mengelola_opt(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $opt = Opt::where('code', 'OPT-PADI-KM')->firstOrFail();

        $this->actingAs($petugas)->putJson('/api/opts/'.$opt->id, ['name' => 'X'])->assertForbidden();
        $this->actingAs($petugas)->post('/api/opts/'.$opt->id.'/photo', [], ['Accept' => 'application/json'])->assertForbidden();
    }
}
