<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class EventDateTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array<string, mixed> */
    private function payload(string $reportDate, ?string $eventDate = null): array
    {
        return array_filter([
            'report_type' => 'pest',
            'action' => 'draft',
            'report_date' => $reportDate,
            'commodity' => 'padi',
            'district_id' => District::firstOrFail()->id,
            'event_date' => $eventDate,
        ], static fn ($value): bool => $value !== null);
    }

    public function test_tanggal_kejadian_menentukan_triwulan_rekap(): void
    {
        $operator = User::where('email', 'operator@jagapadi.test')->firstOrFail();
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::firstOrFail();

        $response = $this->actingAs($operator)->postJson('/api/reports', $this->payload('2087-04-03', '2087-03-28'));
        $response->assertCreated()
            ->assertJsonPath('data.event_date', '2087-03-28')
            ->assertJsonPath('data.quarter', 1)
            ->assertJsonPath('data.subround', 1);
        Report::where('id', $response->json('data.id'))->update(['status' => Report::STATUS_VERIFIED]);

        $q1 = $this->actingAs($admin)->getJson('/api/phenomena/summary?year=2087&quarter=1')->assertOk()->json('data');
        $q2 = $this->actingAs($admin)->getJson('/api/phenomena/summary?year=2087&quarter=2')->assertOk()->json('data');

        $this->assertEquals(1, $q1['regency']['total_reports']);
        $this->assertEquals(0, $q2['regency']['total_reports']);
    }

    public function test_default_event_date_sama_dengan_tanggal_laporan(): void
    {
        $operator = User::where('email', 'operator@jagapadi.test')->firstOrFail();

        $response = $this->actingAs($operator)->postJson('/api/reports', $this->payload('2087-06-10'));
        $response->assertCreated()->assertJsonPath('data.event_date', '2087-06-10');
    }

    public function test_validasi_event_date(): void
    {
        $operator = User::where('email', 'operator@jagapadi.test')->firstOrFail();

        $this->actingAs($operator)->postJson('/api/reports', $this->payload('2087-06-10', '2087-06-11'))
            ->assertUnprocessable()->assertJsonValidationErrors('event_date');

        $this->actingAs($operator)->postJson('/api/reports', $this->payload('2087-06-10', '2086-01-01'))
            ->assertUnprocessable()->assertJsonValidationErrors('event_date');
    }
}
