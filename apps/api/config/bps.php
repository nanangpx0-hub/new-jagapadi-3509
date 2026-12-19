<?php

declare(strict_types=1);

/**
 * Pusat konfigurasi metodologi BPS Kabupaten Jember (3509).
 *
 * ATURAN WAJIB #4: semua angka/format metodologi BPS (faktor konversi, format ID
 * segmen, daftar kode fase, batas kewajaran, HPP, dll.) HARUS didefinisikan di
 * file ini, dapat dioverride lewat .env (variabel BPS_*), diberi komentar
 * "KONFIRMASI BPS 3509", dan dicatat di docs/bps/KONFIRMASI-METODOLOGI.md.
 *
 * Semua nilai di bawah adalah DEFAULT SEMENTARA dan bukan angka resmi BPS.
 */
return [
    'pdrb' => [
        // KONFIRMASI BPS 3509: struktur Lapangan Usaha A (Kategori A BPS) — J-6.
        // Komoditas tanpa sumber data di JAGAPADI tetap ditampilkan sebagai tidak_tercakup.
        'subkategori' => [
            'A.1.a' => ['nama' => 'A.1.a Tanaman Pangan', 'komoditas' => ['padi', 'jagung', 'kedelai', 'edamame']],
            'A.1.b' => ['nama' => 'A.1.b Tanaman Hortikultura Semusim', 'komoditas' => ['cabai', 'cabai_rawit', 'cabai_besar', 'bawang_merah']],
            'A.1.c' => ['nama' => 'A.1.c Perkebunan Semusim', 'komoditas' => ['tembakau', 'tebu']],
            'A.1.d' => ['nama' => 'A.1.d Hortikultura Tahunan', 'komoditas' => ['jeruk', 'buah_naga', 'pisang', 'hortikultura']],
            'A.1.e' => ['nama' => 'A.1.e Perkebunan Tahunan', 'komoditas' => ['kopi', 'kakao', 'karet', 'kelapa']],
            'A.1.f' => ['nama' => 'A.1.f Peternakan', 'komoditas' => []],
            'A.1.g' => ['nama' => 'A.1.g Jasa Pertanian & Perburuan', 'komoditas' => []],
            'A.2' => ['nama' => 'A.2 Kehutanan', 'komoditas' => []],
            'A.3' => ['nama' => 'A.3 Perikanan', 'komoditas' => []],
        ],
        'tidak_tercakup_catatan' => 'Tidak dicakup oleh laporan lapangan JAGAPADI',
        // KONFIRMASI BPS 3509: ambang label kekuatan bukti lapangan PDRB (J-8).
        'evidence_thresholds' => [
            'kuat' => ['jumlah_laporan' => 10, 'jumlah_kecamatan' => 5, 'pangsa_luas_ksa_pct' => 25.0],
            'sedang' => ['jumlah_laporan' => 3, 'jumlah_kecamatan' => 2, 'pangsa_luas_ksa_pct' => 5.0],
        ],
    ],

    'monitoring' => [
        // KONFIRMASI BPS 3509: default sementara ambang backlog verifikasi (hari, J-7).
        'backlog_days' => (int) env('BPS_MONITORING_BACKLOG_DAYS', 7),
    ],

    'quality' => [
        // KONFIRMASI BPS 3509: default sementara larangan verifikasi laporan sendiri (four-eyes, J-4).
        'allow_self_verification' => (bool) env('BPS_ALLOW_SELF_VERIFICATION', false),
        // Laporan akun uji (email *.test, mis. akun DUMMY_) tidak boleh masuk statistik resmi
        // di luar local/testing. Setel true hanya untuk server pelatihan/staging.
        'allow_test_account_verification' => (bool) env('BPS_ALLOW_TEST_ACCOUNT_VERIFICATION', false),
    ],

    'calendar' => [
        // KONFIRMASI BPS 3509: kalender musim tanam Jember (J-9).
        // MT I melintasi tahun: Okt tahun N s.d. Mar tahun N+1.
        'musim_tanam' => [
            1 => ['nama' => 'MT I', 'start_month' => 10, 'end_month' => 3],
            2 => ['nama' => 'MT II', 'start_month' => 4, 'end_month' => 7],
            3 => ['nama' => 'MT III', 'start_month' => 8, 'end_month' => 9],
        ],
    ],

    'period' => [
        // KONFIRMASI BPS 3509: default sementara batas keterlambatan input tanggal kejadian
        // terhadap tanggal laporan (hari). J-2.
        'max_event_lag_days' => (int) env('BPS_PERIOD_MAX_EVENT_LAG_DAYS', 45),
    ],

    'conversion' => [
        // KONFIRMASI BPS 3509: default sementara faktor GKP -> GKG (umum dipakai 0,80-0,87).
        'gkp_to_gkg' => (float) env('BPS_CONVERSION_GKP_TO_GKG', 0.83),

        // KONFIRMASI BPS 3509: default sementara luas plot ubinan baku 2,5 m x 2,5 m = 6,25 m2.
        'ubinan_plot_m2' => (float) env('BPS_CONVERSION_UBINAN_PLOT_M2', 6.25),
    ],

    'ksa' => [
        // KONFIRMASI BPS 3509: default sementara pola ID segmen KSA 9 digit + opsional subsegmen [A-C][1-3].
        'segment_regex' => (string) env('BPS_KSA_SEGMENT_REGEX', '/^\d{9}(-[A-C][1-3])?$/'),

        // KONFIRMASI BPS 3509: default sementara panjang prefiks kode kecamatan pada ID segmen.
        // FIX-6: districts.code di DB berformat 7 digit (3509xxx), jadi default 7.
        // Kompatibilitas dengan konvensi 6 digit tetap ditangani di ReportService::segmentMismatch().
        'segment_prefix_length' => (int) env('BPS_KSA_SEGMENT_PREFIX_LENGTH', 7),

        // KONFIRMASI BPS 3509: default sementara 'warning' (ragu -> tandai is_segment_mismatch, bukan tolak).
        'segment_prefix_match' => (string) env('BPS_KSA_SEGMENT_PREFIX_MATCH', 'warning'),

        // KONFIRMASI BPS 3509: teks label indikatif KSA tingkat kecamatan (bukan angka resmi BPS).
        'level_note' => 'Estimasi KSA tingkat kecamatan bersifat indikatif, bukan angka resmi BPS.',
    ],

    'crosscheck' => [
        // KONFIRMASI BPS 3509: default sementara ambang minimum puso KSA (ha) untuk memicu under-reporting.
        'min_puso_ha' => (float) env('BPS_CROSSCHECK_MIN_PUSO_HA', 10.0),

        // KONFIRMASI BPS 3509: default sementara rasio minimum luas laporan lapangan terhadap puso KSA (%).
        'under_reporting_ratio_pct' => (float) env('BPS_CROSSCHECK_UNDER_REPORTING_RATIO_PCT', 25.0),

        // KONFIRMASI BPS 3509: default sementara rasio maksimum luas terdampak terhadap LBS kecamatan (%).
        'over_reporting_lbs_pct' => (float) env('BPS_CROSSCHECK_OVER_REPORTING_LBS_PCT', 10.0),

        // KONFIRMASI BPS 3509: default sementara deviasi luas panen laporan vs KSA (%).
        'harvest_deviation_pct' => (float) env('BPS_CROSSCHECK_HARVEST_DEVIATION_PCT', 20.0),
    ],

    'dedup' => [
        // KONFIRMASI BPS 3509: default sementara strategi deduplikasi luas: 'max' atau 'sum'.
        'strategy' => (string) env('BPS_DEDUP_STRATEGY', 'max'),
    ],

    'plausibility' => [
        // KONFIRMASI BPS 3509: default sementara rentang produktivitas wajar per komoditas (ton/ha).
        // Padi dinyatakan dalam GKG; batas atas 12 t/ha GKG mengikuti catatan analisis 3.6.
        'productivity' => [
            'padi' => [1.0, 12.0],
            'jagung' => [1.0, 11.0],
            'kedelai' => [0.4, 3.5],
            'tebu' => [30.0, 150.0],
            'tembakau' => [0.5, 4.0],
        ],

        // KONFIRMASI BPS 3509: default sementara toleransi harga petani terhadap HPP (± persen).
        'price_hpp_margin_pct' => (float) env('BPS_PLAUSIBILITY_PRICE_HPP_MARGIN_PCT', 25.0),

        // KONFIRMASI BPS 3509: default sementara rasio maksimum luas laporan terhadap luas SLS (%).
        'area_vs_sls_pct' => (float) env('BPS_PLAUSIBILITY_AREA_VS_SLS_PCT', 100.0),

        // KONFIRMASI BPS 3509: default sementara faktor konversi sls.luas ke hektar.
        // Nilai observed ±0,06 sehingga diduga km2 (x100 = 6 ha), bukan hektar.
        'sls_luas_to_ha' => (float) env('BPS_PLAUSIBILITY_SLS_LUAS_TO_HA', 100.0),

        // KONFIRMASI BPS 3509: toleransi deviasi provitas laporan lapangan vs ubinan/provitas BPS (%).
        'bps_provitas_deviation_pct' => (float) env('BPS_PLAUSIBILITY_BPS_PROVITAS_DEVIATION_PCT', 25.0),
    ],

    'data_strategis' => [
        // Folder sumber data strategis BPS (baca saja, tidak masuk repo).
        'raw_path' => (string) env('DATA_STRATEGIS_PATH', ''),
        // Faktor konversi GKP -> GKG padi dari sheet Konversi Evaluasi Provitas BPS Jatim.
        'gkp_to_gkg_bps' => (float) env('BPS_GKP_TO_GKG_FACTOR', 0.8602),
    ],

    'hpp' => [
        // KONFIRMASI BPS 3509: default sementara HPP gabah (Rp/kg) untuk perbandingan harga produsen.
        'gabah_gkp' => (float) env('BPS_HPP_GABAH_GKP', 4600.0),
        'gabah_gkg' => (float) env('BPS_HPP_GABAH_GKG', 5300.0),
    ],

    'privacy' => [
        // KONFIRMASI BPS 3509: default sementara jumlah desimal koordinat untuk viewer/publik (coarsening).
        'coord_decimals' => (int) env('BPS_PRIVACY_COORD_DECIMALS', 3),

        // KONFIRMASI BPS 3509: default sementara ambang minimum sel agregat (n < ambang disembunyikan).
        'min_cell_count' => (int) env('BPS_PRIVACY_MIN_CELL_COUNT', 3),
    ],

    'webapi' => [
        // KONFIRMASI BPS 3509: alamat dasar WebAPI BPS (bukan scraping HTML). Kunci disimpan di .env.
        'base_url' => (string) env('BPS_WEBAPI_BASE_URL', 'https://webapi.bps.go.id/v1/api'),
        'key' => (string) env('BPS_WEBAPI_KEY', ''),
        'timeout' => (int) env('BPS_WEBAPI_TIMEOUT', 30),
        'request_delay_ms' => (int) env('BPS_WEBAPI_REQUEST_DELAY_MS', 1500),
        // Bila DNS server mengarahkan *.bps.go.id ke alamat internal yang tak terjangkau,
        // paksa alamat publik tanpa mengubah DNS sistem. Format cURL --resolve, dipisah koma:
        //   BPS_WEBAPI_RESOLVE=webapi.bps.go.id:443:203.123.60.70
        'resolve' => array_values(array_filter(array_map('trim', explode(',', (string) env('BPS_WEBAPI_RESOLVE', ''))))),
    ],

    /*
     | Inflasi & IHK Kabupaten Jember (kota IHK) dari tabel dinamis WebAPI BPS.
     | `var_ids` diisi setelah `php artisan bps:webapi-cek` menemukan ID variabel
     | inflasi/IHK di domain 3509. Tahun dasar IHK: 2012 (s.d. 2019), 2018 (2020–2023),
     | 2022 (sejak 2024) — angka IHK tidak boleh disambung antartahun dasar.
     */
    'inflasi' => [
        'domain' => (string) env('BPS_INFLASI_DOMAIN', '3509'),
        'var_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('BPS_INFLASI_VAR_IDS', ''))))),
        'keywords' => ['inflasi', 'indeks harga konsumen'],
        'from_year' => 2018,
        'base_years' => [2012 => [2014, 2019], 2018 => [2020, 2023], 2022 => [2024, 2099]],
    ],

    'mfd' => [
        // KONFIRMASI BPS 3509: periode Master File Desa (MFD) BPS sebagai referensi master wilayah.
        'period' => (string) env('BPS_MFD_PERIOD', '2026_1'),
        'source' => 'Master File Desa (MFD) BPS 2026 Semester 1',
    ],
];
