# Laporan Akhir Implementasi Rekomendasi BPS 3509

**Proyek:** `new-jagapadi-3509` (JAGAPADI v3)
**Sumber rekomendasi:** `docs/ANALISIS-BPS-3509-2026-11-18.md`
**Tanggal:** 2026-11-18
**Status akhir:** **20/20 tugas DONE + 9/9 perbaikan pasca-review DONE, 0 BLOCKED**

> Panduan terpadu (arsitektur, konfigurasi, skema, API, alur kerja, operator):
> `docs/bps/DOKUMENTASI-IMPLEMENTASI.md`.

---

## 1. Status Seluruh Tugas

| ID | Tugas | Status | File utama | Commit |
|---|---|---|---|---|
| BPS-000 | Baseline & kerangka dokumentasi | DONE | `config/bps.php`, `docs/bps/*` | `388ca2d` |
| P0-1 | Impor KSA resmi & penandaan simulasi | DONE | `ReferenceController`, `KsaMonthly`, migrasi KSA metadata | `a9f9247` |
| P0-2 | Sinkronkan filter periode & komoditas | DONE | `App\Support\PhenomenonFilter` | `4965846` |
| P0-3 | Default hanya Diverifikasi | DONE | `PhenomenonFilter::dataStatus()`, `PhenomenaPage` | `b1cc10e` |
| P0-4 | Rata-rata tertimbang | DONE | `PhenomenonController::weightedHarvestMetrics()` | `c7284ee` |
| P0-5 | Hak akses ekspor & ringkasan | DONE | `routes/api.php`, `RolePermissionSeeder` | `d6e707a` |
| P0-6 | Label indikatif KSA kecamatan | DONE | `config/bps.php`, `PhenomenaPage` | `0709fd5` |
| P1-1 | Panen versi Ubinan GKP/GKG | DONE | `ReportService::productivityKuHaGkg()` | `4ca0326` |
| P1-2 | Kode fase & segmen KSA baku | DONE | `KsaPhase`, `segmentMismatch()` | `c23e1df` |
| P1-3 | Validasi silang dua arah & LBS | DONE | `KsaCrossCheckService`, `ReferenceController::lbsImport` | `48c3a94` |
| P1-4 | Deduplikasi luas | DONE | `App\Support\AreaDeduplicator` | `525a103` |
| P1-5 | Satu sumber kebenaran komoditas | DONE | `Commodity`, `CommoditySeeder` | `0de1860` |
| P1-6 | Pemeriksaan kewajaran otomatis | DONE | `PlausibilityCheckService`, `quality_flags` | `970ccc6` |
| P2-1 | Template fenomena PDRB | DONE | `PdrbPhenomenonService` | `10a5dec` |
| P2-2 | Narasi komparatif | DONE | `PhenomenonNarrativeService` | `a718c60` |
| P2-3 | Ekspor XLSX multi-sheet | DONE | `PhenomenonXlsxExportService`, `phpspreadsheet` | `2bd5162` |
| P2-4 | Harga produsen gabah & HPP | DONE | `producerPrices()`, `price_quality` | `7181b5d` |
| P2-5 | Evaluasi akurasi | DONE | `AnalyticsController`, `BpsRelease` | `928b4f9` |
| P3-1 | Metadata SDI | DONE | `config/sdi.php`, `METADATA-SDI.md` | `4be3464` |
| P3-2 | Kerahasiaan data | DONE | `PrivacyService`, `KEBIJAKAN-KERAHASIAAN.md` | `45cedd2` |
| P3-3 | Versi master SLS | DONE | `Sls::period`, `bps:import-sls` | `c7554ad` |
| P3-4 | Manajemen mitra | DONE | `mitra_code`, `mitraWorkload()` | `89d56ea` |
| P3-5 | Integrasi WebAPI BPS | DONE | `BpsWebApiClient`, `FetchBpsReleases` | `f2e479a` |

### Perbaikan Pasca-Review (`REVIEW-IMPLEMENTASI-2026-11-18.md`)

| ID | Temuan | Status | Commit |
|---|---|---|---|
| FIX-1 | 3.1 — route `sls-geo` & working tree | DONE | `f3f0c3b` |
| FIX-2 | 3.2 — filter `commodity` laporan non-panen | DONE | `ccc110d` |
| FIX-3 | 3.3 — produktivitas Ubinan & kewajaran GKG | DONE | `d5b00fc` |
| FIX-4 | 3.4 — supresi privasi `<N` | DONE | `daec20d` |
| FIX-5 | 3.5 — dedup & catatan LBS pada cross-check | DONE | `ffe6e0c` |
| FIX-6 | 3.6 — prefiks segmen 7 digit | DONE | `77664c0` |
| FIX-7 | 3.7 — narasi komparatif di matriks/CSV/XLSX | DONE | `40371cd` |
| FIX-8 | 3.8 — dedup & filter petugas di PDRB | DONE | `63873b2` |
| FIX-9 | 3.9 — query N+1 | DONE | `f7ecd73` |

**Konfirmasi:** seluruh **9 temuan** di `docs/bps/REVIEW-IMPLEMENTASI-2026-11-18.md` dinyatakan
**ditutup** (DONE), dengan test otomatis dan dokumentasi di `CHANGELOG-BPS.md`.

---

## 2. Pemetaan Temuan Analisis → Tugas

| Temuan | Judul temuan | Tugas penyelesai |
|---|---|---|
| 3.1 | Data KSA dummy disajikan seperti data resmi | P0-1 (impor + metadata + banner merah) |
| 3.2 | Estimasi KSA tingkat kecamatan tanpa label | P0-6 (`ksa_level_note`) |
| 3.3 | Logika anomali KSA terlalu kasar (satu arah) | P1-3 (under/over-reporting + deviasi) |
| 3.4 | Filter periode & komoditas KSA vs laporan tidak sinkron | P0-2 (`PhenomenonFilter`) |
| 3.5 | Laporan `Submitted` ikut dihitung | P0-3 (default `Diverifikasi`) |
| 3.6 | Produktivitas tidak mengikuti Ubinan & rata-rata sederhana | P0-4 (tertimbang), P1-1 (ku/ha GKG), P1-6 (kewajaran) |
| 3.7 | Potensi hitung ganda luas | P1-4 (`AreaDeduplicator`) |
| 3.8 | Kode fase & segmen KSA belum baku | P1-2 (tabel fase, regex, prefix) |
| 3.9 | Kolom komoditas ganda | P1-5 (`commodities` + konsistensi) |
| 3.10 | Ekspor CSV belum siap dipakai BPS | P2-3 (XLSX 6 sheet + metadata CSV) |
| 3.11 | Hak akses ekspor & ringkasan | P0-5 (permission + `exports.microdata`) |
| 3.12 | Master SLS tanpa versi | P3-3 (periode, snapshot, crosswalk) |
| 3.13 | Fitur PRD belum terealisasi | P2-1 (PDRB), P2-2 (narasi), P2-5 (akurasi), P2-3 (XLSX) |

---

## 3. Hasil Verifikasi Akhir

| Perintah | Hasil |
|---|---|
| `cd apps/api && composer lint` | **lulus** (Pint) |
| `cd apps/api && composer analyse` | **0 error** (57 file, PHPStan) |
| `cd apps/api && composer test` | **146 lulus, 0 gagal (721 assertions)** |
| `npm run sync-types` | **lulus** (OpenAPI → TypeScript) |
| `npm run typecheck` | **0 error** |
| `npm run lint` | **0 error/warning** |
| `npm run test` | **3/3 lulus** |
| `npm run build` | **lulus** (PWA generated) |

Baseline sebelum implementasi: 63 backend / 3 frontend test lulus. Tidak ada test yang
sebelumnya lulus menjadi gagal. (`HealthCheckTest` sempat gagal karena Redis tidak
berjalan; setelah Redis lokal dijalankan baseline hijau dan tetap hijau sampai akhir.)

---

## 4. Daftar Endpoint API Baru / Berubah

### Baru
| Endpoint | Permission | Fungsi |
|---|---|---|
| `POST /api/v1/reference/ksa/import` | `reference-data.manage` | Impor KSA CSV + validasi per baris |
| `GET /api/v1/reference/ksa` | `reference-data.view` | Daftar KSA filter tahun/bulan/komoditas/kecamatan |
| `GET /api/v1/reference/ksa-phases` | `reference-data.view` | Fase KSA per komoditas |
| `GET /api/v1/reference/commodities` | `reference-data.view` | Tabel komoditas |
| `GET /api/v1/reference/metadata` | `reference-data.view` | Metadata SDI |
| `POST /api/v1/reference/lbs/import` | `reference-data.manage` | Impor Luas Baku Sawah |
| `POST /api/v1/reference/bps-releases/import` | `reference-data.manage` | Impor rilis ARAM/ATAP |
| `GET /api/phenomena/export-microdata` | `exports.microdata` | Ekspor data mikro eksplisit |
| `GET /api/phenomena/export-xlsx` | `exports.generate` | Ekspor XLSX 6 sheet |
| `GET /api/v1/phenomena/pdrb` | `dashboard.view` | Template PDRB Lapangan Usaha A |
| `GET /api/v1/analytics/accuracy` | `dashboard.view` | Evaluasi akurasi internal vs BPS |
| `GET /api/v1/analytics/mitra-workload` | `reports.verify` | Beban kerja mitra (anonim) |

### Berubah (kompatibel — field ditambahkan)
- `GET /api/phenomena/summary` — `ksa_meta`, `data_status`, `ksa_level_note`, `ksa_crosscheck`,
  `ksa_crosscheck_notes`, `raw_sum_ha`, `dedup_ha`, `harga_produsen`, `avg_productivity_ku_ha_gkg`,
  `matrix[].raw_sum_ha/dedup_ha`; filter & status default berubah (P0-2/P0-3); narasi komparatif (P2-2);
  ambang agregasi untuk viewer (P3-2).
- `GET /api/phenomena/export` — middleware `exports.generate`, metadata CSV (`?with_metadata=0`),
  3 kolom luas per jenis; agregat untuk viewer.
- `GET /api/reports`, `GET /api/reports/{id}` — `quality_flags`, `is_segment_mismatch`,
  snapshot SLS, sanitasi PII untuk viewer; filter `?has_quality_flags=1`.
- `POST/PUT /api/reports` — field baru Ubinan, `price_quality`, `buyer_type`, validasi referensi,
  `ksa_segment_code` regex, auto-fill komoditas.
- `GET /api/regions/locate` — hanya SLS periode aktif.

---

## 5. Migrasi Baru & Langkah Deploy

Urutan migrasi (dijalankan otomatis oleh `php artisan migrate`):

1. `2026_11_18_094437_add_import_metadata_to_ksa_monthly_table.php`
2. `2026_11_18_101212_add_ubinan_fields_to_report_harvest_details_table.php`
3. `2026_11_18_102149_create_ksa_phases_table.php`
4. `2026_11_18_102150_add_is_segment_mismatch_to_reports_table.php`
5. `2026_11_18_103158_add_lbs_fields_to_districts_table.php`
6. `2026_11_18_105345_create_commodities_table.php`
7. `2026_11_18_105347_normalize_commodities_in_report_harvest_details.php`
8. `2026_11_18_110232_add_quality_flags_to_reports_table.php`
9. `2026_11_18_114030_add_price_quality_and_buyer_to_harvest_details.php`
10. `2026_11_18_114513_create_bps_releases_table.php`
11. `2026_11_18_120844_add_period_to_sls_and_snapshots_to_reports.php`
12. `2026_11_18_120845_create_sls_crosswalk_table.php`
13. `2026_11_18_121942_add_mitra_code_to_users_table.php`

**Langkah deploy:**

```bash
cd apps/api
composer install                       # termasuk phpoffice/phpspreadsheet ^1.29
php artisan migrate --force
php artisan db:seed --class=RolePermissionSeeder --force
php artisan db:seed --class=UserSeeder --force          # mitra_code petugas
php artisan db:seed --class=KsaPhaseSeeder --force
php artisan db:seed --class=CropPhaseSeeder --force         # opsional: migrasi crop_phases sudah mengisi data awal
php artisan db:seed --class=CommoditySeeder --force
# atau: php artisan db:seed (memanggil semuanya)
cd ../..
npm run sync-types && npm run build
```

> `KsaMonthlySeeder` tetap mengisi data **simulasi**; jangan dipakai sebagai angka resmi.
> Jangan menjalankan `migrate:fresh` pada database pengembangan.

---

## 6. Item BLOCKED & Menunggu Konfirmasi BPS 3509

**BLOCKED:** tidak ada (semua tugas DONE).

**Menunggu konfirmasi metodologi** (default sementara — lihat `KONFIRMASI-METODOLOGI.md`):

- Faktor konversi GKP→GKG `0,83` dan ukuran plot ubinan `6,25 m²`.
- Kode numerik fase KSA & daftar fase jagung.
- Format ID segmen (`^\d{9}(-[A-C][1-3])?$`) & kebijakan prefiks (`warning` vs `reject`).
- Ambang cross-check, deduplikasi, kewajaran produktivitas/harga/luas.
- HPP gabah GKP/GKG (4.600 / 5.300), kode KBLI komoditas (`bps_kbli` kosong).
- Satuan `sls.luas` (faktor konversi sementara 100 ke hektar).
- Sumber/versi LBS ATR/BPN, format rilis ARAM/ATAP, kontrak endpoint WebAPI BPS.
- Presisi koordinat (3 desimal) & ambang agregasi (n ≥ 3).
- **Rekomendasi kegiatan statistik melalui Romantik BPS** (metadata SDI masih draft;
  BPS 3509 sebagai Pembina Data).
- Dukungan XLSX untuk impor KSA (baru CSV), NTP penuh, serta *union* poligon untuk dedup.

---

## 7. Panduan Singkat Operator / Statistisi

### Impor KSA
1. Unduh template `docs/bps/templates/ksa-import-template.csv`.
2. Isi kolom: `kode_kecamatan,tahun,bulan,komoditas,luas_panen_ha,luas_puso_ha,
   luas_bera_ha,luas_tanam_ha,produksi_ton,status_rilis,tanggal_rilis,versi`.
3. `POST /api/v1/reference/ksa/import` (admin/operator/statistisi) dengan field `file`.
4. Periksa ringkasan `{inserted, updated, rejected}`; baris ditolak memiliki `{baris, alasan}`.

### Impor LBS
`POST /api/v1/reference/lbs/import` — CSV `kode_kecamatan,luas_baku_ha,sumber,tahun`.
Bila kosong, aturan berbasis LBS dilewati dengan catatan di `ksa_crosscheck_notes`.

### Impor rilis BPS
`POST /api/v1/reference/bps-releases/import` — CSV
`indikator,komoditas,tahun,periode,nilai,status,sumber` (status `ARAM`/`ATAP`, periode `Q1`–`Q4`).
Alternatif otomatis: isi `BPS_WEBAPI_KEY` di `.env`, jalankan queue worker + scheduler.

### Impor SLS
```bash
php artisan bps:import-sls database/data/sls.json --period=2026-S1
php artisan bps:import-sls "data/poligon sls" --period=2026-S1
```
Periode aktif ditentukan dari `valid_from`/`valid_to`; reverse-geocoding hanya memakai
periode aktif. Laporan menyimpan snapshot `idsls` & `period`.

### Pemeriksaan harian
- Buka **Rekap Fenomena** → tab *Fenomena PDRB* / *Evaluasi Akurasi*.
- Perhatikan banner **DATA KSA SIMULASI**, badge **Status data**, badge **⚠ Mutu** pada antrean,
  dan tabel anomali KSA sebelum rekonsiliasi angka.

---

## 8. Catatan Lingkungan

Selama pengerjaan terdapat perubahan berkas di luar cakupan tugas ini yang muncul secara
konkuren di working tree (mis. geometri batas SLS/PostGIS, `BusinessScenarioSeeder.php`,
dan beberapa dokumen analisis tambahan). Perubahan tersebut **tidak dimasukkan** ke dalam
commit rekomendasi BPS ini. Seluruh commit di atas hanya memuat file yang disentuh oleh
tugas P0-1 … P3-5.

---

## 9. Tahap 3 — Rekomendasi BPS Jember (J-1…J-10)

**Sumber:** `docs/prompts/PROMPT-REKOMENDASI-BPS-JEMBER-TAHAP-3.md`
**Status:** **10/10 DONE, 0 BLOCKED**

### 9.1 Tabel Status & Commit

| ID | Tugas | Status | Commit | File utama |
|---|---|---|---|---|
| J-1 | Laporan diarsipkan tetap terhitung | DONE | `8717138` | `Report`, `PhenomenonFilter`, `KsaCrossCheckService`, `PdrbPhenomenonService` |
| J-2 | Tanggal kejadian sebagai periode referensi | DONE | `6742918` | `Report::referenceDateSql()`, `applyReferencePeriod()`, `ReportForm` |
| J-3 | Penutupan periode & snapshot | DONE | `993f421` | `PeriodClosure`, `PeriodController`, `PhenomenaPage` |
| J-4 | Larang verifikasi laporan sendiri | DONE | `1eb7105` | `ReportService::assertNotSelfVerification()` |
| J-5 | UI impor referensi & riwayat | DONE | `ebd6915` | `ReferenceImportPage`, `ReferenceImportHistory` |
| J-6 | Struktur PDRB A.1.a–A.3 | DONE | `3c5f6d6` | `config/bps.php`, `PdrbPhenomenonService`, `CommoditySeeder` |
| J-7 | Monitoring lapangan | DONE | `05e0405` | `AnalyticsController::monitoring()` |
| J-8 | Produksi, harga, kekuatan bukti PDRB | DONE | `8d30925` | `ProducerPriceService`, `PdrbPhenomenonService` |
| J-9 | Musim tanam & crosswalk Kemendagri | DONE | `def7551` | `PhenomenonFilter`, `BpsImportKemendagriCodes` |
| J-10 | Index komposit & query rentang tanggal | DONE | `5111d6f`, `48689a2` | `add_aggregate_indexes`, `ReportController::applyPeriodFilters()` |

### 9.2 Endpoint Baru / Berubah

| Endpoint | Fungsi |
|---|---|
| `GET /api/v1/periods` | Daftar penutupan periode |
| `POST /api/v1/periods/close` | Tutup periode + simpan snapshot & hash |
| `POST /api/v1/periods/{closure}/reopen` | Buka kembali (note ≥ 10 karakter) |
| `GET /api/v1/reference/imports` | Riwayat impor referensi |
| `GET /api/v1/analytics/monitoring` | Monitoring 31 kecamatan & ringkasan |
| `GET /api/v1/phenomena/pdrb` | Field baru: A.1.a–A.3, produksi, harga, bukti, narasi |
| `POST/PUT /api/reports` | Menerima `event_date` |
| `POST /api/v1/reference/{ksa,lbs,bps-releases}/import` | `?force=1` untuk timpa duplikat hash |

### 9.3 Migrasi Baru & Deploy

```bash
cd apps/api
php artisan migrate --force
php artisan db:seed --class=RolePermissionSeeder --force   # permission periods.close
php artisan db:seed --class=CommoditySeeder --force        # 20 komoditas + subkategori PDRB
php artisan bps:import-kemendagri-codes <csv>              # opsional, crosswalk wilayah
php artisan queue:work                                     # untuk WebAPI BPS & job terkait
```

Urutan migrasi tahap 3:
`add_event_date_to_reports_table` → `create_period_closures_table` → `create_reference_imports_table`
→ `add_pdrb_subkategori_to_commodities_table` → `add_kemendagri_codes_to_wilayah_tables`
→ `add_aggregate_indexes`.

### 9.4 Hasil Verifikasi Akhir

| Perintah | Hasil |
|---|---|
| `composer lint` | lulus |
| `composer analyse` | 0 error (67 file) |
| `composer test` | **177 lulus, 0 gagal (921 assertions)** (baseline 146 test) |
| `npm run sync-types` | lulus |
| `npm run typecheck` | 0 error |
| `npm run lint` | 0 warning |
| `npm run test` | **9/9 lulus** (baseline 3 test) |
| `npm run build` | lulus |

### 9.5 Menunggu Konfirmasi BPS 3509 (Baru di Tahap 3)

- `bps.period.max_event_lag_days` (45), `bps.quality.allow_self_verification` (false).
- `bps.pdrb.subkategori` & `bps.calendar.musim_tanam` (MT I Okt–Mar).
- `bps.pdrb.evidence_thresholds` (kuat/sedang), `bps.monitoring.backlog_days` (7).
- Daftar komoditas baru (kopi, kakao, karet, kelapa, cabai rawit/besar, bawang merah, jeruk, buah naga, pisang)
  dan `bps_kbli` masih kosong.
- Format kode Kemendagri (`35.09.xx`) untuk crosswalk wilayah.
