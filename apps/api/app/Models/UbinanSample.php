<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UbinanSample extends Model
{
    protected $table = 'ubinan_samples';

    protected $fillable = [
        'tahun',
        'subround',
        'komoditas_kode',
        'district_id',
        'kode_desa_segmen',
        'kode_bs_subsegmen',
        'jenis_sampel',
        'status_dokumen',
        'is_final',
        'bulan_panen',
        'lat',
        'lon',
        'berat_plot_kg',
        'luas_plot_m2',
        'provitas_ku_ha',
        'raw_payload',
        'source_file',
        'source_sha256',
    ];

    protected function casts(): array
    {
        return [
            'tahun' => 'integer',
            'subround' => 'integer',
            'is_final' => 'boolean',
            'bulan_panen' => 'integer',
            'lat' => 'float',
            'lon' => 'float',
            'berat_plot_kg' => 'float',
            'luas_plot_m2' => 'float',
            'provitas_ku_ha' => 'float',
            'raw_payload' => 'array',
        ];
    }

    /** @return BelongsTo<District, $this> */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }
}
