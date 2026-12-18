<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OptProposal extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'scientific_name',
        'local_name',
        'category',
        'target_crop',
        'attack_signs',
        'description',
        'photo_path',
        'status',
        'reviewed_by',
        'reviewed_at',
        'review_notes',
        'created_opt_id',
    ];

    /** @var list<string> */
    protected $appends = ['photo_url'];

    /** URL publik foto usulan; null untuk usulan lama tanpa foto. */
    protected function photoUrl(): Attribute
    {
        return Attribute::get(
            fn (): ?string => $this->photo_path !== null && $this->photo_path !== ''
                ? '/storage/'.$this->photo_path
                : null,
        );
    }

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
            'reviewed_by' => 'integer',
            'created_opt_id' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return BelongsTo<Opt, $this> */
    public function createdOpt(): BelongsTo
    {
        return $this->belongsTo(Opt::class, 'created_opt_id');
    }
}
