# Lampiran — Kode Baku Variabel Berpilihan JAGAPADI v3

> Dihasilkan otomatis oleh `php artisan kamus:export` dari `apps/api/config/kamus.php` (versi 2026-11-19). Jangan disunting manual.

Kode = nilai yang tersimpan di database dan dikirim API. Label = teks yang ditampilkan di aplikasi.

## Umum

### Domain Laporan (`report_type`)

Kolom: `reports.report_type` · Status: **aktif**

| Kode | Label |
|---|---|
| `pest` | Hama/OPT |
| `irrigation` | Irigasi |
| `fertilizer` | Pupuk |
| `harvest` | Panen & Ubinan |
| `weather` | Cuaca/Iklim |
| `equipment` | Alsintan |

### Dampak Statistik (`statistical_impacts`)

Kolom: `reports.statistical_impacts` · Status: **aktif**

| Kode | Label |
|---|---|
| `luas_panen` | Luas panen |
| `produktivitas` | Produktivitas |
| `jadwal_tanam` | Jadwal tanam |
| `harga_petani` | Harga petani |
| `alih_fungsi_lahan` | Alih fungsi lahan |

## Hama/OPT

### Intensitas Serangan (`pest_detail.intensity_level`)

Kolom: `report_pest_details.intensity_level` · Status: **aktif**

| Kode | Label |
|---|---|
| `Ringan` | Ringan |
| `Sedang` | Sedang |
| `Berat` | Berat |
| `Puso` | Puso |

### Metode Pengendalian (`followup.control_method`)

Kolom: `report_pest_followups.control_method` · Status: **aktif**

| Kode | Label |
|---|---|
| `Mekanis` | Mekanis |
| `Hayati` | Hayati |
| `Kimiawi` | Kimiawi |

### Status Hasil Pengendalian (`followup.outcome_status`)

Kolom: `report_pest_followups.outcome_status` · Status: **aktif**

| Kode | Label |
|---|---|
| `Terkendali` | Terkendali |
| `Menurun` | Menurun |
| `Tetap` | Tetap |
| `Meluas` | Meluas |

## Irigasi

### Jenis Saluran (`irrigation_detail.channel_type`)

Kolom: `report_irrigation_details.channel_type` · Status: **aktif**

| Kode | Label |
|---|---|
| `Primer` | Primer |
| `Sekunder` | Sekunder |
| `Tersier` | Tersier |

### Kondisi Fisik Saluran (`irrigation_detail.physical_condition`)

Kolom: `report_irrigation_details.physical_condition` · Status: **aktif**

| Kode | Label |
|---|---|
| `Bagus` | Bagus |
| `Sedang` | Sedang |
| `Tidak Bagus` | Tidak Bagus |
| `Rusak` | Rusak |

### Status Debit Air (`irrigation_detail.water_discharge_status`)

Kolom: `report_irrigation_details.water_discharge_status` · Status: **aktif**

| Kode | Label |
|---|---|
| `Cukup` | Cukup |
| `Kurang` | Kurang |
| `Kering` | Kering |

### Status Penanganan (`irrigation_detail.repair_status`)

Kolom: `report_irrigation_details.repair_status` · Status: **aktif**

| Kode | Label |
|---|---|
| `Normal` | Normal |
| `Belum Ditangani` | Belum Ditangani |
| `Dalam Perbaikan` | Dalam Perbaikan |
| `Selesai Diperbaiki` | Selesai Diperbaiki |

## Pupuk

### Jenis Pupuk (`fertilizer_detail.fertilizer_type`)

Kolom: `report_fertilizer_details.fertilizer_type` · Status: **aktif**

| Kode | Label |
|---|---|
| `Urea` | Urea |
| `NPK Phonska` | NPK Phonska |
| `ZA` | ZA |
| `SP-36` | SP-36 |
| `Organik` | Organik |
| `Lainnya` | Lainnya |

### Ketersediaan Pupuk (`fertilizer_detail.availability_status`)

Kolom: `report_fertilizer_details.availability_status` · Status: **aktif**

| Kode | Label |
|---|---|
| `Tersedia` | Tersedia |
| `Langka` | Langka |
| `Terlambat` | Terlambat |
| `Harga Tinggi` | Harga Tinggi |

### Cara Aplikasi Pupuk (`fertilizer_detail.application_method`)

Kolom: `report_fertilizer_details.application_method` · Status: **usang** — Tidak lagi ditampilkan di formulir; diterima API untuk data lama.

| Kode | Label |
|---|---|
| `Tebar` | Tebar |
| `Kocor` | Kocor |
| `Semprot` | Semprot |
| `Benam` | Benam |

### Satuan Takaran Pupuk (`fertilizer_detail.dosage_unit`)

Kolom: `report_fertilizer_details.dosage_unit` · Status: **usang** — Takaran pupuk sudah dihapus dari formulir; kolom dipertahankan untuk data lama.

| Kode | Label |
|---|---|
| `kg/ha` | kg/ha |
| `liter/ha` | liter/ha |
| `kuintal/ha` | kuintal/ha |
| `kg` | kg |

## Panen & Ubinan

### Satuan Volume Panen (`harvest_detail.volume_unit`)

Kolom: `report_harvest_details.volume_unit` · Status: **aktif**

| Kode | Label |
|---|---|
| `ton` | ton |
| `kuintal` | kuintal |
| `kg` | kg |

### Jenis Hasil Panen (`harvest_detail.yield_type`)

Kolom: `report_harvest_details.yield_type` · Status: **aktif**

| Kode | Label |
|---|---|
| `GKP` | GKP (Gabah Kering Panen) |
| `GKG` | GKG (Gabah Kering Giling) |
| `pipilan_kering` | Pipilan kering |
| `tongkol_basah` | Tongkol basah |
| `segar` | Segar |
| `lainnya` | Lainnya |

### Kualitas Harga (`harvest_detail.price_quality`)

Kolom: `report_harvest_details.price_quality` · Status: **aktif**

| Kode | Label |
|---|---|
| `GKP` | GKP |
| `GKG` | GKG |
| `lainnya` | Lainnya |

### Jenis Pembeli (`harvest_detail.buyer_type`)

Kolom: `report_harvest_details.buyer_type` · Status: **aktif**

| Kode | Label |
|---|---|
| `tengkulak` | Tengkulak |
| `penggilingan` | Penggilingan |
| `Bulog` | Bulog |
| `lainnya` | Lainnya |

### Metode Pengukuran Hasil (`harvest_detail.measurement_method`)

Kolom: `report_harvest_details.measurement_method` · Status: **aktif**

| Kode | Label |
|---|---|
| `ubinan_2_5x2_5` | Ubinan 2,5 × 2,5 m |
| `timbang` | Timbang |
| `taksiran_petani` | Taksiran petani |

## Cuaca/Iklim

### Kondisi Cuaca (`weather_detail.weather_condition`)

Kolom: `report_weather_details.weather_condition` · Status: **aktif**

| Kode | Label |
|---|---|
| `Cerah` | Cerah |
| `Berawan` | Berawan |
| `Hujan Ringan` | Hujan Ringan |
| `Hujan Lebat` | Hujan Lebat |
| `Angin Kencang` | Angin Kencang |
| `Banjir` | Banjir |
| `Kekeringan` | Kekeringan |

## Alsintan

### Kategori Alsintan (`equipment_detail.equipment_category`)

Kolom: `report_equipment_details.equipment_category` · Status: **aktif**

| Kode | Label |
|---|---|
| `Traktor Roda 2` | Traktor Roda 2 |
| `Traktor Roda 4` | Traktor Roda 4 |
| `Pompa Air` | Pompa Air |
| `Combine Harvester` | Combine Harvester |
| `Transplanter` | Transplanter |
| `Sprayer` | Sprayer |
| `Lainnya` | Lainnya |

### Kondisi Alsintan (`equipment_detail.condition_status`)

Kolom: `report_equipment_details.condition_status` · Status: **aktif**

| Kode | Label |
|---|---|
| `Baik` | Baik |
| `Rusak Ringan` | Rusak Ringan |
| `Rusak Berat` | Rusak Berat |
| `Hilang/Tidak Aktif` | Hilang/Tidak Aktif |
