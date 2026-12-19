<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AiQuery;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/** Asisten data AI (P0): alur antrean, isolasi token read-only, dan kegagalan sidecar. */
final class AiAssistantTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'ai.enabled' => true,
            'ai.shared_secret' => 'TEST_ai_secret',
            'ai.sidecar_url' => 'http://ai-sidecar.test',
            'ai.rate_per_minute' => 6,
        ]);
        foreach (['viewer', 'petugas'] as $role) {
            RateLimiter::clear('ai-ask:'.$this->user($role)->id);
        }
    }

    private function user(string $role): User
    {
        return User::where('email', "{$role}@jagapadi.test")->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function sidecarAnswer(): array
    {
        return ['status' => 'ok', 'data' => [
            'answer' => 'Besok di Ambulu diprakirakan hujan ringan. Sumber: BMKG.',
            'agent_id' => 'agen-cuaca-iklim',
            'agent_name' => 'Agen Cuaca Iklim',
            'confidence' => 0.9,
            'classifier' => 'keyword',
            'tool_calls' => [['name' => 'prakiraan_cuaca_bmkg', 'arguments' => ['kecamatan' => 'Ambulu'], 'status' => 'ok', 'duration_ms' => 40, 'source' => 'BMKG']],
            'unverified_numbers' => ['1.206.000'],
            'llm_calls' => 2,
            'model' => 'qwen2.5:3b',
            'duration_ms' => 1234,
        ]];
    }

    public function test_disabled_feature_returns_503(): void
    {
        config(['ai.enabled' => false]);

        $this->actingAs($this->user('viewer'))
            ->postJson('/api/v1/ai/queries', ['question' => 'Cuaca Ambulu besok?'])
            ->assertStatus(503)->assertJsonPath('code', 'ai_disabled');
    }

    public function test_question_is_answered_via_sidecar_with_short_lived_readonly_token(): void
    {
        $user = $this->user('viewer');
        $seen = [];
        Http::fake(['ai-sidecar.test/*' => function (HttpRequest $request) use (&$seen) {
            $token = PersonalAccessToken::findToken((string) $request['user_token']);
            $seen = [
                'secret' => $request->header('X-AI-Secret')[0] ?? null,
                'token_name' => $token?->name,
                'token_user' => $token?->tokenable_id,
                'token_expires' => $token?->expires_at,
            ];

            return Http::response($this->sidecarAnswer());
        }]);

        $response = $this->actingAs($user)
            ->postJson('/api/v1/ai/queries', ['question' => 'Bagaimana prakiraan cuaca di Ambulu besok?'])
            ->assertStatus(202);
        $id = (string) $response->json('data.id');

        $this->assertSame('TEST_ai_secret', $seen['secret']);
        $this->assertSame('jagapadi-ai-readonly', $seen['token_name']);
        $this->assertSame($user->id, $seen['token_user']);
        $this->assertNotNull($seen['token_expires']);
        // Token sidecar dihapus setelah job selesai.
        $this->assertSame(0, PersonalAccessToken::where('name', 'jagapadi-ai-readonly')->where('tokenable_id', $user->id)->count());

        $this->getJson("/api/v1/ai/queries/{$id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'done')
            ->assertJsonPath('data.agent.id', 'agen-cuaca-iklim')
            ->assertJsonPath('data.sources.0', 'BMKG')
            ->assertJsonPath('data.tool_calls.0.name', 'prakiraan_cuaca_bmkg')
            ->assertJsonPath('data.unverified_numbers.0', '1.206.000')
            ->assertJsonMissingPath('data.tool_calls.0.arguments')
            ->assertJson(['data' => ['disclaimer' => config('ai.disclaimer')]]);

        $this->getJson('/api/v1/ai/queries')->assertOk()->assertJsonPath('data.0.id', $id);
    }

    public function test_other_users_cannot_read_a_query(): void
    {
        Http::fake(['ai-sidecar.test/*' => Http::response($this->sidecarAnswer())]);
        $id = (string) $this->actingAs($this->user('viewer'))
            ->postJson('/api/v1/ai/queries', ['question' => 'Harga beras medium minggu ini?'])
            ->json('data.id');

        $this->actingAs($this->user('petugas'))->getJson("/api/v1/ai/queries/{$id}")->assertNotFound();
    }

    public function test_sidecar_failure_marks_query_failed_and_revokes_token(): void
    {
        $user = $this->user('viewer');
        Http::fake(['ai-sidecar.test/*' => Http::response(['detail' => 'LLM timeout'], 502)]);

        $id = (string) $this->actingAs($user)
            ->postJson('/api/v1/ai/queries', ['question' => 'Inflasi Jember tahun ini?'])
            ->assertStatus(202)->json('data.id');

        $query = AiQuery::where('uuid', $id)->firstOrFail();
        $this->assertSame(AiQuery::STATUS_FAILED, $query->status);
        $this->assertStringContainsString('LLM timeout', (string) $query->error);
        $this->assertSame(0, PersonalAccessToken::where('name', 'jagapadi-ai-readonly')->where('tokenable_id', $user->id)->count());
        // Detail error internal tidak dibocorkan ke klien.
        $this->getJson("/api/v1/ai/queries/{$id}")->assertJsonPath('data.error', 'Asisten AI gagal memproses pertanyaan.');
    }

    public function test_ai_token_is_read_only_and_cannot_call_ai_endpoints(): void
    {
        $token = $this->user('petugas')->createToken('jagapadi-ai-readonly', ['ai:read'], now()->addMinutes(5))->plainTextToken;

        $this->withToken($token)->getJson('/api/auth/me')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson('/api/reports', ['report_type' => 'pest'])
            ->assertStatus(403)->assertJsonPath('code', 'ai_token_read_only');
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/ai/queries')
            ->assertStatus(403)->assertJsonPath('code', 'ai_token_read_only');
    }

    public function test_normal_login_token_is_not_restricted(): void
    {
        $token = $this->user('petugas')->createToken('jagapadi-auth-token')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/ai/queries')->assertOk();
    }

    public function test_validation_and_rate_limit(): void
    {
        Http::fake(['ai-sidecar.test/*' => Http::response($this->sidecarAnswer())]);
        config(['ai.rate_per_minute' => 1]);
        $user = $this->user('viewer');

        $this->actingAs($user)->postJson('/api/v1/ai/queries', ['question' => 'a'])->assertStatus(422);
        $this->actingAs($user)->postJson('/api/v1/ai/queries', ['question' => 'Cuaca Puger?'])->assertStatus(202);
        $this->actingAs($user)->postJson('/api/v1/ai/queries', ['question' => 'Cuaca Puger lagi?'])
            ->assertStatus(429)->assertJsonPath('code', 'ai_rate_limited');
    }

    public function test_status_endpoint_reports_sidecar_health(): void
    {
        Http::fake(['ai-sidecar.test/health' => Http::response(['status' => 'ok', 'model' => 'qwen2.5:3b'])]);

        $this->actingAs($this->user('viewer'))->getJson('/api/v1/ai/status')
            ->assertOk()
            ->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.sidecar.status', 'ok');
    }
}
