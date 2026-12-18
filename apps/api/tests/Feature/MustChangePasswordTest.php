<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class MustChangePasswordTest extends TestCase
{
    use DatabaseTransactions;

    private function flaggedUser(): User
    {
        $user = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $user->forceFill(['must_change_password' => true, 'password' => Hash::make('password')])->save();

        return $user->fresh() ?? $user;
    }

    public function test_api_tidak_memblokir_akun_walau_kolom_must_change_password_true(): void
    {
        $user = $this->flaggedUser();

        $this->actingAs($user)->getJson('/api/reports')
            ->assertOk();

        $this->actingAs($user)->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.must_change_password', false);

        $inactive = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $inactive->forceFill(['is_active' => false])->save();
        $this->actingAs($inactive)->getJson('/api/reports')
            ->assertStatus(403)
            ->assertJsonPath('code', 'account_deactivated');
    }

    public function test_reset_oleh_admin_memakai_sandi_baru_acak_tanpa_wajib_ganti_sandi(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $target = User::where('email', 'petugas@jagapadi.test')->firstOrFail();

        $response = $this->actingAs($admin)->postJson("/api/users/{$target->id}/reset-password")->assertOk();

        $temporary = (string) $response->json('temporary_password');
        $this->assertGreaterThanOrEqual(12, strlen($temporary));
        $this->assertNotSame('password', $temporary);

        $fresh = $target->fresh();
        $this->assertNotNull($fresh);
        $this->assertFalse($fresh->must_change_password);
        $this->assertTrue(Hash::check($temporary, $fresh->password));
        $this->assertFalse(Hash::check('password', $fresh->password));
    }

    public function test_kata_sandi_baru_tidak_boleh_sama_dengan_lama(): void
    {
        $user = $this->flaggedUser();

        $this->actingAs($user)->postJson('/api/auth/change-password', [
            'current_password' => 'password',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertStatus(422)->assertJsonValidationErrors('password');
    }

    public function test_setelah_ganti_kata_sandi_api_terbuka_lagi(): void
    {
        $user = $this->flaggedUser();

        $this->actingAs($user)->postJson('/api/auth/change-password', [
            'current_password' => 'password',
            'password' => 'Sandi-Baru-Jember-2026',
            'password_confirmation' => 'Sandi-Baru-Jember-2026',
        ])->assertOk();

        $fresh = $user->fresh();
        $this->assertNotNull($fresh);
        $this->assertFalse($fresh->must_change_password);
        $this->actingAs($fresh)->getJson('/api/reports')->assertOk();
    }
}
