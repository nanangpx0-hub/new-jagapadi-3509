<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\AskAiAssistant;
use App\Models\AiQuery;
use App\Models\User;
use App\Services\AiSidecarClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Asisten data AI (P0): tanya-jawab read-only atas data JAGAPADI.
 * Alur asinkron: POST membuat antrean → klien polling GET hingga status done/failed.
 */
final class AiAssistantController extends Controller
{
    public function __construct(private readonly AiSidecarClient $client) {}

    /** Status fitur & kesiapan sidecar/LLM. */
    public function status(): JsonResponse
    {
        $enabled = $this->client->isConfigured();

        return response()->json([
            'status' => 'ok',
            'data' => [
                'enabled' => $enabled,
                'sidecar' => $enabled ? $this->client->health() : null,
                'disclaimer' => config('ai.disclaimer'),
            ],
        ]);
    }

    /** Ajukan pertanyaan (diproses di queue). */
    public function ask(Request $request): JsonResponse
    {
        if (! $this->client->isConfigured()) {
            return response()->json([
                'message' => 'Asisten AI belum diaktifkan di server ini.',
                'code' => 'ai_disabled',
            ], 503);
        }

        $validated = $request->validate([
            'question' => ['required', 'string', 'min:3', 'max:'.(int) config('ai.max_question_length')],
        ]);

        /** @var User $user */
        $user = $request->user();

        $key = 'ai-ask:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, (int) config('ai.rate_per_minute'))) {
            return response()->json([
                'message' => 'Terlalu banyak pertanyaan. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.',
                'code' => 'ai_rate_limited',
            ], 429);
        }
        RateLimiter::hit($key, 60);

        $query = AiQuery::create([
            'user_id' => $user->id,
            'question' => trim($validated['question']),
            'status' => AiQuery::STATUS_PENDING,
        ]);

        activity('ai')->causedBy($user)->performedOn($query)->event('ask')
            ->log('Pengguna mengajukan pertanyaan ke asisten AI.');

        AskAiAssistant::dispatch($query->id);

        return response()->json([
            'status' => 'ok',
            'data' => $this->present($query->fresh() ?? $query),
        ], 202);
    }

    /** Ambil hasil pertanyaan milik sendiri. */
    public function show(Request $request, AiQuery $aiQuery): JsonResponse
    {
        if ($aiQuery->user_id !== $request->user()?->id) {
            abort(404);
        }

        return response()->json(['status' => 'ok', 'data' => $this->present($aiQuery)]);
    }

    /** Riwayat pertanyaan milik sendiri (terbaru dulu). */
    public function index(Request $request): JsonResponse
    {
        $rows = AiQuery::where('user_id', $request->user()?->id)
            ->latest('id')->limit(20)->get();

        return response()->json([
            'status' => 'ok',
            'data' => $rows->map(fn (AiQuery $q) => $this->present($q))->values(),
        ]);
    }

    /** @return array<string, mixed> */
    private function present(AiQuery $q): array
    {
        return [
            'id' => $q->uuid,
            'question' => $q->question,
            'status' => $q->status,
            'answer' => $q->answer,
            'agent' => $q->agent_id ? ['id' => $q->agent_id, 'name' => $q->agent_name] : null,
            'confidence' => $q->confidence,
            'classifier' => $q->classifier,
            'sources' => collect($q->tool_calls ?? [])->pluck('source')->filter()->unique()->values(),
            'tool_calls' => collect($q->tool_calls ?? [])->map(fn (array $t) => [
                'name' => $t['name'] ?? null,
                'status' => $t['status'] ?? null,
                'duration_ms' => $t['duration_ms'] ?? null,
            ])->values(),
            // Angka yang tidak terverifikasi terhadap data sumber; klien wajib menampilkan peringatan.
            'unverified_numbers' => $q->unverified_numbers ?? [],
            'model' => $q->model,
            'duration_ms' => $q->duration_ms,
            'error' => $q->status === AiQuery::STATUS_FAILED ? 'Asisten AI gagal memproses pertanyaan.' : null,
            'disclaimer' => config('ai.disclaimer'),
            'created_at' => $q->created_at?->toIso8601String(),
            'finished_at' => $q->finished_at?->toIso8601String(),
        ];
    }
}
