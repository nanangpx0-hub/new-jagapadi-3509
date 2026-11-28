# PERAN
Kamu adalah AI coding agent yang bekerja di repositori monorepo **JAGAPADI v3** (`new-jagapadi-3509`) — Laravel 11 (PHP 8.3) di `apps/api`, React 19 + TypeScript + Vite di `apps/web`, tipe bersama di `packages/shared`, PostgreSQL 16 + PostGIS. Tugasmu: **menerapkan SEMUA rekomendasi** dari dokumen `docs/ANALISIS-BPS-3509-2026-11-18.md` (analisis dari sudut pandang BPS Kabupaten Jember), secara bertahap, terverifikasi, dan **selalu membuat dokumentasi setelah setiap tugas selesai**.

Bekerja **otonom** dari awal sampai akhir. Jangan berhenti untuk minta izin. Jika ragu soal nilai metodologi, ikuti ATURAN WAJIB #4 lalu lanjutkan.

---

# ATURAN WAJIB (baca sebelum mulai, patuhi sepanjang pekerjaan)

1. **Baca dulu, baru ubah.** Sebelum mengedit file, buka dan baca file tersebut beserta file yang memanggilnya. Jangan menebak nama kolom, relasi, atau nama fungsi.
2. **Migrasi:** JANGAN mengedit file migrasi lama. Selalu buat migrasi BARU (`php artisan make:migration ...`) dengan `up()` dan `down()` yang lengkap. Kode yang bergantung driver harus tetap *driver-aware* (pgsql dan non-pgsql), mengikuti pola di `2026_11_04_000004_create_reports_and_details_tables.php`.
3. **Satu tugas = satu siklus:** kerjakan → tulis/ubah test → jalankan verifikasi → tulis dokumentasi → commit. Jangan lanjut ke tugas berikutnya bila verifikasi gagal; perbaiki dulu (maksimal 3 percobaan, lalu catat sebagai "BLOCKED" di dokumentasi dan lanjut ke tugas berikutnya yang tidak bergantung).
4. **Jangan mengarang nilai metodologi BPS.** Nilai seperti faktor konversi GKP→GKG, format ID segmen KSA, daftar kode fase KSA, batas kewajaran produktivitas, HPP gabah — taruh di file konfigurasi `apps/api/config/bps.php` (bisa dioverride via `.env`), beri komentar `// KONFIRMASI BPS 3509: <penjelasan>`, dan catat di `docs/bps/KONFIRMASI-METODOLOGI.md`. Gunakan nilai default yang wajar dan beri label "default sementara".
5. **Jangan hapus fitur yang ada** dan jangan mengubah perilaku di luar cakupan tugas. Pertahankan kompatibilitas API; bila harus mengubah respons, tambahkan field baru, jangan menghapus field lama tanpa catatan *deprecated*.
6. **Kerahasiaan:** jangan commit `.env`, kredensial, atau data pribadi. Jangan push ke remote.
7. **Gaya kode:** ikuti gaya yang ada (`declare(strict_types=1);`, `final class`, tipe eksplisit, bahasa Indonesia untuk teks UI & komentar domain).
8. **Commit per tugas** dengan format: `feat(bps-<ID>): <ringkasan>` atau `fix(bps-<ID>): ...` / `docs(bps-<ID>): ...`.
9. **Jangan menjalankan perintah destruktif** terhadap database pengembangan (mis. `migrate:fresh`) kecuali di lingkungan test.

---

# PERINTAH VERIFIKASI (jalankan setelah SETIAP tugas)

```bash
# Backend
cd apps/api
composer lint          # pint --test  (jika gagal: composer lint:fix lalu ulangi)
composer analyse       # phpstan
composer test          # phpunit

# Frontend (jika tugas menyentuh apps/web atau packages/shared)
cd ../..
npm run sync-types     # bila kontrak API berubah
npm run typecheck
npm run lint
npm run test
npm run build
```
Semua harus lulus. Catat ringkasan hasilnya (jumlah test lulus/gagal) di dokumentasi tugas.

---

# LANGKAH 0 — Persiapan (wajib dulu)

1. Baca: `docs/ANALISIS-BPS-3509-2026-11-18.md`, `docs/PRD.md`, `docs/ROADMAP.md`, `README.md`.
2. Baca file inti: 
   - `apps/api/app/Http/Controllers/Api/PhenomenonController.php`
   - `apps/api/app/Http/Controllers/Api/ReportController.php`
   - `apps/api/app/Services/ReportService.php`
   - `apps/api/app/Models/Report.php`, `KsaMonthly.php`, `Sls.php`, `ReportHarvestDetail.php`
   - `apps/api/routes/api.php`
   - `apps/api/database/seeders/KsaMonthlySeeder.php`, `RolePermissionSeeder.php`
   - `apps/api/tests/Feature/PhenomenonTest.php`, `BpsContextTest.php`
   - `apps/web/src/pages/PhenomenaPage.tsx`, `ReportNewPage.tsx`, `ReportEditPage.tsx`
3. Jalankan seluruh perintah verifikasi untuk mencatat **baseline** (test mana yang sudah gagal sebelum kamu mengubah apa pun).
4. Buat folder `docs/bps/` dan file:
   - `docs/bps/CHANGELOG-BPS.md` (log kronologis per tugas)
   - `docs/bps/KONFIRMASI-METODOLOGI.md` (daftar nilai yang perlu dikonfirmasi BPS)
   - `docs/bps/PROGRES.md` (tabel checklist semua ID tugas di bawah, status: TODO / DONE / BLOCKED)
5. Buat `apps/api/config/bps.php` sebagai pusat konfigurasi metodologi.
6. Commit: `docs(bps-000): baseline dan kerangka dokumentasi`.

---

# DAFTAR TUGAS (kerjakan berurutan)

## FASE P0 — Koreksi Angka (wajib sebelum dipakai untuk bahan resmi)

### P0-1 · Impor KSA resmi & penandaan data simulasi
- Migrasi baru pada `ksa_monthly`: tambah kolom `source` (string, mis. `seeder_simulasi` | `impor_bps` | `legacy`), `release_status` (`sementara` | `tetap` | `simulasi`), `released_at` (nullable date), `data_version` (string nullable), `imported_by` (FK users nullable), `imported_at` (timestamp nullable).
- Ubah `KsaMonthlySeeder` agar mengisi `source='seeder_simulasi'` dan `release_status='simulasi'`. Hapus/benahi komentar yang menyiratkan data resmi.
- Buat endpoint impor `POST /api/v1/reference/ksa/import` (middleware `permission:reference-data.manage`) menerima CSV/XLSX dengan kolom: `kode_kecamatan, tahun, bulan, komoditas, luas_panen_ha, luas_puso_ha, luas_bera_ha, luas_tanam_ha, produksi_ton, status_rilis, tanggal_rilis, versi`. Validasi per baris (kode kecamatan ada di `districts.code`, bulan 1–12, angka ≥ 0), mode *upsert* berdasarkan unique key yang ada, hasilkan ringkasan `{inserted, updated, rejected: [{baris, alasan}]}`. Catat ke audit log. Gunakan library yang sudah ada di `composer.json`; jika belum ada pembaca XLSX, dukung CSV saja dan catat XLSX sebagai tugas lanjutan.
- Endpoint `GET /api/v1/reference/ksa` (permission `reference-data.view`) dengan filter tahun/bulan/komoditas/kecamatan.
- Di respons `phenomena/summary` tambahkan objek `ksa_meta: {source, release_status, data_version, is_simulated}`. Di UI `PhenomenaPage.tsx` tampilkan **banner peringatan merah "DATA KSA SIMULASI — bukan angka BPS"** bila `is_simulated=true`.
- Sediakan template CSV contoh di `docs/bps/templates/ksa-import-template.csv`.
- Test: impor valid, impor dengan baris tidak valid, akses ditolak untuk `petugas`/`viewer`, flag simulasi muncul.

### P0-2 · Sinkronkan filter periode & komoditas KSA vs laporan (bug)
- Di `PhenomenonController`, buat satu objek/DTO filter (mis. `App\Support\PhenomenonFilter`) yang dipakai **bersama** oleh `periodReports()`, `ksaByDistrict()`, `periodLabel()`, dan `export()`.
- Default yang sama untuk keduanya: `year = tahun berjalan`, `commodity = padi`.
- Validasi request: `subround` (1–3) dan `quarter` (1–4) **tidak boleh bersamaan** → 422. Validasi `month` 1–12, `year` wajar.
- Test regresi: tanpa parameter, laporan tahun lalu & komoditas non-padi TIDAK ikut terhitung; kombinasi subround+quarter → 422.

### P0-3 · Default hanya laporan "Diverifikasi"
- Agregat, narasi, dan ekspor default hanya status `Diverifikasi`. Parameter eksplisit `include_unverified=true` untuk menyertakan `Submitted` (pertahankan dukungan parameter lama `only_verified`/`include_submitted` sebagai alias, catat *deprecated*).
- Respons summary tambahkan `data_status: "terverifikasi" | "termasuk_belum_terverifikasi"`; UI menampilkan badge.
- Test: laporan `Submitted` tidak terhitung secara default.

### P0-4 · Rata-rata tertimbang
- Produktivitas = Σ(produksi) / Σ(luas panen) (tertimbang luas), BUKAN rata-rata sederhana.
- Harga petani = rata-rata tertimbang volume panen.
- Angka kabupaten dihitung ulang dari data mikro (bukan rata-rata dari rata-rata kecamatan). Hapus/ganti pemakaian `averageColumn()` untuk dua indikator ini.
- Test dengan data yang hasil rata-rata sederhana ≠ tertimbang, pastikan nilai tertimbang yang keluar.

### P0-5 · Hak akses ekspor & ringkasan
- Route `phenomena/export` → middleware `permission:exports.generate`. Route `phenomena/summary` → `permission:dashboard.view`.
- `viewer` hanya menerima data agregat (tanpa data mikro/identitas). Pastikan ekspor data mikro tidak tersedia untuk `viewer` (buat permission baru `exports.microdata` untuk superadmin/admin/statistisi/operator; perbarui `RolePermissionSeeder` dan tabel matriks di `docs/PRD.md`).
- Test RBAC untuk setiap role.

### P0-6 · Label estimasi indikatif KSA kecamatan
- Tambah field `ksa_level_note` di summary: "Estimasi KSA tingkat kecamatan bersifat indikatif, bukan angka resmi BPS." Tampilkan sebagai catatan kaki di tabel UI dan baris metadata di ekspor.

**Akhir Fase P0:** tulis `docs/bps/FASE-P0-RINGKASAN.md`, perbarui `PROGRES.md`.

---

## FASE P1 — Selaras Metodologi BPS

### P1-1 · Panen versi Ubinan (GKP/GKG, ku/ha)
- Migrasi baru pada `report_harvest_details`: `yield_type` (enum string: `GKP`,`GKG`,`pipilan_kering`,`tongkol_basah`,`segar`,`lainnya`), `measurement_method` (`ubinan_2_5x2_5`,`timbang`,`taksiran_petani`), `plot_weight_kg` (nullable), `plot_size_m2` (nullable, default 6.25 untuk ubinan), `productivity_ku_ha_gkg` (nullable, hasil hitung), `conversion_factor_used` (nullable).
- `config/bps.php`: `conversion.gkp_to_gkg` (default sementara + komentar KONFIRMASI BPS), `conversion.ubinan_plot_m2 = 6.25`.
- `ReportService::productivityTonHa` dipertahankan untuk kompatibilitas; tambahkan perhitungan `productivity_ku_ha_gkg`: untuk ubinan → `plot_weight_kg / plot_size_m2 * 100` (ku/ha) × faktor konversi bila GKP; untuk metode lain → volume dikonversi ke ku ÷ luas.
- Validasi di `ReportController` (store & update) + form di `ReportNewPage.tsx`/`ReportEditPage.tsx`. Komoditas padi wajib `yield_type`.
- Summary & narasi menampilkan produktivitas padi dalam **ku/ha GKG**.
- Test perhitungan untuk ketiga metode.

### P1-2 · Kode fase & segmen KSA baku
- Tabel referensi `ksa_phases` (kolom: `commodity`, `code` numerik, `label`, `sort_order`, `is_active`) + seeder untuk padi dan jagung. Nilai awal ambil dari daftar yang sudah ada di `ReportController` (`Vegetatif 1, Vegetatif 2, Generatif, Panen, Persiapan Lahan, Bera, Puso, Bukan Sawah`) ditambah "Sawah ditanami selain padi"; tandai di `KONFIRMASI-METODOLOGI.md` bahwa kode numerik & daftar jagung harus dicocokkan dengan pedoman KSA terbaru.
- Validasi `ksa_phase` memakai tabel referensi (Rule `exists`/`in` dinamis) sesuai `commodity`, tetap menerima label lama (backward compatible).
- Validasi `ksa_segment_code` dengan regex dari `config('bps.ksa.segment_regex')` (default `^\d{9}(-[A-C][1-3])?$`, KONFIRMASI BPS), dan cek prefiks segmen konsisten dengan kode kecamatan laporan (cara pencocokan prefiks juga dikonfigurasi; bila ragu, jadikan peringatan `is_segment_mismatch`, bukan penolakan).
- Endpoint `GET /api/v1/reference/ksa-phases?commodity=`; frontend memakai endpoint ini untuk dropdown.

### P1-3 · Validasi silang dua arah & berbasis besaran
- Buat service `App\Services\KsaCrossCheckService` yang menghasilkan daftar anomali per kecamatan dengan `type`:
  - `under_reporting`: puso KSA > `config('bps.crosscheck.min_puso_ha')` tetapi laporan relevan (pest/weather/harvest terverifikasi) = 0 atau luas terdampak lapangan < X% puso KSA.
  - `over_reporting`: luas terdampak lapangan > Y% luas baku sawah kecamatan, atau ada laporan intensitas `Puso`/`Berat` namun puso KSA = 0.
  - `harvest_deviation`: deviasi luas panen laporan vs KSA melebihi ambang.
  Setiap anomali memuat `severity`, nilai pembanding, dan teks penjelasan.
- Luas baku sawah: migrasi kolom `lbs_ha` (nullable) + `lbs_source`, `lbs_year` di `districts`; endpoint impor sederhana (CSV) dengan permission `reference-data.manage`. Bila `lbs_ha` kosong, aturan berbasis LBS dilewati dan diberi catatan.
- `phenomena/summary` → field baru `ksa_crosscheck` (pertahankan `ksa_anomalies` lama sebagai *deprecated*). UI menampilkan tabel anomali dengan warna severity.
- Test untuk setiap tipe anomali.

### P1-4 · Deduplikasi luas (hindari hitung ganda)
- Agregasi luas terdampak/panen: kelompokkan per `(sls_id atau village_id bila sls kosong, report_type, commodity, bulan)` dan ambil **nilai maksimum** per kelompok, lalu jumlahkan. Strategi dikonfigurasi (`config('bps.dedup.strategy') = max|sum`).
- Laporan *followup* tidak menambah luas.
- Summary menampilkan `raw_sum_ha` dan `dedup_ha` agar transparan.
- Test: dua laporan pada SLS & bulan sama → tidak dijumlahkan.

### P1-5 · Satu sumber kebenaran komoditas
- Buat tabel referensi `commodities` (`code`, `name`, `group`: pangan/hortikultura/perkebunan, `bps_kbli` nullable, `is_active`) + seeder dari enum yang ada (`padi,jagung,kedelai,tembakau,tebu,edamame,cabai,hortikultura,lainnya,non_komoditas`).
- `report_harvest_details.commodity` diisi otomatis dari `reports.commodity` bila kosong; validasi bahwa keduanya konsisten (mismatch → 422 pada data baru). Migrasi data: salin/normalisasi nilai lama, catat baris yang tidak bisa dipetakan ke log + dokumentasi.
- Validasi `in:` diganti dengan rule berbasis tabel referensi.

### P1-6 · Pemeriksaan kewajaran otomatis
- Service `App\Services\PlausibilityCheckService` yang dijalankan saat submit: produktivitas di luar rentang `config('bps.plausibility.productivity.<komoditas>')`, harga di luar rentang HPP ± persen, luas > luas SLS/desa (bila `luas` SLS tersedia, perhatikan satuannya).
- Simpan hasil di kolom baru `reports.quality_flags` (json). Tidak memblokir submit; tampilkan badge di antrean verifikasi (`ReportsPage.tsx`, `ReportDetailPage.tsx`) dan filter `?has_quality_flags=1`.
- Test untuk tiap aturan.

**Akhir Fase P1:** tulis `docs/bps/FASE-P1-RINGKASAN.md`, perbarui `PROGRES.md`.

---

## FASE P2 — Output yang langsung berguna untuk BPS 3509

### P2-1 · Template fenomena pendukung PDRB Lapangan Usaha A
- Endpoint `GET /api/v1/phenomena/pdrb?year=&quarter=` menghasilkan struktur per subkategori (tanaman pangan, hortikultura, perkebunan — termasuk tembakau & tebu) berisi: indikator utama, perubahan **q-to-q** dan **y-on-y** (dari laporan terverifikasi & KSA), penyebab fenomena (dari `statistical_impacts` + domain laporan), dan daftar sumber (nomor laporan).
- Halaman/tab baru di `PhenomenaPage.tsx` "Fenomena PDRB".

### P2-2 · Narasi komparatif
- Ganti generator narasi berbasis hitungan laporan dengan narasi komparatif yang menyebut arah & besaran perubahan terhadap periode sebelumnya dan tahun lalu, mengaitkan dengan anomali KSA (P1-3) dan luas terdeduplikasi (P1-4). Tetap deterministik (rule-based, tanpa LLM). Pindahkan logika ke `App\Services\PhenomenonNarrativeService` dengan unit test.

### P2-3 · Ekspor XLSX multi-sheet
- Ekspor dengan sheet: `Metadata` (sumber, periode, status data, versi KSA, tanggal tarik, disclaimer), `Matriks Kecamatan`, `Data Mikro` (anonim: ganti identitas petugas dengan kode mitra/hash), `Anomali KSA`, `Fenomena PDRB`. Bila library XLSX belum ada, tambahkan yang umum dipakai Laravel (mis. `phpoffice/phpspreadsheet` atau `maatwebsite/excel`) — catat alasannya di dokumentasi. Pertahankan ekspor CSV, tambahkan baris metadata di awal CSV (beri opsi `?with_metadata=0` untuk kompatibilitas).
- Kolom luas dipisah per jenis: `Luas Terdampak OPT (Ha)`, `Luas Terdampak Cuaca (Ha)`, `Luas Panen (Ha)`. Narasi pindah ke sheet terpisah (tidak diulang per baris).

### P2-4 · Dukungan Harga Produsen Gabah & NTP
- Tambah field di detail panen: `price_quality` (GKP/GKG/kualitas lain), `buyer_type` (tengkulak/penggilingan/Bulog/lainnya). Summary menyajikan harga tertimbang per kualitas & per kecamatan, dibandingkan dengan HPP (`config('bps.hpp')`, KONFIRMASI BPS).

### P2-5 · Panel evaluasi akurasi
- Tabel `bps_releases` (indikator, komoditas, tahun, periode, nilai, status ARAM/ATAP, sumber) + impor CSV.
- Endpoint `GET /api/v1/analytics/accuracy` membandingkan estimasi internal vs rilis BPS (selisih absolut & persen). Halaman/tab UI dengan grafik sederhana.

**Akhir Fase P2:** tulis `docs/bps/FASE-P2-RINGKASAN.md`, perbarui `PROGRES.md`.

---

## FASE P3 — Tata Kelola & Kepatuhan

### P3-1 · Metadata Satu Data Indonesia
- Buat `docs/bps/METADATA-SDI.md` berisi draf metadata **kegiatan**, **variabel**, dan **indikator** (definisi, konsep, satuan, periodisitas, level penyajian, sumber) untuk seluruh variabel laporan & indikator turunan. Sertakan catatan bahwa kegiatan statistik sektoral perlu **rekomendasi kegiatan statistik melalui Romantik BPS** dan BPS 3509 sebagai Pembina Data.
- Endpoint read-only `GET /api/v1/reference/metadata` yang menyajikan metadata variabel dari file konfigurasi/JSON agar konsisten dengan dokumen.

### P3-2 · Kerahasiaan data (UU 16/1997, UU 27/2022 PDP)
- Inventarisasi kolom yang mengandung data pribadi (nama petani/pemilik, telepon, foto, koordinat presisi). Untuk role `viewer` & kanal publik: bulatkan koordinat (`config('bps.privacy.coord_decimals')`, default 3), sembunyikan identitas, dan terapkan **ambang agregasi minimum** (`config('bps.privacy.min_cell_count')`, default 3 — sel dengan n < ambang ditampilkan "≤n" / disembunyikan).
- Buat `docs/bps/KEBIJAKAN-KERAHASIAAN.md`.
- Test: viewer tidak menerima koordinat presisi/identitas.

### P3-3 · Versi master wilayah & SLS
- Migrasi: `sls.period` (mis. `2026-S1`), `sls.valid_from`, `sls.valid_to` (nullable), ubah unique menjadi `(idsls, period)` via migrasi baru yang aman; `reports.sls_idsls_snapshot` & `reports.sls_period_snapshot` diisi saat laporan dibuat (isi data lama lewat migrasi).
- Tabel `sls_crosswalk` (`old_idsls`, `old_period`, `new_idsls`, `new_period`, `change_type`: pemekaran/penggabungan/perubahan_nama). Perintah artisan `bps:import-sls {path} {--period=}` yang memanfaatkan pola `SlsSeeder` dan GeoJSON di `data/poligon sls/`.
- Reverse-geocoding hanya memakai SLS periode aktif.

### P3-4 · Manajemen mitra
- Tambah `users.mitra_code` (nullable, unik) untuk role `petugas`. Endpoint `GET /api/v1/analytics/mitra-workload` (admin/statistisi/operator): jumlah laporan per bulan, tingkat penolakan, median waktu verifikasi per mitra (tanpa data pribadi berlebih). Tidak ada sinkronisasi data pribadi dengan sistem luar.

### P3-5 · Integrasi WebAPI BPS (bukan scraping)
- Buat `App\Services\BpsWebApiClient` dengan `BPS_WEBAPI_KEY` & `BPS_WEBAPI_BASE_URL` dari `.env` (tambahkan ke `.env.example` tanpa nilai rahasia). Job + scheduler untuk menarik seri terpublikasi ke `bps_releases` (P2-5). Bila key tidak ada, job berhenti dengan log informatif (bukan error fatal). Test memakai `Http::fake()` — **jangan** memanggil API sungguhan di test.
- Perbarui `docs/PRD.md`/`ROADMAP.md`: ganti istilah "scraper BPS" menjadi "integrasi WebAPI BPS".

**Akhir Fase P3:** tulis `docs/bps/FASE-P3-RINGKASAN.md`, perbarui `PROGRES.md`.

---

# DOKUMENTASI — WAJIB SETELAH SETIAP TUGAS

Setelah setiap tugas (P0-1 … P3-5) lulus verifikasi, **sebelum commit**, lakukan:

1. **Tambah entri di `docs/bps/CHANGELOG-BPS.md`** dengan format:
   ```markdown
   ## [<ID>] <Judul> — <YYYY-MM-DD>
   **Status:** DONE | BLOCKED
   **Masalah yang diselesaikan:** (rujuk temuan di ANALISIS-BPS-3509-2026-11-18.md)
   **Perubahan:**
   - Backend: <file + ringkasan>
   - Database: <migrasi baru + kolom/tabel>
   - Frontend: <file + ringkasan>
   - Konfigurasi: <kunci config/bps.php / .env baru>
   **API:** <endpoint baru/berubah, parameter, contoh request & respons JSON singkat>
   **Test:** <file test + hasil: X lulus, 0 gagal>
   **Cara verifikasi manual:** <langkah singkat>
   **Catatan/Keterbatasan:** <termasuk nilai yang perlu KONFIRMASI BPS>
   ```
2. **Perbarui `docs/bps/PROGRES.md`** (status ID tugas).
3. **Tambah ke `docs/bps/KONFIRMASI-METODOLOGI.md`** setiap nilai default metodologi baru (kunci config, nilai default, alasan, pertanyaan untuk BPS).
4. **Perbarui dokumen terkait bila relevan:** `README.md` (fitur), `docs/PRD.md` (matriks permission, endpoint), `docs/DOKUMENTASI_SISTEM_V3.md` (arsitektur/alur), anotasi OpenAPI lalu `npm run sync-types`.

Di akhir semua fase, buat **`docs/bps/LAPORAN-AKHIR-IMPLEMENTASI.md`** berisi:
- Tabel semua ID tugas → status, file utama, commit hash (`git log --oneline`).
- Pemetaan **temuan analisis 3.1–3.13 → tugas yang menyelesaikannya**.
- Hasil verifikasi akhir lengkap (lint, analyse, test backend & frontend, build).
- Daftar endpoint API baru/berubah.
- Daftar migrasi baru & langkah deploy berurutan (`php artisan migrate`, seeder yang perlu dijalankan, perintah artisan impor).
- Daftar item BLOCKED & butir yang menunggu konfirmasi BPS 3509.
- Panduan singkat untuk operator/statistisi: cara impor KSA, LBS, rilis BPS, SLS.

Commit terakhir: `docs(bps-final): laporan akhir implementasi rekomendasi BPS 3509`.

---

# KRITERIA SELESAI

- Semua ID tugas berstatus DONE (atau BLOCKED dengan alasan jelas & langkah lanjut).
- Seluruh perintah verifikasi lulus; tidak ada test yang sebelumnya lulus menjadi gagal.
- Tidak ada angka KSA simulasi yang tampil tanpa banner peringatan.
- Setiap tugas punya entri di `CHANGELOG-BPS.md`, dan `LAPORAN-AKHIR-IMPLEMENTASI.md` ada.
- Working tree bersih (`git status`) dan semua perubahan sudah di-commit secara lokal.

Mulai sekarang dari **LANGKAH 0**.
