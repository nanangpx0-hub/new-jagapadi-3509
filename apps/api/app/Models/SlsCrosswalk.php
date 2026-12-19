<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SlsCrosswalk extends Model
{
    protected $table = 'sls_crosswalk';

    protected $fillable = [
        'old_idsls',
        'old_period',
        'new_idsls',
        'new_period',
        'change_type',
    ];
}
