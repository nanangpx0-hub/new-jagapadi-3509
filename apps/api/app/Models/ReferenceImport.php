<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReferenceImport extends Model
{
    protected $fillable = [
        'type', 'file_name', 'file_sha256', 'rows_total', 'inserted',
        'updated', 'rejected', 'rejected_rows', 'imported_by',
    ];

    protected function casts(): array
    {
        return [
            'rows_total' => 'integer',
            'inserted' => 'integer',
            'updated' => 'integer',
            'rejected' => 'integer',
            'rejected_rows' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function importedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }
}
