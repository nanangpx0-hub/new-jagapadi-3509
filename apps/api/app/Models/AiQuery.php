<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Satu pertanyaan ke asisten data AI beserta hasilnya.
 *
 * @property int $id
 * @property string $uuid
 * @property int $user_id
 * @property string $question
 * @property string $status
 * @property string|null $answer
 * @property array<int, array<string, mixed>>|null $tool_calls
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 */
class AiQuery extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_RUNNING = 'running';

    public const STATUS_DONE = 'done';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'uuid', 'user_id', 'question', 'status', 'answer', 'agent_id', 'agent_name', 'confidence',
        'classifier', 'tool_calls', 'unverified_numbers', 'llm_calls', 'model', 'duration_ms', 'error', 'started_at', 'finished_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (AiQuery $query): void {
            $query->uuid ??= (string) Str::uuid();
        });
    }

    protected function casts(): array
    {
        return [
            'tool_calls' => 'array',
            'unverified_numbers' => 'array',
            'confidence' => 'float',
            'llm_calls' => 'integer',
            'duration_ms' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
