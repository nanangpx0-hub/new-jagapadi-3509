<?php

declare(strict_types=1);

/**
 * Draft metadata Satu Data Indonesia (Perpres 39/2019) — P3-1.
 * Sumber kebenaran untuk endpoint GET /api/v1/reference/metadata dan
 * docs/bps/METADATA-SDI.md. Bukan angka metodologi; tidak dioverride via .env.
 */
return [
    'kegiatan' => [
        'nama' => 'Pengumpulan Fenomena Lapangan Pertanian Kabupaten Jember',
        'instansi' => 'Dinas Tanaman Pangan, Hortikultura dan Perkebunan Kabupaten Jember',
        'pembina_data' => 'Badan Pusat Statistik Kabupaten Jember (3509)',
        'tujuan' => 'Mendukung konfirmasi fenomena lapangan untuk KSA, Ubinan, dan PDRB Lapangan Usaha A.',
        'cakupan_wilayah' => 'Kabupaten Jember (3509) — 31 kecamatan, 248 desa/kelurahan',
        'periodisitas' => 'Harian (laporan), triwulan (PDRB), bulanan (KSA)',
        'rekomendasi' => 'Kegiatan statistik sektoral memerlukan rekomendasi melalui Romantik BPS; BPS 3509 berperan sebagai Pembina Data.',
    ],
    'variabel' => [
        [
            'kode' => 'report_number', 'nama' => 'Nomor Laporan',
            'definisi' => 'Identitas unik laporan lapangan yang dibangkitkan saat transisi ke Submitted.',
            'konsep' => 'Identifikasi transaksi', 'satuan' => 'varchar',
            'periodisitas' => ' per kejadian', 'level' => 'desa/SLS',
            'sumber' => 'JAGAPADI v3 — petugas/mitra statistik',
        ],
        [
            'kode' => 'report_date', 'nama' => 'Tanggal Observasi',
            'definisi' => 'Tanggal kejadian/fenomena di lapangan (Asia/Jakarta).',
            'konsep' => 'Waktu kejadian', 'satuan' => 'tanggal',
            'periodisitas' => 'harian', 'level' => 'desa/SLS',
            'sumber' => 'Pengisian petugas / metadata EXIF',
        ],
        [
            'kode' => 'report_type', 'nama' => 'Domain Laporan',
            'definisi' => 'Jenis fenomena: pest, irrigation, fertilizer, harvest, weather, equipment.',
            'konsep' => 'Klasifikasi fenomena', 'satuan' => 'kategori',
            'periodisitas' => ' per kejadian', 'level' => 'desa/SLS',
            'sumber' => 'Form laporan',
        ],
        [
            'kode' => 'district_code', 'nama' => 'Kode Kecamatan',
            'definisi' => 'Kode wilayah BPS kecamatan tempat fenomena diamati.',
            'konsep' => 'Wilayah administrasi', 'satuan' => 'kode BPS',
            'periodisitas' => 'tetap', 'level' => 'kecamatan',
            'sumber' => 'Master wilayah BPS 3509',
        ],
        [
            'kode' => 'sls_id', 'nama' => 'Satuan Lingkungan Setempat (SLS)',
            'definisi' => 'Unit observasi/segmen BPS tempat titik laporan berada.',
            'konsep' => 'Kerangka sampel', 'satuan' => 'ID SLS',
            'periodisitas' => 'pemutakhiran berkala', 'level' => 'SLS',
            'sumber' => 'Master SLS BPS 3509 / reverse-geocoding PostGIS',
        ],
        [
            'kode' => 'commodity', 'nama' => 'Komoditas',
            'definisi' => 'Komoditas yang terkait dengan fenomena, mengacu tabel referensi `commodities`.',
            'konsep' => 'Klasifikasi komoditas', 'satuan' => 'kode',
            'periodisitas' => 'tetap', 'level' => 'kecamatan',
            'sumber' => 'Tabel referensi komoditas (P1-5)',
        ],
        [
            'kode' => 'ksa_segment_code', 'nama' => 'Kode Segmen KSA',
            'definisi' => 'Identitas segmen amatan KSA pada laporan.',
            'konsep' => 'Kerangka sampel KSA', 'satuan' => 'kode',
            'periodisitas' => 'pemutakhiran berkala', 'level' => 'segmen',
            'sumber' => ' Pedoman KSA BPS (format menunggu konfirmasi)',
        ],
        [
            'kode' => 'ksa_phase', 'nama' => 'Fase Amatan KSA',
            'definisi' => 'Fase tanaman/segmen pada saat amatan (tabel `ksa_phases`).',
            'konsep' => 'Fase KSA', 'satuan' => 'kode/label',
            'periodisitas' => 'bulanan', 'level' => 'segmen',
            'sumber' => 'Tabel referensi fase KSA (P1-2)',
        ],
        [
            'kode' => 'statistical_impacts', 'nama' => 'Dampak Statistik',
            'definisi' => 'Indikator yang berpotensi terdampak fenomena (luas panen, produktivitas, jadwal tanam, harga, alih fungsi).',
            'konsep' => 'Dampak indikator', 'satuan' => 'kategori',
            'periodisitas' => ' per kejadian', 'level' => 'kecamatan',
            'sumber' => 'Form laporan',
        ],
        [
            'kode' => 'status', 'nama' => 'Status Laporan',
            'definisi' => 'Draf, Submitted, Diverifikasi, Ditolak, atau Diarsipkan.',
            'konsep' => 'Siklus data', 'satuan' => 'kategori',
            'periodisitas' => ' per kejadian', 'level' => 'laporan',
            'sumber' => 'Mesin status JAGAPADI v3',
        ],
        [
            'kode' => 'yield_type', 'nama' => 'Jenis Hasil Panen',
            'definisi' => 'GKP/GKG/pipilan kering/tongkol basah/segar/lainnya (Ubinan).',
            'konsep' => 'Metodologi Ubinan', 'satuan' => 'kategori',
            'periodisitas' => ' per panen', 'level' => 'laporan',
            'sumber' => 'Form panen (P1-1)',
        ],
        [
            'kode' => 'farmer_price_per_kg', 'nama' => 'Harga di Tingkat Petani',
            'definisi' => 'Harga jual komoditas per kilogram di tingkat petani.',
            'konsep' => 'Harga produsen', 'satuan' => 'Rp/kg',
            'periodisitas' => ' per panen', 'level' => 'kecamatan',
            'sumber' => 'Form panen / survei harga produsen (P2-4)',
        ],
        [
            'kode' => 'quality_flags', 'nama' => 'Flag Kewajaran',
            'definisi' => 'Penanda otomatis produktivitas/harga/luas di luar rentang wajar.',
            'konsep' => 'Mutu data', 'satuan' => 'kode',
            'periodisitas' => ' saat submit', 'level' => 'laporan',
            'sumber' => 'PlausibilityCheckService (P1-6)',
        ],
    ],
    'indikator' => [
        [
            'kode' => 'affected_pest_ha', 'nama' => 'Luas Terdampak OPT',
            'definisi' => 'Luas hamparan serangan OPT dari laporan terverifikasi (setelah deduplikasi).',
            'konsep' => 'Luas terdampak', 'satuan' => 'Ha',
            'periodisitas' => 'bulanan', 'level' => 'kecamatan',
            'sumber' => 'Agregat laporan pest',
        ],
        [
            'kode' => 'impacted_weather_ha', 'nama' => 'Luas Terdampak Cuaca',
            'definisi' => 'Luas lahan terdampak cuaca ekstrem dari laporan terverifikasi (setelah deduplikasi).',
            'konsep' => 'Luas terdampak', 'satuan' => 'Ha',
            'periodisitas' => 'bulanan', 'level' => 'kecamatan',
            'sumber' => 'Agregat laporan weather',
        ],
        [
            'kode' => 'harvest_area_ha', 'nama' => 'Luas Panen',
            'definisi' => 'Luas panen dari laporan terverifikasi atau KSA (sesuai sumber indikator).',
            'konsep' => 'Luas panen', 'satuan' => 'Ha',
            'periodisitas' => 'bulanan', 'level' => 'kecamatan/kabupaten',
            'sumber' => 'Laporan harvest & KSA',
        ],
        [
            'kode' => 'avg_productivity_ku_ha_gkg', 'nama' => 'Produktivitas Padi',
            'definisi' => 'Produktivitas tertimbang luas panen dalam ku/ha GKG (konversi GKP→GKG).',
            'konsep' => 'Produktivitas Ubinan', 'satuan' => 'ku/ha GKG',
            'periodisitas' => 'bulanan', 'level' => 'kecamatan/kabupaten',
            'sumber' => 'Detail panen (P1-1, P0-4)',
        ],
        [
            'kode' => 'avg_farmer_price_rp', 'nama' => 'Harga Petani Rata-rata',
            'definisi' => 'Harga petani tertimbang volume panen.',
            'konsep' => 'Harga produsen', 'satuan' => 'Rp/kg',
            'periodisitas' => 'bulanan', 'level' => 'kecamatan/kabupaten',
            'sumber' => 'Detail panen (P0-4, P2-4)',
        ],
        [
            'kode' => 'dedup_ha', 'nama' => 'Luas Setelah Deduplikasi',
            'definisi' => 'Jumlah luas maksimum per kelompok SLS/desa, tipe, komoditas, dan bulan.',
            'konsep' => 'Deduplikasi spasial-temporal', 'satuan' => 'Ha',
            'periodisitas' => 'bulanan', 'level' => 'kecamatan',
            'sumber' => 'AreaDeduplicator (P1-4)',
        ],
        [
            'kode' => 'ksa_crosscheck', 'nama' => 'Anomali KSA',
            'definisi' => 'Daftar anomali under-reporting, over-reporting, dan deviasi panen.',
            'konsep' => 'Validasi silang', 'satuan' => 'kejadian',
            'periodisitas' => 'bulanan', 'level' => 'kecamatan',
            'sumber' => 'KsaCrossCheckService (P1-3)',
        ],
        [
            'kode' => 'accuracy_selisih_persen', 'nama' => 'Selisih Akurasi',
            'definisi' => 'Persentase selisih estimasi internal terhadap rilis BPS (ARAM/ATAP).',
            'konsep' => 'Evaluasi akurasi', 'satuan' => '%',
            'periodisitas' => 'triwulan', 'level' => 'kabupaten',
            'sumber' => 'AnalyticsController (P2-5)',
        ],
    ],
];
