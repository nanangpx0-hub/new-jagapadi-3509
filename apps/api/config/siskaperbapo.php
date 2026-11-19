<?php

/*
|--------------------------------------------------------------------------
| SISKAPERBAPO — Harga Bahan Pokok Jawa Timur (Disperindag Jatim)
|--------------------------------------------------------------------------
|
| Situs tidak menyediakan API/ekspor; tabel harga diambil dari potongan HTML
| `POST /harga/tabel.nodesign` (tanggal, kabkota, pasar). Ambil dengan sopan:
| satu koneksi, jeda >= 2 detik, User-Agent jelas, HTML mentah disimpan agar
| tidak perlu menarik ulang. Atribusi "Sumber: SISKAPERBAPO Disperindag Jatim".
|
*/

return [
    'enabled' => (bool) env('SISKAPERBAPO_ENABLED', true),

    'base_url' => (string) env('SISKAPERBAPO_BASE_URL', 'https://siskaperbapo.jatimprov.go.id'),

    'kabkota' => (string) env('SISKAPERBAPO_KABKOTA', 'jemberkab'),

    'timeout' => (int) env('SISKAPERBAPO_TIMEOUT', 30),
    'request_delay_ms' => (int) env('SISKAPERBAPO_REQUEST_DELAY_MS', 2000),
    'retries' => (int) env('SISKAPERBAPO_RETRIES', 3),
    'retry_base_ms' => (int) env('SISKAPERBAPO_RETRY_BASE_MS', 5000),

    'user_agent' => (string) env('SISKAPERBAPO_USER_AGENT', 'JAGAPADI-v3/1.0 (+https://jagapadi.my.id; analisis statistik pertanian Kab. Jember)'),

    // Data tersedia sejak awal 2018 (diuji 2018-01-15).
    'backfill_from' => '2018-01-01',

    // HTML mentah (gzip) di storage/app/ext/siskaperbapo/{kabkota}/{tahun}/{tanggal}.html.gz
    'raw_disk_path' => 'ext/siskaperbapo',

    'attribution' => 'Sumber: SISKAPERBAPO, Dinas Perindustrian dan Perdagangan Provinsi Jawa Timur',

    // Pencilan "lonjakan yang kembali" (kemungkinan salah input di sumber):
    // menyimpang > threshold dari harga sebelumnya selama <= max_run pengamatan,
    // lalu kembali ke dekat harga acuan. Lonjakan yang bertahan tidak ditandai.
    'outlier' => [
        'threshold' => 0.6,
        'max_run' => 3,
        'max_gap_days' => 7,
        // Dianggap "kembali" bila harga sesudahnya <= 30% dari harga acuan.
        'return_tolerance' => 0.3,
    ],

    /*
     | Pemetaan ID komoditas SISKAPERBAPO (data-commodity-id, stabil sejak 2018)
     | ke kode analisis JAGAPADI. `komoditas` = kode tabel `commodities` bila relevan.
     | Item lain tetap disimpan dengan kode null.
     */
    'commodity_map' => [
        2 => ['kode' => 'beras_premium', 'komoditas' => 'padi'],
        4 => ['kode' => 'beras_medium', 'komoditas' => 'padi'],
        25 => ['kode' => 'jagung_pipilan_kering', 'komoditas' => 'jagung'],
        32 => ['kode' => 'kedelai_impor', 'komoditas' => 'kedelai'],
        33 => ['kode' => 'kedelai_lokal', 'komoditas' => 'kedelai'],
        37 => ['kode' => 'cabai_merah_keriting', 'komoditas' => 'cabai'],
        38 => ['kode' => 'cabai_merah_besar', 'komoditas' => 'cabai_besar'],
        50 => ['kode' => 'cabai_rawit_merah', 'komoditas' => 'cabai_rawit'],
        39 => ['kode' => 'bawang_merah', 'komoditas' => 'bawang_merah'],
        49 => ['kode' => 'bawang_putih', 'komoditas' => null],
        41 => ['kode' => 'kacang_hijau', 'komoditas' => null],
        42 => ['kode' => 'kacang_tanah', 'komoditas' => null],
        43 => ['kode' => 'ketela_pohon', 'komoditas' => null],
        44 => ['kode' => 'kubis', 'komoditas' => 'hortikultura'],
        45 => ['kode' => 'kentang', 'komoditas' => 'hortikultura'],
        46 => ['kode' => 'tomat', 'komoditas' => 'hortikultura'],
        47 => ['kode' => 'wortel', 'komoditas' => 'hortikultura'],
        48 => ['kode' => 'buncis', 'komoditas' => 'hortikultura'],
        7 => ['kode' => 'gula_kristal_putih', 'komoditas' => 'tebu'],
        13 => ['kode' => 'daging_ayam_ras', 'komoditas' => null],
        16 => ['kode' => 'telur_ayam_ras', 'komoditas' => null],
        84 => ['kode' => 'pupuk_kcl_nonsubsidi', 'komoditas' => null],
        85 => ['kode' => 'pupuk_npk_nonsubsidi', 'komoditas' => null],
        86 => ['kode' => 'pupuk_sp36_nonsubsidi', 'komoditas' => null],
        87 => ['kode' => 'pupuk_urea_nonsubsidi', 'komoditas' => null],
        88 => ['kode' => 'pupuk_za_nonsubsidi', 'komoditas' => null],
    ],
];
