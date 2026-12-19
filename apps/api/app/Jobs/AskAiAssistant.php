<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\AiQuery;
use App\Models\User;
use App\Services\AiSidecarClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Proses satu pertanyaan asisten AI di queue.
 *
 * Asinkron agar (1) request HTTP pengguna tidak tertahan selama inferensi LLM,
 * dan (2) tidak terjadi deadlock ketika sidecar memanggil balik API ini pada
 * server PHP satu-worker (`php artisan serve`).
 */
final class AskAiAssistant implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 150;

    public function __construct(public readonly int $aiQueryId)
    {
        $this->timeout = (int) config('ai.timeout') + 30;
        // Antrean terpisah: inferensi LLM yang lambat tidak menahan job lain (BMKG, BPS, notifikasi).
        $this->onQueue((string) config('ai.queue'));
    }

    public function handle(AiSidecarClient $client): void
    {
        $query = AiQuery::find($this->aiQueryId);
        if (! $query || $query->status !== AiQuery::STATUS_PENDING) {
            return;
        }

        /** @var User $user */
        $user = $query->user;
        $query->update(['status' => AiQuery::STATUS_RUNNING, 'started_at' => now()]);

        // Token read-only berumur pendek atas nama penanya. Middleware `ai.readonly`
        // membatasinya ke GET/HEAD pada allowlist endpoint analitik (bukan users/audit-logs).
        $token = $user->createToken(
            (string) config('ai.token_name'),
            ['ai:read'],
            now()->addMinutes((int) config('ai.token_ttl_minutes')),
        );

        try {
            $data = $client->ask($query->question, $token->plainTextToken, $user->id, $query->uuid);

            $query->update([
                'status' => AiQuery::STATUS_DONE,
                'answer' => (string) $data['answer'],
                'agent_id' => $data['agent_id'] ?? null,
                'agent_name' => $data['agent_name'] ?? null,
                'confidence' => isset($data['confidence']) ? (float) $data['confidence'] : null,
                'classifier' => $data['classifier'] ?? null,
                'tool_calls' => is_array($data['tool_calls'] ?? null) ? $data['tool_calls'] : [],
                'unverified_numbers' => is_array($data['unverified_numbers'] ?? null) ? $data['unverified_numbers'] : [],
                'llm_calls' => isset($data['llm_calls']) ? (int) $data['llm_calls'] : null,
                'model' => $data['model'] ?? null,
                'duration_ms' => isset($data['duration_ms']) ? (int) $data['duration_ms'] : null,
                'finished_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::warning('Asisten AI gagal', ['ai_query' => $query->uuid, 'error' => $e->getMessage()]);
            $query->update([
                'status' => AiQuery::STATUS_FAILED,
                'error' => mb_substr($e->getMessage(), 0, 1000),
                'finished_at' => now(),
            ]);
        } finally {
            $token->accessToken->delete();
        }
    }

    public function failed(?Throwable $e): void
    {
        AiQuery::whereKey($this->aiQueryId)
            ->whereIn('status', [AiQuery::STATUS_PENDING, AiQuery::STATUS_RUNNING])
            ->update([
                'status' => AiQuery::STATUS_FAILED,
                'error' => mb_substr($e?->getMessage() ?? 'Job gagal/timeout.', 0, 1000),
                'finished_at' => now(),
            ]);
    }
}
