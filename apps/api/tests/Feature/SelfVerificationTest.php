<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class SelfVerificationTest extends TestCase
{
    use DatabaseTransactions;

    private function laporan(User $operator): Report
    {
        return Report::create([
            'report_type' => 'pest', 'user_id' => $operator->id,
            'status' => Report::STATUS_SUBMITTED,
            'report_date' => '2026-11-04', 'district_id' => District::firstOrFail()->id,
            'commodity' => 'padi',
        ]);
    }

    public function test_pembuat_tidak_boleh_memverifikasi_laporannya_sendiri(): void
    {
        $operator = User::where('email', 'operator@jagapadi.test')->firstOrFail();
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $report = $this->laporan($operator);

        $this->actingAs($operator)->post('/api/reports/'.$report->id.'/verify')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('report');

        $this->actingAs($admin)->post('/api/reports/'.$report->id.'/verify')
            ->assertOk()
            ->assertJsonPath('data.status', Report::STATUS_VERIFIED);
    }

    public function test_pembuat_tidak_boleh_menolak_laporannya_sendiri(): void
    {
        $operator = User::where('email', 'operator@jagapadi.test')->firstOrFail();
        $report = $this->laporan($operator);

        $this->actingAs($operator)->postJson('/api/reports/'.$report->id.'/reject', [
            'reason' => 'Data kurang lengkap',
        ])->assertUnprocessable()->assertJsonValidationErrors('report');
    }

    public function test_override_config_mengizinkan_verifikasi_sendiri(): void
    {
        config()->set('bps.quality.allow_self_verification', true);
        $operator = User::where('email', 'operator@jagapadi.test')->firstOrFail();
        $report = $this->laporan($operator);

        $this->actingAs($operator)->post('/api/reports/'.$report->id.'/verify')->assertOk();
    }
}
