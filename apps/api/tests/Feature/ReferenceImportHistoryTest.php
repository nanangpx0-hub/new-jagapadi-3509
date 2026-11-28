<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\ReferenceImport;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

final class ReferenceImportHistoryTest extends TestCase
{
    use DatabaseTransactions;

    private function csv(): UploadedFile
    {
        $code = District::firstOrFail()->code;
        $header = 'kode_kecamatan,tahun,bulan,komoditas,luas_panen_ha,luas_puso_ha,luas_bera_ha,luas_tanam_ha,produksi_ton,status_rilis,tanggal_rilis,versi';
        $row = "{$code},2084,1,padi,100,0,10,110,400,tetap,2084-02-01,v1";

        return UploadedFile::fake()->createWithContent('ksa.csv', $header."\n".$row."\n");
    }

    public function test_importercat_dan_duplikat_hash_ditolak(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();

        $this->actingAs($admin)->post('/api/v1/reference/ksa/import', ['file' => $this->csv()])
            ->assertOk()->assertJsonPath('data.inserted', 1);

        $this->assertSame(1, ReferenceImport::where('type', 'ksa')->count());
        $record = ReferenceImport::where('type', 'ksa')->latest('id')->firstOrFail();
        $this->assertSame(64, strlen((string) $record->file_sha256));
        $this->assertSame($admin->id, $record->imported_by);

        $this->actingAs($admin)->post('/api/v1/reference/ksa/import', ['file' => $this->csv()])
            ->assertStatus(409);

        $this->actingAs($admin)->post('/api/v1/reference/ksa/import?force=1', ['file' => $this->csv()])
            ->assertOk();
        $this->assertSame(2, ReferenceImport::where('type', 'ksa')->count());
    }

    public function test_endpoint_riwayat_import(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $viewer = User::where('email', 'viewer@jagapadi.test')->firstOrFail();
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();

        $this->actingAs($admin)->post('/api/v1/reference/ksa/import', ['file' => $this->csv()])->assertOk();

        $this->actingAs($viewer)->getJson('/api/v1/reference/imports')
            ->assertOk()->assertJsonPath('data.0.type', 'ksa');

        $this->actingAs($petugas)->post('/api/v1/reference/ksa/import', ['file' => $this->csv()])
            ->assertForbidden();
    }
}
