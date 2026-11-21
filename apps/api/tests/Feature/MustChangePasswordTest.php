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

    public function test_api_ditolak_sampai_kata_sandi_diganti(): void
    {
        $user = $this->flaggedUser();

        $this->actingAs($user)->getJson('/api/reports')->assertOk();

        $this->actingAs($user)->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.must_change_password', true);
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
