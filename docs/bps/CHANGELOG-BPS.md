# CHANGELOG-BPS — Log Kronologis Implementasi Rekomendasi BPS 3509

Dokumen ini mencatat setiap tugas (P0-1 … P3-5) yang dikerjakan sesuai
`docs/ANALISIS-BPS-3509-2026-11-18.md`. Setiap entri ditulis **setelah** tugas
lulus verifikasi dan **sebelum** commit.

Format entri mengikuti instruksi perintah: Status, Masalah yang diselesaikan,
Perubahan (Backend/Database/Frontend/Konfigurasi), API, Test, Cara verifikasi
manual, Catatan/Keterbatasan.

## Tahap 3 — Rekomendasi BPS Jember (`PROMPT-REKOMENDASI-BPS-JEMBER-TAHAP-3.md`)

| ID | Tugas | Status | Commit |
|---|---|---|---|
| UI-8 | Visualisasi Rekap Fenomena (grafik, peta, ekspor XLSX/PDF bergrafik) | DONE | (entri berikut) |
| J-1 | Laporan diarsipkan tetap terhitung dalam agregat | DONE | (entri berikut) |
| J-2 | Tanggal kejadian sebagai periode referensi | DONE | (entri berikut) |
| J-3 | Penutupan periode & snapshot rekap | DONE | (entri berikut) |
| J-4 | Larang verifikasi laporan sendiri | DONE | (entri berikut) |
| J-5 | UI impor data referensi & riwayat | DONE | (entri berikut) |
| J-6 | Struktur lengkap PDRB kategori A | DONE | (entri berikut) |
| J-7 | Monitoring kelengkapan & ketepatan waktu | DONE | (entri berikut) |
| J-8 | Produksi, harga, & kekuatan bukti PDRB | DONE | (entri berikut) |
| J-9 | Kalender musim tanam & crosswalk Kemendagri | DONE | (entri berikut) |
| J-10 | Index komposit & query rentang tanggal | DONE | (entri berikut) |

---

## [ORKESTRA-2026-11-26] Audit Menyeluruh & Perbaikan Lintas-Layer (P0–P2) — 2026-11-26

**Status:** DONE  
**Dokumen Rinci:** [`docs/bps/AUDIT-DAN-PERBAIKAN-ORKESTRA-2026-11-26.md`](AUDIT-DAN-PERBAIKAN-ORKESTRA-2026-11-26.md)  
**Masalah:** Audit orkestra 4 spesialis menemukan celah privasi peran `viewer` (snake_case PII di `PrivacyService`, supresi `ubinanPoints`, penyamaran `bpsPhenomena`, `sumber` PDRB, dan `ksa_crosscheck`), bug presedensi vintage lintas-importer (`FASE` vs `KSA`), penimpaan `ksa_monthly` berstatus `tetap`, defisit semu Neraca Beras tahun berjalan, formula injection CSV/XLSX, `TypeError` pada `detailSummary()`, race condition/validasi numerik laporan, kebocoran cache React Query saat logout, route `/fenomena/cetak` tanpa auth guard, Stored XSS Leaflet, hilangnya `event_date` pada `createReportWithPhotos()`, deadlock edit foto, stale `<GeoJSON>`, grafik `<AreaChart>`/`<Line>`, serta ketidaksesuaian tema gelap & dokumentasi.  
**Perubahan:**
- **Backend:** `PrivacyService`, `StrategicDataController`, `PhenomenonController`, `PhenomenonXlsxExportService`, `BpsRegionCode`, `KsaKecamatanImporter`, `AtapPadiImporter`, `DataStrategisImportCommand`, `ImportResult`, `ReferenceImportHistory`, `SpreadsheetHelper`, `PlausibilityCheckService`, `PdrbPhenomenonService`, `ProducerPriceService`, `ReportController`, `ReportService`, `ExtPriceController`, `ClimateController`, `ImageProcessor`, `OptProposalController`, `UserController`, `SlsController`, `HealthController`, `AskAiAssistant`.
- **Frontend:** `auth.tsx`, `App.tsx`, `api.ts`, `ReportForm.tsx`, `MapView.tsx`, `SlsBoundaryLayer.tsx`, `DistrictChoropleth.tsx`, `MonthlyTrendChart.tsx`, `ReportDetailPage.tsx`, `theme.tsx`, `PhenomenaPage.tsx`, `StrategicDataPage.tsx`, `UsersPage.tsx`, `AppShell.tsx`, `GpsMapPicker.tsx`, `NarrativeCards.tsx`.
- **Dokumentasi:** `docs/bps/AUDIT-DAN-PERBAIKAN-ORKESTRA-2026-11-26.md` (baru) & sinkronisasi `docs/bps/DOKUMENTASI-IMPLEMENTASI.md`.
**Test:**
- Backend: Pint `passed`, PHPStan `0 errors` (120 file), `php artisan test` **292 passed (2.420 assertions)** termasuk tes baru `PrivacyRegressionTest.php` dan `HealthCheckTest` (dengan Redis Laragon aktif).
- Frontend: `npm run typecheck` (0 error), `npm run lint` (0 warning), `npm run test` **23 passed** (termasuk `api-report-form.test.ts`), `npm run build` (PWA) sukses.

---

## [UI-8] Visualisasi Rekap Fenomena (grafik, peta, ekspor XLSX/PDF bergrafik) — 2026-11-19

**Status:** DONE  
**Masalah:** Halaman `/fenomena` sebelumnya monoton hanya berupa tabel dan teks narasi tanpa visualisasi data. Tidak ada grafik tren atau perbandingan KSA, tidak ada peta sebaran spasial kecamatan, ekspor XLSX belum menyertakan grafik visual, dan belum ada dokumen PDF siap cetak untuk pelaporan pimpinan dan BPS.  
**Perubahan:**
- **Backend:**
  - `App\Services\PrivacyService`: Implementasi `applyComparisonPrivacy` dan `applyTrendPrivacy` untuk menyupresi nilai mikro agregasi di bawah ambang batas (UU 16/1997 Statistik & UU 27/2022 PDP) bagi peran viewer/non-verifikator.
  - `App\Http\Controllers\Api\PhenomenonController`:
    - Menambahkan metrik pembanding numerik `comparison: { previous_label, year_ago_label, previous, year_ago }` pada endpoint `GET /api/v1/phenomena/summary`.
    - Endpoint baru `GET /api/v1/phenomena/district-geo` mengembalikan batas wilayah kecamatan Jember (PostGIS GeoJSON `ST_AsGeoJSON(ST_SimplifyPreserveTopology(geom, ?))`) dengan caching privat 86.400 detik.
    - Endpoint baru `GET /api/v1/phenomena/trend` mengembalikan agregasi bulanan Jan–Des (tahun berjalan & tahun lalu) per 6 domain fenomena.
    - `exportXlsx`: Memperkaya sheet "Grafik" dengan 5 native Excel charts via PhpSpreadsheet (`$writer->setIncludeCharts(true)`): (1) Batang laporan per kecamatan, (2) Donat komposisi 6 domain, (3) Batang klaster puso KSA vs lapangan, (4) Garis tren bulanan, (5) Batang harga produsen vs HPP.
- **Frontend:**
  - Memasang pustaka `recharts` 3.x (kompatibel penuh dengan React 19).
  - Memisahkan komponen `PhenomenaPage.tsx` menjadi arsitektur modular di `apps/web/src/components/phenomena/`:
    - `PhenomenaFilterBar`: Sticky header filter ringkas satu baris (desktop) & drawer collapsible (mobile).
    - `PhenomenaKpiRow`: 5 KPI card dengan progress ring interaktif dan badge delta ▲/▼ vs periode sebelumnya & tahun lalu.
    - `DistrictChoropleth`: Peta choropleth kecamatan (Leaflet) berskala sebaran laporan, pin anomali KSA ⚠, tooltip interaktif, dan sinkronisasi filter kecamatan.
    - Legenda peta sebaran kecamatan: latar solid berpita, 4 kelas sinkron dengan skala peta, arsir blank-spot, perbaikan class Tailwind v4 yang tidak valid.
    - `DomainDonut`: Donat komposisi 6 domain fenomena dengan toggle tabel aksesibel.
    - `MonthlyTrendChart`: Area chart bertumpuk Jan–Des 6 domain fenomena dengan garis pembanding tahun lalu & highlight bulan terpilih.
    - `KsaGapChart`: Bar chart horizontal per kecamatan Puso KSA vs terdampak lapangan terverifikasi (diurutkan selisih terbesar).
    - `PriceVsHppChart`: Grafik batang disparitas harga produsen per kualitas gabah vs garis referensi HPP.
    - `NarrativeCards`: Highlight visual narasi Kabupaten Jember & kecamatan, badge ▲ hijau / ▼ merah, tombol salin dan unduh (CSV/XLSX/PDF).
    - `PhenomenaMatrixTable`: Matriks 31 kecamatan dengan sticky column, multi-header, sorting, dan subtle heatmap.
    - `PeriodManager`: Drawer / modal kelola penutupan snapshot periode dengan dialog pembukaan kembali ber-validasi minimal 10 karakter.
    - `MonitoringTab`: 4 KPI monitoring, bar chart backlog verifikasi, dan bar chart median lag lapor vs verifikasi.
    - `AccuracyTab`: Dumbbell chart perbandingan estimasi internal vs rilis resmi BPS (ARAM/ATAP) dengan badge persentase deviasi.
    - `PdrbTab`: Kartu subkategori PDRB Kategori A dengan chip pertumbuhan ▲/▼ dan batang faktor penyebab rinci.
  - Halaman Cetak PDF `/fenomena/cetak`: Halaman cetak khusus A4 lanskap dengan kop resmi BPS Kab. Jember, tanpa shell/sidebar, `window.print()` otomatis.
  - `App.tsx`: Pemisahan lazy-load `React.lazy` + `Suspense` untuk `PhenomenaPage` dan `PhenomenaPrintPage`, memisahkan Recharts dalam chunk tersendiri sehingga bundle awal tetap ringan dan PWA mem-precache untuk offline.
**API:**
- `GET /api/v1/phenomena/summary`: Penambahan `comparison`.
- `GET /api/v1/phenomena/district-geo`: PostGIS GeoJSON feature collection kecamatan.
- `GET /api/v1/phenomena/trend`: Data tren bulanan 6 domain.
- `GET /api/v1/phenomena/export/xlsx`: XLSX dengan sheet grafik native Excel.
**Test:**
- Backend: `tests/Feature/PhenomenonTrendTest.php` (7 test), `tests/Feature/DistrictGeoTest.php` (2 test), `tests/Feature/PhenomenonXlsxExportTest.php` (verifikasi sheet Grafik & native Excel chart XML), `tests/Feature/PhenomenonTest.php` (comparison & privacy) → **Semua lulus**. Pint & PHPStan lulus tanpa error.
- Frontend: `src/__tests__/phenomena-charts.test.ts` (5 test murni), TypeScript `tsc --noEmit` lulus (0 error), ESLint lulus (0 warning), build Vite lulus (dist terbuat).
**Cara Verifikasi Manual:**
1. Buka `http://jagapadi.test/fenomena` di browser.
2. Cek kartu KPI (terdapat delta badge ▲/▼), peta choropleth kecamatan, grafik donat 6 domain, grafik tren bulanan, gap KSA, dan disparitas harga vs HPP.
3. Klik tombol "Unduh XLSX" → buka file di Excel → sheet ke-2 ("Grafik") menampilkan 5 grafik native Excel.
4. Klik tombol "Unduh PDF" → membuka `/fenomena/cetak` dengan kop dokumen resmi BPS dan langsung memicu dialog simpan PDF peramban.

---

## [J-1] Laporan diarsipkan tetap terhitung dalam agregat fenomena — 2026-11-18

**Status:** DONE
**Masalah:** `PhenomenonFilter::statuses()` hanya `Diverifikasi`; pengarsipan membuat angka periode lampau
berubah mundur. String `'Diverifikasi'` juga tersebar di 8 file.
**Perubahan:**
- Backend: `App\Models\Report` — konstanta status + `AGGREGATABLE_STATUSES`; `PhenomenonFilter`,
  `KsaCrossCheckService`, `PdrbPhenomenonService`, `AnalyticsController`, `PestClusterController`,
  `PhenomenonController` memakai konstanta/daftar agregat; `ReportService` (verify/archive/followup)
  memakai konstanta status siklus hidup.
- Database: tidak ada. Frontend: tidak ada. Konfigurasi: tidak ada.
**API:** tidak ada field baru; `summary`, CSV, XLSX, PDRB, cluster OPT, akurasi & beban mitra kini
memasukkan laporan `Diarsipkan`.
**Test:** `tests/Feature/ArchivedReportAggregationTest.php` (2 test: angka sebelum/sesudah arsip identik
di summary/CSV/XLSX/PDRB; konstanta) — **lulus**. Total backend **148 lulus, 0 gagal (741 assertions)**;
lint & analyse lulus.
**Cara verifikasi manual:** arsipkan laporan terverifikasi → angka rekap tidak berubah.
**Catatan:** Status `Diarsipkan` dibedakan dari `Draf`/`Ditolak` yang memang tidak ikut agregat.

---

## [J-2] Tanggal kejadian sebagai periode referensi agregasi — 2026-11-18

**Status:** DONE
**Masalah:** Agregasi memakai `report_date`; laporan panen akhir Maret yang dikirim 3 April masuk Triwulan II,
membias q-to-q dan rekonsiliasi KSA.
**Perubahan:**
- Database: migrasi baru `2026_11_18_154050_add_event_date_to_reports_table.php` — `reports.event_date`
  nullable + backfill `event_date = report_date` + 3 index komposit (status/district/commodity, event_date).
- Backend: `Report::referenceDateSql()` (`COALESCE(event_date, report_date)`) & `applyReferencePeriod()`
  (rentang tanggal via `whereBetween`); `subround`/`quarter` dihitung dari tanggal referensi;
  `PhenomenonFilter` & `PdrbPhenomenonService` memakai helper; validasi `event_date` di store/update
  (`<= report_date`, maks. `bps.period.max_event_lag_days`).
- Frontend: field "Tanggal kejadian" di `ReportForm.tsx` (default = tanggal laporan, ikut tersimpan di draf
  IndexedDB melalui `buildPayload`), tampilan di `ReportDetailPage.tsx`, tipe `event_date`.
- Konfigurasi: `bps.period.max_event_lag_days` = 45 (KONFIRMASI BPS 3509).
**API:** `POST/PUT /api/reports` menerima `event_date`; respons laporan menyertakan `event_date`.
**Test:** `tests/Feature/EventDateTest.php` (3 test: laporan 3 April dengan kejadian 28 Maret masuk Tw I,
default event_date = report_date, validasi 422) — **lulus**. Total backend **151 lulus, 0 gagal (757 assertions)**;
frontend **3/3 lulus**; lint/analyse/typecheck/build lulus.
**Cara verifikasi manual:** buat laporan dengan tanggal laporan 3 April & kejadian 28 Maret → rekap Tw I,
bukan Tw II.
**Catatan:** Selama verifikasi, file konkuren `app/Console/Commands/UjiDummyCommand.php` (sesi lain)
sedang parse-error sehingga PHPStan bootstrap diblokir; file tersebut dikecualikan sementara tanpa
diubah isinya dan dikembalikan setelah verifikasi.

---

## [J-3] Penutupan periode & snapshot rekap fenomena — 2026-11-18

**Status:** DONE
**Masalah:** Tidak ada penguncian periode; laporan susulan mengubah angka triwulan yang sudah dipakai
BPS tanpa jejak versi.
**Perubahan:**
- Database: migrasi baru `2026_11_18_165947_create_period_closures_table.php` — `period_closures`
  dengan `year`, `period_type`, `period_value`, `closed_by/at`, `reopened_by/at`, `note`,
  `snapshot_payload` (json), `snapshot_hash`, unik `(year,type,value)`.
- Backend: model `PeriodClosure` (`active()`, `isDateClosed()`); permission `periods.close`
  (admin/superadmin/statistisi); `PeriodController` (index/close/reopen, snapshot `summary`+`PDRB`,
  hash SHA-256, activity log); `PhenomenonController::summary()/pdrb()` mengembalikan snapshot
  dengan `period_closed`, `closed_at`, `snapshot_hash`, `live_delta`; `?live=1` hanya untuk pemegang
  `periods.close`; `ReportService` menambah flag `late_for_closed_period`; ekspor CSV/XLSX mencantumkan
  tanggal tutup & hash di metadata.
- Frontend: panel "Status Periode" di `PhenomenaPage.tsx` + banner biru untuk periode tertutup;
  fungsi API `listPeriodClosures`, `closePeriod`, `reopenPeriod`.
- Konfigurasi: tidak ada angka metodologi baru.
**API:** `GET /api/v1/periods`, `POST /api/v1/periods/close`, `POST /api/v1/periods/{id}/reopen`,
`GET /api/phenomena/summary`, `GET /api/v1/phenomena/pdrb` (field baru `period_closed` dll).
**Test:** `tests/Feature/PeriodClosureTest.php` (3 test: snapshot & live_delta, reopen validasi & RBAC,
flag keterlambatan) — **lulus**. Total backend **155 lulus, 0 gagal (819 assertions)**;
frontend **3/3 lulus**; lint/analyse/typecheck/build lulus.
**Cara verifikasi manual:** tutup Q2, tambah laporan verifikasi → summary tetap angka snapshot dengan
`live_delta.total_laporan = 1`; `?live=1` menampilkan angka terbaru.
**Catatan:** `snapshot_payload` dibaca dari atribut mentah JSON agar tidak bergantung cast Eloquent;
file konkuren yang sedang diperbaiki sesi lain dikecualikan sementara saat PHPStan.

---

## [J-4] Larang verifikasi laporan milik sendiri (four-eyes) — 2026-11-18

**Status:** DONE
**Masalah:** `operator` memiliki `reports.create` + `reports.verify` dan `verifyReport()` tidak mengecek
`user_id`, sehingga laporan bisa dibuat dan diverifikasi oleh orang yang sama.
**Perubahan:**
- Backend: `ReportService::assertNotSelfVerification()` dipakai di `verifyReport()` & `rejectReport()`
  (422 Bahasa Indonesia) kecuali `bps.quality.allow_self_verification = true`; `PhenomenonController`
  menambah `verifiedByUser:id,name` pada eager load & kolom "Verifikator"/"Waktu Verifikasi" di sheet Data Mikro XLSX.
- Database: tidak ada.
- Frontend: `ReportDetailPage.tsx` menyembunyikan tombol Verifikasi/Tolak untuk laporan sendiri dan
  menampilkan nama verifikator + waktu verifikasi.
- Konfigurasi: `bps.quality.allow_self_verification` = false (`BPS_ALLOW_SELF_VERIFICATION`, KONFIRMASI BPS 3509).
**API:** `POST /api/reports/{id}/verify` & `/reject` → 422 bila actor = pembuat; XLSX Data Mikro memiliki 2 kolom baru.
**Test:** `tests/Feature/SelfVerificationTest.php` (3 test: verify sendiri 422 & admin lain 200, tolak sendiri 422,
override config) — **lulus**. Total backend **158 lulus, 0 gagal (828 assertions)**; frontend **3/3 lulus**;
lint/analyse/typecheck/build lulus.
**Cara verifikasi manual:** operator membuat laporan → tombol verifikasi tidak tampil & endpoint mengembalikan 422.
**Catatan:** Flag `allow_self_verification` disediakan untuk kondisi darurat/staf terbatas dan harus dikonfirmasi BPS.

---

## [J-5] Halaman impor data referensi BPS & riwayat impor — 2026-11-18

**Status:** DONE
**Masalah:** Impor KSA/LBS/rilis hanya lewat API; tidak ada UI dan jejak siapa mengimpor file apa.
**Perubahan:**
- Database: migrasi baru `2026_11_18_175752_create_reference_imports_table.php` — `reference_imports`
  (type, file_name, file_sha256, rows_total, inserted, updated, rejected, rejected_rows, imported_by).
- Backend: model `ReferenceImport`, `ReferenceImportHistory` (hash SHA-256, tolak duplikat 409 kecuali `?force=1`);
  3 endpoint impor mencatat riwayat; endpoint baru `GET /api/v1/reference/imports`.
- Frontend: halaman `ReferenceImportPage.tsx` (unggah CSV, unduh template, hasil & tabel riwayat), route
  `/referensi/import`, menu "Data Referensi BPS" dengan permission `reference-data.manage`; 3 template CSV
  di `apps/web/public/templates/`; fungsi API `listReferenceImports`, `importReference`.
- Konfigurasi: tidak ada angka metodologi baru.
**API:** `GET /api/v1/reference/imports`; `POST /api/v1/reference/{ksa|lbs|bps-releases}/import?force=1`.
**Test:** `tests/Feature/ReferenceImportHistoryTest.php` (2 test: riwayat & duplikat 409/force, RBAC) dan
Vitest `reference-import.test.tsx` (render halaman) — **lulus**. Total backend **160 lulus, 0 gagal (840 assertions)**;
frontend **4/4 lulus**; lint/analyse/typecheck/build lulus.
**Cara verifikasi manual:** unggah CSV KSA dua kali → yang kedua 409; centang force → berhasil; buka halaman
Impor Data Referensi untuk melihat tabel riwayat.
**Catatan:** Duplikat dideteksi dari hash konten, bukan nama berkas; `?force=1` tetap mencatat entri baru.

---

## [J-6] Struktur lengkap PDRB kategori A & komoditas unggulan Jember — 2026-11-18

**Status:** DONE
**Masalah:** Subkategori PDRB di-hardcode hanya 3 kelompok; komoditas unggulan Jember belum ada;
`penyebab` hanya `array_unique` tanpa frekuensi/luas.
**Perubahan:**
- Database: migrasi baru `2026_11_18_194624_add_pdrb_subkategori_to_commodities_table.php`.
- Backend: `config/bps.php` — `pdrb.subkategori` (A.1.a…A.3, 9 entri) & catatan tidak_tercakup;
  `CommoditySeeder` — 20 komoditas (10 lama dipertahankan + cabai_rawit, cabai_besar, bawang_merah,
  jeruk, buah_naga, pisang, kopi, kakao, karet, kelapa) dengan `pdrb_subkategori`;
  `PdrbPhenomenonService` — 9 subkategori selalu muncul, `cakupan`/`catatan`, `penyebab_rinci`
  terstruktur `{penyebab, jumlah_laporan, luas_ha}` diurutkan menurun; field lama `penyebab` dipertahankan.
- Frontend: tab PDRB menampilkan kode subkategori, badge tidak_tercakup, dan daftar `penyebab_rinci`;
  sheet XLSX "Fenomena PDRB" menambah kolom Kode, Cakupan, Penyebab Rinci.
- Konfigurasi: nilai baru `pdrb.*` (KONFIRMASI BPS 3509).
**API:** `GET /api/v1/phenomena/pdrb` — `subkategori[].{kode,cakupan,catatan,penyebab_rinci}` (field lama tetap ada).
**Test:** `PdrbPhenomenonTest` (4 test, termasuk 9 subkategori, kopi di A.1.e, A.1.f tidak_tercakup,
urutan penyebab_rinci) — **lulus**. Total backend **161 lulus, 0 gagal (846 assertions)**;
frontend **4/4 lulus**; lint/analyse/typecheck/build lulus.
**Cara verifikasi manual:** buka tab Fenomena PDRB — 9 kartu subkategori A.1.a…A.3; A.1.f bertanda "Tidak dicakup".
**Catatan:** Rentang kewajaran produktivitas untuk komoditas baru sengaja dikosongkan (belum yakin nilai BPS).

---

## [J-7] Monitoring kelengkapan & ketepatan waktu pelaporan — 2026-11-18

**Status:** DONE
**Masalah:** Belum ada ukuran mutu proses (cakupan wilayah, keterlambatan, backlog verifikasi); statistisi
tidak bisa melihat kecamatan "diam" padahal KSA menunjukkan panen/puso.
**Perubahan:**
- Backend: `AnalyticsController::monitoring()` — agregat 31 kecamatan (& ringkasan kabupaten) dari
  laporan + KSA + status histories dalam ±5 query (tanpa N+1): jumlah laporan/terverifikasi, median lag
  lapor & verifikasi, backlog Submitted, luas panen/puso KSA, dan flag `silent`; median dihitung di PHP
  (aman pgsql/sqlite); akses hanya `reports.verify`.
- Database: tidak ada.
- Frontend: tab "Monitoring Lapangan" di `PhenomenaPage.tsx` — 4 `KpiCard` & tabel 31 kecamatan
  dengan sorotan merah untuk `silent`/backlog; fungsi API `getMonitoring`.
- Konfigurasi: `bps.monitoring.backlog_days` = 7 (`BPS_MONITORING_BACKLOG_DAYS`, KONFIRMASI BPS 3509).
**API:** `GET /api/v1/analytics/monitoring?year=&month=|quarter=` → `{kecamatan:[...], ringkasan:{...}}`.
**Test:** `tests/Feature/MonitoringTest.php` (3 test: silent & 31 kecamatan, lag/backlog benar,
jumlah query < 15 & RBAC) — **lulus**. Total backend **164 lulus, 0 gagal (862 assertions)**;
frontend **4/4 lulus**; lint/analyse/typecheck/build lulus.
**Cara verifikasi manual:** buka tab Monitoring Lapangan; kecamatan dengan KSA puso tanpa laporan berstatus SILENT.
**Catatan:** Tidak menampilkan nama petugas; lag diabaikan bila melebihi `bps.period.max_event_lag_days`.

---

## [J-8] Produksi, harga, & kekuatan bukti pada fenomena PDRB — 2026-11-18

**Status:** DONE
**Masalah:** Output PDRB hanya luas panen & jumlah laporan; penyusun PDRB butuh arah produksi/harga dan
seberapa kuat bukti lapangan agar fenomena tidak di-overclaim.
**Perubahan:**
- Backend: `ProducerPriceService` diekstrak dari `PhenomenonController` (dipakai ulang, tanpa duplikasi);
  `PdrbPhenomenonService` menambah `produksi_estimasi_ton` (luas tertimbang × produktivitas mikro, padi
  sudah GKG), `harga_produsen_rata2`, perubahan q-to-q/y-on-y keduanya, `kekuatan_bukti`
  `{jumlah_laporan, jumlah_kecamatan, pangsa_luas_ksa_pct, label}` dan `narasi` (wajib memuat label bukti
  + peringatan bila KSA simulasi).
- Database: tidak ada.
- Frontend: kartu PDRB menampilkan produksi, harga, label bukti, dan narasi; sheet XLSX PDRB menambah
  5 kolom (Produksi, Harga, Kekuatan Bukti, Narasi).
- Konfigurasi: `bps.pdrb.evidence_thresholds` (kuat/sedang) — KONFIRMASI BPS 3509.
**API:** `GET /api/v1/phenomena/pdrb` — field baru pada `subkategori[]`.
**Test:** `PdrbPhenomenonTest` (test baru: produksi 10 ha × 5 ton/ha = 50 ton, harga 5000, label `lemah`,
narasi memuat label) — **lulus**. Total backend **171 lulus, 0 gagal (904 assertions)**;
frontend **4/4 lulus**; lint/analyse/typecheck/build lulus.
**Cara verifikasi manual:** buka tab Fenomena PDRB — setiap subkategori tercakup menampilkan produksi,
harga, dan "(bukti lapangan: …)".
**Catatan:** Ambang bukti default sementara; `pangsa_luas_ksa_pct` = rasio luas laporan terhadap KSA (maks 100%).

---

## [J-9] Kalender musim tanam & crosswalk kode wilayah Kemendagri — 2026-11-18

**Status:** DONE
**Masalah:** Koordinasi dengan Dinas Pertanian memakai musim tanam (MT) yang belum tersedia sebagai filter;
kode Kemendagri (`35.09.xx`) berbeda urutan dengan kode BPS 7 digit sehingga impor mitra rawan salah kecamatan.
**Perubahan:**
- Database: migrasi baru `2026_11_18_204856_add_kemendagri_codes_to_wilayah_tables.php` —
  `districts.kemendagri_code` (unik) & `villages.kemendagri_code` (index).
- Backend: `config/bps.php` — `calendar.musim_tanam` (MT I Okt–Mar, MT II Apr–Jul, MT III Agu–Sep);
  `PhenomenonFilter` menerima `?musim_tanam=1..3&tahun_musim=` (MT I lintas tahun, label "MT I 2026/2027"),
  menolak kombinasi dengan bulan/subround/triwulan; `ReferenceController` menerima `kode_kecamatan`
  BPS **atau** Kemendagri pada impor KSA/LBS; perintah `bps:import-kemendagri-codes {csv}`.
- Frontend: `WilayahPage.tsx` menampilkan kedua kode (BPS & Kemendagri) untuk kecamatan/desa; tipe diperbarui.
- Konfigurasi: `calendar.musim_tanam` (KONFIRMASI BPS 3509).
**API:** `GET /api/phenomena/summary?musim_tanam=1&tahun_musim=2026`; `POST /api/v1/reference/ksa|lbs/import` menerima kode Kemendagri.
**Test:** `tests/Feature/MusimTanamTest.php` (4 test: filter MT I lintas tahun, konflik 422, impor KSA
dengan kode Kemendagri, command crosswalk) — **lulus**. Total backend **176 lulus, 0 gagal (916 assertions)**;
frontend **9/9 lulus**; lint/analyse/typecheck/build lulus.
**Cara verifikasi manual:** `GET /api/phenomena/summary?musim_tanam=1&tahun_musim=2026` → label MT I 2026/2027.
**Catatan:** `tahun_musim` adalah tahun awal musim; MT II/III tidak melintasi tahun.

---

## [J-10] Index komposit & query rentang tanggal pada agregasi — 2026-11-18

**Status:** DONE
**Masalah:** Masih ada `whereYear/whereMonth/orWhereMonth` pada filter laporan; index komposit agregat belum lengkap.
**Perubahan:**
- Backend: `ReportController::applyPeriodFilters()` kini memakai `Report::applyReferencePeriod()`
  (rentang `COALESCE(event_date, report_date)`) — tidak ada lagi `whereYear/whereMonth` di query laporan;
  perilaku tanpa filter tetap tidak membatasi tahun.
- Database: migrasi baru `2026_11_18_211708_add_aggregate_indexes.php` — index komposit
  `reports(status,event_date)`, `(district_id,event_date)`, `(commodity,event_date)` (idempoten),
  `ksa_monthly(year,month,commodity,district_id)`; aman pgsql/sqlite.
- Frontend: tidak ada.
- Konfigurasi: tidak ada angka metodologi baru. Cache summary periode tertutup sudah memakai snapshot (J-3).
**API:** tidak ada perubahan kontrak; performa `GET /api/phenomena/summary` membaik.
**Test:** `tests/Feature/AggregatePerformanceTest.php` (1 test: angka tidak regresi & jumlah query < 30) —
**lulus**. Total backend **177 lulus, 0 gagal (921 assertions)**; frontend **9/9 lulus**;
lint/analyse/typecheck/build lulus.
**Cara verifikasi manual:** panggil `/api/phenomena/summary?year=2026&month=6`; angka sama dengan sebelum optimasi.
**Catatan:** Index `reports_*_event_date_index` pertama kali dibuat di migrasi J-2; J-10 memastikan idempoten.

---

## Perbaikan Pasca-Review (`REVIEW-IMPLEMENTASI-2026-11-18.md`)

| ID | Judul | Status | Commit |
|---|---|---|---|
| FIX-1 | Tuntaskan endpoint `sls-geo` & bersihkan working tree | DONE | `f3f0c3b` |
| FIX-2 | Filter `commodity` untuk laporan non-panen | DONE | `ccc110d` |
| FIX-3 | Integrasi Ubinan ke agregat & cek kewajaran GKG | DONE | `d5b00fc` |
| FIX-4 | Supresi privasi `<N` & sembunyikan narasi sel tersupresi | DONE | `daec20d` |
| FIX-5 | `AreaDeduplicator` di `KsaCrossCheckService` + ringkas LBS | DONE | `ffe6e0c` |
| FIX-6 | Prefiks segmen KSA 7 digit | DONE | `77664c0` |
| FIX-7 | Narasi komparatif di matriks/CSV/XLSX | DONE | `40371cd` |
| FIX-8 | Dedup & filter petugas di PDRB | DONE | `63873b2` |
| FIX-9 | Eliminasi query N+1 | DONE | `f7ecd73` |

---

## [FIX-1] Tuntaskan endpoint sls-geo, migrasi geometri SLS, dan bersihkan working tree — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 3.1 — route `/districts/{id}/sls-geo` dan `/villages/{id}/sls-geo`
sudah ter-commit tanpa implementasi controller, migrasi geometri, command impor, dan komponen peta
(working tree kotor; risiko 500 saat endpoint dipanggil).
**Perubahan:**
- Backend: `SlsController::geoResponse()` kini memfilter `sls.period` dengan `Sls::activePeriod()`
  (konsisten P3-3); `ImportSlsGeometry` & command discovery (`bootstrap/app.php`) disertakan.
- Database: migrasi `2026_11_18_000001_add_geometry_to_sls_table.php` (sudah `Ran`, driver-aware:
  pgsql → `geometry(MultiPolygon,4326)` + `Point` + index GiST; driver lain → kolom `GEOMETRY`/`POINT`).
- Frontend: `SlsBoundaryLayer.tsx`, integrasi di `GpsMapPicker`, `MapView`, `MapPage`, `WilayahPage`,
  `ReportForm`, serta tipe `SlsGeoCollection`/`SlsGeoProperties`.
- Konfigurasi: tidak ada.
**API:** `GET /api/districts/{id}/sls-geo` & `GET /api/villages/{id}/sls-geo` →
`{type:"FeatureCollection",features:[...],meta:{count,simplify}}`.
**Test:** `tests/Feature/SlsSearchTest.php` — 2 test baru (struktur FeatureCollection untuk 2 endpoint;
hanya SLS periode aktif yang dikembalikan) — **lulus**. Total backend **136 lulus, 0 gagal (663 assertions)**;
frontend **3/3 lulus**; lint/analyse/typecheck/build lulus.
**Cara verifikasi manual:** GET `/api/districts/<id>/sls-geo?simplify=0.0001` → 200 FeatureCollection.
**Catatan/Keterbatasan:** Geometri hanya tersedia di pgsql/PostGIS; driver lain mengembalikan `features: []`.

---

## [FIX-2] Sertakan laporan non-komoditas pada filter fenomena — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 3.2 — filter default `commodity = 'padi'` menghilangkan seluruh
laporan irigasi/cuaca/pupuk/alsintan yang `commodity IS NULL` atau `non_komoditas`, sementara UI
"Semua komoditas" (`value=""`) diam-diam diterjemahkan menjadi `padi`.
**Perubahan:**
- Backend: `PhenomenonFilter::normalizeCommodity()` menerima `all`/`semua` → `all`; `isAllCommodities()`;
  `applyToReportQuery()` — bila komoditas spesifik, panen/OPT difilter ketat, tetapi laporan
  `irrigation|weather|fertilizer|equipment` dengan `commodity NULL` atau `non_komoditas` tetap diikutsertakan;
  bila `all`, filter komoditas dilewati; `applyToKsaQuery()` juga melewati filter saat `all`.
- Database: tidak ada.
- Frontend: `PhenomenaPage.tsx` — default state `padi`, opsi "Padi (Default KSA)" & "Semua komoditas" (`all`),
  nilai opsi lain lowercase.
- Konfigurasi: tidak ada.
**API:** `GET /api/phenomena/summary?commodity=all` (atau `semua`) menampilkan semua komoditas;
default tanpa parameter tetap `padi` + laporan non-komoditas umum.
**Test:** `PhenomenonFilterTest.php` — 2 test baru (weather NULL + irrigation `non_komoditas` tetap terhitung
pada filter padi; tembakau tidak terhitung pada filter padi tetapi terhitung pada `all`/`tembakau`/`semua`) —
**lulus**. Total backend **138 lulus, 0 gagal (675 assertions)**; frontend **3/3 lulus**; semua verifikasi lulus.
**Cara verifikasi manual:** buat laporan `weather` tanpa komoditas → tetap muncul di rekap default;
pilih "Semua komoditas" → laporan tembakau ikut terhitung.
**Catatan/Keterbatasan:** Default sengaja tetap `padi` agar sejajar dengan KSA padi (P0-2).

---

## [FIX-3] Integrasi Ubinan ke agregat & cek kewajaran GKG — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 3.3 — produktivitas dari `plot_weight_kg` (ubinan murni) tidak masuk
agregat bila `harvest_volume` kosong/`harvest_area_ha = 0`, dan cek kewajaran memakai `productivity_ton_ha`
campuran GKP/GKG padahal batas dinyatakan dalam GKG.
**Perubahan:**
- Backend: `ReportService::createDomainDetails()` — turunkan `productivity_ton_ha = ku_ha/10` bila kosong/0
  dan estimasi `harvest_volume` dari `ku_ha/10 × luas`; `PhenomenonController::weightedHarvestMetrics()` —
  fallback `volumeTon = ku_ha/10 × luas`, bobot ku/ha = luas (atau 1.0 per plot ubinan tanpa luas);
  `PlausibilityCheckService::checkProductivity()` — bandingkan `productivity_ku_ha_gkg / 10` bila tersedia.
- Database: tidak ada.
- Frontend: tidak ada.
- Konfigurasi: tidak ada.
**API:** tidak ada field baru; nilai `productivity_ton_ha`, `harvest_volume`, `avg_productivity_ku_ha_gkg`
kini mencakup laporan ubinan murni.
**Test:** `UbinanProductivityTest` (1 test baru: ubinan 150 kg/plot → 2.400 ku/ha GKG, volume 480 ton,
masuk summary) & `PlausibilityCheckTest` (1 test baru: 200 kg/plot → 320 ton/ha GKG ditandai) — **lulus**.
Total backend **140 lulus, 0 gagal (688 assertions)**; lint & analyse lulus.
**Cara verifikasi manual:** buat laporan padi dengan metode ubinan, berat plot 150 kg, volume 0 —
agregat kabupaten tetap menampilkan 2.400 ku/ha GKG.
**Catatan/Keterbatasan:** Estimasi volume ubinan memakai luas panen yang diisi; bila luas 0, ku/ha tetap
diagregasi dengan bobot 1 per plot tetapi produksi tidak diestimasi.

---

## [FIX-4] Seragamkan label supresi privasi & sembunyikan narasi sel tersupresi — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 3.4 — `PrivacyService` menulis `'≤1'`/`'≤2'` (membocorkan angka
eksak) dan sel `n = 0` ikut disupresi; narasi kecamatan di `summary()` masih membocorkan angka yang
baru disupresi di matriks.
**Perubahan:**
- Backend: `PrivacyService::applyAggregationThreshold()` — `n = 0` dibiarkan apa adanya, `0 < n < ambang`
  ditulis seragam `'<3'`, semua luas/harga null, `narrative` diganti teks seragam, `suppressed = true`;
  konstanta `SUPPRESSED_NARRATIVE`; `PhenomenonController::summary()` mengganti entri `narratives`
  untuk kecamatan yang `suppressed`.
- Database: tidak ada.
- Frontend: komentar helper `num()` disesuaikan (`<3`).
- Konfigurasi: tidak ada.
**API:** `GET /api/phenomena/summary` untuk viewer — hitungan sel kecil `<3`, `n = 0` tetap `0`, narasi tersupresi.
**Test:** `PrivacyTest.php` — test diperluas: `n = 1` dan `n = 2` sama-sama `'<3'`, `n = 0` tetap `0`,
narasi kecamatan tersupresi — **lulus**. Total backend **140 lulus, 0 gagal (692 assertions)**;
frontend **3/3 lulus**; semua verifikasi lulus.
**Cara verifikasi manual:** sebagai viewer, dua kecamatan dengan 1 dan 2 laporan keduanya menampilkan `<3`.
**Catatan/Keterbatasan:** `regency` (kabupaten) tetap menampilkan total agregat — bukan sel kecil.

---

## [FIX-5] Gunakan AreaDeduplicator pada KsaCrossCheckService & ringkas catatan LBS — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 3.5 — validasi silang menjumlahkan luas mentah sehingga dua laporan
pada SLS sama bisa memicu `over_reporting`/`harvest_deviation` palsu; catatan LBS dibuat per kecamatan
(31 kalimat berulang).
**Perubahan:**
- Backend: `KsaCrossCheckService` menginjeksi `AreaDeduplicator`; luas lapangan & panen berasal dari
  `areas($verified)` (`pest + weather`, `harvest`); kode kecamatan tanpa LBS dikumpulkan dan diringkas
  menjadi **satu** catatan.
- Database: tidak ada.
- Frontend: tidak ada.
- Konfigurasi: tidak ada.
**API:** `GET /api/phenomena/summary` — `data.ksa_crosscheck` kini berbasis luas terdeduplikasi;
`data.ksa_crosscheck_notes` maksimal 1 elemen untuk LBS.
**Test:** `KsaCrossCheckTest.php` — catatan LBS jadi 1 elemen & test baru "2 laporan SLS sama tidak
memicu over-reporting palsu" — **lulus**. Total backend **141 lulus, 0 gagal (696 assertions)**;
lint & analyse lulus.
**Cara verifikasi manual:** dua laporan hama 8 ha pada SLS sama dengan LBS 100 ha → tidak ada anomali
`over_reporting`.
**Catatan/Keterbatasan:** Intensitas Puso/Berat masih dihitung per laporan (tidak dideduplikasi), sesuai
desain penandaan kejadian.

---

## [FIX-6] Sesuaikan prefiks segmen KSA dengan kode kecamatan 7 digit — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 3.6 — `districts.code` berformat 7 digit (`3509010`) tetapi
`config('bps.ksa.segment_prefix_length')` = 6, sehingga pencocokan prefiks bisa salah kecamatan.
**Perubahan:**
- Backend: `ReportService::segmentMismatch()` memakai `min(length, strlen(kode), strlen(segmen))`,
  mencocokkan 7 digit penuh, dan menerima konvensi 6 digit lama bila kode kecamatan berakhiran `0`.
- Database: tidak ada.
- Frontend: tidak ada.
- Konfigurasi: `config/bps.php` — `ksa.segment_prefix_length` default `6 → 7` (`BPS_KSA_SEGMENT_PREFIX_LENGTH`),
  komentar `KONFIRMASI BPS 3509` diperbarui; `KONFIRMASI-METODOLOGI.md` disesuaikan.
**API:** tidak ada perubahan bentuk; `is_segment_mismatch` kini lebih akurat untuk kode 7 digit.
**Test:** `KsaPhaseTest.php` — prefiks 7 digit penuh & 6 digit lama keduanya `false`, kecamatan lain `true`
— **lulus**. Total backend **141 lulus, 0 gagal (698 assertions)**; lint & analyse lulus.
**Cara verifikasi manual:** segmen `350901001-A1` pada kecamatan `3509010` tetap dianggap cocok;
segmen dari kecamatan lain ditandai `is_segment_mismatch = true`.
**Catatan/Keterbatasan:** Konvensi final ID segmen BPS masih menunggu konfirmasi (lihat KONFIRMASI-METODOLOGI).

---

## [FIX-7] Narasi komparatif lengkap di matriks, CSV, dan XLSX — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 3.7 — `matrix[].narrative`, CSV, dan sheet Narasi XLSX dibuat
dengan `$previous = null`, `$yearAgo = null`, `$anomalies = []`, sehingga kehilangan q-to-q/y-on-y
dan anomali; `comparisonMatrices()` juga hanya mengisi `total_reports` untuk regency.
**Perubahan:**
- Backend: `PhenomenonNarrativeService` — perbandingan `Luas panen` & `Luas terdampak` (q-to-q & y-on-y),
  suffix label tidak duplikat; `PhenomenonController` — `buildMatrix(..., withComparison, districts, anomalies, comparison)`,
  helper `enrichMatrixWithNarratives()`, `comparisonMatrices()` mengisi 4 field regency & memanggil
  `buildMatrix(..., withComparison: false)` (anti-rekursi); `summary()`, `export()`, `exportXlsx()`
  memakai matriks yang diperkaya; sheet Narasi XLSX kini memiliki baris **Kabupaten Jember**.
- Database: tidak ada.
- Frontend: tidak ada.
- Konfigurasi: tidak ada.
**API:** `summary.data.matrix[].narrative`, kolom `Narasi` CSV, dan sheet `Narasi` XLSX kini memuat
kalimat q-to-q/y-on-y, luas panen/terdampak, dan anomali KSA.
**Test:** `ComparativeNarrativeTest`, `PhenomenonNarrativeServiceTest`, `PhenomenonXlsxExportTest`
diperluas — **lulus**. Total backend **143 lulus, 0 gagal (707 assertions)**; lint & analyse lulus.
**Cara verifikasi manual:** unduh XLSX → sheet Narasi; setiap kecamatan & kabupaten memiliki kalimat
"dibanding ... (q-to-q)" dan "(y-on-y)".
**Catatan/Keterbatasan:** Narasi tetap deterministik (rule-based), tanpa LLM.

---

## [FIX-8] Deduplikasi luas & filter petugas pada PdrbPhenomenonService — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 3.8 — luas panen/terdampak PDRB dijumlahkan mentah, dan endpoint
PDRB tidak membatasi `user_id` saat dipanggil petugas.
**Perubahan:**
- Backend: `PdrbPhenomenonService` menginjeksi `AreaDeduplicator`; `build(..., ?int $ownerId)` &
  `metric(..., ?int $ownerId)`; query `Report` memakai `where('user_id', $ownerId)` untuk petugas;
  mode petugas tidak menimpa nilai dengan KSA kabupaten (`sumber_nilai = 'laporan'`);
  `PhenomenonController::pdrb()` & `exportXlsx()` meneruskan `ownerId`.
- Database: tidak ada.
- Frontend: tidak ada.
- Konfigurasi: tidak ada.
**API:** `GET /api/v1/phenomena/pdrb` — hasil petugas diskop ke laporan miliknya; sheet Fenomena PDRB
di XLSX mengikuti aturan yang sama.
**Test:** `PdrbPhenomenonTest.php` — 2 test baru (2 laporan SLS sama → 20 ha, bukan 40; petugas hanya
melihat laporannya & sumber `laporan`, admin tetap KSA) — **lulus**. Total backend **145 lulus,
0 gagal (717 assertions)**; lint & analyse lulus.
**Cara verifikasi manual:** login sebagai petugas → buka tab Fenomena PDRB → indikator berasal dari
laporan sendiri, bukan angka KSA kabupaten.
**Catatan/Keterbatasan:** Mode admin/statistisi tetap memakai KSA bila tersedia, sesuai P2-1.

---

## [FIX-9] Eliminasi query N+1 pada mitraWorkload & rekap fenomena — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 3.9 — `mitraWorkload()` melakukan 1 query laporan per mitra
dan 2 query histories per laporan; `buildMatrix()` memanggil `District::orderBy('code')->get()` berulang.
**Perubahan:**
- Backend: `AnalyticsController::mitraWorkload()` — 3 query total (mitra, seluruh laporan via `whereIn`,
  seluruh riwayat status `Submitted`/`Diverifikasi` via `whereIn`), metrik dihitung di memori;
  `PhenomenonController` — koleksi `$districts` diteruskan ke semua pemanggilan `buildMatrix()`/
  `comparisonMatrices()` (1 query per request).
- Database: tidak ada.
- Frontend: tidak ada.
- Konfigurasi: tidak ada.
**API:** tidak ada perubahan kontrak; performa membaik.
**Test:** `MitraWorkloadTest.php` — test baru dengan `DB::enableQueryLog()` (8 laporan) membuktikan
≤ 6 query (terukur 3 query setelah cache permission Spatie dipanaskan) — **lulus**. Total backend
**146 lulus, 0 gagal (721 assertions)**; lint & analyse lulus.
**Cara verifikasi manual:** panggil `/api/v1/analytics/mitra-workload` dengan banyak laporan; jumlah
query tetap konstan.
**Catatan/Keterbatasan:** 4 query permission/role Spatie terjadi sekali per request saat cache kosong
(di luar endpoint logic) — tidak bergantung jumlah laporan.

---

## Perubahan Form Laporan

## [UI-1] Hapus blok "Konteks Statistik BPS (Opsional)" dari semua jenis laporan — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Form laporan baru/edit (`/reports/new`) menampilkan blok
"Konteks Statistik BPS (Opsional)" (Komoditas, Kode Segmen KSA, Fase Amatan KSA, Dampak Indikator BPS)
untuk jenis Irigasi, Pupuk, Panen, Cuaca, dan Alat & Sarana. Sebelumnya blok ini sudah disembunyikan
khusus untuk Hama & Penyakit (`PROMPT-HAPUS-KONTEKS-BPS-LAPORAN-HAMA.md`). Kini dihapus untuk semua jenis.
**Perubahan:**
- Frontend: `apps/web/src/components/ReportForm.tsx`
  - Blok JSX "Konteks Statistik BPS (Opsional)" dihapus seluruhnya.
  - State `commodity`, `ksaSegment`, `ksaPhase`, `impacts` beserta setter-nya diganti konstanta baca-saja
    (`existingCommodity`, `existingKsaSegment`, `existingKsaPhase`, `existingImpacts`) dari laporan yang diedit.
  - `ksaPhasesQuery` dan import `listKsaPhases` dihapus (tidak ada lagi pemakai di form).
    `commoditiesQuery` tetap dipakai select komoditas panen.
  - `buildPayload()` — aturan pengisian field top-level:

    | Field | Hama & Penyakit | Panen | Jenis lain |
    |---|---|---|---|
    | `commodity` | `crop_type` | komoditas panen | nilai lama laporan (atau `null`) |
    | `ksa_segment_code` | nilai lama / `null` | nilai lama / `null` | nilai lama / `null` |
    | `ksa_phase` | nilai lama / `null` | nilai lama / `null` | nilai lama / `null` |
    | `statistical_impacts` | nilai lama / `null` | nilai lama / `null` | nilai lama / `null` |

    "Nilai lama" berarti nilai laporan yang sedang diedit dikirim ulang apa adanya, sehingga data KSA
    laporan lama tidak terhapus saat diedit. Laporan baru selalu mengirim `null`.
- Backend: tidak ada (field tetap nullable; validasi `ReportController` tidak diubah).
- Database: tidak ada.
- Konfigurasi: tidak ada. Build ulang `apps/web/dist` diperlukan karena `jagapadi.test` melayani hasil build.
**API:** tidak ada perubahan kontrak.
**Test:** `npx tsc --noEmit` lulus; `npx vitest run` — **9 lulus, 0 gagal** (3 file).
**Cara verifikasi manual:** jalankan `npm run build` di `apps/web`, buka `http://jagapadi.test/reports/new`
(hard refresh Ctrl+F5 bila service worker PWA masih menyimpan versi lama), pilih tiap jenis laporan —
teks "Konteks Statistik BPS" tidak muncul di keenam jenis (sudah dicek 2026-11-18).
**Catatan/Keterbatasan:**
- Panel "Konteks Statistik BPS" di `ReportDetailPage.tsx` tetap ada untuk menampilkan data laporan lama;
  panel hanya tampil bila ada field yang terisi.
- Laporan baru jenis Irigasi, Pupuk, Cuaca, dan Alat & Sarana kini tidak punya `commodity`, sehingga hanya
  ikut fenomena PDRB lewat filter laporan non-komoditas ([FIX-2]).
- Segmen/fase KSA dan dampak indikator tidak bisa lagi diisi dari form laporan. API tetap menerimanya,
  jadi klien lain (mis. impor atau skrip) masih bisa mengisinya.

---

## [UI-2] Hapus jenis laporan "Panen" dari form laporan baru — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Pilihan "Jenis laporan" di `/reports/new` tidak boleh lagi memuat "Panen".
**Perubahan:**
- Frontend: `apps/web/src/components/ReportForm.tsx` — tombol jenis laporan (mode `create`) menyaring
  `harvest`; tersisa Hama & Penyakit, Irigasi, Pupuk, Cuaca, Alat & Sarana.
- Backend, Database, Konfigurasi: tidak ada. Tipe `harvest` tetap ada di `ReportType` dan API.
**API:** tidak ada perubahan kontrak.
**Test:** `npx tsc --noEmit` lulus; `npx vitest run` — **9 lulus, 0 gagal**; `npm run build` sukses.
**Cara verifikasi manual:** buka `http://jagapadi.test/reports/new` (Ctrl+F5) — tombol "Panen" tidak ada
(sudah dicek 2026-11-18).
**Catatan/Keterbatasan:** laporan Panen lama tetap tampil di daftar, peta, dan detail, serta tetap bisa
diedit (form edit tidak menampilkan pilihan jenis). Filter "Panen" di Daftar Laporan dan Peta tetap ada
untuk data lama. Backend masih menerima `report_type=harvest` dari klien lain / draf offline lama.

---

## [UI-3] Perbaikan peta sebaran di Beranda & `/peta` — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** hasil analisis halaman `/` dan `/peta`:
1. Teks "N laporan dengan koordinat GPS" menghitung semua laporan, termasuk yang tanpa lintang/bujur,
   sehingga peta kosong tanpa penjelasan; legenda menampilkan jenis yang tidak punya titik.
2. Filter peta (kecamatan, keparahan, dst.) disaring di browser dari 45 laporan terbaru saja.
3. Header melebar keluar layar pada lebar 1024 px (scroll horizontal, nama pengguna terpotong).
**Perubahan:**
- Backend: `ReportController::index()` — filter baru `has_coordinates=1` (lintang & bujur tidak null)
  dan `intensity_level` (tingkat keparahan laporan hama).
- Frontend:
  - `lib/api.ts` — `ListReportsParams.has_coordinates` & `intensity_level`.
  - `pages/MapPage.tsx` — jenis, kecamatan, subround, triwulan, dan keparahan dikirim ke server bersama
    `has_coordinates=1`; halaman dimuat sesuai `last_page` (maks. 3 → 45 titik); subjudul menghitung titik
    ber-GPS dan menyebut total di server bila lebih dari yang dimuat; legenda hanya jenis yang ada titiknya;
    pesan kosong "Tidak ada laporan dengan koordinat" kini muncul. Filter komoditas tetap di browser
    (agar laporan lama tanpa `commodity` top-level tetap cocok lewat `crop_type`/komoditas panen).
  - `pages/HomePage.tsx` — widget peta hanya memakai laporan ber-GPS; teks dan legenda mengikuti titik itu.
  - `components/AppShell.tsx`, `components/ThemeToggle.tsx` — breadcrumb `truncate`/nowrap, kotak cari
    `w-36` (xl: `w-56`), label tema hanya tampil mulai `xl`.
- Database, Konfigurasi: tidak ada.
**API:** `GET /api/reports` menerima `has_coordinates` (boolean) dan `intensity_level` (string). Tanpa
parameter itu perilaku tidak berubah.
**Test:** `tests/Feature/ReportMapFilterTest.php` (1 test, 11 assertion) — **lulus**; pint & phpstan lulus;
`npx tsc --noEmit`, `npm run lint`, `npx vitest run` (**9 lulus**), `npm run build` sukses.
**Cara verifikasi manual:** buka `/peta` dengan akun yang laporannya belum ber-GPS → subjudul "0 laporan
dengan koordinat GPS" dan pesan kosong; lebar 1024 px tidak ada scroll horizontal (sudah dicek 2026-11-18).
**Catatan/Keterbatasan:** belum diuji di browser dengan laporan ber-GPS (akun uji tidak punya); render
marker sendiri tidak diubah. Error 500 sesekali pada `/api/auth/me` (APP_KEY tidak terbaca saat request
paralel di Apache Windows) belum ditangani — kandidat solusi `php artisan config:cache`.

---

## [UI-4] Perbaikan Katalog OPT Pangan (`/opts`) — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** hasil analisis halaman `/opts`:
1. Kotak cari menjanjikan pencarian "gejala", tetapi `attack_signs` tidak ikut dicari (web & API);
   API juga tidak mencari `local_name`.
2. Di ponsel chip komoditas melar menjadi oval tinggi karena satu baris dengan filter kategori; kotak cari
   lebar tetap 256 px.
3. OPT kategori `gulma` bisa dibuat lewat form, tetapi tidak ada filter "Gulma".
4. Isi salah: Wereng Batang Coklat — nama virus tertukar (grassy stunt = kerdil rumput, ragged stunt =
   kerdil hampa); Bulai Jagung — Oomycota disebut "jamur".
5. OPT uji "[UJI-DUMMY] Hama Uji A" (OPT-U103) tampil paling atas di katalog.
**Perubahan:**
- Backend: `OptController::index()` — pencarian juga ke `local_name` dan `attack_signs`.
- Database: `database/data/opts.json` dikoreksi; migrasi data
  `2026_11_18_220000_fix_opt_descriptions_wereng_bulai.php` mengganti hanya potongan teks yang salah
  (`REPLACE`, dengan `down()`), sehingga suntingan lain di database tidak tertimpa.
- Frontend: `pages/OptsPage.tsx` — pencarian lokal mencakup `attack_signs`; filter kategori dipisah ke
  baris/grup sendiri (`role="group"`, `aria-pressed`) dan ditambah "Gulma"; chip komoditas `items-center`;
  kotak cari `w-full sm:w-64`.
- Data: OPT-U103 di-*soft delete* di database lokal (bisa dipulihkan). `jagapadi:uji-dummy --purge`
  **tidak** dijalankan karena akan menghapus permanen 93 dari 102 laporan (data uji).
**API:** `GET /api/opts?search=` kini juga cocok dengan nama lokal dan gejala.
**Test:** `tests/Feature/OptSearchTest.php` (2 test, 11 assertion) — **lulus**; Rbac & CropPhase tetap
lulus (12 test); pint & phpstan lulus; `tsc`, `lint`, `vitest` (**9 lulus**), `build` sukses.
**Cara verifikasi manual:** `/opts` → cari "sundep", "hopperburn", "kresek" masing-masing menemukan 1 OPT;
filter kategori berisi Semua/Hama/Penyakit/Gulma; total 14 OPT tanpa data uji; di 375 px chip setinggi
40 px tanpa scroll horizontal (sudah dicek 2026-11-18).
**Catatan/Keterbatasan:** isi katalog (deskripsi, ambang kendali, PHT) tetap perlu ditinjau ahli proteksi
tanaman. Rekomendasi lanjutan (ambang kendali di kartu/modal, tombol "Laporkan OPT ini", warna tingkat
bahaya, `target_crop` berupa pilihan) belum dikerjakan.

---

## [UI-5] Foto asli berlisensi terbuka pada Katalog OPT — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** katalog `/opts` hanya memakai ilustrasi kartun (SVG); pengguna meminta foto asli.
**Perubahan:**
- Aset: 14 foto dari Wikimedia Commons (lisensi CC BY / CC BY-SA, dicek per file), diperkecil ke lebar
  800 px dan dikonversi ke WebP q80 → `apps/web/public/opt/foto/<kode-opt>.webp` (±790 KB total).
- Database: migrasi `2026_11_18_223000_add_licensed_photos_to_opts.php` — kolom `illustration_url`,
  `photo_credit`, `photo_license`, `photo_license_url`, `photo_source_url`; SVG lama dipindah ke
  `illustration_url`, `photo_url` menunjuk foto WebP. `database/data/opts.json`, `OptSeeder`, dan
  `Opt::$fillable` ikut diperbarui.
- Frontend: `pages/OptsPage.tsx` — komponen `OptImage` (foto → ilustrasi bila kosong/gagal muat → ikon);
  atribusi singkat di kartu (lisensi · pembuat) dan atribusi lengkap di modal (tautan ke halaman berkas &
  teks lisensi, keterangan "diperkecil & dikonversi ke WebP"); catatan kaki katalog diganti; filter
  komoditas/kategori bertumpuk sampai `xl`; label komoditas di atas foto berlatar gelap.
  `lib/types.ts` — field baru `OptItem`.
- Konfigurasi: `vite.config.ts` — runtime cache `CacheFirst` untuk `/opt/foto/` (tidak di-precache).
**API:** `GET /api/opts` mengembalikan field foto & atribusi baru.
**Test:** pint lulus; `OptSearchTest` + `RbacTest` lulus (5 test); `tsc`, `lint`, `vitest` (**9 lulus**),
`build` sukses. Browser: 14/14 foto termuat, 14 kredit tampil, tautan sumber & lisensi di modal benar.
**Kredit foto:** Wereng Batang Coklat — portioid (CC BY 4.0); Hawar Daun Bakteri — Donald Groth, LSU
AgCenter, Bugwood.org (CC BY 3.0 US); Keong Mas — H. Zell (CC BY-SA 3.0); Penggerek Batang Padi Kuning —
Donald Hobern (CC BY 2.0); Blas Padi — Miquel Pujol Palol (CC BY-SA 3.0); Tikus Sawah — IRRI Photos
(CC BY 2.0); Walang Sangit — Jeevan Jose (CC BY-SA 4.0); Penggerek Tongkol Jagung — LiCheng Shih
(CC BY 2.0); Bulai Jagung — Kembangraps (CC BY-SA 4.0); Ulat Grayak Jagung — Wee Hong (CC BY-SA 4.0);
Penggerek Polong Kedelai — Ben Sale (CC BY 2.0); Ulat Grayak Kedelai — M. de Lisle (CC BY-SA 4.0);
Tungau Merah Singkong — Gilles San Martin (CC BY-SA 2.0); Hama Boleng Ubi Jalar — Graham Wise (CC BY 2.0).
**Catatan/Keterbatasan:** beberapa foto menampilkan serangga dewasa (ngengat), bukan larva/gejala;
sebaiknya diganti foto lapangan Jember bila tersedia. Belum ada fitur unggah foto lewat UI — OPT baru tetap
memakai ikon bila `photo_url` kosong. `packages/shared` (tipe hasil `sync-types`) belum diregenerasi.

---

## [UI-6] Kelola Master OPT lengkap: tambah, edit, hapus, setujui usulan dengan koreksi — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** analisis tombol "Tambah OPT" vs "Usulkan OPT Baru" di `/opts`:
1. Admin/operator melihat kedua tombol; "Usulkan" tidak relevan bagi pengelola.
2. Setujui usulan membuat OPT dengan data minim (bahaya selalu "Sedang", tanpa ambang kendali/PHT/foto) tanpa
   kesempatan koreksi.
3. Form "Tambah OPT" tanpa ambang kendali, PHT, dan foto — dan **bug**: `OptController::store/update` tidak
   memvalidasi `attack_signs`/`management`, sehingga gejala yang diisi dibuang diam-diam.
4. Tidak ada UI edit/hapus OPT.
6. `target_crop` teks bebas di kedua form.
**Perubahan:**
- Backend:
  - `OptController::optRules()` — aturan bersama tambah/edit/setujui: `target_crop` wajib salah satu
    `TARGET_CROPS` (padi, jagung, kedelai, ubi_kayu, ubi_jalar), `attack_signs`, `management`, `references`,
    ambang kendali (`etl_unit` wajib bila `etl_reference` diisi), atribusi foto (URL tervalidasi).
  - `POST /api/opts/{opt}/photo` (permission `opts.manage`) — unggah foto via `ImageProcessor` (WebP ≤1280 px,
    disk public `opts/`), `photo_credit` wajib; foto unggahan lama dihapus, foto bawaan `/opt/foto/` tidak.
  - `OptProposalController::approve()` menerima koreksi peninjau (field `optRules`); kode default `OPT-Uxxx`,
    ditolak 422 bila kode default sudah terpakai (termasuk OPT terhapus). `store()` memvalidasi `target_crop`.
- Frontend:
  - `components/OptFormModal.tsx` — satu form OPT lengkap (kode, nama, nama ilmiah/lokal, kategori, komoditas &
    bahaya berupa pilihan, ambang kendali + satuan, deskripsi, gejala, PHT, unggah foto + kredit/lisensi) untuk
    mode `create`, `edit`, dan `approve`.
  - `pages/OptsPage.tsx` — form lama dihapus; tombol Edit & Hapus (dengan dialog konfirmasi, soft delete) di tiap
    kartu bagi `opts.manage`; tombol "Tinjau & Setujui" membuka form terisi data usulan; "Usulkan OPT Baru"
    disembunyikan bagi pengelola; form usulan memakai pilihan komoditas/kategori dan kolom nama lokal terpisah
    (sebelumnya nama lokal tidak pernah tersimpan).
  - `lib/optCatalog.ts` (daftar komoditas/kategori/bahaya bersama), `lib/api.ts` (`OptFormPayload`, `deleteOpt`,
    `uploadOptPhoto`, `approveOptProposal(id, overrides)`).
**API (perubahan kontrak):** `POST /api/opts` kini **wajib** `target_crop` dari daftar di atas;
`POST/PUT /api/opts` menerima `attack_signs`, `management`, `references`, dan atribusi foto;
`POST /api/opt-proposals/{id}/approve` menerima body koreksi (opsional).
**Test:** `tests/Feature/OptManagementTest.php` (6 test: simpan gejala/PHT/ambang, validasi komoditas,
edit+hapus, setujui dengan koreksi, unggah foto wajib kredit, petugas dilarang) — **lulus**; `RbacTest`
disesuaikan (tambah `target_crop`); `AdvancedRecommendationsTest`, `OptSearchTest` tetap lulus (15 test).
pint & phpstan lulus; `tsc`, `lint`, `vitest` (**9 lulus**), `build` sukses.
**Cara verifikasi manual (dicek 2026-11-18 sebagai Administrator):** tombol "Usulkan" tidak tampil; 14 kartu
punya Edit & Hapus; form Edit Wereng terisi lengkap (ambang 10 ekor/rumpun, PHT) dan simpan → `PUT` 200, foto &
data tetap; form Tambah berisi pilihan komoditas/kategori/bahaya; dialog Hapus muncul dan bisa dibatalkan.
**Catatan/Keterbatasan:** alur "Tinjau & Setujui" dan unggah foto belum dicoba lewat browser (tidak ada usulan
menunggu; diuji di test backend). Belum ada peringatan duplikat saat mengusulkan OPT (rekomendasi #5).

---

## [BPS-000] Baseline dan Kerangka Dokumentasi — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Menyiapkan titik awal yang terverifikasi sebelum mengubah kode, serta
kerangka dokumentasi dan pusat konfigurasi metodologi BPS (sesuai ATURAN WAJIB #4).
**Perubahan:**
- Backend: tidak ada perubahan logika; hanya penambahan `apps/api/config/bps.php`.
- Database: tidak ada.
- Frontend: tidak ada.
- Konfigurasi: `apps/api/config/bps.php` (semua nilai metodologi berlabel "default sementara" + komentar KONFIRMASI BPS).
**API:** tidak ada endpoint baru.
**Test:** baseline backend — `composer lint` lulus; `composer analyse` 0 error; `composer test` **63 lulus, 0 gagal (332 assertions)**. Frontend — `npm run sync-types` lulus; `npm run typecheck` 0 error; `npm run lint` 0 error/warning; `npm run test` **3/3 lulus**; `npm run build` lulus.
**Cara verifikasi manual:** jalankan seluruh perintah verifikasi di atas dari root monorepo.
**Catatan/Keterbatasan:** Pada pengukuran awal, `HealthCheckTest` sempat gagal (503) karena server Redis tidak berjalan di lingkungan lokal. Redis subsequently dijalankan (`C:\laragon\bin\redis\redis-x64-5.0.14.1\redis-server.exe`) sehingga baseline hijau. Ini adalah masalah lingkungan, bukan kode. Semua nilai metodologi di `config/bps.php` menunggu konfirmasi BPS 3509 (lihat `KONFIRMASI-METODOLOGI.md`).

---

## [P0-1] Impor KSA resmi & penandaan data simulasi — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 3.1 — data KSA masih sintetis namun disajikan seperti data resmi (risiko reputasi paling besar). Kini setiap baris KSA memiliki jejak sumber/status rilis dan data simulasi diberi banner merah.
**Perubahan:**
- Backend: `app/Http/Controllers/Api/ReferenceController.php` (baru: `ksaIndex`, `ksaImport` dengan validasi per baris + upsert + audit log); `app/Models/KsaMonthly.php` (kolom baru, `isSimulated()`); `PhenomenonController` (`ksaQuery()` dipakai bersama + `ksaMeta()`); `routes/api.php`.
- Database: migrasi baru `2026_11_18_094437_add_import_metadata_to_ksa_monthly_table.php` — kolom `source`, `release_status`, `released_at`, `data_version`, `imported_by` (FK users), `imported_at` + index; baris lama di-backfill sebagai `seeder_simulasi`/`simulasi`.
- Frontend: `PhenomenaPage.tsx` banner merah **"DATA KSA SIMULASI — bukan angka BPS"** bila `ksa_meta.is_simulated=true`; `lib/api.ts` tipe `ksa_meta`.
- Konfigurasi: tidak ada kunci baru (memakai `config/bps.php` yang sudah dibuat BPS-000). Template: `docs/bps/templates/ksa-import-template.csv`.
**API:**
- `POST /api/v1/reference/ksa/import` (permission `reference-data.manage`) — `multipart/form-data` field `file` (CSV). Contoh respons:
  ```json
  {"status":"ok","data":{"inserted":1,"updated":0,"rejected":[{"baris":3,"alasan":"Bulan harus 1–12: 13"}]}}
  ```
- `GET /api/v1/reference/ksa?tahun=2026&bulan=1&komoditas=padi&kecamatan=350901` (permission `reference-data.view`).
- `GET /api/phenomena/summary` — field baru `data.ksa_meta = {source, release_status, data_version, is_simulated}`.
**Test:** `tests/Feature/KsaImportTest.php` (5 test: impor valid + metadata, upsert & baris invalid, RBAC petugas/viewer, filter daftar, flag simulasi pada summary) — **5 lulus, 0 gagal**. Total backend **68 lulus, 0 gagal (363 assertions)**; frontend **3/3 lulus**; lint/analyse/typecheck/build lulus.
**Cara verifikasi manual:** jalankan `php artisan migrate`, buka halaman Rekap Fenomena (banner merah muncul), unggah template CSV yang sudah diisi melalui `POST /api/v1/reference/ksa/import` sebagai admin, lalu cek `GET /api/v1/reference/ksa` — baris impor memiliki `source=impor_bps` dan `is_simulated=false`.
**Catatan/Keterbatasan:** Pembaca XLSX belum tersedia di `composer.json`, sehingga impor baru mendukung **CSV saja** (XLSX = tugas lanjutan). Nilai `source`/`release_status`/format tanggal masih perlu disepakati dengan BPS 3509 (lihat `KONFIRMASI-METODOLOGI.md`).

---

## [P0-2] Sinkronkan filter periode & komoditas KSA vs laporan — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 3.4 — filter KSA default ke tahun berjalan + `padi`, sedangkan laporan tidak difilter sehingga kolom matriks berasal dari populasi berbeda; `subround` + `quarter` bisa aktif bersamaan.
**Perubahan:**
- Backend: `app/Support/PhenomenonFilter.php` (baru) — satu DTO filter yang memvalidasi request, menyimpan default `year=now()->year` & `commodity=padi`, serta menyediakan `applyToReportQuery()`, `applyToKsaQuery()`, `periodLabel()`, `statuses()`. `PhenomenonController` kini memakai DTO tersebut di `summary()`, `export()`, `periodReports()`, `ksaByDistrict()`, `ksaMeta()`, `periodLabel()`.
- Database: tidak ada.
- Frontend: tidak ada (UI sudah saling mengosongkan `subround`/`quarter`).
- Konfigurasi: tidak ada.
**API:** `GET /api/phenomena/summary` & `GET /api/phenomena/export` — parameter `year`, `month`, `subround`, `quarter`, `district_id`, `commodity`. Perubahan: `subround` + `quarter` bersamaan → **422**; `month` di luar 1–12 dan `year` di luar 2000–2100 → **422**. Default tanpa parameter: hanya laporan padi tahun berjalan.
**Test:** `tests/Feature/PhenomenonFilterTest.php` (4 test: default padi/tahun berjalan, filter komoditas, 422 subround+quarter pada summary & export, validasi month/year) — **4 lulus, 0 gagal**. Total backend **72 lulus, 0 gagal (378 assertions)**.
**Cara verifikasi manual:** `GET /api/phenomena/summary` tanpa parameter → label "Tahun <berjalan>" dan hanya laporan padi; tambahkan `&subround=1&quarter=1` → 422.
**Catatan/Keterbatasan:** Laporan dengan `commodity = NULL` (draf lama tanpa konteks BPS) kini tidak ikut agregat default — ini konsekuensi disengaja dari penyamaan default dengan KSA.

---

## [P0-3] Default hanya laporan "Diverifikasi" — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 3.5 — sebelumnya `include_submitted` default `true`, sehingga laporan `Submitted` ikut masuk agregat, narasi, dan ekspor untuk bahan resmi BPS.
**Perubahan:**
- Backend: `PhenomenonFilter` — default `onlyVerified=true`; parameter baru `include_unverified=true`; alias lama `only_verified` / `include_submitted` tetap diterima (deprecated); method `dataStatus()`. `PhenomenonController::summary()` menyertakan `data_status`.
- Database: tidak ada.
- Frontend: `PhenomenaPage.tsx` badge "Status data: Terverifikasi" / "Termasuk belum terverifikasi"; `lib/api.ts` — `data_status`, `include_unverified`, alias deprecated.
- Konfigurasi: tidak ada.
**API:** `GET /api/phenomena/summary` & `GET /api/phenomena/export` — parameter baru `include_unverified=1`; respons summary field baru `data.data_status`. Contoh:
  ```json
  {"data":{"data_status":"terverifikasi", "...": "..."}}
  ```
**Test:** `tests/Feature/PhenomenonFilterTest.php::test_default_hanya_laporan_diverifikasi` — **lulus**. Total backend **73 lulus, 0 gagal (388 assertions)**; frontend **3/3 lulus**; semua lint/analyse/typecheck/build lulus.
**Cara verifikasi manual:** buat 1 laporan `Diverifikasi` dan 1 `Submitted` (padi, tahun berjalan), buka rekap — hanya 1 yang terhitung dan badge "Terverifikasi"; tambahkan `?include_unverified=1` → 2 terhitung dan badge berubah.
**Catatan/Keterbatasan:** Parameter `only_verified` dan `include_submitted` tetap didukung tetapi **deprecated**; akan dihapus setelah semua klien internal bermigrasi.

---

## [P0-4] Rata-rata tertimbang — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 3.6 — produktivitas & harga dihitung sebagai rata-rata sederhana, dan angka kabupaten merupakan rata-rata dari rata-rata kecamatan.
**Perubahan:**
- Backend: `PhenomenonController` — method baru `weightedHarvestMetrics()`; `matrixRow()` memakainya per kecamatan; angka kabupaten dihitung ulang dari seluruh laporan mikro; method `averageColumn()` **dihapus**.
- Database: tidak ada.
- Frontend: tidak ada (nama field respons tidak berubah).
- Konfigurasi: tidak ada.
**API:** `GET /api/phenomena/summary` — nilai `matrix[].avg_productivity_ton_ha`, `matrix[].avg_farmer_price_rp`, `regency.avg_productivity_ton_ha`, `regency.avg_farmer_price_rp` kini tertimbang (bukan rata-rata sederhana).
**Test:** `tests/Feature/WeightedAverageTest.php` — **1 lulus** (dengan sengaja data yang hasil tertimbangnya berbeda: kabupaten 8,73 t/ha vs rata-rata kecamatan 5,7; harga Rp5.979,17 vs Rp6.478,72). Total backend **74 lulus, 0 gagal (394 assertions)**.
**Cara verifikasi manual:** buat 2 laporan panen pada satu kecamatan dengan luas 1 ha/4 ton dan 9 ha/90 ton — produktivitas harus 9,4 t/ha (bukan 7).
**Catatan/Keterbatasan:** Volume dinormalisasi ke ton/kg dari `volume_unit` (`ton`, `kuintal`, `kg`); P1-1 akan menambahkan output ku/ha GKG dan P1-4 deduplikasi luas.

---

## [P0-5] Hak akses ekspor & ringkasan — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 3.11 — route `phenomena/summary|export` tidak memakai middleware permission; viewer berpotensi menerima data mikro/identitas.
**Perubahan:**
- Backend: `routes/api.php` — `summary` → `permission:dashboard.view`, `export` → `permission:exports.generate`, endpoint baru `export-microdata` → `permission:exports.microdata`. `PhenomenonController::export()` kini menghasilkan **CSV agregat** (tanpa `Nomor Laporan`, `Segmen KSA`, `Ringkasan Detail`) untuk pengguna tanpa `exports.microdata`; petugas tetap mendapat data mikro miliknya (kompatibilitas). `RolePermissionSeeder` — permission baru `exports.microdata` untuk superadmin/admin/operator/statistisi.
- Database: tidak ada perubahan skema (seeder permission dijalankan ulang).
- Frontend: tidak ada.
- Konfigurasi: tidak ada.
**API:** `GET /api/phenomena/summary` (dashboard.view), `GET /api/phenomena/export` (exports.generate), `GET /api/phenomena/export-microdata` (exports.microdata, baru).
**Test:** `tests/Feature/PhenomenonAccessTest.php` (4 test: akses ringkasan 6 peran, ekspor mikrodata 4 peran diizinkan & 2 ditolak, viewer agregat tanpa identitas, admin mikrodata lengkap) — **4 lulus, 0 gagal**. Total backend **78 lulus, 0 gagal (415 assertions)**; frontend **3/3 lulus**; semua verifikasi lulus.
**Cara verifikasi manual:** login sebagai viewer → unduh CSV ekspor, pastikan tidak ada kolom "Nomor Laporan"; coba `GET /api/phenomena/export-microdata` → 403.
**Catatan/Keterbatasan:** Petugas tetap mendapat data mikro **miliknya sendiri** sesuai PRD §3.2; hal ini disengaja untuk tidak menghapus fitur yang ada.

---

## [P0-6] Label estimasi indikatif KSA kecamatan — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 3.2 — angka KSA tingkat kecamatan memiliki RSE tinggi dan bukan angka resmi BPS, tetapi tidak diberi label apa pun di UI/CSV.
**Perubahan:**
- Backend: `PhenomenonController::summary()` menyertakan `ksa_level_note` dari `config('bps.ksa.level_note')`; kedua ekspor CSV mendapat baris metadata (`Periode`, `Status data`, `Catatan KSA`) via `writeCsvMetadata()`.
- Database: tidak ada.
- Frontend: `PhenomenaPage.tsx` catatan kaki italik di bawah tabel matriks; `lib/api.ts` tipe `ksa_level_note`.
- Konfigurasi: memakai `bps.ksa.level_note` (sudah didefinisikan BPS-000).
**API:** `GET /api/phenomena/summary` — field baru `data.ksa_level_note`. Ekspor CSV — 3 baris metadata sebelum header.
**Test:** `PhenomenonTest::test_label_indikatif_ksa_tersedia_di_summary_dan_ekspor` — **lulus**. Total backend **79 lulus, 0 gagal (420 assertions)**; frontend **3/3 lulus**; semua verifikasi lulus.
**Cara verifikasi manual:** buka rekap fenomena — catatan kaki muncul di bawah tabel; unduh CSV — baris "Catatan KSA: Estimasi KSA tingkat kecamatan bersifat indikatif, bukan angka resmi BPS." ada di bagian atas.
**Catatan/Keterbatasan:** Teks label merupakan konstanta di `config/bps.php` (bukan variabel `.env`) dan perlu disetujui BPS 3509 — lihat `KONFIRMASI-METODOLOGI.md`.

---

## [P1-1] Panen versi Ubinan (GKP/GKG, ku/ha) — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 3.6 — tidak ada jenis hasil (GKP/GKG), metode ubinan, atau konversi GKP→GKG; angka ton/ha "campuran" tidak bisa dibandingkan dengan Ubinan BPS.
**Perubahan:**
- Backend: migrasi + model `ReportHarvestDetail`; `ReportService::productivityKuHaGkg()` (ubinan: berat plot ÷ luas plot × 100; metode lain: volume ku ÷ luas; GKP dikalikan `config('bps.conversion.gkp_to_gkg')`); `productivityTonHa()` tetap dipertahankan untuk kompatibilitas; validasi store/update di `ReportController` (padi wajib `yield_type` & `measurement_method` saat submit); `PhenomenonController` — `weightedHarvestMetrics()` menghasilkan `productivity_ku_ha_gkg` tertimbang, narasi memakai "ku/ha GKG".
- Database: migrasi baru `2026_11_18_101212_add_ubinan_fields_to_report_harvest_details_table.php` — `yield_type`, `measurement_method`, `plot_weight_kg`, `plot_size_m2`, `productivity_ku_ha_gkg`, `conversion_factor_used`.
- Frontend: `ReportForm.tsx` (4 field baru + validasi klien); `PhenomenaPage.tsx` kolom "Produktivitas (ku/ha GKG)"; tipe `HarvestDetail` & `PhenomenonMatrixRow`. `ReportNewPage`/`ReportEditPage` memakai `ReportForm` yang sama.
- Konfigurasi: `conversion.gkp_to_gkg` (0,83) & `conversion.ubinan_plot_m2` (6,25) — sudah didefinisikan BPS-000.
**API:** `POST/PUT /api/reports` menerima `harvest_detail.yield_type`, `measurement_method`, `plot_weight_kg`, `plot_size_m2`; respons detail panen menyertakan `productivity_ku_ha_gkg` & `conversion_factor_used`. `GET /api/phenomena/summary` — field baru `avg_productivity_ku_ha_gkg`.
**Test:** `tests/Feature/UbinanProductivityTest.php` (5 test: ubinan GKP → 1.328 ku/ha, ubinan GKG → 1.600, taksiran petani → 20, validasi padi, summary ku/ha GKG) — **5 lulus, 0 gagal**. Total backend **84 lulus, 0 gagal (436 assertions)**; frontend **3/3 lulus**; semua verifikasi lulus.
**Cara verifikasi manual:** buat laporan panen padi dengan metode ubinan, berat plot 100 kg — produktivitas harus tampil 1.328 ku/ha GKG (GKP) atau 1.600 (GKG).
**Catatan/Keterbatasan:** Faktor konversi 0,83 dan ukuran plot 6,25 m² adalah **default sementara**, wajib dikonfirmasi BPS 3509 (lihat `KONFIRMASI-METODOLOGI.md`).

---

## [P1-2] Kode fase & segmen KSA baku — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 3.8 — `ksa_phase` hanya divalidasi `in:` statis, `ksa_segment_code` hanya panjang maksimal, tidak ada kode numerik fase KSA dan kategori "Sawah ditanami selain padi".
**Perubahan:**
- Backend: model & seeder `KsaPhase` (18 baris: 9 padi + 9 jagung); `ReportController` — validasi fase berbasis tabel referensi (label lama tetap diterima) dan regex segmen dari `config('bps.ksa.segment_regex')`; `ReportService` — `segmentMismatch()` & `enforceSegmentPolicy()` mengisi `is_segment_mismatch` (default hanya peringatan); `ReferenceController::ksaPhases()`.
- Database: migrasi baru `2026_11_18_102149_create_ksa_phases_table.php` dan `2026_11_18_102150_add_is_segment_mismatch_to_reports_table.php`; `DatabaseSeeder` memanggil `KsaPhaseSeeder`.
- Frontend: `ReportForm.tsx` dropdown fase via endpoint baru (fallback label lama bila endpoint belum termuat); `lib/api.ts` — `listKsaPhases`, `KsaPhaseItem`.
- Konfigurasi: `ksa.segment_regex`, `ksa.segment_prefix_length`, `ksa.segment_prefix_match` (sudah didefinisikan BPS-000).
**API:** `GET /api/v1/reference/ksa-phases?commodity=padi` (baru) → `{data:[{code,label,sort_order}]}`. `POST/PUT /api/reports` — `ksa_phase` kini divalidasi terhadap tabel; `ksa_segment_code` wajib cocok regex; respons menyertakan `is_segment_mismatch`.
**Test:** `tests/Feature/KsaPhaseTest.php` (4 test: endpoint 2 komoditas, validasi fase & label lama, regex segmen, peringatan prefiks) — **4 lulus, 0 gagal**. Total backend **88 lulus, 0 gagal (455 assertions)**; frontend **3/3 lulus**; semua verifikasi lulus.
**Cara verifikasi manual:** buka form laporan — dropdown "Fase Amatan KSA" terisi dari endpoint; isi segmen `350901999-A1` pada kecamatan lain → laporan tersimpan dengan `is_segment_mismatch=true`.
**Catatan/Keterbatasan:** **Kode numerik fase dan daftar jagung adalah default sementara** — wajib dicocokkan dengan pedoman KSA edisi terbaru (lihat `KONFIRMASI-METODOLOGI.md`). Karena kode kecamatan di DB berupa 7 digit, perbandingan prefiks memakai `substr(code, 0, segment_prefix_length)` pada kedua sisi.

---

## [P1-3] Validasi silang dua arah & berbasis besaran — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 3.3 — anomali hanya terdeteksi bila `puso > 0` **dan** tidak ada laporan apa pun; arah sebaliknya (laporan Puso/Berat tetapi KSA = 0) tidak diperiksa; tidak ada perbandingan besaran.
**Perubahan:**
- Backend: `app/Services/KsaCrossCheckService.php` (baru) — 3 tipe anomali (`under_reporting`, `over_reporting`, `harvest_deviation`) dengan `severity`, nilai pembanding, dan penjelasan; `PhenomenonController::summary()` menyertakan `ksa_crosscheck` + `ksa_crosscheck_notes`; `ReferenceController::lbsImport()`; `District` field LBS.
- Database: migrasi baru `2026_11_18_103158_add_lbs_fields_to_districts_table.php` — `lbs_ha`, `lbs_source`, `lbs_year` pada `districts`.
- Frontend: `PhenomenaPage.tsx` tabel anomali dengan warna severity + catatan LBS; panel lama diberi label "(lawas)"; `lib/api.ts` tipe `ksa_crosscheck`.
- Konfigurasi: memakai `crosscheck.*` (BPS-000); LBS perlu konfirmasi sumber (lihat `KONFIRMASI-METODOLOGI.md`).
**API:** `GET /api/phenomena/summary` — field baru `data.ksa_crosscheck` (list anomali) & `data.ksa_crosscheck_notes`; `ksa_anomalies` lama tetap ada (**deprecated**). `POST /api/v1/reference/lbs/import` (baru, permission `reference-data.manage`) — CSV `kode_kecamatan,luas_baku_ha,sumber,tahun`.
**Test:** `tests/Feature/KsaCrossCheckTest.php` (5 test: under-reporting tanpa laporan + catatan LBS, over-reporting intensitas Puso/Berat, over-reporting ambang LBS, harvest deviation, impor LBS) — **5 lulus, 0 gagal**. Total backend **93 lulus, 0 gagal (474 assertions)**; frontend **3/3 lulus**; lint/analyse/typecheck/build lulus.
**Cara verifikasi manual:** buat KSA puso 100 ha pada satu kecamatan tanpa laporan → muncul anomali `under_reporting` merah; buat laporan hama intensitas "Berat" dengan puso KSA 0 → muncul `over_reporting`; impor LBS lalu unggah laporan cuaca luas besar → anomali berbasis LBS aktif.
**Catatan/Keterbatasan:** Bila `lbs_ha` kosong, aturan berbasis LBS dilewati dan dicatat di `ksa_crosscheck_notes`. Deduplikasi luas belum diterapkan di sini (P1-4).

---

## [P1-4] Deduplikasi luas (hindari hitung ganda) — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 3.7 — luas OPT, cuaca, dan panen dijumlahkan langsung per laporan sehingga beberapa petugas pada hamparan sama menggelembungkan angka.
**Perubahan:**
- Backend: `app/Support/AreaDeduplicator.php` (baru) — kelompok `(sls_id atau village_id, report_type, commodity, bulan)`, ambil maksimum per kelompok (strategi `max` dari config; `sum` juga didukung); `PhenomenonController::matrixRow()` memakai hasil deduplikasi; `raw_sum_ha` & `dedup_ha` ditambahkan ke summary & tiap baris matriks; helper lama `pestAffectedHa()`/`weatherImpactedHa()`/`harvestAreaHa()` dihapus.
- Database: tidak ada.
- Frontend: `PhenomenaPage.tsx` menampilkan "Luas mentah … Ha · Luas setelah deduplikasi … Ha"; tipe `raw_sum_ha`, `dedup_ha`.
- Konfigurasi: `dedup.strategy` = `max` (BPS-000).
**API:** `GET /api/phenomena/summary` — field baru `data.raw_sum_ha`, `data.dedup_ha`, dan `matrix[].raw_sum_ha`, `matrix[].dedup_ha`.
**Test:** `tests/Feature/AreaDeduplicationTest.php` (4 test: 2 laporan SLS/bulan sama tidak dijumlahkan, SLS beda dijumlahkan, followup Gerdal tidak menambah luas, strategi `sum` via config) — **4 lulus, 0 gagal**. Total backend **97 lulus, 0 gagal (484 assertions)**; frontend **3/3 lulus**; semua verifikasi lulus.
**Cara verifikasi manual:** buat 2 laporan hama pada SLS & bulan sama (luas 10 ha & 7 ha) — kolom Luas OPT harus 10 ha, dengan `raw_sum_ha=17` dan `dedup_ha=10`.
**Catatan/Keterbatasan:** Deduplikasi memakai SLS/desa, bukan *union* poligon lahan (belum tersedia). Pemberat produktivitas (P0-4) masih memakai luas panen mentah per laporan.

---

## [P1-5] Satu sumber kebenaran komoditas — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 3.9 — dua kolom komoditas (`reports.commodity` enum & `report_harvest_details.commodity` teks bebas) bisa tidak konsisten; filter memakai yang pertama, ringkasan yang kedua.
**Perubahan:**
- Backend: model & seeder `Commodity` (10 kode); `ReportController` — aturan `in:` statis diganti validasi berbasis tabel `commodities` + pengecekan konsistensi `harvest_detail.commodity` vs `commodity` (mismatch → 422); `ReportService` mengisi otomatis `report_harvest_details.commodity` dari `reports.commodity` bila kosong; `ReferenceController::commodities()`.
- Database: migrasi baru `2026_11_18_105345_create_commodities_table.php` dan `2026_11_18_105347_normalize_commodities_in_report_harvest_details.php` (salin/normalisasi nilai lama; baris tak terpetakan dicatat ke `storage/logs/bps-commodity-normalisasi.log` dan `laravel.log`). Hasil migrasi pada data pengembangan: **0 baris diperbaiki, 0 baris tak terpetakan**.
- Frontend: `ReportForm.tsx` dropdown komoditas (laporan & detail panen) dari endpoint referensi; `lib/api.ts` — `listCommodities`, `CommodityItem`.
- Konfigurasi: tidak ada kunci baru; `bps_kbli` sengaja kosong (lihat `KONFIRMASI-METODOLOGI.md`).
**API:** `GET /api/v1/reference/commodities` (baru) → `{data:[{code,name,group,bps_kbli}]}`. `POST/PUT /api/reports` — komoditas divalidasi dari tabel; ketidaksesuaian detail vs laporan → 422.
**Test:** `tests/Feature/CommodityReferenceTest.php` (5 test: endpoint, validasi, isi otomatis, mismatch 422, data tak terpetakan tetap tersimpan) — **5 lulus, 0 gagal**. Total backend **102 lulus, 0 gagal (497 assertions)**; frontend **3/3 lulus**; semua verifikasi lulus.
**Cara verifikasi manual:** buat laporan panen tanpa mengisi "Komoditas panen" tetapi mengisi "Komoditas" = Jagung — detail panen otomatis tersimpan `jagung`; coba komoditas laporan Padi dengan detail Jagung → 422.
**Catatan/Keterbatasan:** Kelompok `lainnya` ditambahkan di luar tiga kelompok utama (pangan/hortikultura/perkebunan) untuk menampung `lainnya` & `non_komoditas`. `down()` migrasi normalisasi sengaja no-op karena nilai asal tidak disimpan.

---

## [P1-6] Pemeriksaan kewajaran otomatis — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 3.6 — tidak ada pemeriksaan outlier (produktivitas padi > 12 t/ha GKG, harga di luar HPP ±X%, luas melebihi SLS), sehingga verifikator tidak punya penanda mutu.
**Perubahan:**
- Backend: `app/Services/PlausibilityCheckService.php` (baru) — 3 aturan; dijalankan di `ReportService::submitReport()` dan hasilnya disimpan di `reports.quality_flags`; `ReportController::index()` filter `?has_quality_flags=1` (via `whereJsonLength`, driver-aware).
- Database: migrasi baru `2026_11_18_110232_add_quality_flags_to_reports_table.php` — `quality_flags` JSON nullable.
- Frontend: `ReportsPage.tsx` badge "⚠ Mutu" pada tabel & kartu; `ReportDetailPage.tsx` panel daftar flag; tipe `QualityFlag`, `quality_flags`, `is_segment_mismatch`.
- Konfigurasi: kunci baru `plausibility.sls_luas_to_ha` = 100 (default sementara, lihat `KONFIRMASI-METODOLOGI.md`).
**API:** `GET /api/reports?has_quality_flags=1` (baru); respons laporan menyertakan `quality_flags` berisi `[{kode,pesan,nilai,batas}]`. Submit **tidak diblokir** oleh flag.
**Test:** `tests/Feature/PlausibilityCheckTest.php` (5 test: produktivitas 20 t/ha, harga Rp100.000/kg, luas 10.000 ha vs SLS, laporan wajar tanpa flag, filter has_quality_flags) — **5 lulus, 0 gagal**. Total backend **107 lulus, 0 gagal (510 assertions)**; frontend **3/3 lulus**; semua verifikasi lulus.
**Cara verifikasi manual:** submit laporan panen padi 20 ton/1 ha → status tetap `Submitted`, tetapi antrean verifikasi menampilkan badge "⚠ Mutu" dan detail menunjukkan kode `produktivitas_di_luar_kewajaran`.
**Catatan/Keterbatasan:** Satuan `sls.luas` belum dipastikan (nilai ±0,06 diduga km²). Faktor konversi 100 dan semua batas kewajaran adalah **default sementara** yang menunggu konfirmasi BPS 3509.

---

## [P2-1] Template fenomena pendukung PDRB Lapangan Usaha A — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 3.13 — fitur template PDRB yang dijanjikan PRD belum ada di kode.
**Perubahan:**
- Backend: `app/Services/PdrbPhenomenonService.php` (baru) — 3 subkategori (tanaman pangan, hortikultura, perkebunan termasuk tembakau & tebu), indikator utama, perubahan q-to-q & y-on-y, penyebab dari `statistical_impacts` + domain laporan, daftar nomor laporan; `PhenomenonController::pdrb()`.
- Database: tidak ada.
- Frontend: `PhenomenaPage.tsx` tab baru **"Fenomena PDRB"**; `lib/api.ts` — `getPdrbPhenomena`, tipe `PdrbPhenomena`/`PdrbSubkategori`.
- Konfigurasi: tidak ada (memakai `ksa.level_note` sebagai catatan).
**API:** `GET /api/v1/phenomena/pdrb?year=2093&quarter=3` (permission `dashboard.view`) → `{data:{period_label,tahun,triwulan,subkategori:[...],catatan}}`.
**Test:** `tests/Feature/PdrbPhenomenonTest.php` (2 test: struktur 3 subkategori + q-to-q 25% & y-on-y 100% + sumber & penyebab; validasi quarter) — **2 lulus, 0 gagal**. Total backend **109 lulus, 0 gagal (527 assertions)**; frontend **3/3 lulus**; semua verifikasi lulus.
**Cara verifikasi manual:** buka halaman Rekap Fenomena → tab "Fenomena PDRB" → pilih triwulan; kartu per subkategori menampilkan arah & besaran perubahan, penyebab, dan nomor laporan.
**Catatan/Keterbatasan:** Indikator utama memakai KSA bila tersedia (padi/jagung); jika tidak, memakai luas panen laporan; KSA simulasi ditandai badge "KSA SIMULASI". Narasi P2-2 akan menggantikan generator lama.

---

## [P2-2] Narasi komparatif — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 4.2 / rekomendasi P2-2 — narasi hanya menghitung laporan, tanpa arah & besaran perubahan terhadap periode sebelumnya/tahun lalu, dan tidak mengaitkan anomali KSA maupun luas terdeduplikasi.
**Perubahan:**
- Backend: `app/Services/PhenomenonNarrativeService.php` (baru, rule-based deterministik tanpa LLM); logika lama `PhenomenonController::narrative()` **dihapus**; `PhenomenonFilter::withPeriod()` untuk filter pembanding; `comparisonMatrices()` menghitung matriks periode sebelumnya & tahun lalu; `regency` kini membawa `raw_sum_ha`/`dedup_ha`.
- Database: tidak ada.
- Frontend: tidak ada (field `narratives` tidak berubah bentuk).
- Konfigurasi: tidak ada.
**API:** `GET /api/phenomena/summary` — isi `data.narratives[].narrative` kini komparatif (mengandung "q-to-q", "y-on-y", anomali KSA, dan luas deduplikasi).
**Test:** `tests/Unit/PhenomenonNarrativeServiceTest.php` (3 unit test: arah/besaran, deterministik & penurunan, anomali + dedup) dan `tests/Feature/ComparativeNarrativeTest.php` (1 test) — **4 lulus, 0 gagal**. Total backend **113 lulus, 0 gagal (538 assertions)**; lint & analyse lulus.
**Cara verifikasi manual:** buat 2 laporan pada Tw II dan 1 laporan pada Tw I serta 1 laporan Tw II tahun lalu → narasi kecamatan memuat "Jumlah laporan naik 1 … (q-to-q)" dan "… (y-on-y)".
**Catatan/Keterbatasan:** Perbandingan hanya untuk `total_reports`; perbandingan luas/productivity dapat ditambahkan kemudian bila diperlukan. Narasi tetap deterministik — tidak ada pemanggilan LLM/API eksternal.

---

## [P2-3] Ekspor XLSX multi-sheet — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 3.10 — ekspor CSV tidak memuat KSA, narasi diulang per baris, kolom "Luas Ha" bermakna berbeda, dan tidak ada baris metadata/disclaimer/versi.
**Perubahan:**
- Backend: dependency baru `phpoffice/phpspreadsheet ^1.29` (`composer.json`/`composer.lock`); `app/Services/PhenomenonXlsxExportService.php` (baru) — 6 sheet: **Metadata, Matriks Kecamatan, Data Mikro (anonim), Narasi, Anomali KSA, Fenomena PDRB**; `PhenomenonController::exportXlsx()`; ekspor CSV kini punya 3 kolom luas per jenis, `?with_metadata=0`, dan narasi tetap di kolom terakhir (kompatibel).
- Database: tidak ada.
- Frontend: `PhenomenaPage.tsx` tombol "Unduh XLSX Multi-Sheet" dan "Unduh CSV"; `lib/api.ts` — `downloadPhenomenaXlsxUrl`.
- Konfigurasi: tidak ada kunci baru.
**API:** `GET /api/phenomena/export-xlsx?year=&quarter=` (permission `exports.generate`); `GET /api/phenomena/export?...&with_metadata=0` (opsi baru). Data mikro XLSX mengganti identitas petugas dengan `MITRA-<10 heks sha256 user_id>`; viewer mendapat baris "Data mikro tidak tersedia untuk peran pengguna ini.".
**Test:** `tests/Feature/PhenomenonXlsxExportTest.php` (3 test: 6 sheet & header metadata, anonimisasi viewer vs admin, opsi with_metadata & kolom luas per jenis) — **3 lulus, 0 gagal**. Total backend **116 lulus, 0 gagal (555 assertions)**; frontend **3/3 lulus**; semua verifikasi lulus.
**Cara verifikasi manual:** unduh XLSX dari halaman Rekap Fenomena, buka di Excel — ada 6 tab; tab Data Mikro tidak berisi nama petugas; tab Narasi berisi narasi per kecamatan.
**Catatan/Keterbatasan:** `phpspreadsheet` dipilih karena murni PHP (tanpa ekstensi PHP tambahan) dan lazim dipakai Laravel; `maatwebsite/excel` tidak dipilih karena menambah lapisan abstraksi yang tidak diperlukan untuk ekspor sekali jalan. hash `MITRA-` masih bisa ditautkan kembali jika `user_id` diketahui — untuk anonimisasi kuat diperlukan salt rahasia (P3-2).

---

## [P2-4] Dukungan Harga Produsen Gabah & NTP — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Rekomendasi P2-4 — Survei Harga Produsen gabah belum didukung (kualitas GKP/GKG dan pembeli tidak tercatat), sehingga harga petani tidak bisa dibandingkan dengan HPP.
**Perubahan:**
- Backend: migrasi + model `ReportHarvestDetail` field `price_quality` & `buyer_type`; validasi store/update di `ReportController`; `ReportService` menyimpan keduanya; `PhenomenonController::producerPrices()` menghitung harga tertimbang volume per kualitas (fallback ke `yield_type` untuk data lama) dan selisih terhadap HPP.
- Database: migrasi baru `2026_11_18_114030_add_price_quality_and_buyer_to_harvest_details.php`.
- Frontend: `PhenomenaPage.tsx` panel "Harga Produsen Gabah — Perbandingan HPP"; tipe `harga_produsen`.
- Konfigurasi: `hpp.gabah_gkp` = 4600 & `hpp.gabah_gkg` = 5300 (default sementara; KONFIRMASI BPS).
**API:** `POST/PUT /api/reports` menerima `harvest_detail.price_quality` (`GKP`,`GKG`,`lainnya`) & `harvest_detail.buyer_type` (`tengkulak`,`penggilingan`,`Bulog`,`lainnya`); `GET /api/phenomena/summary` field baru `data.harga_produsen = {hpp_gabah_gkp,hpp_gabah_gkg,per_kualitas:[...]}`.
**Test:** `tests/Feature/ProducerPriceTest.php` (2 test: harga tertimbang GKP Rp4.900 vs HPP Rp4.600 & GKG Rp6.000 vs Rp5.300; validasi pembeli & penyimpanan) — **2 lulus, 0 gagal**. Total backend **118 lulus, 0 gagal (569 assertions)**; frontend **3/3 lulus**; semua verifikasi lulus.
**Cara verifikasi manual:** buat 2 laporan GKP (Rp4.000/1.000 kg & Rp5.000/9.000 kg) — panel Harga Produsen menampilkan Rp4.900/kg dengan selisih +6,5% terhadap HPP.
**Catatan/Keterbatasan:** NTP penuh (indeks harga yang diterima petani vs dibayar petani) belum dihitung — hanya perbandingan harga gabah terhadap HPP. Nilai HPP wajib dikonfirmasi BPS 3509.

---

## [P2-5] Panel evaluasi akurasi — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 3.13 / ROADMAP Fase 3 — evaluasi akurasi (estimasi internal vs rilis BPS) belum terealisasi.
**Perubahan:**
- Backend: migrasi & model `BpsRelease`; `ReferenceController::bpsReleasesImport()` (CSV, permission `reference-data.manage`, validasi ARAM/ATAP & upsert); `AnalyticsController::accuracy()` membandingkan KSA internal per periode (Q1–Q4, SR1–SR3) dengan rilis BPS; `AnalyticsController` baru.
- Database: migrasi baru `2026_11_18_114513_create_bps_releases_table.php`.
- Frontend: `PhenomenaPage.tsx` tab baru **"Evaluasi Akurasi"** dengan grafik batang sederhana (lebar proporsional terhadap selisih %); `lib/api.ts` — `getAccuracy`, `AccuracyRow`.
- Konfigurasi: tidak ada kunci baru.
**API:** `POST /api/v1/reference/bps-releases/import` (CSV `indikator,komoditas,tahun,periode,nilai,status,sumber`); `GET /api/v1/analytics/accuracy?year=&commodity=&indicator=` (permission `dashboard.view`) → `{data:[{indikator,komoditas,tahun,periode,status,nilai_internal,nilai_bps,selisih_abs,selisih_persen}]}`.
**Test:** `tests/Feature/AccuracyEvaluationTest.php` (2 test: impor + perbandingan internal 900 vs BPS 1000 → selisih 100/-10%, filter komoditas) — **2 lulus, 0 gagal**. Total backend **120 lulus, 0 gagal (582 assertions)**; frontend **3/3 lulus**; semua verifikasi lulus.
**Cara verifikasi manual:** impor CSV rilis BPS, buka tab "Evaluasi Akurasi", pilih tahun — muncul kartu per indikator/periode dengan nilai internal, nilai BPS, dan selisih persen.
**Catatan/Keterbatasan:** Indikator yang didukung: `luas_panen_ha`, `produksi_ton`, `puso_ha`, `produktivitas_ton_ha`. Rilis diambil dari CSV; integrasi WebAPI BPS otomatis menyusul di P3-5.

---

## [P3-1] Metadata Satu Data Indonesia — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 4.1 / rekomendasi P3-1 — belum ada metadata SDI untuk kegiatan statistik sektoral, dan perlu rekomendasi Romantik BPS.
**Perubahan:**
- Backend: `config/sdi.php` (baru) — metadata kegiatan, 13 variabel, dan 8 indikator; `ReferenceController::metadata()` read-only.
- Database: tidak ada.
- Frontend: tidak ada.
- Konfigurasi: `config/sdi.php` (sumber kebenaran metadata, bukan angka metodologi).
- Dokumentasi: `docs/bps/METADATA-SDI.md` (draft lengkap + catatan Romantik BPS & Pembina Data).
**API:** `GET /api/v1/reference/metadata` (permission `reference-data.view`) → `{status:"ok",data:{kegiatan,variabel,indikator}}`.
**Test:** `tests/Feature/SdiMetadataTest.php` (2 test: struktur metadata & kunci wajib, autentikasi) — **2 lulus, 0 gagal**. Total backend **122 lulus, 0 gagal (600 assertions)**; frontend **3/3 lulus**; semua verifikasi lulus.
**Cara verifikasi manual:** GET `/api/v1/reference/metadata` sebagai viewer → dokumen JSON berisi definisi, konsep, satuan, periodisitas, level, dan sumber.
**Catatan/Keterbatasan:** Metadata masih **draft** dan memerlukan rekomendasi melalui **Romantik BPS**; BPS 3509 sebagai Pembina Data perlu menelaah kode klasifikasi & format.

---

## [P3-2] Kerahasiaan data (UU 16/1997 & UU 27/2022 PDP) — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 4.2 / rekomendasi P3-2 — viewer & kanal publik berpotensi menerima identitas petugas, foto, dan koordinat presisi persil.
**Perubahan:**
- Backend: `app/Services/PrivacyService.php` (baru) — `sanitizeReport()` (sembunyikan 13 kolom PII, bulatkan koordinat) & `applyAggregationThreshold()` (sel n < ambang → `≤n`/null + `suppressed`); diterapkan di `ReportController::index()/show()` dan `PhenomenonController::summary()/export()/exportXlsx()` untuk `viewer`.
- Database: tidak ada.
- Frontend: `PhenomenaPage.tsx` helper `num()` menerima nilai tersupresi bertipe string.
- Konfigurasi: `privacy.coord_decimals` = 3 & `privacy.min_cell_count` = 3 (BPS-000, KONFIRMASI).
- Dokumentasi: `docs/bps/KEBIJAKAN-KERAHASIAAN.md` (inventarisasi kolom & aturan diseminasi).
**API:** respons `GET /api/reports`, `GET /api/reports/{id}`, `GET /api/phenomena/summary`, dan ekspor untuk `viewer` kini tersanitasi; baris matriks dengan `total_reports < 3` memiliki `suppressed: true`.
**Test:** `tests/Feature/PrivacyTest.php` (2 test: viewer tanpa `user`/`notes`/`location_name` & koordinat 3 desimal; ambang agregasi `≤1`) — **2 lulus, 0 gagal**. Total backend **124 lulus, 0 gagal (620 assertions)**; frontend **3/3 lulus**; semua verifikasi lulus.
**Cara verifikasi manual:** login sebagai viewer, buka detail laporan — tidak ada nama petugas/telepon; koordinat tampil 3 desimal; buka rekap — kecamatan dengan 1 laporan menampilkan `≤1`.
**Catatan/Keterbatasan:** Kanal publik belum ada di baseline; saat dibangun wajib memakai `PrivacyService` yang sama. Presisi koordinat 3 desimal (~110 m) dan ambang n≥3 masih default sementara.

---

## [P3-3] Versi master wilayah & SLS — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Temuan 3.12 — tabel `sls` hanya memakai `idsls` unik tanpa periode pemutakhiran, sehingga histori laporan hilang setelah SLS berubah (pemekaran/penggabungan).
**Perubahan:**
- Backend: model `Sls` (`period`, `valid_from`, `valid_to`, `activePeriod()`), `SlsCrosswalk` baru, `Report` snapshot fields; `ReportService` mengisi snapshot saat create/update; `DistrictController::locate()` hanya memakai SLS periode aktif; perintah Artisan baru `bps:import-sls {path} {--period=}` (mendukung JSON pola `SlsSeeder` dan GeoJSON FeatureCollection dari `data/poligon sls/` dengan centroid dari geometri).
- Database: migrasi baru `2026_11_18_120844_add_period_to_sls_and_snapshots_to_reports.php` (unique `(idsls, period)` menggantikan unique `idsls`; backfill snapshot laporan) dan `2026_11_18_120845_create_sls_crosswalk_table.php`.
- Frontend: tidak ada (field snapshot ditambahkan, bukan dihapus).
- Konfigurasi: tidak ada.
**API:** `GET /api/regions/locate` kini mengembalikan SLS periode aktif saja; `GET /api/reports` menyertakan `sls_idsls_snapshot` & `sls_period_snapshot`. Perintah: `php artisan bps:import-sls database/data/sls.json --period=2026-S1`.
**Test:** `tests/Feature/SlsVersioningTest.php` (5 test: idsls unik per periode, snapshot saat create, reverse-geocoding periode aktif, impor perintah, crosswalk) — **5 lulus, 0 gagal**. Total backend **129 lulus, 0 gagal (631 assertions)**; frontend **3/3 lulus**; semua verifikasi lulus.
**Cara verifikasi manual:** jalankan `php artisan bps:import-sls <path> --period=2026-S2`, lalu buat laporan dengan SLS tersebut — laporan menyimpan `sls_idsls_snapshot` & `sls_period_snapshot`; `/api/regions/locate` hanya mengembalikan SLS periode aktif.
**Catatan/Keterbatasan:** Migrasi `down()` memulihkan unique lama tetapi tidak memulihkan nilai snapshot yang di-backfill. Centroid GeoJSON dihitung rata-rata titik (pendekatan), bukan centroid geometri PostGIS sejati.

---

## [P3-4] Manajemen mitra — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Rekomendasi P3-4 — belum ada rekap beban kerja mitra statistik (laporan/bulan, penolakan, median waktu verifikasi) sebagai bahan evaluasi.
**Perubahan:**
- Backend: migrasi `users.mitra_code` (nullable, unik); `User` fillable; `UserController` store/update menerima & memvalidasi `mitra_code`; `UserSeeder` mengisi `MITRA-3509-001`; `AnalyticsController::mitraWorkload()` menghitung laporan per bulan, tingkat penolakan, dan median `Submitted → Diverifikasi` dari `report_status_histories` — **tanpa nama/email**.
- Database: migrasi baru `2026_11_18_121942_add_mitra_code_to_users_table.php`.
- Frontend: tidak ada.
- Konfigurasi: tidak ada.
**API:** `GET /api/v1/analytics/mitra-workload` (permission `reports.verify`: superadmin/admin/operator/statistisi) → `{data:[{mitra_code,total_laporan,laporan_per_bulan,ditolak,tingkat_penolakan_pct,median_verifikasi_jam}]}`.
**Test:** `tests/Feature/MitraWorkloadTest.php` (2 test: rekap tanpa PII & RBAC petugas/viewer ditolak) — **2 lulus, 0 gagal**. Total backend **131 lulus, 0 gagal (641 assertions)**; frontend **3/3 lulus**; semua verifikasi lulus.
**Cara verifikasi manual:** sebagai admin GET `/api/v1/analytics/mitra-workload` — setiap entri hanya berisi `mitra_code`, bukan nama/email.
**Catatan/Keterbatasan:** Tidak ada sinkronisasi data pribadi dengan sistem luar (SOBAT) — hanya kode mitra. `mitra_code` untuk mitra lama yang belum diisi otomatis memakai hash user_id berprefiks `MITRA-`.

---

## [P3-5] Integrasi WebAPI BPS (bukan scraping) — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Rekomendasi P3-4/4.5 — dokumen masih menyebut *scraper BPS*; integrasi rilis resmi perlu memakai WebAPI BPS, bukan scraping HTML.
**Perubahan:**
- Backend: `app/Services/BpsWebApiClient.php` (baru) — klien HTTP dengan `BPS_WEBAPI_KEY` & `BPS_WEBAPI_BASE_URL`, parser `data`/`data.content`/`data.list`; `app/Jobs/FetchBpsReleases.php` (baru) — upsert ke `bps_releases`, berhenti dengan `Log::info` bila kunci kosong; scheduler bulanan di `routes/console.php`.
- Database: tidak ada (memakai tabel `bps_releases` dari P2-5).
- Frontend: tidak ada.
- Konfigurasi: `.env.example` — `BPS_WEBAPI_BASE_URL` & `BPS_WEBAPI_KEY=` (tanpa nilai rahasia); `config/bps.php` `webapi.*`.
- Dokumentasi: `docs/PRD.md` & `docs/ROADMAP.md` — istilah "scraper BPS" diganti "integrasi WebAPI BPS".
**API:** tidak ada endpoint baru (penarikan via queue job). Job: `php artisan queue:work` + scheduler `schedule:run`; penarikan manual via `FetchBpsReleases::dispatch($year)`.
**Test:** `tests/Feature/BpsWebApiIntegrationTest.php` (3 test memakai `Http::fake()` — tanpa panggilan API sungguhan: tanpa kunci tidak ada request, dengan kunci upsert rilis, respons 403 diabaikan) — **3 lulus, 0 gagal**. Total backend **134 lulus, 0 gagal (647 assertions)**; lint & analyse lulus.
**Cara verifikasi manual:** tanpa `BPS_WEBAPI_KEY`, jalankan job → log "kunci belum dikonfigurasi"; isi kunci di `.env` lalu `php artisan queue:work` → tabel `bps_releases` terisi.
**Catatan/Keterbatasan:** Path endpoint WebAPI (`/statistic`) dan struktur respons perlu disesuaikan dengan kontrak WebAPI yang dipakai BPS 3509; faktor `retry/backoff` memakai bawaan queue Laravel.

---

## [UX-1] Fase tanaman mengikuti komoditas pada laporan Hama & Penyakit — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Dropdown "Fase tanaman" pada laporan hama memakai daftar tetap
`vegetatif/generatif/panen` untuk semua komoditas, padahal stadia pengamatan OPT padi, jagung, kedelai,
dan cabai berbeda. Blok "Konteks Statistik BPS (Opsional)" juga tidak relevan untuk laporan hama.
**Perubahan:**
- Backend: model `CropPhase`; `ReferenceController::cropPhases()` (fallback ke `lainnya` + `meta.fallback`);
  `ReportController::cropPhaseRules()` memvalidasi `pest_detail.crop_phase` terhadap `crop_phases` sesuai
  `pest_detail.crop_type` (saat update tanpa `crop_type` memakai nilai tersimpan); nilai lama
  `vegetatif|generatif|panen` tetap diterima.
- Database: migrasi `2026_11_18_203000_create_crop_phases_table.php` sekaligus mengisi data awal lewat
  `CropPhaseSeeder` (25 baris: padi 7, jagung 5, kedelai 5, cabai 5, lainnya 3). `DatabaseSeeder` juga
  memanggil `CropPhaseSeeder` (idempoten, `updateOrCreate`).
- Frontend: `lib/cropPhases.ts` (`CROP_PHASE_FALLBACK` untuk offline, `formatCropPhaseLabel`,
  `formatLegacyPhaseLabel`); `ReportForm.tsx` — fase mengikuti komoditas, reset saat komoditas berganti,
  nilai lama tampil sebagai "(data lama)"; blok Konteks Statistik BPS disembunyikan untuk laporan hama dan
  `commodity` diturunkan dari `crop_type`; `ReportDetailPage.tsx` menampilkan label fase.
- Konfigurasi: tidak ada.
**API:** `GET /api/v1/reference/crop-phases?commodity=padi` (permission `reference-data.view`).
**Test:** `tests/Feature/CropPhaseTest.php` (6 test) dan `src/__tests__/crop-phases.test.ts` (5 test) — lulus.
**Cara verifikasi manual:** `/reports/new` → Hama & Penyakit → ganti Komoditas Padi ↔ Jagung → daftar fase
berganti dan fase yang tidak cocok ter-reset; detail laporan menampilkan label fase.
**Catatan/Keterbatasan:** Daftar fase adalah **default sementara** - perlu dikonfirmasi ke POPT / Dinas
Pertanian Jember. Isi `CROP_PHASE_FALLBACK` harus diselaraskan manual bila `CropPhaseSeeder` diubah.

---

## [UI-7] Hapus Takaran/Satuan takaran/Cara aplikasi dari form Pupuk - 2026-11-19

**Status:** DONE
**Masalah yang diselesaikan:** Form laporan Pupuk (`/reports/new`, edit) masih mewajibkan dan mengirim isian **Takaran** (`fertilizer_detail.dosage_amount`), **Satuan takaran** (`dosage_unit`), dan **Cara aplikasi** (`application_method`) yang tidak lagi diperlukan, berisiko mengisi nilai palsu pada laporan baru.
**Perubahan:**
- Backend: `ReportController` (store/update) menerima `fertilizer_detail.dosage_amount`, `dosage_unit`, dan `application_method` sebagai opsional/nullable (`sometimes`) namun **tetap mempertahankan daftar `in:`** pada field yang memilikinya (legacy/offline/draf lama tetap tervalidasi; nilai di luar `in:` tetap 422); `fertilizer_type` tetap wajib saat submit pupuk. `ReportService::createDomainDetails()` tidak lagi memberi fallback palsu `0`/`'kg/ha'` (menyimpan `null` bila tidak ada), dan `updateReport()` mempertahankan nilai lama bila key takaran/satuan/cara aplikasi tidak dikirim dalam `fertilizer_detail` (menggunakan `array_key_exists` sehingga `null` eksplisit tetap dapat mengosongkan) serta hanya mengganti detail domain tambahan bila payload memuat key detail tipe laporan tersebut. `PhenomenonController::detailSummary()` memakai `fertilizerDetailSummary()` agar ringkasan pupuk tidak menghasilkan "0 kg/ha"/spasi ganda.
- Database: migrasi baru `2026_11_19_000001_make_fertilizer_dosage_nullable.php` menjadikan `report_fertilizer_details.dosage_amount` dan `dosage_unit` nullable (kolom dipertahankan, data lama tidak diubah; `application_method` sudah nullable). `down()` mengisi `null` menjadi `0`/`'kg/ha'` lalu mengembalikan NOT NULL.
- Frontend: `ReportForm.tsx` menghapus state/JSX/validasi/payload untuk takaran, satuan takaran, dan cara aplikasi pada laporan Pupuk (form baru/edit hanya mengirim `fertilizer_type`, `availability_status`, dan `related_opt_id` bila ada, tanpa key takaran). `ReportDetailPage.tsx` menampilkan "Takaran" dan "Cara aplikasi" hanya bila datanya valid/terisi. `apps/web/src/lib/types.ts` menjadikan `dosage_amount`, `dosage_unit`, dan `application_method` opsional/nullable pada `FertilizerDetail`.
- Konfigurasi: tidak ada.
**API:** Perubahan kontrak `fertilizer_detail`: `dosage_amount`, `dosage_unit`, `application_method` tidak lagi wajib saat submit dan boleh `null`/tidak dikirim pada laporan baru (disimpan `null`). Nilai di luar daftar `in:` yang ada tetap ditolak 422. Saat update, bila `fertilizer_detail` dikirim tanpa key-key tersebut, nilai lama dipertahankan; bila dikirim sebagai `null` eksplisit, nilai dikosongkan. Kolom DB dipertahankan untuk kompatibilitas data/laporan lama.
**Test:** `tests/Feature/RemainingDomainsTest.php` diperbarui/ditambah (submit pupuk tanpa takaran → 201 & `dosage_amount`/`dosage_unit` `null`, edit laporan pupuk lama tanpa key takaran mempertahankan nilai lama, `null` eksplisit mengosongkan, klien lama dengan `dosage_unit` di luar `in:` tetap 422, asersi draf parsial disesuaikan). Verifikasi: `php artisan migrate --force` OK; `php artisan test --filter="RemainingDomainsTest|FertilizerReportTest|ReportLifecycleTest|PhenomenonTest"` **35 lulus, 218 assertion** (termasuk Phenomenon/PDRB); `vendor/bin/pint --test` lulus; `vendor/bin/phpstan analyse --no-progress` 0 error. Frontend: `npm run sync-types` berhasil, `npx tsc --noEmit` 0, `npm run lint` 0, `npx vitest run` **9/9 lulus**, `npm run build` OK.
**Cara verifikasi manual:** `cd apps/api && php artisan migrate --force`; `cd apps/web && npm run build`; buka `http://jagapadi.test/reports/new` sebagai petugas (Ctrl+F5), pilih jenis laporan Pupuk — form hanya menampilkan **Jenis pupuk \*** dan **Ketersediaan**. Kirim laporan baru dan pastikan tersimpan tanpa "0 kg/ha"/baris kosong. Buka laporan Pupuk lama: Takaran/Cara aplikasi tetap tampil bila datanya ada. Edit laporan Pupuk lama tanpa mengubah field takaran (yang kini tidak ada di form) lalu simpan — nilai takaran lama tetap utuh. Cek rekap/ekspor fenomena agar tidak ada "0 kg/ha"/spasi ganda.
**Catatan/Keterbatasan:** Perubahan kontrak API dicatat di atas (field takaran/satuan/cara aplikasi kini opsional/nullable). `npm run sync-types` berhasil dijalankan sehingga `packages/shared` diperbarui; tidak ada pengeditan manual berkas hasil generate. Draf offline lama yang masih menyimpan takaran tetap diterima backend (tanpa migrasi IndexedDB). Perubahan OPT yang belum di-commit di worktree tidak disentuh. `FertilizerReportTest` tidak ditemukan di codebase; cakupan wajib dipenuhi di `RemainingDomainsTest`. Uji manual interaktif di browser `jagapadi.test` belum dapat dijalankan otomatis dari lingkungan ini — langkah verifikasi manual tercantum di atas.

---
