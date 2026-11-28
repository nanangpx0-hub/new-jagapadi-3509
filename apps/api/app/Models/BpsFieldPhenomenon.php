<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BpsFieldPhenomenon extends Model
{
    protected $table = 'bps_field_phenomena';

    protected $fillable = [
        'sumber',
        'tanggal_pelaksanaan',
        'submitted_at',
        'district_id',
        'kecamatan_nama',
        'desa_nama',
        'id_segmen',
        'nks',
        'jenis_sampel',
        'komoditas',
        'fenomena_titik',
        'fenomena_sekitar',
        'source_file',
        'source_sha256',
        'row_hash',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_pelaksanaan' => 'date:Y-m-d',
            'submitted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<District, $this> */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }
}
