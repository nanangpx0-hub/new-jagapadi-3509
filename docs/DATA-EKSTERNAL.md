# Dokumentasi Data Eksternal JAGAPADI v3 — Cuaca, Iklim, Harga, dan Inflasi

> **Cakupan:** seluruh integrasi data eksternal yang dibangun 19–20 November 2026 (branch `feat/bmkg-cuaca`).
> **Untuk:** pengembang, admin server, dan statistisi yang memakai atau merawat data ini.
> **Status data per 20-11-2026:** lihat [§9](#9-status-data).

Data eksternal adalah **data referensi/pembanding**, bukan isian petugas dan bukan angka resmi BPS (kecuali inflasi BPS). Setiap tampilan wajib menyebut sumbernya.

---

## Daftar Isi

1. [Ringkasan](#1-ringkasan)
2. [Arsitektur & alur data](#2-arsitektur--alur-data)
3. [Sumber data](#3-sumber-data)
4. [Skema tabel](#4-skema-tabel)
5. [Perintah & jadwal](#5-perintah--jadwal)
6. [Endpoint API](#6-endpoint-api)
7. [Tampilan aplikasi](#7-tampilan-aplikasi)
8. [Mutu data](#8-mutu-data)
9. [Status data](#9-status-data)
10. [Konfigurasi `.env`](#10-konfigurasi-env)
11. [Runbook & pemecahan masalah](#11-runbook--pemecahan-masalah)
12. [Pengujian](#12-pengujian)
13. [Keputusan terbuka](#13-keputusan-terbuka)
14. [Riwayat commit](#14-riwayat-commit)

---

## 1. Ringkasan

| Data | Sumber | Cakupan | Pembaruan | Tabel |
|---|---|---|---|---|
| Prakiraan cuaca 3 hari | BMKG — API data terbuka | 248 desa, slot 3 jam | 07.30 & 19.30 WIB | `bmkg_forecasts` |
| Peringatan dini cuaca | BMKG — nowcasting CAP 1.2 | Kecamatan Jember terdampak | Tiap 15 menit | `bmkg_alerts`, `bmkg_alert_districts` |
| Curah hujan historis | CHIRPS v2 via ClimateSERV | 31 kecamatan (rata-rata poligon) | Bulanan, tgl 5 | `climate_daily` (`source=chirps`) |
| Cuaca historis | Open-Meteo (reanalisis ERA5) | 31 kecamatan (titik pusat) | Mingguan, Senin | `climate_daily` (`source=era5`) |
| Harga konsumen bahan pokok | SISKAPERBAPO (Disperindag Jatim) | Rata-rata pasar Kab. Jember, harian | Harian 19.00 WIB | `ext_price_*` |
| Inflasi & IHK | BPS — tabel dinamis WebAPI | Kab. Jember (domain 3509), bulanan | Tgl 3 & 10 | `bps_indicator_values` |

Prinsip yang dipakai di semua integrasi:

- **API resmi lebih dulu daripada scraping.** Scraping hanya untuk SISKAPERBAPO, karena situsnya tidak punya API. Scraping dilakukan dengan sopan: jeda 2 detik, satu koneksi, dan HTML mentah disimpan.
- **Batas laju sumber dihormati.** Setiap klien punya jeda antar-permintaan dan coba ulang hanya untuk 429/5xx/koneksi.
- **Penarikan dapat dilanjutkan.** Data yang sudah tersimpan dilewati; jendela terakhir ditarik ulang untuk menangkap revisi.
- **Riwayat penarikan tercatat** di `bmkg_fetch_runs` / `ext_fetch_runs` (status `selesai`, `sebagian`, atau `gagal`, beserta pesan galat).
- **Atribusi dan label "estimasi/prakiraan"** ikut dalam `meta` setiap endpoint dan tampil di UI.

---

## 2. Arsitektur & alur data

```
Windows Task Scheduler "JAGAPADI Laravel Scheduler" (tiap menit, tanpa jendela)
  └─ php artisan schedule:run  (apps/api/routes/console.php)
       ├─ bmkg:fetch-forecasts ── BmkgClient ─────────────► bmkg_forecasts, bmkg_fetch_runs
       ├─ bmkg:fetch-alerts ───── BmkgAlertClient ─ PostGIS ► bmkg_alerts (+ notifikasi petugas)
       ├─ ext:siskaperbapo ────── SiskaperbapoClient/Parser ► ext_price_* (+ PriceOutlierDetector)
       ├─ ext:climate-era5 ────── OpenMeteoArchiveClient ──► climate_daily (era5)
       ├─ ext:climate-chirps ──── ClimateServClient ───────► climate_daily (chirps)
       ├─ bps:inflasi ─────────── BpsDynamicTableClient ───► bps_indicator_values
       └─ queue:work --stop-when-empty (pekerja antrean tiap menit)

API (Laravel, izin reference-data.view)  ──►  Web (React)
  /api/v1/reference/bmkg/*, prices/*, climate/*, inflation/*      Beranda & Peta: BmkgForecastPanel
  /api/reports/{id}/weather-comparison                             /harga-iklim: ExternalDataPage
                                                                   Detail laporan cuaca: WeatherComparisonPanel
```

Jadwal berjalan karena Task Scheduler Windows dipasang oleh `scripts/windows/pasang-penjadwal-laravel.ps1` (log: `apps/api/storage/logs/scheduler.log`).

- Task Scheduler dipasang dengan **instans paralel**, sehingga penarikan yang lama (mis. BMKG ±5 menit) tidak menahan jadwal menit berikutnya.
- Setiap perintah memakai `withoutOverlapping()` agar tidak berjalan ganda.
- **Jangan memakai `runInBackground()`.** Di Windows, proses latar belakang ikut dihentikan saat tugas Task Scheduler selesai, sehingga perintah tercatat "Running … in background" di log tetapi tidak pernah benar-benar berjalan. Masalah ini sempat terjadi pada 19-11-2026 dan diperbaiki pada 20-11-2026.

---

## 3. Sumber data

### 3.1 BMKG — prakiraan cuaca

- **Endpoint sumber:** `GET https://api.bmkg.go.id/publik/prakiraan-cuaca?adm4={kode Kemendagri desa}`. JSON berisi 3 hari × 8 slot.
- **Batas:** 60 permintaan/menit/IP; jeda klien 1,1 detik (±54/menit). Satu penarikan 248 desa butuh ±5 menit.
- **Prasyarat:** kode Kemendagri desa (`villages.kemendagri_code`) dari `apps/api/database/data/kemendagri-codes-3509.csv` (Kepmendagri 300.2.2-2138/2025), dimuat oleh `KemendagriCodeSeeder`. Semua 248 kode terverifikasi ke BMKG (HTTP 200, nama cocok).
- **Kode:** `config/bmkg.php`, `App\Services\BmkgClient`, `App\Console\Commands\BmkgFetchForecasts`.
- **Penyimpanan:** prakiraan terbaru menimpa slot yang sama (unik `village_id` + `valid_at`); slot lebih tua dari 30 hari dihapus.
- **Atribusi wajib:** "Sumber: BMKG".

### 3.2 BMKG — peringatan dini cuaca (CAP)

- **Endpoint sumber:** RSS `https://www.bmkg.go.id/alerts/nowcast/id`, detail `…/{kode}_alert.xml` (CAP 1.2).
- **Penyaringan:**
  - Hanya kode provinsi pada `bmkg.alerts.province_codes` (bawaan `CJT` = Jawa Timur) yang diunduh detailnya.
  - Kecamatan Jember terdampak ditentukan **secara spasial**: poligon CAP beririsan dengan poligon SLS (indeks GiST `sls_geom_gist`). Pencocokan nama tidak dipakai, karena nama kecamatan bisa sama di kabupaten lain.
  - Peringatan di luar Jember diingat 2 hari di cache (`bmkg_alert_seen_{kode}`) agar tidak diunduh ulang.
- **Notifikasi:** `app_notifications` bertipe `bmkg_peringatan` dikirim ke pengguna aktif berperan `bmkg.alerts.notify_roles` (bawaan `petugas`) yang `assigned_district_id`-nya terdampak. Satu peringatan hanya dinotifikasikan sekali.
- **Kode:** `App\Services\BmkgAlertClient`, `App\Console\Commands\BmkgFetchAlerts`, `App\Models\BmkgAlert`.

### 3.3 CHIRPS — curah hujan harian historis

- **Sumber:** CHIRPS v2 (UCSB Climate Hazards Center), grid 0,05° (±5,5 km), domain publik. Rata-rata per poligon dihitung oleh **ClimateSERV** (NASA/USAID SERVIR) secara asinkron: `submitDataRequest`, lalu `getDataRequestProgress` (0–100), lalu `getDataFromRequest`.
- **Poligon kecamatan:** `districts.geom` kosong, jadi poligon dibentuk dari gabungan poligon SLS. Gabungan ini menyisakan celah dan lubang (MultiPolygon) yang ditolak ClimateSERV (HTTP 400), sehingga poligon dirapikan:
  - celah dirapatkan dengan buffer ±0,001° (±100 m);
  - diambil bagian terbesar;
  - lubang diisi (`ST_MakePolygon(ST_ExteriorRing(...))`);
  - lalu disederhanakan 0,003°.
- **Keterlambatan:** data final tertunda ±6–8 minggu (per 20-11-2026 tersedia s.d. 30-09-2026).
- **Kode:** `config/climate.php` (`chirps`), `App\Services\ClimateServClient`, `App\Console\Commands\ClimateFetchChirps`. Nilai `-9999` (tanpa data) dibuang.

### 3.4 ERA5 — cuaca harian historis

- **Sumber:** Open-Meteo Historical Weather API (`archive-api.open-meteo.com/v1/archive`), reanalisis ECMWF ERA5/ERA5-Land, pada titik pusat kecamatan (`districts.latitude/longitude`). Lisensi CC BY 4.0, gratis untuk **non-komersial**.
- **Variabel:** `precipitation_sum`, `temperature_2m_max/min/mean`, `relative_humidity_2m_mean`, `wind_speed_10m_max`, `et0_fao_evapotranspiration`.
- **Batas:**
  - Open-Meteo menghitung rentang panjang sebagai banyak "panggilan": 9 tahun × 7 variabel ≈ 160 panggilan. Batasnya 600/menit dan **5.000/jam**.
  - Jeda klien 20 detik. Backfill penuh 31 kecamatan bisa melampaui batas per jam, dan kecamatan yang gagal ditarik pada jam berikutnya.
  - Penarikan tanpa `--from` hanya mengambil data sejak data terakhir dikurangi 14 hari, sehingga ringan.
- **Kode:** `config/climate.php` (`era5`), `App\Services\OpenMeteoArchiveClient`, `App\Console\Commands\ClimateFetchEra5`.

### 3.5 SISKAPERBAPO — harga konsumen bahan pokok

- **Sumber:** `https://siskaperbapo.jatimprov.go.id` (Disperindag Jatim). **Tidak ada API maupun ekspor**, jadi tabel diambil dari potongan HTML `POST /harga/tabel.nodesign` (`tanggal`, `kabkota=jemberkab`, `pasar=` kosong = rata-rata kabupaten). Data tersedia sejak awal 2018.
- **Pengurai:**
  - `SiskaperbapoParser` (DOM) membaca judul "Tanggal YYYY-MM-DD", daftar pasar (`div.pasar`), baris kelompok, dan baris item ber-`data-commodity-id`.
  - ID item stabil sejak 2018, sehingga dipakai sebagai kunci.
  - Harga `0`/`-` berarti tidak ada data, bukan nol.
  - Bila tanggal pada respons tidak sama dengan yang diminta, tanggal dicatat `kosong`.
- **Etika:** jeda 2 detik, User-Agent jelas, HTML mentah disimpan gzip di `storage/app/private/ext/siskaperbapo/{kabkota}/{tahun}/{tanggal}.html.gz`, dan berhenti setelah 5 kegagalan beruntun.
- **Pemetaan:** 26 dari 59 item dipetakan ke kode analisis di `config/siskaperbapo.php` (`commodity_map`): beras, jagung, kedelai, cabai, bawang, sayuran, gula, ayam, telur, dan pupuk non-subsidi.
- **Harga produsen:** di Jember hanya 1 titik (cabai rawit, Pasar Tanjung) dan **tidak ada gabah**, sehingga belum ditarik.

### 3.6 BPS — inflasi & IHK (tabel dinamis WebAPI)

- **Endpoint sumber:**
  - `…/v1/api/list/model/var/lang/ind/domain/3509/key/{kunci}/?keyword=…` untuk mencari variabel;
  - `…/list/model/data/lang/ind/domain/3509/var/{var}/th/{tahun−1900}/key/{kunci}/` untuk data.
- **Pengurai:** kunci `datacontent` = `vervar` + `var` + `turvar` + `tahun` + `turtahun`. `turtahun` 1–12 = bulan, 13 = tahunan.
- **Tahun dasar IHK** disimpan per baris (`base_year`): 2012 (s.d. 2019), 2018 (2020–2023), dan 2022 (sejak 2024). **Angka IHK tidak boleh disambung antartahun dasar**; gunakan laju inflasi.
- **Koneksi:** DNS server ini mengarahkan `webapi.bps.go.id` ke `10.1.110.32` (internal, tak terjangkau). `BPS_WEBAPI_RESOLVE` memaksa alamat publik lewat cURL `CURLOPT_RESOLVE`, tanpa mengubah DNS sistem.
- **Status:** kode dan test siap, **menunggu `BPS_WEBAPI_KEY`** (daftar di https://webapi.bps.go.id/developer/).
- **Kode:** `config/bps.php` (`webapi`, `inflasi`), `App\Services\BpsDynamicTableClient`, `App\Console\Commands\BpsWebApiCheck`, `App\Console\Commands\BpsFetchInflation`.

---

## 4. Skema tabel

| Tabel | Kunci unik | Kolom penting |
|---|---|---|
| `bmkg_forecasts` | `village_id`, `valid_at` | `district_id`, `adm4`, `valid_at` (UTC), `analysis_at`, `t_c`, `hu_pct`, `tp_mm`, `weather_code`, `weather_desc`, `ws_kmh`, `wd`, `tcc_pct`, `fetched_at` |
| `bmkg_fetch_runs` | — | `dataset`, `started_at`, `finished_at`, `villages_ok/not_found/failed`, `slots_saved`, `analysis_at`, `status`, `message` |
| `bmkg_alerts` | `identifier` (CAP) | `cap_code`, `event`, `headline`, `description`, `severity`, `urgency`, `certainty`, `effective_at`, `expires_at`, `web`, `area_geom` (MultiPolygon 4326) |
| `bmkg_alert_districts` | `bmkg_alert_id`, `district_id` | — |
| `climate_daily` | `district_id`, `date`, `source` | `rain_mm`, `t_max_c`, `t_min_c`, `t_mean_c`, `rh_mean_pct`, `wind_max_kmh`, `et0_mm`, `grid_lat`, `grid_lon` |
| `ext_price_snapshots` | `source`, `level`, `date`, `kabkota`, `market` | `markets` (JSON daftar pasar), `item_count`, `status` (`ok`/`kosong`/`gagal`), `raw_path`, `message` |
| `ext_price_observations` | `source`, `level`, `date`, `kabkota`, `market`, `source_item_id` | `item_name`, `item_group`, `unit`, `kode`, `commodity`, `price`, `is_outlier`, `outlier_reason` |
| `ext_fetch_runs` | — | `source` (`siskaperbapo`, `era5`, `chirps`, `bps_inflasi`, `bmkg_alerts`), `range_from/to`, `ok/empty/skipped/failed`, `rows_saved`, `status`, `message` |
| `bps_indicator_values` | `domain`, `var_id`, `vervar`, `turvar`, `year`, `period` | `var_label`, `unit`, `vervar_label`, `turvar_label`, `period_label`, `value`, `base_year` |

Migrasi: `2026_11_19_180000` (BMKG prakiraan), `…_200000` (harga), `…_210000` (iklim), `…_220000` (peringatan), `…_230000` (indikator BPS), `2026_11_20_000001` (pencilan harga).

**Catatan waktu:** kolom `timestamptz` dan sesi PostgreSQL ber-zona +07 (`Asia/Bangkok`). Nilai waktu yang lewat model Eloquent harus dalam zona aplikasi (`Asia/Jakarta`), karena Eloquent memformat tanpa zona. `upsert` massal memakai string ISO-8601 berzona.

---

## 5. Perintah & jadwal

| Perintah | Fungsi | Jadwal (WIB) |
|---|---|---|
| `php artisan bmkg:fetch-forecasts [--district= --limit=]` | Prakiraan BMKG 248 desa | 07.30 & 19.30 |
| `php artisan bmkg:fetch-alerts [--no-notify]` | Peringatan dini CAP Jawa Timur → Jember | Tiap 15 menit |
| `php artisan ext:siskaperbapo [--from= --to= --force --kabkota= --max-failures=]` | Harga konsumen; tanpa opsi = kemarin & hari ini | 19.00 |
| `php artisan ext:siskaperbapo-pencilan [--from= --to=]` | Hitung ulang penanda pencilan harga | Otomatis di akhir `ext:siskaperbapo` |
| `php artisan ext:climate-era5 [--from= --to= --district=]` | Cuaca ERA5; tanpa `--from` = lanjut dari data terakhir − 14 hari | Senin 03.00 |
| `php artisan ext:climate-chirps [--from= --to= --district=]` | Curah hujan CHIRPS; tanpa `--from` = sehari setelah data terakhir | Tanggal 5, 04.00 |
| `php artisan bps:webapi-cek [--domain= --keyword=*]` | Uji kunci WebAPI & cari ID variabel inflasi/IHK | Manual |
| `php artisan bps:inflasi [--from= --to= --var=*]` | Inflasi & IHK Jember; tanpa opsi = tahun lalu & tahun ini | Tanggal 3 & 10, 09.00 |
| `queue:work --stop-when-empty` | Pekerja antrean (QUEUE_CONNECTION=database) | Tiap menit |

Backfill awal (sudah dijalankan; ulangi hanya bila data hilang):

```powershell
php apps/api/artisan ext:siskaperbapo --from=2018-01-01
```

```powershell
php apps/api/artisan ext:climate-era5 --from=2018-01-01
```

```powershell
php apps/api/artisan ext:climate-chirps --from=2018-01-01
```

```powershell
php apps/api/artisan bps:inflasi --from=2018
```

---

## 6. Endpoint API

Semua endpoint `/api/v1/reference/*` butuh login dan izin `reference-data.view` (dimiliki semua peran).

| Endpoint | Parameter | Isi |
|---|---|---|
| `GET /api/v1/reference/bmkg/forecast` | `district_id`, `days` (1–3) | Ringkasan per kecamatan & kabupaten per hari WIB: `hujan_rata_mm`, `hujan_maks_mm` + `desa_hujan_maks`, suhu min/maks, kelembapan, `kondisi_dominan`, `desa_hujan_lebat`. `meta.kedaluwarsa` bila penarikan terakhir > 18 jam |
| `GET /api/v1/reference/bmkg/alerts` | `riwayat=1`, `district_id` | Peringatan aktif (atau 30 hari terakhir) beserta kecamatan terdampak dan tautan infografis |
| `GET /api/v1/reference/climate/series` | `source` (`era5`/`chirps`), `district_id`, `interval` (`bulanan`/`harian`), `from`, `to` | Bulanan: `hujan_mm`, `hujan_normal_mm`, `anomali_hujan_pct`, `hari_hujan`, `hujan_harian_maks_mm`, suhu, kelembapan, `et0_mm`. Tanpa `district_id` = rata-rata kabupaten |
| `GET /api/v1/reference/prices/items` | `kabkota` | Daftar item harga dan rentang tanggalnya |
| `GET /api/v1/reference/prices/series` | `kode` atau `item_id` (dipisah koma), `interval` (`bulanan`/`harian`), `from`, `to`, `termasuk_pencilan` | Bulanan: rata-rata, min, maks, jumlah hari. Pencilan dikeluarkan secara bawaan (`meta.pencilan_dikeluarkan`) |
| `GET /api/v1/reference/inflation/series` | `var_id`, `from`, `to`, `tahunan=1` | Deret per variabel × baris × turunan dengan `tahun_dasar` per titik |
| `GET /api/reports/{id}/weather-comparison` | — | Pembanding laporan cuaca (akses sama dengan detail laporan; hanya laporan domain cuaca) |

---

## 7. Tampilan aplikasi

| Tampilan | Komponen | Isi |
|---|---|---|
| Beranda & Peta | `components/BmkgForecastPanel.tsx` | Prakiraan 3 hari (kabupaten atau kecamatan), 5 kecamatan dengan prakiraan hujan tertinggi hari ini, banner merah peringatan dini aktif. Default kecamatan = kecamatan tugas petugas (Beranda) atau filter peta |
| Menu **Statistik Harga & Iklim** (`/harga-iklim`) | `pages/ExternalDataPage.tsx`, `lib/extData.ts` | Filter tahun, wilayah cuaca, dan komoditas (≤ 6); kartu harga terakhir + perubahan tahunan; grafik harga bulanan (opsi indeks = 100); grafik hujan (batang CHIRPS, garis ERA5 & normal); tabel ringkasan tahunan; ekspor CSV (titik koma, koma desimal) |
| Detail laporan cuaca | `components/WeatherComparisonPanel.tsx` | Kesimpulan pembanding dan tabel hujan per sumber (hari itu, kemarin, 30 hari) |
| Lonceng notifikasi | — | Notifikasi `bmkg_peringatan` untuk petugas di kecamatan terdampak |

Celah data pada grafik tidak disambung (`connectNulls={false}`). Frontend live disajikan dari `apps/web/dist`, jadi perlu `npm run build` setelah perubahan UI. Pengguna PWA mendapat versi baru setelah memuat ulang halaman.

---

## 8. Mutu data

### 8.1 Pembanding laporan cuaca (`cuaca_berbeda_estimasi`)

`App\Services\WeatherComparisonService` membandingkan `weather_condition` laporan dengan sumber yang tersedia pada tanggal kejadian:

- prakiraan BMKG (desa bila ada, selain itu kecamatan);
- CHIRPS kecamatan;
- ERA5 kecamatan.

Flag dibuat saat submit oleh `PlausibilityCheckService`, **hanya bila semua sumber yang tersedia sepakat bertentangan**. Flag ini tidak memblokir pengiriman.

| Kondisi laporan | Dianggap berbeda bila (semua sumber) |
|---|---|
| Hujan Lebat, Banjir | hujan < 1 mm pada hari itu **dan** sehari sebelumnya |
| Cerah | hujan ≥ 20 mm pada hari itu |
| Kekeringan | hujan ≥ 150 mm dalam 30 hari terakhir |

Ambang di `config/climate.php` (`comparison`) masih usulan awal dan menunggu persetujuan BPS/Dinas.

### 8.2 Pencilan harga (`is_outlier`)

`App\Services\Siskaperbapo\PriceOutlierDetector` menandai **lonjakan singkat yang langsung kembali**, yang kemungkinan besar salah input di sumber:

- 1–3 pengamatan berurutan menyimpang > 60% dari harga sebelumnya, searah;
- pengamatan sesudahnya kembali ke dalam **30%** dari harga acuan;
- jarak antarpengamatan ≤ 7 hari.

Lonjakan yang bertahan tidak ditandai. Nilai asli tetap disimpan beserta `outlier_reason`. Parameter ada di `config/siskaperbapo.php` (`outlier`). Hasil pada data 2018–2026: **17 pengamatan** dari 67 deret, misalnya kedelai impor 27–29 Agu 2021, Urea non-subsidi 28–29 Jun 2021, dan cabai merah besar 28 Jan 2026.

### 8.3 Keterbatasan yang harus disampaikan ke pengguna

- **Prakiraan dan estimasi bukan pengamatan.** Jangan dijumlahkan dengan luas terdampak laporan.
- **CHIRPS dan ERA5 bisa berbeda jauh.** Contoh: total hujan 2025 di Kaliwates menurut CHIRPS ±3.580 mm, menurut ERA5 ±2.000 mm.
- **Susunan pasar SISKAPERBAPO berubah:** 2–3 pasar (2018–2021), 5 pasar (sejak 2022).
- **Kelengkapan item tidak seragam:** cabai merah keriting hanya 1.105 hari, kedelai lokal berhenti sekitar 2022.
- **Normal bulanan** = rata-rata bulan kalender yang sama sejak 2018. Periode 9 tahun ini lebih pendek dari normal klimatologis 30 tahun.

---

## 9. Status data

Per 20-11-2026:

| Data | Rentang | Isi |
|---|---|---|
| Prakiraan BMKG | 3 hari ke depan (retensi 30 hari) | 248/248 desa; penarikan perdana 4.468 slot |
| Peringatan dini BMKG | Sejak 19-11-2026 | Belum ada yang mengenai Jember (peringatan Jatim saat uji = Ngawi) |
| ERA5 | 2018-01-01 – 2026-11-18 | 31/31 kecamatan, 100.564 baris harian, tanpa hujan kosong |
| CHIRPS | 2018-01-01 – 2026-09-30 | 31/31 kecamatan, 99.045 baris harian |
| Harga SISKAPERBAPO | 2018-01-01 – 2026-11-19 | 3.245/3.245 hari kalender: 3.239 ok, 6 kosong (24–29 Mei 2020, Idulfitri 1441 H), 17 pencilan |
| Inflasi BPS | — | Menunggu kunci WebAPI |

Cek cepat dari baris perintah:

```powershell
php apps/api/artisan tinker --execute="echo App\Models\ExtFetchRun::latest('id')->take(5)->get(['source','status','ok','failed','finished_at'])->toJson();"
```

---

## 10. Konfigurasi `.env`

Semua kunci opsional, kecuali `BPS_WEBAPI_KEY` yang dibutuhkan untuk inflasi.

| Kunci | Bawaan | Keterangan |
|---|---|---|
| `BMKG_ENABLED`, `BMKG_ALERTS_ENABLED` | `true` | Matikan integrasi BMKG |
| `BMKG_REQUEST_DELAY_MS` | `1100` | Jeda antar-permintaan prakiraan |
| `BMKG_RETENTION_DAYS` | `30` | Retensi slot prakiraan |
| `SISKAPERBAPO_ENABLED` | `true` | — |
| `SISKAPERBAPO_REQUEST_DELAY_MS` | `2000` | Jangan diperkecil (server pemerintah) |
| `SISKAPERBAPO_KABKOTA` | `jemberkab` | Kode kab/kota SISKAPERBAPO |
| `CLIMATE_ENABLED` | `true` | ERA5 & CHIRPS |
| `CLIMATE_ERA5_REQUEST_DELAY_MS` | `20000` | Lihat batas per jam Open-Meteo |
| `CLIMATE_CHIRPS_POLL_MS`, `CLIMATE_CHIRPS_MAX_WAIT` | `5000`, `900` | Polling ClimateSERV |
| `BPS_WEBAPI_KEY` | kosong | **Wajib untuk inflasi** |
| `BPS_WEBAPI_RESOLVE` | `webapi.bps.go.id:443:203.123.60.70` | Paksa alamat publik; kosongkan bila DNS server sudah benar |
| `BPS_INFLASI_VAR_IDS` | kosong | ID variabel hasil `bps:webapi-cek`, dipisah koma |

Setelah mengubah `.env`, jalankan `php artisan config:clear`.

**Catatan log:** `LOG_LEVEL=warning`, sehingga ringkasan `info` dari penarik tidak tertulis di `laravel.log`. Pantau penarikan lewat tabel `ext_fetch_runs` / `bmkg_fetch_runs` dan `storage/logs/scheduler.log`.

---

## 11. Runbook & pemecahan masalah

| Gejala | Penyebab | Tindakan |
|---|---|---|
| Semua API situs live membalas 502 | Apache Laragon berhenti; cloudflared tetap jalan | Buka Laragon, klik **Start All** (aktifkan Start All otomatis di Preferences) |
| Jadwal tidak berjalan | Task Scheduler "JAGAPADI Laravel Scheduler" tidak ada atau nonaktif | `powershell -ExecutionPolicy Bypass -File scripts\windows\pasang-penjadwal-laravel.ps1`; cek `apps/api/storage/logs/scheduler.log` |
| `scheduler.log` mencatat "Running … in background" tetapi tidak ada catatan penarikan di `ext_fetch_runs`/`bmkg_fetch_runs` | Perintah memakai `runInBackground()`; proses anak dihentikan Task Scheduler | Hapus `runInBackground()` di `routes/console.php`; pastikan Task memakai `MultipleInstances Parallel` (pasang ulang skrip) |
| Panel BMKG menampilkan "belum diperbarui >18 jam" | Penarikan prakiraan gagal atau tidak jalan | Lihat `bmkg_fetch_runs` terakhir; jalankan `bmkg:fetch-forecasts` manual |
| Desa "tidak ditemukan di BMKG" | Kode Kemendagri salah | Perbaiki `kemendagri-codes-3509.csv`, jalankan `KemendagriCodeSeeder` |
| ERA5 `HTTP 429` | Batas per jam Open-Meteo (5.000 panggilan berbobot) | Tunggu 1 jam lalu jalankan ulang `ext:climate-era5`; hanya kecamatan yang tertinggal yang ditarik |
| CHIRPS `HTTP 400` | Poligon kecamatan tidak valid untuk ClimateSERV | Poligon sudah dirapikan otomatis; bila masih terjadi, perbesar buffer atau `simplify_degrees` di `ClimateFetchChirps` / `config/climate.php` |
| SISKAPERBAPO berhenti "kegagalan beruntun" | Situs turun atau memblokir | Tunggu, lalu jalankan ulang dengan `--from` yang sama (tanggal tersimpan dilewati) |
| Banyak tanggal SISKAPERBAPO `kosong` | Struktur HTML berubah atau tanggal libur | Periksa HTML mentah di `storage/app/private/ext/siskaperbapo/…`; perbarui `SiskaperbapoParser` + fixture test |
| `WebAPI BPS tidak terjangkau` | DNS lokal mengarah ke IP internal | Isi atau periksa `BPS_WEBAPI_RESOLVE`, atau pakai DNS publik di server |
| `WebAPI BPS: … key must be alphanumeric` | Kunci salah atau berisi spasi/kutip | Isi `BPS_WEBAPI_KEY=` tanpa spasi/kutip, lalu `config:clear` |
| Banner/menu baru tidak muncul | Cache PWA | Muat ulang halaman (sekali atau dua kali) setelah `npm run build` |

---

## 12. Pengujian

Semua test memakai respons tiruan (`Http::fake`) dan tidak memanggil sumber sungguhan.

| Berkas test | Cakupan |
|---|---|
| `tests/Feature/KemendagriCodeTest.php` | Jumlah, keunikan, hierarki kode Kemendagri; seeder |
| `tests/Feature/BmkgForecastTest.php` | Klien BMKG (parse, 404, 429), perintah (upsert, status sebagian, zona waktu), endpoint ringkasan |
| `tests/Feature/BmkgAlertTest.php` | Pengurai CAP (fixture asli Ngawi), penyaringan spasial (fixture Kaliwates), notifikasi tanpa duplikat, endpoint aktif/riwayat |
| `tests/Feature/SiskaperbapoTest.php` | Pengurai HTML (fixture 2018 & 2026), format harga, backfill/lanjut/force, tanggal tidak cocok, berhenti saat gagal beruntun, endpoint |
| `tests/Feature/PriceOutlierTest.php` | Lonjakan 1 hari & dataran 2 hari, penurunan tajam, lonjakan bertahan, toleransi kembali, endpoint tanpa/dengan pencilan |
| `tests/Feature/ClimateEra5Test.php` | Penyimpanan & lanjut −14 hari, kegagalan 429, normal & anomali bulanan |
| `tests/Feature/ClimateChirpsTest.php` | Polling ClimateSERV, nilai −9999, poligon Polygon tunggal, endpoint `source=chirps` |
| `tests/Feature/WeatherComparisonTest.php` | Aturan basah/cerah/kekeringan, kesepakatan semua sumber, prakiraan BMKG desa, akses endpoint |
| `tests/Feature/BpsInflationTest.php` | Pengurai `datacontent`, pencarian variabel, pesan galat BPS, tahun dasar, endpoint, aman tanpa kunci |
| `apps/web/src/__tests__/bmkg-forecast.test.tsx`, `ext-data.test.ts` | Panel prakiraan; penggabungan data, ringkasan tahunan, CSV |

```powershell
php apps/api/artisan test --filter="Bmkg|Siskaperbapo|PriceOutlier|Climate|WeatherComparison|BpsInflation|KemendagriCode"
```

**Peringatan:** `phpunit.xml` tidak memakai database terpisah, sehingga test berjalan di database live `jagapadi_v3` di dalam transaksi yang dibatalkan. Siapkan database khusus test sebelum menambah test yang lebih berat.

---

## 13. Keputusan terbuka

1. Ambang pembanding cuaca (§8.1) dan pencilan harga (§8.2): perlu persetujuan BPS/Dinas.
2. Permohonan data resmi riwayat harga ke Disperindag Jatim (mengganti atau mengesahkan hasil scraping).
3. Kesesuaian lisensi Open-Meteo (non-komersial) untuk layanan instansi pemerintah; alternatif NASA POWER.
4. Penerima notifikasi peringatan dini: saat ini hanya `petugas`; verifikator/statistisi dapat ditambahkan di `bmkg.alerts.notify_roles`.
5. Kunci WebAPI BPS dan ID variabel inflasi Jember; setelah tersedia, tambahkan grafik inflasi ke `/harga-iklim`.
6. Opsional: impor CSV stasiun BMKG DataOnline sebagai validasi resmi curah hujan.

---

## 14. Riwayat commit

| Commit | Isi |
|---|---|
| `e45ca30` | Kode Kemendagri wilayah & penjadwal Laravel |
| `f6cb5d5` | Prakiraan cuaca BMKG per desa & widget 3 hari |
| `c9626c0` | Harga konsumen SISKAPERBAPO 2018–sekarang |
| `1728575` | Cuaca harian historis ERA5 |
| `63c9fc1` | Curah hujan CHIRPS per poligon kecamatan |
| `0025ed8` | Halaman Analisis Harga & Iklim |
| `fcbe100` | Pembanding laporan cuaca + flag kewajaran |
| `16dd6ee` | Peringatan dini cuaca (CAP) + notifikasi |
| `ed0b67e` | Penarik inflasi & IHK dari WebAPI BPS |
| `1196049` | Buku Pedoman v1.1 (bab Data Eksternal) |
| `99f4f5b`, `207e28b` | Penanda pencilan harga |

Dokumen terkait: [ANALISIS-INTEGRASI-BMKG.md](ANALISIS-INTEGRASI-BMKG.md), [ANALISIS-DATA-EKSTERNAL-HARGA-CUACA.md](ANALISIS-DATA-EKSTERNAL-HARGA-CUACA.md), [Buku Pedoman v1.1](pedoman/BUKU-PEDOMAN-JAGAPADI-v1.1.pdf) (Bab VIII).
