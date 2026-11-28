# Prompt: Impor Data Strategis BPS (KSA, ATAP, Provitas, Ubinan, Fenomena) ke JAGAPADI

> Untuk dijalankan oleh AI agent coding **Gemini (Neon, effort medium)**. Kerjakan dari hulu ke hilir tanpa berhenti
> bertanya untuk keputusan teknis yang bisa diputuskan sendiri. Bila ragu, ikuti keputusan yang sudah ditulis di
> prompt ini — jangan merancang ulang.
>
> Repo: `C:\laragon\www\new-jagapadi-3509` (monorepo: `apps/api` Laravel 11 + PHP 8.3 + PostgreSQL 16/PostGIS +
> `phpoffice/phpspreadsheet` ^1.29; `apps/web` React 19 + TypeScript + Vite + TanStack Query + Tailwind 3).
> Sumber data (BACA SAJA, jangan diubah/dipindah): `C:\laragon\www\data-strategis-jember\data\raw`.
> Bahasa: komentar, pesan UI, dan laporan akhir **Bahasa Indonesia**; nama kode/variabel boleh Inggris.

## Tujuan

JAGAPADI saat ini hanya punya data KSA **simulasi** level kecamatan (`ksa_monthly`, ditandai `seeder_simulasi`) dan
`bps_releases` yang hampir kosong. Folder data strategis berisi angka BPS nyata (KSA padi bulanan, fase tumbuh,
Angka Tetap 2018–2025, provitas per subround, data mikro ubinan Jember 2025, arsip fenomena). Masukkan data itu agar
JAGAPADI bisa: (1) menampilkan tren & posisi Jember di antara 38 kab/kota Jatim, (2) memprakirakan panen dari fase
V1/V2/Generatif, (3) membandingkan provitas laporan lapangan dengan provitas BPS, (4) menghitung neraca beras
Jember, (5) mengisi panel **Evaluasi Akurasi** yang sudah ada dengan angka ATAP nyata.

## Kondisi sekarang (sudah dicek — jangan asumsikan lain tanpa membaca kode)

| Bagian | Fakta |
|---|---|
| `ksa_monthly` | Level **kecamatan** (`district_id` FK wajib ke `districts`, 31 kecamatan Jember). Kolom: `year, month, commodity, harvest_area_ha, puso_area_ha, bera_area_ha, planted_area_ha, estimated_production_ton, source, release_status, released_at, data_version, imported_by, imported_at`. Unik `(district_id, year, month, commodity)`. `KsaMonthly::isSimulation()` → `source='seeder_simulasi'` atau `release_status='simulasi'`. |
| Impor KSA CSV | `ReferenceController::ksaImport()` (`POST /api/v1/reference/ksa/import`), kolom `KSA_COLUMNS` = `kode_kecamatan, tahun, bulan, komoditas, luas_panen_ha, luas_puso_ha, luas_bera_ha, luas_tanam_ha, produksi_ton, status_rilis, tanggal_rilis, versi`; default status `sementara`. |
| `bps_releases` | `indicator, commodity, year, period (Q1..Q4 / SR1..SR3), value, status (ARAM/ATAP, string 10), source`. Unik `(indicator, commodity, year, period)` — **tanpa kolom wilayah**, artinya implisit Kabupaten Jember. Dipakai `AnalyticsController::accuracy()` (±baris 255) yang mencocokkan indikator `luas_panen_ha`, `produksi_ton`, `puso_ha`, `produktivitas_ton_ha` dengan jumlah `ksa_monthly` pada bulan-bulan `periodMonths(period)`. |
| `reference_imports` + `App\Services\ReferenceImportHistory` | Riwayat impor (type, file_name, file_sha256, rows_total, inserted, updated, rejected, rejected_rows). **Wajib dipakai ulang** untuk semua impor baru (termasuk deteksi file yang sama via sha256 + opsi `force`). |
| `bps_indicator_values` | Hasil WebAPI BPS (inflasi). Bukan untuk data file ini. |
| Izin | `permission:reference-data.view` (baca) dan `permission:reference-data.manage` (impor). Peran: superadmin, admin, operator, statistisi, petugas, viewer. |
| Privasi | `App\Services\PrivacyService` (ambang agregasi & pembulatan koordinat untuk `viewer`) — pakai ulang. |
| Frontend | Halaman `apps/web/src/pages/ReferenceImportPage.tsx`, `ExternalDataPage.tsx`; tipe & klien di `apps/web/src/lib/api.ts`. Cek `apps/web/package.json` apakah Recharts sudah terpasang (prompt fenomena sebelumnya menambahkannya); jika sudah, pakai Recharts, jangan tambah pustaka grafik lain. |
| Uji | `apps/api/tests/Feature/*Test.php` (contoh pola: `KsaImportTest.php`, `AccuracyEvaluationTest.php`, `ReferenceImportHistoryTest.php`). |

## Inventaris sumber (hasil profil — pakai sebagai peta, tetap verifikasi saat parsing)

Semua path relatif terhadap folder sumber. **Lewati** folder `_duplikat\`, file berakhiran ` edit.xlsx`, dan file
bernama `(1)`/`(2)` — isinya duplikat.

| ID | File | Struktur |
|---|---|---|
| S1 | `01_tanaman_pangan\padi\angka_tetap\Luas Panen dan Produksi Padi 2018-2025 (Angka Tetap).xlsx` | Sheet `luas panen`, `prod gabah`, `prod beras`. Baris judul, lalu header `Kab/Kota | Jan 18 … Des 18 | Jan-Apr 18 | Mei-Ags 18 | Sep-Des 18 | …` s.d. 2025. Baris wilayah `"[3501] Pacitan"`. Status **ATAP**. |
| S2 | `01_tanaman_pangan\padi\ksa_bulanan\<tahun>\<yyyy>.<mm> KSA Jatim.xlsx` (2022.12 s.d. 2026.08) | Sheet `Level KABKOT` (nama sheet lain berubah-ubah: `Rekap Prov`/`Rekap Provinsi`/`Rekap Nasional` — abaikan). Header 2 baris: `Kode Provinsi | Nama Provinsi | Kode Kab | Nama Kabupaten | Luas Panen (Hektar)` lalu bulan `Jan-25 … Des-25`; blok kolom berikutnya kemungkinan produksi padi/beras — **baca header bertingkat per blok**, jangan pakai indeks kolom tetap. Sheet `Keterangan` menjelaskan bulan mana yang **potensi** (mis. Sep–Nov 2026). File 2025.02 memakai sheet `Sheet1`, bukan `Level KABKOT` → tangani atau tolak dengan pesan jelas. |
| S3 | `01_tanaman_pangan\padi\ksa_bulanan\2026\35_Penghitungan Fase Amat Padi (V1,V2, dll).xlsx` (versi terbaru; abaikan subfolder `varian\`) | Sheet `LP, G, V2, V1, Standing Crop, PL, Gagal Panen, Bera, Tanaman Lain, BLP, Kd12`. Baris 1 judul (mis. "Luas Fase Generatif Padi (Hektar)"), baris 2 header: `Kode Provinsi | IdProv Baru | Nama Provinsi | Kode Kabupaten/Kota | IdKab Baru | Nama Kabupaten/Kota | <tanggal 2023-01-01> …`. `BLP` dan `Kd12` bisa kosong → lewati sel kosong (jangan simpan 0). |
| S4 | `01_tanaman_pangan\padi\ksa_bulanan\2025\2025_01_Hasil KSA Januari 2025_3500.xlsx` | Sheet `kecamatan_round` (nasional, 31 baris Jember: kolom `kodekab=3509`, `kodekec` 7 digit mis. `3509010`, `namakec`, `Luas V1`, `Luas V2`, `Luas G`, `Luas Panen Total`, `Luas Bera`, `Luas Puso`, …) — periode **Januari 2025**. Juga sheet `Penduduk 2024-2027 (SP2020)` (penduduk per kab per bulan, `KODE` 4 digit) dan `Konsumsi 2019..2022` / `MASTER DATA` (konsumsi beras per kapita). File 18 MB → buka `read_only` + `setReadDataOnly(true)` dan muat hanya sheet yang diperlukan (`setLoadSheetsOnly`). |
| S5 | `01_tanaman_pangan\padi\evaluasi_provitas\Evaluasi Provitas Subround II-2026 Prov Jawa Timur.xlsx` | Sheet per komoditas: `Padi Sawah` (GKP), `Padi Ladang` (GKP), `Jagung` (pipilan kering), `Kedelai`, `Ubi Kayu`, `Kacang Tanah`, `Ubi Jalar`, plus `Konversi` (faktor GKP→GKG 0,8602, dst.). Header 4 baris: `Kode Prov | Kode Kab | Provinsi | Kabupaten | <Komoditas>` / tahun 2018… / `SR I | SR II | SR III` / nomor kolom. Nilai = ku/ha. |
| S6 | `01_tanaman_pangan\ubinan\raw\raw_ubinan_sr {1,2,3} 2025.xlsx` | Satu sheet, header baris 1, ±130 kolom: `subround, prov, kab, kec, des/seg, bs/sseg, r111, url, status, validasi, date_modified, komoditas ("1 - Padi Sawah"), bulan_panen, r101…r104, r304_latitude, r304_longitude, r6xx, r7xx, r8xx …`. Hanya Jember (`kab=09`). Status: `OPEN`, `SUBMITTED BY Pencacah`, `APPROVED BY Pengawas`, `APPROVED BY Admin Kabupaten`, `COMPLETED`. **Kolom `r111`/`url` berisi nama petugas — JANGAN disimpan.** Arti kode `r6xx/r7xx` (berat plot, ukuran plot, dll.) cari di `01_tanaman_pangan\ubinan\pedoman\Pedoman Pendataan Lapangan Survei Ubinan 2026.pdf` atau dari label kolom `*_label`; jika arti suatu kolom tidak bisa dipastikan, simpan di `raw_payload` saja, jangan ditebak. |
| S7 | `01_tanaman_pangan\padi\fenomena\Fenomena KSA (Jawaban).xlsx` dan `01_tanaman_pangan\ubinan\fenomena\Fenomena Ubinan (Jawaban).xlsx` | Google Form se-Jatim (52.572 & 2.539 baris; Jember 118 & 6 baris, kolom `Kabupaten/Kota` diawali `3509`). Ada **Nama PCS, Nomor HP PCS, Nama PMS, Nomor HP PMS → buang**. Ada baris uji (isi `Aaaa`, `Bbbb`, `Hshsusjs…`, tanggal 2024-08-29) → tolak. |
| S8 (P2) | `02_hortikultura\sph\sph_{bst,sbs,tbf,th}_{2023,2024_atap,2025}.xlsx` | Sheet `DATA`: `Tahun Data | Kode Komoditas | Komoditas | Kode Kab/Kota (2 digit) | Kabupaten/Kota | Januari(4 kolom: Luas Panen Habis, Luas Panen Belum Habis, Produksi Habis (kuintal), Produksi Belum Habis) | Februari …`. |
| S9 (P2) | `03_perkebunan\sedap_online\{kopi,kakao,karet}_2025.xlsx` | Sheet per bulan (`Kopi-Jan25` …), tabel per **perusahaan** di Jember (luas TBM/TM/TTM, produksi basah/kering). |
| — | `01_tanaman_pangan\jagung\ksa_bulanan\…\*.xlsx` | Sheet `yield_20xx` (provitas jagung per kab) dan `Rekap Prov` (provinsi). **Periksa dulu** apakah ada luas panen jagung level kab; jika tidak ada, jangan dibuat-buat — impor provitas saja (P1) dan catat di laporan. |

Kode wilayah muncul dalam banyak format (`3509`, `[3509] JEMBER`, `35|09`, `09`, `3509010`). Buat satu helper
normalisasi → kode kab 4 digit (`35xx`) dan kode kec 7 digit (`3509xxx`). **Jangan pernah mengubah kode BPS**;
bila tidak cocok dengan master, tolak barisnya dan catat di `rejected_rows`. Pastikan kode kecamatan cocok dengan
kolom kode BPS di tabel `districts` (baca model `District` untuk nama kolomnya).

## Keputusan desain (sudah final)

1. **Data mentah tidak masuk repo.** Path sumber dibaca dari env `DATA_STRATEGIS_PATH` (tambahkan ke
   `.env.example` dan `config/` yang relevan, default kosong). Fixture uji dibuat dalam kode uji dengan
   PhpSpreadsheet (bukan menyalin file asli).
2. **Impor lewat Artisan command** (bisa dijalankan ulang/idempoten) dengan opsi `--dry-run` (validasi + ringkasan,
   tanpa tulis DB), `--force` (abaikan cek sha256), dan `--file=` (satu file). Semua impor menulis
   `reference_imports` via `ReferenceImportHistory` dengan `type` baru (≤30 karakter, mis. `bps_kab_stat`,
   `ubinan_bps`, `fenomena_bps`). Upload via UI **tidak wajib** di tugas ini.
3. **Tabel baru `bps_regional_stats`** (statistik BPS level wilayah, format panjang/long):
   `id, wilayah_level (prov|kab|kec), wilayah_kode (varchar 10), wilayah_nama, indikator (varchar 60),
   komoditas (varchar 50), tahun (smallint), periode_jenis (bulan|subround|tahun), periode (smallint: 1–12 / 1–3 / 0),
   nilai (decimal 16,4), satuan (varchar 30), status_rilis (atap|asem|sementara|potensi), data_version (varchar 50,
   mis. "KSA 2026.08", "ATAP 2025"), source_file (varchar 255), source_sha256 (char 64), imported_by (FK users
   nullable), timestamps`. Unik `(wilayah_level, wilayah_kode, indikator, komoditas, tahun, periode_jenis, periode)`.
   Indeks `(indikator, komoditas, tahun)` dan `(wilayah_kode, tahun)`.
   - **Aturan presedensi saat upsert:** `atap` > `asem` > `sementara` > `potensi`. Jangan menimpa nilai berstatus
     lebih tinggi dengan status lebih rendah. Untuk status sama, file dengan vintage lebih baru (mis. KSA 2026.08
     mengalahkan 2026.07) menang. Proses file KSA bulanan **berurutan dari yang terlama ke terbaru**.
   - Indikator baku (snake_case, satuan eksplisit): `luas_panen_ha`, `produksi_gkg_ton`, `produksi_beras_ton`,
     `luas_v1_ha`, `luas_v2_ha`, `luas_generatif_ha`, `luas_standing_crop_ha`, `luas_persiapan_lahan_ha`,
     `luas_gagal_panen_ha`, `luas_bera_ha`, `luas_tanaman_lain_ha`, `provitas_ku_ha` (sertakan bentuk hasil di
     komoditas atau satuan: GKP/GKG/pipilan), `penduduk_jiwa`, `konsumsi_beras_kg_kapita_tahun` (verifikasi satuan
     di header sheet sumber; konversi bila perlu dan tulis rumusnya di komentar).
   - Komoditas pakai kode dari tabel `commodities` bila ada (`padi`, `jagung`, …); tambahkan kode yang belum ada
     lewat seeder/migrasi data, jangan hardcode di banyak tempat.
4. **`bps_releases` diisi turunan untuk Jember saja** (agar panel Evaluasi Akurasi berfungsi tanpa diubah):
   dari S1 (ATAP 2018–2025, kolom Jan-Apr/Mei-Ags/Sep-Des) → `luas_panen_ha`, `produksi_ton` (GKG),
   `produktivitas_ton_ha` (= produksi/luas), `period` `SR1/SR2/SR3`, `status='ATAP'`, `commodity='padi'`,
   `source` = nama file. Cek dulu bahwa `periodMonths()` mengenali `SR1..SR3`; jika tidak, sesuaikan dengan
   perubahan minimal + tes.
5. **`ksa_monthly`**: impor S4 `kecamatan_round` Jember (Jan 2025) → `harvest_area_ha = Luas Panen Total`,
   `puso_area_ha = Luas Puso`, `bera_area_ha = Luas Bera`, `planted_area_ha = 0` (tidak tersedia — catat),
   `estimated_production_ton = 0` (tidak tersedia), `source='bps_ksa_kecamatan'`, `release_status='sementara'`,
   `data_version='KSA 2025-01'`. **Jangan menghapus baris simulasi bulan lain.** Baris simulasi pada
   kecamatan+bulan+komoditas yang sama boleh ditimpa (tercatat sebagai `updated`).
6. **Tabel baru `ubinan_samples`** (S6, P1): `subround, tahun, komoditas_kode, district_id (FK, dari kec),
   kode_desa_segmen, kode_bs_subsegmen, jenis_sampel (utama/cadangan), status_dokumen, bulan_panen, lat, lon,
   berat_plot_kg, luas_plot_m2, provitas_ku_ha (dihitung bila berat & luas plot tersedia; jika ada kolom hasil
   resmi, pakai itu), raw_payload (jsonb — semua kolom r*** **kecuali** identitas petugas), source_file,
   source_sha256, timestamps`. Unik `(tahun, subround, komoditas_kode, kode_desa_segmen, kode_bs_subsegmen, jenis_sampel)`
   — verifikasi kunci ini unik di data; jika tidak, pakai kunci gabungan lain yang unik dan jelaskan di laporan.
   Analisis/endpoint hanya memakai status `APPROVED BY *` dan `COMPLETED`; `OPEN`/`SUBMITTED` tetap disimpan
   dengan flag `is_final=false`.
7. **Tabel baru `bps_field_phenomena`** (S7, P1): `sumber (ksa|ubinan), tanggal_pelaksanaan, submitted_at,
   district_id (nullable; cocokkan nama kecamatan → master, case/whitespace-insensitive), desa_nama, id_segmen,
   nks, jenis_sampel, komoditas, fenomena_titik (text), fenomena_sekitar (text), source_file, source_sha256`.
   Impor **hanya baris Jember**. Nama & nomor HP **tidak pernah** dibaca ke DB/log. Tolak baris uji (heuristik:
   teks < 15 huruf tanpa spasi, atau pola huruf berulang seperti `Aaaa`/`Hshs…`, atau id segmen tidak 9–10 digit) dan
   catat alasannya di `rejected_rows` tanpa menyalin isi teksnya.
8. **Hak akses:** baca semua endpoint baru = `reference-data.view`. Untuk peran `viewer`: sembunyikan baris
   `status_rilis` `sementara`/`potensi` (angka belum rilis resmi), dan koordinat ubinan dibulatkan via
   `PrivacyService`. Impor = `reference-data.manage` / Artisan.

## Paket kerja

### P0 — wajib
1. Branch baru `feat/data-strategis` dari HEAD sekarang. Baca dulu: `ReferenceController` (ksaImport,
   bpsReleasesImport), `ReferenceImportHistory`, `AnalyticsController::accuracy/periodMonths`, model `District`,
   `KsaMonthly`, `BpsRelease`, `PrivacyService`, dan tes `KsaImportTest`/`AccuracyEvaluationTest`.
2. Migrasi + model `BpsRegionalStat`; helper normalisasi kode wilayah (`app/Support/BpsRegionCode.php`) + unit test.
3. Service parser bersama (`app/Services/DataStrategis/…`): pembaca header bertingkat yang mencari kolom
   **berdasarkan teks header**, bukan posisi; parser S1, S2, S3, S4, S5.
4. Command `php artisan data-strategis:import {jenis} [--file=] [--dry-run] [--force]` dengan jenis:
   `atap-padi` (S1 → `bps_regional_stats` + turunan `bps_releases` Jember), `ksa-kab` (S2, semua file berurutan),
   `fase-padi` (S3), `ksa-kecamatan` (S4 → `ksa_monthly`), `provitas` (S5), dan `all` (urutan: atap-padi, ksa-kab,
   fase-padi, provitas, ksa-kecamatan). Setiap file → satu entri `reference_imports`. Output ringkas: file,
   baris dibaca/insert/update/tolak, alasan tolak teratas.
5. Endpoint baca: `GET /api/v1/reference/bps-stats` (filter `indikator`, `komoditas`, `tahun`, `tahun_dari`,
   `tahun_sampai`, `periode_jenis`, `wilayah_kode`, `wilayah_level`) dan
   `GET /api/v1/reference/bps-stats/ranking` (peringkat Jember di antara kab/kota Jatim untuk satu
   indikator+tahun+periode, termasuk pangsa Jember terhadap total Jatim).
6. Endpoint prakiraan panen sederhana: `GET /api/v1/analytics/harvest-outlook?wilayah_kode=3509` —
   dari fase bulan terakhir: luas Generatif ≈ potensi panen bulan+1, V2 ≈ bulan+2, V1 ≈ bulan+3 (tulis asumsi ini
   di respons sebagai `metode` dan di UI sebagai catatan "indikatif, bukan angka resmi"), dibandingkan dengan
   `luas_panen_ha` aktual bila sudah ada.
7. Tes Feature (fixture XLSX dibuat di tes): parsing S1/S2/S3/S5 versi mini, presedensi status (ATAP tidak tertimpa
   sementara; file lebih baru menang), kode wilayah salah ditolak, `--dry-run` tidak menulis DB, impor ulang file
   sama terdeteksi (sha256), turunan `bps_releases` + panel akurasi menghasilkan selisih, viewer tidak melihat
   `sementara/potensi`, `ksa-kecamatan` tidak menghapus simulasi bulan lain.
8. Jalankan impor nyata `data-strategis:import all --dry-run`, lalu tanpa `--dry-run` pada DB lokal; laporkan
   jumlah baris per indikator dan cek sanity: Jember luas panen ATAP 2024 & 2025 total tahunan sama dengan
   penjumlahan bulanan (toleransi pembulatan ≤ 1 ha), dan nilai Jember muncul di 38 kab/kota.

### P1 — penting
1. `ubinan_samples` + command jenis `ubinan` (S6) + endpoint `GET /api/v1/reference/ubinan` (agregat per
   kecamatan × komoditas × subround: n sampel final, rata-rata/median/min/maks provitas; viewer: sel dengan
   n < ambang `PrivacyService` disupresi) + `GET /api/v1/reference/ubinan/points` (titik, koordinat dibulatkan
   untuk viewer).
2. Validasi silang provitas: di `PlausibilityCheckService` (atau service baru jika lebih bersih), bandingkan
   `report_harvest_details.productivity_ku_ha_gkg` dengan median ubinan BPS kecamatan+komoditas+subround yang sama
   dan `provitas_ku_ha` kab dari S5 (konversi GKP→GKG pakai faktor sheet `Konversi`, 0,8602 untuk padi — baca dari
   file, jangan hardcode tanpa komentar sumber). Tandai bila menyimpang > 25% (ambang di `config`).
3. `bps_field_phenomena` + command jenis `fenomena` (S7) + endpoint `GET /api/v1/reference/bps-phenomena`
   (filter sumber, tahun, kecamatan, komoditas). Tampilkan sebagai "Arsip fenomena KSA/Ubinan BPS" di
   `PhenomenaPage` (tab atau panel terpisah, jangan ganggu fitur yang ada).
4. Neraca beras: `GET /api/v1/analytics/rice-balance?tahun=` → produksi beras Jember (S1/S2) vs kebutuhan
   (penduduk S4 × konsumsi per kapita S4), surplus/defisit per bulan dan tahunan; sebutkan sumber & tahun data
   konsumsi yang dipakai di respons.
5. Provitas jagung dari file KSA jagung (sheet `yield_20xx`, baris Jember) → `bps_regional_stats`
   (`provitas_ku_ha`, komoditas `jagung`, periode subround Jan-Apr/Mei-Ags/Sep-Des = 1/2/3). Luas panen jagung kab
   hanya bila benar-benar ada di file.
6. Frontend — halaman baru `apps/web/src/pages/StrategicDataPage.tsx` (rute `/data-strategis`, menu di grup data
   referensi, izin `reference-data.view`), komponen kecil per panel:
   - Tren luas panen & produksi Jember 2018–2026 (garis; bulanan + toggle subround/tahunan), badge status
     ATAP/ASEM/Sementara/Potensi per titik.
   - Fase tumbuh (area bertumpuk V1/V2/G/PL/Bera/Gagal panen) + kartu prakiraan panen 1–3 bulan.
   - Peringkat Jember di Jatim (bar horizontal 38 kab/kota, Jember disorot) untuk indikator terpilih.
   - Provitas Jember vs Jatim per subround per komoditas.
   - Neraca beras (P1-4) dan ringkasan ubinan per kecamatan (P1-1).
   - Setiap panel punya keadaan kosong rapi, keterangan sumber (nama file + status rilis), dan dukungan mode gelap
     dengan token Tailwind yang ada. Banner kuning bila ada data `sementara/potensi`.
   - Tambahkan tipe & fungsi klien di `lib/api.ts`; jika repo memakai `npm run sync-types`, jalankan.
7. Tes Feature untuk endpoint P1 (privasi ubinan & fenomena: pastikan tidak ada nama/HP di respons maupun di DB —
   tes dengan fixture berisi nama/HP palsu `TEST_NAMA`/`081200000000`).

### P2 — opsional (kerjakan hanya bila P0 & P1 hijau)
1. Hortikultura SPH (S8) → `bps_regional_stats` (indikator `luas_panen_habis_ha`, `luas_panen_belum_habis_ha`,
   `produksi_kuintal`, komoditas dari `Kode Komoditas`/`Komoditas`, kode kab 2 digit → `35xx`; status `atap` untuk
   file `_atap`, selain itu `sementara`). Tambahkan komoditas ke tabel `commodities` grup `hortikultura`.
2. Perkebunan Sedap (S9) → tabel/indikator agregat **kabupaten** saja (jumlah luas TM/TBM, produksi kering per
   bulan); jangan menyimpan data per perusahaan kecuali sebagai agregat.
3. Daftarkan tabel baru ke asisten AI read-only (`apps/ai`, cari whitelist tabel/skema yang dipakai sidecar) agar
   bisa ditanya ("berapa luas panen Jember Agustus 2026?"); tetap hormati aturan viewer.
4. Dokumentasi: tambahkan bagian "Data Strategis" di `docs/bps/DOKUMENTASI-IMPLEMENTASI.md` (sumber, tabel,
   command, aturan presedensi, privasi, cara memperbarui bulanan).

## Batasan & pengaman

- Jangan ubah, pindah, atau hapus apa pun di `C:\laragon\www\data-strategis-jember`. Jangan menyalin file sumber
  ke repo.
- Jangan pernah menyimpan/menampilkan/menulis ke log: nama petugas (PCS/PMS/pencacah), nomor HP, URL dokumen
  FASIH. Uji ini secara eksplisit.
- Jangan ubah kode wilayah BPS; jangan hapus data simulasi yang ada (hanya timpa sel yang sama).
- Data uji/dummy wajib berprefiks `TEST_`/`DUMMY_`.
- Perubahan minimal pada kode yang ada; ikuti gaya proyek (Pint, PHPStan, strict types bila dipakai).
- File besar: selalu `setReadDataOnly(true)`, `setLoadSheetsOnly([...])`, dan proses per baris; target memori
  < 512 MB untuk file 18 MB. Jangan memuat file 18 MB di tes.
- Jangan commit/push kecuali pemilik meminta. Jangan ubah `.env` asli (hanya `.env.example`).

## Verifikasi wajib sebelum lapor selesai

```powershell
cd C:\laragon\www\new-jagapadi-3509\apps\api
php artisan migrate
php artisan test
composer analyse
composer lint
php artisan data-strategis:import all --dry-run
cd C:\laragon\www\new-jagapadi-3509
npm run typecheck
npm run lint
npm run build --workspace apps/web
```

Lalu buka `http://jagapadi.test/data-strategis` (melayani `apps/web/dist`, jadi build dulu) sebagai `statistisi`
dan `viewer` (kredensial uji di README), pastikan grafik terisi data nyata dan viewer tidak melihat angka
sementara/potensi.

## Format laporan akhir (Bahasa Indonesia)

1. Status per paket P0/P1/P2 (selesai / sebagian / belum) beserta alasannya.
2. Daftar file yang dibuat/diubah (path).
3. Hasil impor nyata: tabel jumlah baris per jenis × indikator, jumlah ditolak + 3 alasan teratas.
4. Hasil sanity check (angka Jember tahunan ATAP 2024/2025 vs jumlah bulanan; posisi peringkat Jember).
5. Output ringkas test/analyse/lint/typecheck/build — jujur bila ada yang gagal.
6. Asumsi yang diambil (mis. arti kolom ubinan, satuan konsumsi) dan hal yang belum terverifikasi.
