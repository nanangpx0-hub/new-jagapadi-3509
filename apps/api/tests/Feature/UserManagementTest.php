<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

final class UserManagementTest extends TestCase
{
    use DatabaseTransactions;

    public function test_admin_can_list_users(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();

        $response = $this->actingAs($admin)->getJson('/api/users');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'ok')
            ->assertJsonStructure(['data', 'meta' => ['current_page', 'last_page', 'total']]);
    }

    public function test_non_admin_cannot_list_users(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();

        $this->actingAs($petugas)->getJson('/api/users')->assertStatus(403);
    }

    public function test_admin_can_create_and_deactivate_user(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $email = 'dummy.'.uniqid().'@jagapadi.test';

        $create = $this->actingAs($admin)->postJson('/api/users', [
            'name' => 'Petugas Uji Coba',
            'email' => $email,
            'password' => 'rahasia123',
            'role' => 'petugas',
            'nip' => '199001012024011001',
        ]);

        $create->assertStatus(201)->assertJsonPath('data.email', $email);
        $userId = $create->json('data.id');

        // Nonaktifkan -> login harus ditolak 403
        $this->actingAs($admin)->patchJson("/api/users/{$userId}/toggle-active")->assertStatus(200);

        $login = $this->postJson('/api/auth/login', [
            'email' => $email,
            'password' => 'rahasia123',
        ]);
        $login->assertStatus(403);

        // Aktifkan kembali
        $this->actingAs($admin)->patchJson("/api/users/{$userId}/toggle-active")->assertStatus(200);
    }

    public function test_admin_cannot_delete_own_account(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();

        $this->actingAs($admin)->deleteJson("/api/users/{$admin->id}")->assertStatus(422);
    }

    public function test_admin_biasa_tidak_bisa_membuat_atau_mengubah_superadmin_tetapi_superadmin_bisa(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $superadmin = User::where('email', 'superadmin@jagapadi.test')->firstOrFail();
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();

        // Admin biasa tidak bisa membuat akun superadmin
        $this->actingAs($admin)->postJson('/api/users', [
            'name' => 'Calon Superadmin',
            'email' => 'illegal.sa.'.uniqid().'@jagapadi.test',
            'password' => 'rahasia123',
            'role' => 'superadmin',
        ])->assertStatus(403);

        // Admin biasa tidak bisa memodifikasi/menonaktifkan/reset/hapus akun superadmin
        $this->actingAs($admin)->putJson("/api/users/{$superadmin->id}", ['name' => 'Diubah Admin'])->assertStatus(403);
        $this->actingAs($admin)->patchJson("/api/users/{$superadmin->id}/toggle-active")->assertStatus(403);
        $this->actingAs($admin)->postJson("/api/users/{$superadmin->id}/reset-password")->assertStatus(403);
        $this->actingAs($admin)->deleteJson("/api/users/{$superadmin->id}")->assertStatus(403);

        // Admin biasa tidak bisa mempromosikan akun lain menjadi superadmin
        $this->actingAs($admin)->putJson("/api/users/{$petugas->id}", ['role' => 'superadmin'])->assertStatus(403);

        // Superadmin dapat membuat, mengubah, menonaktifkan, dan menghapus sesama akun superadmin baru
        $email = 'sa.'.uniqid().'@jagapadi.test';
        $created = $this->actingAs($superadmin)->postJson('/api/users', [
            'name' => 'Superadmin Baru',
            'email' => $email,
            'password' => 'rahasia123',
            'role' => 'superadmin',
        ])->assertStatus(201);

        $createdId = (int) $created->json('data.id');
        $this->actingAs($superadmin)->putJson("/api/users/{$createdId}", ['name' => 'Superadmin Diperbarui'])->assertStatus(200);
        $this->actingAs($superadmin)->patchJson("/api/users/{$createdId}/toggle-active")->assertStatus(200);
        $this->actingAs($superadmin)->deleteJson("/api/users/{$createdId}")->assertStatus(200);

        $this->assertTrue($superadmin->can('system.manage'));
        $this->assertFalse($admin->can('system.manage'));
    }

    public function test_admin_can_create_user_with_institution(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $email = 'test.user'.uniqid().'@jagapadi.test';

        $create = $this->actingAs($admin)->postJson('/api/users', [
            'name' => 'Petugas Test',
            'email' => $email,
            'password' => 'rahasia123',
            'role' => 'petugas',
            'institution' => 'dinas_tphp',
        ]);

        $create->assertStatus(201)->assertJsonPath('data.institution', 'dinas_tphp');

        // Filter users by institution
        $response = $this->actingAs($admin)->getJson('/api/users?institution=dinas_tphp&per_page=50');
        $response->assertStatus(200);
        $items = collect($response->json('data'));
        $this->assertTrue($items->contains(fn (array $row): bool => ($row['email'] ?? null) === $email));
        foreach ($items as $row) {
            $this->assertSame('dinas_tphp', $row['institution'] ?? null);
        }
    }

    public function test_admin_can_update_user_institution(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $user = User::create([
            'name' => 'Petugas Lama',
            'email' => 'lama.'.uniqid().'@jagapadi.test',
            'password' => bcrypt('rahasia123'),
            'is_active' => true,
            'role' => 'petugas',
        ]);

        $this->actingAs($admin)->putJson("/api/users/{$user->id}", [
            'institution' => 'dinas_tphp',
        ])->assertStatus(200)->assertJsonPath('data.institution', 'dinas_tphp');

        $user->refresh();
        $this->assertSame('dinas_tphp', $user->institution);
    }

    public function test_penonaktifan_akun_mencabut_token_dan_memblokir_sesi_aktif(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $user = User::create([
            'name' => 'Petugas Aktif',
            'email' => 'aktif.'.uniqid().'@jagapadi.test',
            'password' => bcrypt('rahasia123'),
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $user->assignRole('petugas');

        $token = $user->createToken('uji-aktif')->plainTextToken;
        $this->withToken($token)->getJson('/api/reports')->assertOk();

        // Nonaktifkan akun -> token dicabut & akses langsung ditolak.
        $this->actingAs($admin)->patchJson("/api/users/{$user->id}/toggle-active")->assertOk();

        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/reports')->assertUnauthorized();

        $fresh = $user->fresh();
        $this->assertNotNull($fresh);
        $this->assertFalse($fresh->is_active);
        $this->actingAs($fresh)->getJson('/api/auth/me')
            ->assertForbidden()
            ->assertJsonPath('code', 'account_deactivated');
        $this->actingAs($fresh)->getJson('/api/reports')
            ->assertForbidden()
            ->assertJsonPath('code', 'account_deactivated');
    }
}
