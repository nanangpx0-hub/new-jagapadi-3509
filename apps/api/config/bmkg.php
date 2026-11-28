<?php

/*
|--------------------------------------------------------------------------
| Integrasi Data Terbuka BMKG
|--------------------------------------------------------------------------
|
| Prakiraan cuaca per desa (adm4 = kode Kemendagri) dari API publik BMKG.
| Bukan scraping HTML. Atribusi "Sumber: BMKG" WAJIB ditampilkan di aplikasi.
| Batas BMKG: 60 permintaan/menit/IP — jeda default 1,1 detik (±54/menit).
| Rujukan: https://data.bmkg.go.id/prakiraan-cuaca/
|
*/

return [
    'enabled' => (bool) env('BMKG_ENABLED', true),

    'forecast_url' => (string) env('BMKG_FORECAST_URL', 'https://api.bmkg.go.id/publik/prakiraan-cuaca'),

    'timeout' => (int) env('BMKG_TIMEOUT', 20),

    // Jeda antar-permintaan (milidetik) agar tetap di bawah 60/menit.
    'request_delay_ms' => (int) env('BMKG_REQUEST_DELAY_MS', 1100),

    // Percobaan ulang untuk 429/5xx/koneksi gagal (jeda dasar dalam milidetik, eksponensial).
    'retries' => (int) env('BMKG_RETRIES', 3),
    'retry_base_ms' => (int) env('BMKG_RETRY_BASE_MS', 2000),

    // User-Agent generik (tanpa data pribadi).
    'user_agent' => (string) env('BMKG_USER_AGENT', 'JAGAPADI-v3/1.0 (+https://jagapadi.my.id)'),

    // Slot prakiraan 3-jam disimpan selama N hari setelah waktu berlakunya.
    'retention_days' => (int) env('BMKG_RETENTION_DAYS', 30),

    // Jadwal penarikan (WIB). BMKG memperbarui 2x sehari (analisis 00 & 12 UTC).
    'schedule_times' => ['07:30', '19:30'],

    'attribution' => 'Sumber: BMKG (Badan Meteorologi, Klimatologi, dan Geofisika)',

    /*
     | Peringatan dini cuaca (nowcasting, CAP 1.2). RSS memuat seluruh Indonesia;
     | hanya kode provinsi pada `province_codes` (CJT = Jawa Timur) yang diunduh
     | detailnya. Kecamatan Jember terdampak ditentukan spasial (poligon CAP
     | beririsan dengan poligon SLS). https://data.bmkg.go.id/peringatan-dini-cuaca/
     */
    'alerts' => [
        'enabled' => (bool) env('BMKG_ALERTS_ENABLED', true),
        'rss_url' => (string) env('BMKG_ALERTS_RSS_URL', 'https://www.bmkg.go.id/alerts/nowcast/id'),
        'province_codes' => ['CJT'],
        'request_delay_ms' => 1100,
        // Peran yang diberi notifikasi in-app bila kecamatan tugasnya terdampak.
        'notify_roles' => ['petugas'],
    ],
];
