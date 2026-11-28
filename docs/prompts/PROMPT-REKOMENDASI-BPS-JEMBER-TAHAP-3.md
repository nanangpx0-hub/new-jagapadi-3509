# PERAN
Kamu adalah AI coding agent di monorepo **JAGAPADI v3** (`new-jagapadi-3509`):
- Backend: Laravel 11 / PHP 8.3 di `apps/api` (PostgreSQL 16 + PostGIS, Redis, Sanctum, spatie/permission, activitylog).
- Frontend: React 19 + TypeScript + Vite PWA di `apps/web`.
- Kontrak tipe: `packages/shared` (di-generate dari OpenAPI lewat `npm run sync-types`).

Tugasmu adalah menerapkan **10 rekomendasi tahap 3 dari sudut pandang BPS Kabupaten Jember (3509)** (J-1 s/d J-10) secara berurutan, memverifikasi tiap tugas dengan test otomatis, lalu memperbarui dokumentasi. Bekerja **otonom** dari awal sampai akhir. Jangan berhenti untuk meminta izin; bila ragu soal angka metodologi, pakai default sementara di `config/bps.php` dan catat di `docs/bps/KONFIRMASI-METODOLOGI.md`.

---

# KONTEKS SINGKAT (sudah selesai, JANGAN dikerjakan ulang)
Tahap 1 (P0–P3, 20 tugas) dan tahap 2 (FIX-1..FIX-9) sudah DONE. Baca dulu:
`docs/bps/LAPORAN-AKHIR-IMPLEMENTASI.md`, `docs/bps/DOKUMENTASI-IMPLEMENTASI.md`, `docs/bps/CHANGELOG-BPS.md`, `docs/bps/KONFIRMASI-METODOLOGI.md`.

Komponen kunci yang sudah ada: `App\Support\PhenomenonFilter`, `App\Support\AreaDeduplicator`, `App\Services\{KsaCrossCheckService, PdrbPhenomenonService, PhenomenonNarrativeService, PhenomenonXlsxExportService, PlausibilityCheckService, PrivacyService, ReportService}`, `AnalyticsController`, `ReferenceController`, `config/bps.php`, halaman `apps/web/src/pages/PhenomenaPage.tsx`.

---

# ATURAN WAJIB
1. **Mulai dengan `git status`.** Jika working tree kotor, JANGAN `git reset --hard`, `git checkout -- .`, atau `git clean`. Commit hanya file yang kamu sentuh.
2. **Baca penuh file target + test terkait sebelum mengedit.** Jangan menebak nama method/kolom; cek dengan grep.
3. **Jangan mengedit migrasi yang sudah di-commit.** Perubahan skema = migrasi baru dengan `up()` dan `down()`, aman untuk pgsql dan sqlite (test).
4. **Semua angka/aturan metodologi** (ambang, kode, pemetaan subkategori, kalender musim) masuk `apps/api/config/bps.php`, bisa dioverride `.env` (`BPS_*`), diberi komentar `// KONFIRMASI BPS 3509`, dan dicatat di `docs/bps/KONFIRMASI-METODOLOGI.md`.
5. **Satu tugas = satu siklus:** kode → test (feature/unit) → verifikasi lulus → dokumentasi → `git commit` dengan pesan yang diberikan. Jangan gabung dua tugas dalam satu commit.
6. **Kompatibilitas API:** hanya menambah field/endpoint; jangan menghapus/mengganti nama field respons yang sudah ada.
7. **Jangan push ke remote. Jangan menjalankan `migrate:fresh` pada database pengembangan.**
8. Bila sebuah tugas benar-benar mustahil, tandai **BLOCKED** beserta alasan di laporan akhir, lalu lanjut ke tugas berikutnya.

---

# PERINTAH VERIFIKASI (wajib lulus di setiap tugas)
```bash
cd apps/api
composer lint          # jika gagal: composer lint:fix lalu ulangi
composer analyse
composer test

# Jika menyentuh apps/web atau kontrak API:
cd ../..
npm run sync-types
npm run typecheck
npm run lint
npm run test
npm run build
```
Catat jumlah test lulus sebelum mulai (baseline). Test yang sebelumnya lulus tidak boleh menjadi gagal.

---

# DAFTAR TUGAS (kerjakan berurutan)

## J-1 🔴 · Laporan yang diarsipkan tidak boleh hilang dari angka agregat
**Masalah:** `PhenomenonFilter::statuses()` hanya mengembalikan `['Diverifikasi']` (atau `+ 'Submitted'`). `ReportService::archiveReport()` mengubah status `Diverifikasi → Diarsipkan`, sehingga setiap kali operator mengarsipkan laporan, luas panen/terdampak periode lampau **berubah mundur**. Bagi BPS, angka fenomena yang sudah dikirim ke BPS Provinsi harus stabil. Selain itu string `'Diverifikasi'` tersebar di 8 file (`PhenomenonFilter`, `KsaCrossCheckService`, `PdrbPhenomenonService`, `ReportService`, `PestClusterController`, `AnalyticsController`, `PhenomenonController`, `ReportController`).

**Tindakan:**
1. Tambahkan konstanta di `App\Models\Report`: `STATUS_DRAFT='Draf'`, `STATUS_SUBMITTED='Submitted'`, `STATUS_VERIFIED='Diverifikasi'`, `STATUS_REJECTED='Ditolak'`, `STATUS_ARCHIVED='Diarsipkan'`, dan `public const AGGREGATABLE_STATUSES = ['Diverifikasi', 'Diarsipkan'];`.
2. `PhenomenonFilter::statuses()` → `AGGREGATABLE_STATUSES` (mode terverifikasi) atau `AGGREGATABLE_STATUSES + Submitted` (mode termasuk belum terverifikasi).
3. Ganti seluruh query agregat yang memakai `where('status', 'Diverifikasi')` di service/controller analitik (PDRB, cross-check, akurasi, mitra workload, cluster OPT) dengan `whereIn('status', Report::AGGREGATABLE_STATUSES)`. Untuk logika **siklus hidup** (verify/archive/followup) tetap pakai status spesifik, tetapi lewat konstanta.
4. **Test:** laporan terverifikasi → angka rekap X; arsipkan → angka rekap tetap X (summary, export CSV, XLSX, PDRB).
- **Commit:** `fix(bps-j1): laporan diarsipkan tetap terhitung dalam agregat fenomena`

---

## J-2 🔴 · Pisahkan tanggal kejadian (periode referensi) dari tanggal laporan
**Masalah:** Semua agregasi periode memakai `reports.report_date`. Tidak ada kolom tanggal kejadian (tanggal panen / tanggal serangan OPT / tanggal bencana). Laporan panen akhir Maret yang baru dilaporkan 3 April akan masuk Triwulan II, sehingga fenomena q-to-q dan rekonsiliasi dengan KSA (berbasis bulan kejadian) bias.

**Tindakan:**
1. Migrasi baru: `reports.event_date` (`date`, nullable) + backfill `event_date = report_date` untuk data lama; index `(status, event_date)`.
2. Validasi di `store/update` `ReportController`: `event_date` opsional, default `report_date`, `event_date <= report_date`, dan tidak lebih lama dari `config('bps.period.max_event_lag_days')` (default 45, `KONFIRMASI BPS 3509`).
3. `PhenomenonFilter`, `PdrbPhenomenonService`, `KsaCrossCheckService`, `AnalyticsController` memakai `COALESCE(event_date, report_date)` sebagai tanggal referensi. Buat satu helper (mis. `PhenomenonFilter::REFERENCE_DATE_SQL` atau scope `Report::scopeInReferencePeriod`) agar tidak diduplikasi. Gunakan **rentang tanggal** (`whereBetween`) — bukan `whereYear/whereMonth` — agar index terpakai.
4. Atribut `subround`/`quarter` di `Report` dihitung dari tanggal referensi.
5. Frontend: field "Tanggal kejadian" di `ReportForm.tsx` (default = tanggal laporan) dan tampil di `ReportDetailPage.tsx`. Sinkronkan draf offline (IndexedDB) agar field baru ikut tersimpan.
6. **Test:** laporan `report_date=2026-04-03`, `event_date=2026-03-28` masuk Triwulan I/Maret; validasi menolak `event_date` > `report_date`.
- **Commit:** `feat(bps-j2): tanggal kejadian sebagai periode referensi agregasi`

---

## J-3 🔴 · Tutup periode (closing) dan snapshot rekap yang sudah dikirim ke BPS
**Masalah:** Tidak ada mekanisme penguncian periode. Laporan susulan atau verifikasi terlambat mengubah angka triwulan yang sudah dipakai sebagai bahan fenomena PDRB/rekonsiliasi KSA, tanpa jejak versi.

**Tindakan:**
1. Migrasi `period_closures`: `id, year, period_type (month|quarter|subround), period_value, closed_by, closed_at, reopened_by, reopened_at, note, snapshot_payload (jsonb/json), snapshot_hash (sha256)`, unik `(year, period_type, period_value)`.
2. Permission baru `periods.close` (admin, statistisi) di `RolePermissionSeeder`.
3. Endpoint `GET /api/v1/periods`, `POST /api/v1/periods/close`, `POST /api/v1/periods/{closure}/reopen` (wajib `note` ≥ 10 karakter). Saat close: simpan snapshot JSON dari `summary` (matrix, KSA cross-check, narasi) + PDRB untuk periode tsb, beserta hash. Catat di activity log.
4. `GET /api/phenomena/summary` & `/v1/phenomena/pdrb` untuk periode yang tertutup: kembalikan data **dari snapshot** dengan field tambahan `period_closed: true`, `closed_at`, `snapshot_hash`, dan `live_delta` (selisih total luas & jumlah laporan antara data live dan snapshot). Parameter `?live=1` (hanya `periods.close`) menampilkan data live.
5. Laporan yang `event_date`-nya jatuh di periode tertutup tetap boleh disubmit, tetapi diberi `quality_flags` `late_for_closed_period` dan tampil sebagai badge di antrean verifikasi.
6. Ekspor CSV/XLSX untuk periode tertutup mencantumkan `snapshot_hash` dan tanggal penutupan di sheet/baris Metadata.
7. Frontend: panel "Status Periode" di `PhenomenaPage.tsx` (tombol Tutup/Buka kembali untuk yang berhak, banner biru "Periode ditutup pada … — angka dari snapshot").
8. **Test:** close → tambah laporan terverifikasi baru → summary tetap angka snapshot dan `live_delta > 0`; reopen tanpa note → 422; user tanpa permission → 403.
- **Commit:** `feat(bps-j3): penutupan periode dan snapshot rekap fenomena`

---

## J-4 🔴 · Pemisahan tugas: pembuat laporan tidak boleh memverifikasi laporannya sendiri
**Masalah:** Peran `operator` memiliki `reports.create` sekaligus `reports.verify`. `ReportService::verifyReport()` tidak mengecek `report.user_id !== actor.id`, sehingga laporan bisa dibuat dan diverifikasi oleh orang yang sama (melanggar prinsip *four-eyes* dalam penjaminan kualitas statistik).

**Tindakan:**
1. Di `verifyReport()` dan `rejectReport()`: tolak (422, pesan Bahasa Indonesia) bila `report.user_id === actor.id`, kecuali `config('bps.quality.allow_self_verification')` = true (default `false`, `KONFIRMASI BPS 3509`).
2. Frontend: sembunyikan tombol Verifikasi/Tolak pada laporan milik sendiri di `ReportDetailPage.tsx` / `ReportsPage.tsx`.
3. Tampilkan `verified_by` (nama) + `verified_at` di detail laporan dan sheet Data Mikro XLSX (untuk peran berhak).
4. **Test:** operator membuat lalu memverifikasi laporan sendiri → 422; operator lain → 200.
- **Commit:** `fix(bps-j4): larang verifikasi laporan milik sendiri`

---

## J-5 🟠 · Antarmuka impor data referensi + riwayat impor
**Masalah:** Impor KSA (`POST /api/v1/reference/ksa/import`), LBS (`/lbs/import`), dan rilis ARAM/ATAP (`/bps-releases/import`) hanya tersedia via API — tidak ada UI di `apps/web` (cek: tidak ada pemanggilan endpoint tersebut di `apps/web/src/lib/api.ts`). Staf IPDS/statistisi BPS harus memakai curl/Postman, dan tidak ada jejak siapa mengimpor file apa.

**Tindakan:**
1. Migrasi `reference_imports`: `id, type (ksa|lbs|bps_release), file_name, file_sha256, rows_total, inserted, updated, rejected, rejected_rows (json), imported_by, created_at`. Catat setiap impor di tiga endpoint tersebut; tolak (409) file dengan hash identik yang sudah pernah diimpor kecuali `?force=1`.
2. Endpoint `GET /api/v1/reference/imports` (permission `reference-data.view`).
3. Halaman baru `apps/web/src/pages/ReferenceImportPage.tsx` (menu "Data Referensi BPS", hanya untuk `reference-data.manage`): pilih jenis, unggah CSV, tombol unduh template (`docs/bps/templates/*` — salin template ke `apps/web/public/templates/` bila perlu), tabel hasil (inserted/updated/rejected + daftar baris ditolak), dan tabel riwayat impor.
4. Tambahkan fungsi API di `apps/web/src/lib/api.ts`, route di router, dan item menu di `AppShell.tsx` dengan pengecekan permission.
5. **Test:** backend (riwayat tercatat, duplikat hash → 409), frontend (Vitest: render halaman & tabel hasil dengan mock).
- **Commit:** `feat(bps-j5): halaman impor data referensi BPS dan riwayat impor`

---

## J-6 🟠 · Lengkapi struktur PDRB Lapangan Usaha A dan komoditas unggulan Jember
**Masalah:** `PdrbPhenomenonService::SUBKATEGORI` di-hardcode dan hanya memuat 3 kelompok (Tanaman Pangan; Hortikultura = cabai+hortikultura; Perkebunan = tembakau+tebu). Struktur PDRB Kategori A BPS terdiri atas: A.1.a Tanaman Pangan, A.1.b Tanaman Hortikultura Semusim, A.1.c Perkebunan Semusim, A.1.d Hortikultura Tahunan, A.1.e Perkebunan Tahunan, A.1.f Peternakan, A.1.g Jasa Pertanian & Perburuan, A.2 Kehutanan, A.3 Perikanan. Komoditas penting Jember (kopi, kakao, karet, jeruk, buah naga, pisang, bawang merah, cabai rawit) belum ada di `CommoditySeeder`. Daftar `penyebab` hanya `array_unique` tanpa frekuensi/luas sehingga tidak bisa diurutkan menurut pengaruh.

**Tindakan:**
1. Pindahkan pemetaan subkategori ke `config('bps.pdrb.subkategori')` dengan kode `A.1.a` … `A.3`, nama resmi, dan daftar kode komoditas (`KONFIRMASI BPS 3509`).
2. Tambah komoditas di `CommoditySeeder` (idempoten, `updateOrCreate`) dengan kolom `group` & kode subkategori PDRB: `cabai_rawit`, `cabai_besar`, `bawang_merah` (A.1.b), `jeruk`, `buah_naga`, `pisang` (A.1.d), `tembakau`, `tebu` (A.1.c), `kopi`, `kakao`, `karet`, `kelapa` (A.1.e). Pertahankan kode lama (`cabai`, `hortikultura`, `edamame`) agar data lama valid; tandai `edamame` dan `cabai` dengan subkategori yang dikonfirmasi (catat di KONFIRMASI-METODOLOGI). Jangan hapus kode apa pun. Tambahkan rentang kewajaran produktivitas komoditas baru di `config('bps.plausibility.productivity')` hanya bila yakin; jika tidak, biarkan kosong (cek kewajaran dilewati).
3. Subkategori tanpa sumber data di JAGAPADI (A.1.f, A.1.g, A.2, A.3) **tetap ditampilkan** dengan `cakupan: 'tidak_tercakup'` dan catatan "Tidak dicakup oleh laporan lapangan JAGAPADI" — jangan diam-diam dihilangkan.
4. Ubah `penyebab` menjadi daftar terstruktur `[{penyebab, jumlah_laporan, luas_ha}]` diurutkan menurun berdasarkan `luas_ha`; pertahankan field lama `penyebab` (list string) untuk kompatibilitas dan tambahkan field baru `penyebab_rinci`.
5. Perbarui sheet "Fenomena PDRB" di `PhenomenonXlsxExportService` dan tab PDRB di `PhenomenaPage.tsx`.
6. **Test:** 9 subkategori selalu muncul; komoditas `kopi` masuk A.1.e; urutan `penyebab_rinci` benar.
- **Commit:** `feat(bps-j6): struktur lengkap PDRB kategori A dan komoditas unggulan Jember`

---

## J-7 🟠 · Indikator kelengkapan & ketepatan waktu pelaporan (monitoring lapangan)
**Masalah:** Belum ada ukuran mutu proses yang biasa dipantau BPS: cakupan wilayah, keterlambatan, dan backlog verifikasi. Statistisi tidak bisa melihat kecamatan yang "diam" padahal KSA menunjukkan panen/puso.

**Tindakan:**
1. Endpoint `GET /api/v1/analytics/monitoring?year=&month=|quarter=` (permission `reports.verify`) mengembalikan:
   - per kecamatan (31): `jumlah_laporan`, `jumlah_terverifikasi`, `median_lag_lapor_hari` (event_date→created/submitted), `median_lag_verifikasi_hari` (submitted→verified, dari `report_status_histories`), `backlog_submitted` (Submitted > `config('bps.monitoring.backlog_days')`, default 7), `ksa_luas_panen_ha`, `ksa_luas_puso_ha`, `silent` (true bila tidak ada laporan tetapi KSA panen/puso > 0);
   - ringkasan kabupaten: `% kecamatan terlapor`, `% laporan terverifikasi`, median lag, total backlog.
2. Hitung dengan query agregat (GROUP BY), **tanpa N+1**. Untuk median di pgsql gunakan `percentile_cont`; untuk sqlite (test) hitung di PHP.
3. Hormati privasi: peran `viewer` tidak boleh mengakses endpoint ini; tidak menampilkan nama petugas (hanya `mitra_code` bila perlu).
4. Frontend: tab "Monitoring Lapangan" di `PhenomenaPage.tsx` (tabel 31 kecamatan dengan sorotan merah untuk `silent` dan backlog, 3–4 KpiCard ringkasan).
5. **Test:** kecamatan dengan KSA puso tanpa laporan → `silent=true`; perhitungan lag & backlog benar; jumlah query terbatas (pakai `DB::enableQueryLog()` dan assert < 15 query).
- **Commit:** `feat(bps-j7): monitoring kelengkapan dan ketepatan waktu pelaporan`

---

## J-8 🟠 · Fenomena PDRB menyertakan produksi, harga, dan kekuatan bukti
**Masalah:** Output PDRB hanya memuat luas panen dan jumlah laporan. Penyusun PDRB membutuhkan arah perubahan **volume (produksi)** dan **harga produsen**, serta seberapa kuat bukti lapangan agar fenomena tidak di-overclaim.

**Tindakan:**
1. Per subkategori yang tercakup, tambahkan: `produksi_estimasi_ton` (luas panen dedup × produktivitas tertimbang dari data mikro; padi dalam GKG memakai `config('bps.conversion.gkp_to_gkg')`), `harga_produsen_rata2` (tertimbang volume, memakai logika `producerPrices()` yang sudah ada — ekstrak ke service bila perlu, jangan duplikasi), beserta perubahan q-to-q dan y-on-y.
2. Tambahkan `kekuatan_bukti`: `{jumlah_laporan, jumlah_kecamatan, pangsa_luas_ksa_pct}` dan label `kuat|sedang|lemah` menurut ambang di `config('bps.pdrb.evidence_thresholds')` (`KONFIRMASI BPS 3509`). Narasi PDRB wajib menyertakan label ini, contoh: "…(bukti lapangan: sedang, 14 laporan dari 6 kecamatan)".
3. Bila nilai KSA berstatus simulasi, sertakan peringatan di narasi (perilaku banner existing).
4. Perbarui XLSX sheet PDRB, OpenAPI/types, dan tampilan tab PDRB.
5. **Test:** produksi = luas × produktivitas; label bukti sesuai ambang; narasi memuat label.
- **Commit:** `feat(bps-j8): produksi, harga, dan kekuatan bukti pada fenomena PDRB`

---

## J-9 🟡 · Kalender musim tanam & crosswalk kode wilayah Kemendagri
**Masalah:** (a) Koordinasi dengan Dinas Pertanian/KSA Jember sering memakai **musim tanam** (MT I ±Okt–Mar, MT II ±Apr–Jul, MT III ±Agu–Sep), belum tersedia sebagai filter. (b) `districts.code` memakai kode BPS 7 digit (`3509xxx`), sedangkan data Dinas/Kementan memakai kode Kemendagri (`35.09.xx`) yang urutannya berbeda; tanpa crosswalk, impor data mitra rawan salah kecamatan.

**Tindakan:**
1. `config('bps.calendar.musim_tanam')` (bulan awal–akhir tiap MT, `KONFIRMASI BPS 3509`); dukung filter `?musim_tanam=1..3&tahun_musim=` di `PhenomenonFilter` (MT I melintasi tahun: Okt tahun N – Mar tahun N+1). `musim_tanam` tidak boleh dikombinasi dengan `month/quarter/subround` (422). Tambahkan label periode "MT I 2026/2027".
2. Migrasi: kolom `districts.kemendagri_code` (nullable, unik) dan `villages.kemendagri_code` (nullable). Command `php artisan bps:import-kemendagri-codes {csv}` (kolom `kode_bps,kode_kemendagri`), dengan laporan baris tidak cocok. Impor KSA/LBS menerima `kode_kecamatan` dalam format BPS **atau** Kemendagri (deteksi otomatis berdasarkan pola).
3. Tampilkan kedua kode di `WilayahPage.tsx`.
4. **Test:** filter MT I lintas tahun; impor KSA dengan kode Kemendagri terpetakan ke kecamatan yang benar; kode tak dikenal ditolak per baris.
- **Commit:** `feat(bps-j9): filter musim tanam dan crosswalk kode wilayah Kemendagri`

---

## J-10 🟡 · Index & performa query agregat
**Tindakan:**
1. Pastikan tidak ada lagi `whereYear`/`whereMonth`/`orWhereMonth` pada query agregat `reports` (ganti rentang tanggal dari J-2).
2. Migrasi index komposit: `reports (status, event_date)`, `reports (district_id, event_date)`, `reports (commodity, event_date)`; `ksa_monthly (year, month, commodity, district_id)` bila belum ada (cek migrasi lama dulu).
3. Cache hasil `summary` untuk periode tertutup (J-3) memakai snapshot — tidak dihitung ulang.
4. **Test:** jumlah query endpoint `summary` (31 kecamatan, dataset seeder) < batas yang kamu ukur dan dokumentasikan; tidak ada regresi angka.
- **Commit:** `perf(bps-j10): index komposit dan query rentang tanggal pada agregasi`

---

# DOKUMENTASI (wajib di setiap tugas + akhir)
- Setiap tugas: tambahkan entri di `docs/bps/CHANGELOG-BPS.md` (ID, ringkasan, file, endpoint, migrasi, test) dan perbarui `docs/bps/KONFIRMASI-METODOLOGI.md` bila menambah nilai config.
- Setelah J-10: perbarui `docs/bps/DOKUMENTASI-IMPLEMENTASI.md` (alur tutup periode, impor referensi via UI, monitoring, PDRB A.1.a–A.3) dan tambahkan bagian **"Tahap 3 — Rekomendasi BPS Jember (J-1..J-10)"** pada `docs/bps/LAPORAN-AKHIR-IMPLEMENTASI.md` berisi: tabel status (DONE/BLOCKED + hash commit), daftar endpoint & migrasi baru, langkah deploy (urutan `migrate`, seeder `RolePermissionSeeder` & `CommoditySeeder`, command crosswalk), hasil verifikasi akhir (jumlah test), dan daftar item yang menunggu konfirmasi BPS 3509.
- Commit dokumentasi akhir: `docs(bps-j-final): laporan tahap 3 rekomendasi BPS Jember`

# KRITERIA SELESAI
1. Semua J-1..J-10 DONE (atau BLOCKED dengan alasan jelas), masing-masing satu commit.
2. Seluruh perintah verifikasi lulus; jumlah test backend bertambah dari baseline.
3. `git status` bersih untuk file yang kamu sentuh.
4. Tampilkan ringkasan akhir di terminal: tabel tugas, hash commit, jumlah test sebelum/sesudah, dan daftar KONFIRMASI BPS 3509 yang baru.
