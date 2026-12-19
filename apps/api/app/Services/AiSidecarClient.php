<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Klien HTTP ke sidecar AI (apps/ai). Tidak pernah memanggil LLM langsung. */
final class AiSidecarClient
{
    public function isConfigured(): bool
    {
        return (bool) config('ai.enabled') && (string) config('ai.shared_secret') !== '';
    }

    /**
     * @return array<string, mixed> data jawaban dari sidecar
     *
     * @throws RuntimeException bila sidecar gagal / tidak terjangkau
     */
    public function ask(string $question, string $userToken, int $userId, string $requestId): array
    {
        try {
            $response = Http::baseUrl((string) config('ai.sidecar_url'))
                ->withHeaders(['X-AI-Secret' => (string) config('ai.shared_secret')])
                ->acceptJson()
                ->timeout((int) config('ai.timeout'))
                ->post('/v1/ask', [
                    'question' => $question,
                    'user_token' => $userToken,
                    'user_id' => (string) $userId,
                    'request_id' => $requestId,
                ]);
        } catch (ConnectionException $e) {
            throw new RuntimeException('Sidecar AI tidak terjangkau: '.$e->getMessage(), 0, $e);
        }

        if (! $response->successful()) {
            $detail = (string) ($response->json('detail') ?? $response->body());

            throw new RuntimeException('Sidecar AI HTTP '.$response->status().': '.mb_substr($detail, 0, 400));
        }

        $data = $response->json('data');
        if (! is_array($data) || ! isset($data['answer'])) {
            throw new RuntimeException('Respons sidecar AI tidak valid.');
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function health(): array
    {
        try {
            $response = Http::baseUrl((string) config('ai.sidecar_url'))->acceptJson()->timeout(8)->get('/health');

            return $response->successful()
                ? (array) $response->json()
                : ['status' => 'down', 'detail' => 'HTTP '.$response->status()];
        } catch (ConnectionException) {
            return ['status' => 'down', 'detail' => 'Sidecar AI tidak terjangkau.'];
        }
    }
}
