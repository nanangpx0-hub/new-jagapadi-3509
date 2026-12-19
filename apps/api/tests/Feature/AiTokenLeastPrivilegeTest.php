<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Least privilege token sidecar AI (P1-12/P1-17): token milik admin hanya boleh
 * membaca allowlist endpoint analitik, bukan /api/users maupun /api/audit-logs.
 */
final class AiTokenLeastPrivilegeTest extends TestCase
{
    use DatabaseTransactions;

    private function adminAiToken(): string
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();

        return $admin->createToken('jagapadi-ai-readonly', ['ai:read'], now()->addMinutes(5))->plainTextToken;
    }

    private function asAiToken(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_admin_ai_token_is_forbidden_on_users_and_audit_logs(): void
    {
        $token = $this->adminAiToken();

        $this->asAiToken($token)->getJson('/api/users')
            ->assertStatus(403)
            ->assertJsonPath('code', 'ai_token_forbidden');

        $this->asAiToken($token)->getJson('/api/audit-logs')
            ->assertStatus(403)
            ->assertJsonPath('code', 'ai_token_forbidden');
    }

    public function test_admin_ai_token_can_still_read_analytics_reports(): void
    {
        $token = $this->adminAiToken();

        $this->asAiToken($token)->getJson('/api/reports/metrics')->assertOk();
        $this->asAiToken($token)->getJson('/api/districts')->assertOk();

        // Daftar/detail laporan mentah (berisi data pribadi) tidak dipakai sidecar -> ditolak.
        $this->asAiToken($token)->getJson('/api/reports')
            ->assertStatus(403)
            ->assertJsonPath('code', 'ai_token_forbidden');
    }

    public function test_ai_token_still_rejects_write_methods(): void
    {
        $token = $this->adminAiToken();

        $this->asAiToken($token)->postJson('/api/reports', ['report_type' => 'pest'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'ai_token_read_only');
    }
}
