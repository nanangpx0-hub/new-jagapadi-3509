<?php

/*
|--------------------------------------------------------------------------
| Cuaca/Iklim Historis Harian per Kecamatan
|--------------------------------------------------------------------------
|
| Sumber `era5`: Open-Meteo Historical Weather API (reanalisis ECMWF ERA5 /
| ERA5-Land), titik pusat kecamatan. Lisensi CC BY 4.0; layanan gratis untuk
| penggunaan non-komersial (<= 10.000 panggilan/hari). Angka adalah ESTIMASI
| reanalisis, bukan pengamatan stasiun BMKG.
| https://open-meteo.com/en/docs/historical-weather-api
|
*/

return [
    'enabled' => (bool) env('CLIMATE_ENABLED', true),

    'era5' => [
        'url' => (string) env('CLIMATE_ERA5_URL', 'https://archive-api.open-meteo.com/v1/archive'),
        'timeout' => (int) env('CLIMATE_ERA5_TIMEOUT', 60),
        // Open-Meteo menghitung permintaan rentang panjang sebagai banyak "panggilan"
        // (±160 untuk 9 tahun x 7 variabel; batas 600/menit) -> jeda 20 detik.
        'request_delay_ms' => (int) env('CLIMATE_ERA5_REQUEST_DELAY_MS', 20000),
        'retries' => 3,
        'retry_base_ms' => 30000,
        // Data akhir masih dapat direvisi: hari-hari terakhir selalu ditarik ulang.
        'refresh_days' => 14,
        'daily' => [
            'precipitation_sum' => 'rain_mm',
            'temperature_2m_max' => 't_max_c',
            'temperature_2m_min' => 't_min_c',
            'temperature_2m_mean' => 't_mean_c',
            'relative_humidity_2m_mean' => 'rh_mean_pct',
            'wind_speed_10m_max' => 'wind_max_kmh',
            'et0_fao_evapotranspiration' => 'et0_mm',
        ],
        'attribution' => 'Sumber: Open-Meteo Historical Weather API (reanalisis ECMWF ERA5), CC BY 4.0 — estimasi, bukan pengamatan BMKG',
    ],

    /*
     | Sumber `chirps`: CHIRPS v2 (UCSB Climate Hazards Center), curah hujan harian
     | satelit + pos hujan, grid 0,05° (±5,5 km), domain publik. Rata-rata per poligon
     | kecamatan (gabungan poligon SLS) dihitung oleh ClimateSERV (NASA/USAID SERVIR).
     | Data final tertunda ±6–8 minggu. https://climateserv.servirglobal.net
     */
    'chirps' => [
        'url' => (string) env('CLIMATE_CHIRPS_URL', 'https://climateserv.servirglobal.net/api'),
        'datatype' => 0,            // 0 = CHIRPS (ClimateSERV)
        'timeout' => 60,
        'poll_interval_ms' => (int) env('CLIMATE_CHIRPS_POLL_MS', 5000),
        'max_wait_seconds' => (int) env('CLIMATE_CHIRPS_MAX_WAIT', 900),
        'request_delay_ms' => (int) env('CLIMATE_CHIRPS_REQUEST_DELAY_MS', 3000),
        'simplify_degrees' => 0.003, // penyederhanaan poligon (±300 m) agar URL tetap ringkas
        'attribution' => 'Sumber: CHIRPS v2 (UCSB Climate Hazards Center) via ClimateSERV (NASA/USAID SERVIR) — estimasi satelit, bukan pengamatan BMKG',
    ],

    /*
     | Pembanding laporan cuaca vs data eksternal (WeatherComparisonService).
     | Flag `cuaca_berbeda_estimasi` dibuat hanya bila SEMUA sumber yang tersedia
     | sepakat bertentangan. Ambang awal — perlu persetujuan BPS/Dinas.
     */
    'comparison' => [
        'wet_conditions' => ['Hujan Lebat', 'Banjir'],
        'wet_min_rain_mm' => 1.0,           // hari itu & sehari sebelumnya
        'dry_day_conditions' => ['Cerah'],
        'dry_max_rain_mm' => 20.0,          // hujan lebat (≥20 mm) di hari "Cerah"
        'drought_conditions' => ['Kekeringan'],
        'drought_max_rain_30d_mm' => 150.0, // 30 hari terakhir
    ],

    'backfill_from' => '2018-01-01',

    'user_agent' => (string) env('CLIMATE_USER_AGENT', 'JAGAPADI-v3/1.0 (+https://jagapadi.my.id)'),
];
