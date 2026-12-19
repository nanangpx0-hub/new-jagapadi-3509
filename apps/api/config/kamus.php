<?php

/*
|--------------------------------------------------------------------------
| Kamus Nilai Sah (Kode Baku) JAGAPADI v3
|--------------------------------------------------------------------------
|
| Satu sumber kebenaran untuk seluruh variabel berpilihan (kategori) pada
| laporan lapangan. Dipakai oleh:
|   - aturan validasi ReportController (buat, ubah, tindak lanjut OPT);
|   - formulir web, lewat berkas hasil ekspor
|     apps/web/src/lib/kamus.generated.json (`php artisan kamus:export`);
|   - lampiran Buku Pedoman (kode baku).
|
| Kunci `nilai` = kode yang TERSIMPAN di database (jangan diubah tanpa
| migrasi data). Nilainya = label yang ditampilkan ke pengguna.
|
| Status: `aktif` | `usang` (dipertahankan untuk data lama, tidak tampil di
| formulir) | `menunggu_konfirmasi` (menunggu telaah BPS/Dinas).
|
*/

return [
    'versi' => '2026-11-19',

    'variabel' => [
        'report_type' => [
            'label' => 'Domain Laporan',
            'domain' => 'umum',
            'kolom' => 'reports.report_type',
            'status' => 'aktif',
            'nilai' => [
                'pest' => 'Hama/OPT',
                'irrigation' => 'Irigasi',
                'fertilizer' => 'Pupuk',
                'harvest' => 'Panen & Ubinan',
                'weather' => 'Cuaca/Iklim',
                'equipment' => 'Alsintan',
            ],
        ],
        'statistical_impacts' => [
            'label' => 'Dampak Statistik',
            'domain' => 'umum',
            'kolom' => 'reports.statistical_impacts',
            'status' => 'aktif',
            'nilai' => [
                'luas_panen' => 'Luas panen',
                'produktivitas' => 'Produktivitas',
                'jadwal_tanam' => 'Jadwal tanam',
                'harga_petani' => 'Harga petani',
                'alih_fungsi_lahan' => 'Alih fungsi lahan',
            ],
        ],

        // Hama/OPT
        'pest_detail.intensity_level' => [
            'label' => 'Intensitas Serangan',
            'domain' => 'pest',
            'kolom' => 'report_pest_details.intensity_level',
            'status' => 'aktif',
            'nilai' => [
                'Ringan' => 'Ringan',
                'Sedang' => 'Sedang',
                'Berat' => 'Berat',
                'Puso' => 'Puso',
            ],
        ],
        'followup.control_method' => [
            'label' => 'Metode Pengendalian',
            'domain' => 'pest',
            'kolom' => 'report_pest_followups.control_method',
            'status' => 'aktif',
            'nilai' => [
                'Mekanis' => 'Mekanis',
                'Hayati' => 'Hayati',
                'Kimiawi' => 'Kimiawi',
            ],
        ],
        'followup.outcome_status' => [
            'label' => 'Status Hasil Pengendalian',
            'domain' => 'pest',
            'kolom' => 'report_pest_followups.outcome_status',
            'status' => 'aktif',
            'nilai' => [
                'Terkendali' => 'Terkendali',
                'Menurun' => 'Menurun',
                'Tetap' => 'Tetap',
                'Meluas' => 'Meluas',
            ],
        ],

        // Irigasi
        'irrigation_detail.channel_type' => [
            'label' => 'Jenis Saluran',
            'domain' => 'irrigation',
            'kolom' => 'report_irrigation_details.channel_type',
            'status' => 'aktif',
            'nilai' => [
                'Primer' => 'Primer',
                'Sekunder' => 'Sekunder',
                'Tersier' => 'Tersier',
            ],
        ],
        'irrigation_detail.physical_condition' => [
            'label' => 'Kondisi Fisik Saluran',
            'domain' => 'irrigation',
            'kolom' => 'report_irrigation_details.physical_condition',
            'status' => 'aktif',
            'nilai' => [
                'Bagus' => 'Bagus',
                'Sedang' => 'Sedang',
                'Tidak Bagus' => 'Tidak Bagus',
                'Rusak' => 'Rusak',
            ],
        ],
        'irrigation_detail.water_discharge_status' => [
            'label' => 'Status Debit Air',
            'domain' => 'irrigation',
            'kolom' => 'report_irrigation_details.water_discharge_status',
            'status' => 'aktif',
            'nilai' => [
                'Cukup' => 'Cukup',
                'Kurang' => 'Kurang',
                'Kering' => 'Kering',
            ],
        ],
        'irrigation_detail.repair_status' => [
            'label' => 'Status Penanganan',
            'domain' => 'irrigation',
            'kolom' => 'report_irrigation_details.repair_status',
            'status' => 'aktif',
            'nilai' => [
                'Normal' => 'Normal',
                'Belum Ditangani' => 'Belum Ditangani',
                'Dalam Perbaikan' => 'Dalam Perbaikan',
                'Selesai Diperbaiki' => 'Selesai Diperbaiki',
            ],
        ],

        // Pupuk
        'fertilizer_detail.fertilizer_type' => [
            'label' => 'Jenis Pupuk',
            'domain' => 'fertilizer',
            'kolom' => 'report_fertilizer_details.fertilizer_type',
            'status' => 'aktif',
            'nilai' => [
                'Urea' => 'Urea',
                'NPK Phonska' => 'NPK Phonska',
                'ZA' => 'ZA',
                'SP-36' => 'SP-36',
                'Organik' => 'Organik',
                'Lainnya' => 'Lainnya',
            ],
        ],
        'fertilizer_detail.availability_status' => [
            'label' => 'Ketersediaan Pupuk',
            'domain' => 'fertilizer',
            'kolom' => 'report_fertilizer_details.availability_status',
            'status' => 'aktif',
            'nilai' => [
                'Tersedia' => 'Tersedia',
                'Langka' => 'Langka',
                'Terlambat' => 'Terlambat',
                'Harga Tinggi' => 'Harga Tinggi',
            ],
        ],
        'fertilizer_detail.application_method' => [
            'label' => 'Cara Aplikasi Pupuk',
            'domain' => 'fertilizer',
            'kolom' => 'report_fertilizer_details.application_method',
            'status' => 'usang',
            'catatan' => 'Tidak lagi ditampilkan di formulir; diterima API untuk data lama.',
            'nilai' => [
                'Tebar' => 'Tebar',
                'Kocor' => 'Kocor',
                'Semprot' => 'Semprot',
                'Benam' => 'Benam',
            ],
        ],
        'fertilizer_detail.dosage_unit' => [
            'label' => 'Satuan Takaran Pupuk',
            'domain' => 'fertilizer',
            'kolom' => 'report_fertilizer_details.dosage_unit',
            'status' => 'usang',
            'catatan' => 'Takaran pupuk sudah dihapus dari formulir; kolom dipertahankan untuk data lama.',
            'nilai' => [
                'kg/ha' => 'kg/ha',
                'liter/ha' => 'liter/ha',
                'kuintal/ha' => 'kuintal/ha',
                'kg' => 'kg',
            ],
        ],

        // Panen & Ubinan
        'harvest_detail.volume_unit' => [
            'label' => 'Satuan Volume Panen',
            'domain' => 'harvest',
            'kolom' => 'report_harvest_details.volume_unit',
            'status' => 'aktif',
            'nilai' => [
                'ton' => 'ton',
                'kuintal' => 'kuintal',
                'kg' => 'kg',
            ],
        ],
        'harvest_detail.yield_type' => [
            'label' => 'Jenis Hasil Panen',
            'domain' => 'harvest',
            'kolom' => 'report_harvest_details.yield_type',
            'status' => 'aktif',
            'nilai' => [
                'GKP' => 'GKP (Gabah Kering Panen)',
                'GKG' => 'GKG (Gabah Kering Giling)',
                'pipilan_kering' => 'Pipilan kering',
                'tongkol_basah' => 'Tongkol basah',
                'segar' => 'Segar',
                'lainnya' => 'Lainnya',
            ],
        ],
        'harvest_detail.price_quality' => [
            'label' => 'Kualitas Harga',
            'domain' => 'harvest',
            'kolom' => 'report_harvest_details.price_quality',
            'status' => 'aktif',
            'nilai' => [
                'GKP' => 'GKP',
                'GKG' => 'GKG',
                'lainnya' => 'Lainnya',
            ],
        ],
        'harvest_detail.buyer_type' => [
            'label' => 'Jenis Pembeli',
            'domain' => 'harvest',
            'kolom' => 'report_harvest_details.buyer_type',
            'status' => 'aktif',
            'nilai' => [
                'tengkulak' => 'Tengkulak',
                'penggilingan' => 'Penggilingan',
                'Bulog' => 'Bulog',
                'lainnya' => 'Lainnya',
            ],
        ],
        'harvest_detail.measurement_method' => [
            'label' => 'Metode Pengukuran Hasil',
            'domain' => 'harvest',
            'kolom' => 'report_harvest_details.measurement_method',
            'status' => 'aktif',
            'nilai' => [
                'ubinan_2_5x2_5' => 'Ubinan 2,5 × 2,5 m',
                'timbang' => 'Timbang',
                'taksiran_petani' => 'Taksiran petani',
            ],
        ],

        // Cuaca/Iklim
        'weather_detail.weather_condition' => [
            'label' => 'Kondisi Cuaca',
            'domain' => 'weather',
            'kolom' => 'report_weather_details.weather_condition',
            'status' => 'aktif',
            'nilai' => [
                'Cerah' => 'Cerah',
                'Berawan' => 'Berawan',
                'Hujan Ringan' => 'Hujan Ringan',
                'Hujan Lebat' => 'Hujan Lebat',
                'Angin Kencang' => 'Angin Kencang',
                'Banjir' => 'Banjir',
                'Kekeringan' => 'Kekeringan',
            ],
        ],

        // Alsintan
        'equipment_detail.equipment_category' => [
            'label' => 'Kategori Alsintan',
            'domain' => 'equipment',
            'kolom' => 'report_equipment_details.equipment_category',
            'status' => 'aktif',
            'nilai' => [
                'Traktor Roda 2' => 'Traktor Roda 2',
                'Traktor Roda 4' => 'Traktor Roda 4',
                'Pompa Air' => 'Pompa Air',
                'Combine Harvester' => 'Combine Harvester',
                'Transplanter' => 'Transplanter',
                'Sprayer' => 'Sprayer',
                'Lainnya' => 'Lainnya',
            ],
        ],
        'equipment_detail.condition_status' => [
            'label' => 'Kondisi Alsintan',
            'domain' => 'equipment',
            'kolom' => 'report_equipment_details.condition_status',
            'status' => 'aktif',
            'nilai' => [
                'Baik' => 'Baik',
                'Rusak Ringan' => 'Rusak Ringan',
                'Rusak Berat' => 'Rusak Berat',
                'Hilang/Tidak Aktif' => 'Hilang/Tidak Aktif',
            ],
        ],
    ],
];
