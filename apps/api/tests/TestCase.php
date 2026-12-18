<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Akun seeder di database lokal ditandai wajib ganti kata sandi (keamanan akses publik).
        // Tes memakai akun yang sama; matikan flag HANYA di dalam transaksi tes (di-rollback otomatis),
        // sehingga data live tidak berubah. MustChangePasswordTest menyalakan flag-nya sendiri.
        $traits = class_uses_recursive(static::class);
        if (isset($traits[DatabaseTransactions::class]) || isset($traits[RefreshDatabase::class])) {
            User::query()->where('must_change_password', true)->update(['must_change_password' => false]);
        }
    }
}
