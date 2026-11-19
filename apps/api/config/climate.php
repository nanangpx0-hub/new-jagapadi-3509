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

    'backfill_from' => '2018-01-01',

    'user_agent' => (string) env('CLIMATE_USER_AGENT', 'JAGAPADI-v3/1.0 (+https://jagapadi.my.id)'),
];
