<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\District;
use App\Models\Report;
use App\Models\User;
use App\Services\ReportService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class BusinessScenarioSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Seeder dummy hanya boleh dijalankan di lingkungan local/testing.');
        }

        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();
        $service = app(ReportService::class);
        $date = Carbon::today('Asia/Jakarta')->toDateString();
        $scenarios = [
            ['fertilizer', 'Pupuk Urea langka', [
                'fertilizer_type' => 'Urea',
                'dosage_amount' => 250,
                'dosage_unit' => 'kg/ha',
                'application_method' => 'Tebar',
                'availability_status' => 'Langka',
            ]],
            ['harvest', 'Panen 14.000 kg dari 2 ha (target 7 ton/ha)', [
                'commodity' => 'Padi',
                'variety' => 'Inpari 32',
                'harvest_area_ha' => 2,
                'harvest_volume' => 14000,
                'volume_unit' => 'kg',
                'farmer_price_per_kg' => 6500,
            ]],
            ['weather', 'Banjir berdampak pada 12,5 ha', [
                'weather_condition' => 'Banjir',
                'rainfall_mm' => 180.5,
                'impacted_area_ha' => 12.5,
            ]],
            ['equipment', 'Tiga traktor rusak ringan', [
                'equipment_category' => 'Traktor Roda 2',
                'equipment_name' => 'Traktor Poktan Dummy',
                'unit_count' => 3,
                'condition_status' => 'Rusak Ringan',
                'ownership_group' => 'Poktan Dummy',
            ]],
        ];

        $created = DB::transaction(function () use ($scenarios, $petugas, $district, $date, $service): int {
            $created = 0;
            foreach ($scenarios as $index => [$type, $label, $detail]) {
                foreach ([true, false] as $complete) {
                    $uuid = sprintf('d0000001-0000-4000-8000-%012d', $index * 2 + ($complete ? 1 : 2));
                    if (Report::withTrashed()->where('client_uuid', $uuid)->exists()) {
                        continue;
                    }

                    $payload = [
                        'client_uuid' => $uuid,
                        'report_type' => $type,
                        'action' => 'draft',
                        'report_date' => $date,
                        'district_id' => $district->id,
                        'location_name' => '[DUMMY] '.$label,
                        'notes' => $complete
                            ? 'Draf dengan detail lengkap. Tambahkan foto uji sebelum submit.'
                            : 'Draf tanpa detail domain. Uji penolakan submit setelah menambahkan foto.',
                    ];
                    if ($complete) {
                        $payload[$type.'_detail'] = $detail;
                    }

                    $service->createReport($payload, $petugas, '127.0.0.1');
                    $created++;
                }
            }

            return $created;
        });

        $this->command?->info("Draf dummy baru: {$created}. Draf yang sudah ada tidak diubah.");
    }
}
