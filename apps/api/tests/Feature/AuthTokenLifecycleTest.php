<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class AuthTokenLifecycleTest extends TestCase
{
    use DatabaseTransactions;

    private function user(): User
    {
        return User::where('email', 'petugas@jagapadi.test')->firstOrFail();
    }

    public function test_login_twice_leaves_single_auth_token(): void
    {
        $user = $this->user();

        // Token bernama lain milik user harus tetap hidup setelah login.
        $user->createToken('sidecar-token')->plainTextToken;

        $this->postJson('/api/auth/login', [
            'email' => 'petugas@jagapadi.test',
            'password' => 'password',
        ])->assertOk();

        $this->postJson('/api/auth/login', [
            'email' => 'petugas@jagapadi.test',
            'password' => 'password',
        ])->assertOk();

        $this->assertSame(1, $user->tokens()->where('name', 'jagapadi-auth-token')->count());
        $this->assertSame(1, $user->tokens()->where('name', 'sidecar-token')->count());
    }

    public function test_sanctum_expiration_is_configured(): void
    {
        $this->assertNotNull(config('sanctum.expiration'));
    }
}
