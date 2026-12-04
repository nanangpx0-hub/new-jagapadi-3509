# Dokumentasi Implementasi Rekomendasi BPS 3509 — JAGAPADI v3

> **Dokumen pintu masuk** untuk seluruh perubahan hasil rekomendasi
> `docs/ANALISIS-BPS-3509-2026-11-18.md`.
> Rincian kronologis: `CHANGELOG-BPS.md` · Status: `PROGRES.md` ·
> Ringkasan akhir: `LAPORAN-AKHIR-IMPLEMENTASI.md`.

**Tanggal:** 2026-11-18 · **Status:** 20/20 tugas DONE, 0 BLOCKED.

---

## Daftar Isi

1. [Tujuan & Prinsip](#1-tujuan--prinsip)
2. [Peta Komponen Baru](#2-peta-komponen-baru)
3. [Konfigurasi Metodologi](#3-konfigurasi-metodologi)
4. [Perubahan Skema Database](#4-perubahan-skema-database)
5. [Referensi API](#5-referensi-api)
6. [Alur Kerja End-to-End](#6-alur-kerja-end-to-end)
7. [Matriks Hak Akses (Tambahan)](#7-matriks-hak-akses-tambahan)
8. [Panduan Operasional per Peran](#8-panduan-operasional-per-peran)
9. [Pemeriksaan Mutu & Anomali](#9-pemeriksaan-mutu--anomali)
10. [Troubleshooting](#10-troubleshooting)
11. [Glosarium](#11-glosarium)

---

## 1. Tujuan & Prinsip

Sebelum perbaikan, angka JAGAPADI **belum layak** dipakai sebagai bahan konfirmasi KSA,
Ubinan, atau penjelasan PDRB. Implementasi ini menetapkan prinsip berikut:

| Prinsip | Penjelasan | Tugas |
|---|---|---|
| **Tidak ada angka simulasi tanpa label** | Data KSA dari seeder diberi banner merah "DATA KSA SIMULASI — bukan angka BPS" | P0-1 |
| **Satu filter untuk semua populasi** | Laporan & KSA memakai `PhenomenonFilter` yang sama (tahun berjalan + `padi`, hanya `Diverifikasi`) | P0-2, P0-3 |
| **Rata-rata tertimbang** | Produktivitas ditimbang luas, harga ditimbang volume, kabupaten dihitung dari mikro | P0-4 |
| **Metodologi BPS sebagai konfigurasi** | Semua angka metodologi ada di `config/bps.php`, bukan hard-code | BPS-000 |
| **Anonimisasi secara default** | Viewer hanya agregat; koordinat dibulatkan; ambang n ≥ 3 | P0-5, P3-2 |
| **Deterministik, tanpa LLM** | Narasi komparatif dibuat rule-based | P2-2 |
| **WebAPI, bukan scraping** | Rilis BPS ditarik lewat `BpsWebApiClient` + queue job | P3-5 |

---

## 2. Peta Komponen Baru

### Backend (`apps/api/app`)

| Komponen | Jenis | Fungsi |
|---|---|---|
| `Support/PhenomenonFilter.php` | DTO | Filter periode/komoditas/status tunggal + validasi 422 |
| `Support/AreaDeduplicator.php` | Support | Max per `(sls/desa, tipe, komoditas, bulan)` |
| `Services/KsaCrossCheckService.php` | Service | Anomali `under_reporting`, `over_reporting`, `harvest_deviation` |
| `Services/PlausibilityCheckService.php` | Service | Flag kewajaran produktivitas/harga/luas |
| `Services/PhenomenonNarrativeService.php` | Service | Narasi q-to-q/y-on-y + anomali + dedup |
| `Services/PdrbPhenomenonService.php` | Service | 3 subkategori PDRB Lapangan Usaha A |
| `Services/PhenomenonXlsxExportService.php` | Service | Ekspor 6 sheet (phpspreadsheet) |
| `Services/PrivacyService.php` | Service | Sanitasi PII + ambang agregasi |
| `Services/BpsWebApiClient.php` | Service | Klien WebAPI BPS (Http facade) |
| `Jobs/FetchBpsReleases.php` | Job | Upsert `bps_releases`, stop aman bila tanpa kunci |
| `Console/Commands/BpsImportSls.php` | Command | Impor SLS JSON/GeoJSON per periode |
| `Http/Controllers/Api/ReferenceController.php` | Controller | KSA, LBS, rilis BPS, fase, komoditas, metadata |
| `Http/Controllers/Api/AnalyticsController.php` | Controller | Akurasi & beban mitra |
| `Models/{KsaMonthly,KsaPhase,Commodity,BpsRelease,SlsCrosswalk}.php` | Model | Entitas referensi baru |

### Frontend (`apps/web/src`)

| File | Perubahan |
|---|---|
| `pages/PhenomenaPage.tsx` | Banner KSA simulasi, badge status data, tabel anomali, panel HPP, **5 tab** (Rekap Fenomena / Fenomena PDRB / Monitoring Lapangan / Evaluasi Akurasi / Arsip Fenomena BPS), tombol XLSX |
| `components/ReportForm.tsx` | Field Ubinan, kualitas harga/pembeli, dropdown fase & komoditas dari referensi |
| `pages/ReportsPage.tsx`, `ReportDetailPage.tsx` | Badge "⚠ Mutu" & panel flag kewajaran |
| `lib/api.ts`, `lib/types.ts` | Fungsi & tipe untuk seluruh endpoint baru |

---

## 3. Konfigurasi Metodologi

Semua nilai di bawah adalah **default sementara** dan wajib dikonfirmasi BPS 3509
(detail: `KONFIRMASI-METODOLOGI.md`).

| Kunci (`config/bps.php`) | Default | Env override | Fungsi |
|---|---|---|---|
| `conversion.gkp_to_gkg` | `0.83` | `BPS_CONVERSION_GKP_TO_GKG` | Konversi GKP→GKG |
| `conversion.ubinan_plot_m2` | `6.25` | `BPS_CONVERSION_UBINAN_PLOT_M2` | Plot 2,5 × 2,5 m |
| `ksa.segment_regex` | `/^\d{9}(-[A-C][1-3])?$/` | `BPS_KSA_SEGMENT_REGEX` | Validasi kode segmen |
| `ksa.segment_prefix_length` | `7` | `BPS_KSA_SEGMENT_PREFIX_LENGTH` | Prefiks kecamatan (7 digit kode kecamatan BPS; kompatibilitas 6 digit ditangani di `ReportService::segmentMismatch()`) |
| `ksa.segment_prefix_match` | `warning` | `BPS_KSA_SEGMENT_PREFIX_MATCH` | Peringatan vs tolak |
| `ksa.level_note` | teks indikatif | — (konstanta) | Label KSA kecamatan |
| `crosscheck.min_puso_ha` | `10.0` | `BPS_CROSSCHECK_MIN_PUSO_HA` | Ambang under-reporting |
| `crosscheck.under_reporting_ratio_pct` | `25.0` | `BPS_CROSSCHECK_UNDER_REPORTING_RATIO_PCT` | Rasio laporan/puso |
| `crosscheck.over_reporting_lbs_pct` | `10.0` | `BPS_CROSSCHECK_OVER_REPORTING_LBS_PCT` | Rasio terhadap LBS |
| `crosscheck.harvest_deviation_pct` | `20.0` | `BPS_CROSSCHECK_HARVEST_DEVIATION_PCT` | Deviasi panen |
| `dedup.strategy` | `max` | `BPS_DEDUP_STRATEGY` | `max` / `sum` |
| `plausibility.productivity.*` | padi `[1,12]` ton/ha | — | Rentang wajar per komoditas |
| `plausibility.price_hpp_margin_pct` | `25.0` | `BPS_PLAUSIBILITY_PRICE_HPP_MARGIN_PCT` | Toleransi harga |
| `plausibility.area_vs_sls_pct` | `100.0` | `BPS_PLAUSIBILITY_AREA_VS_SLS_PCT` | Batas luas SLS |
| `plausibility.sls_luas_to_ha` | `100.0` | `BPS_PLAUSIBILITY_SLS_LUAS_TO_HA` | Konversi `sls.luas`→ha |
| `hpp.gabah_gkp` / `gkg` | `4600` / `5300` | `BPS_HPP_GABAH_GKP` / `_GKG` | HPP gabah |
| `privacy.coord_decimals` | `3` | `BPS_PRIVACY_COORD_DECIMALS` | Pembulatan koordinat |
| `privacy.min_cell_count` | `3` | `BPS_PRIVACY_MIN_CELL_COUNT` | Ambang agregasi |
| `webapi.base_url` / `key` | WebAPI BPS / kosong | `BPS_WEBAPI_BASE_URL` / `BPS_WEBAPI_KEY` | Integrasi WebAPI |

Metadata SDI berada di `config/sdi.php` (bukan angka metodologi, tidak dioverride).

---

## 4. Perubahan Skema Database

### Tabel baru
| Tabel | Kolom kunci |
|---|---|
| `ksa_phases` | `commodity`, `code`, `label`, `sort_order`, `is_active` — unik `(commodity, code)` & `(commodity, label)` |
| `commodities` | `code`, `name`, `group`, `bps_kbli`, `is_active` |
| `bps_releases` | `indicator`, `commodity`, `year`, `period`, `value`, `status` (ARAM/ATAP), `source` |
| `provinces`, `regencies` | `code`, `name`, `mfd_period` (38 Provinsi Indonesia & 38 Kab/Kota Jawa Timur dari MFD BPS) |
| `sls_crosswalk` | `old_idsls`, `old_period`, `new_idsls`, `new_period`, `change_type` |

### Kolom baru
| Tabel | Kolom |
|---|---|
| `ksa_monthly` | `source`, `release_status`, `released_at`, `data_version`, `imported_by`, `imported_at` |
| `report_harvest_details` | `yield_type`, `price_quality`, `buyer_type`, `measurement_method`, `plot_weight_kg`, `plot_size_m2`, `productivity_ku_ha_gkg`, `conversion_factor_used` |
| `reports` | `is_segment_mismatch`, `quality_flags` (json), `sls_idsls_snapshot`, `sls_period_snapshot` |
| `districts` | `lbs_ha`, `lbs_source`, `lbs_year`, `mfd_period` |
| `villages` | `mfd_period` |
| `sls` | `period`, `valid_from`, `valid_to` — unik `(idsubsls, period)` |
| `users` | `mitra_code` (nullable, unik) |

### Rumus turunan
```
produktivitas (ton/ha)        = Σ volume(ton) / Σ luas_panen
produktivitas (ku/ha GKG)     = berat_plot / luas_plot × 100 × faktor_GKP   [ubinan]
                              = volume(ku) / luas × faktor_GKP              [metode lain]
harga tertimbang (Rp/kg)      = Σ(harga × volume_kg) / Σ volume_kg
luas terdeduplikasi (Ha)      = Σ_per_grup max(luas)  ; grup = sls/desa + tipe + komoditas + bulan
selisih akurasi (%)           = (nilai_internal - nilai_bps) / nilai_bps × 100
```

---

## 5. Referensi API

Semua endpoint berada di bawah prefix `/api`. Contoh dengan `curl` (ganti token):

### 5.1 Impor KSA
```bash
curl -X POST http://127.0.0.1:8000/api/v1/reference/ksa/import \
  -H "Authorization: Bearer <TOKEN>" -F "file=@ksa.csv"
```
```json
{"status":"ok","data":{"inserted":34,"updated":0,"rejected":[{"baris":12,"alasan":"Bulan harus 1–12: 13"}]}}
```

### 5.2 Daftar KSA & metadata
```bash
GET /api/v1/reference/ksa?tahun=2026&bulan=1&komoditas=padi&kecamatan=3509010
GET /api/v1/reference/ksa-phases?commodity=padi
GET /api/v1/reference/commodities
GET /api/v1/reference/metadata
```

### 5.3 Rekap fenomena
```bash
GET /api/phenomena/summary?year=2026&quarter=3
GET /api/phenomena/summary?year=2026&include_unverified=1
GET /api/phenomena/export?year=2026&with_metadata=0
GET /api/phenomena/export-xlsx?year=2026&quarter=3
GET /api/phenomena/export-microdata?year=2026
```
Contoh field penting pada `summary.data`:
```json
{
  "period_label": "Triwulan III 2026",
  "data_status": "terverifikasi",
  "ksa_meta": {"source":"seeder_simulasi","release_status":"simulasi","data_version":"dummy-2026.1","is_simulated":true},
  "ksa_level_note": "Estimasi KSA tingkat kecamatan bersifat indikatif, bukan angka resmi BPS.",
  "raw_sum_ha": 120.5, "dedup_ha": 95.0,
  "harga_produsen": {"hpp_gabah_gkp":4600,"hpp_gabah_gkg":5300,"per_kualitas":[...]},
  "ksa_crosscheck": [{"district_code":"3509010","type":"under_reporting","severity":"tinggi","explanation":"..."}]
}
```

### 5.4 Analitik
```bash
GET /api/v1/phenomena/pdrb?year=2026&quarter=3
GET /api/v1/analytics/accuracy?year=2026&commodity=padi&indicator=luas_panen_ha
GET /api/v1/analytics/mitra-workload
```

### 5.5 Impor pendukung
```bash
POST /api/v1/reference/lbs/import        # kode_kecamatan,luas_baku_ha,sumber,tahun
POST /api/v1/reference/bps-releases/import # indikator,komoditas,tahun,periode,nilai,status,sumber
php artisan bps:import-sls database/data/sls.json --period=2026-S1
php artisan bps:import-mfd --mfd-period=2026_1 --dry-run   # Impor MFD XLSX (Provinsi, Kab/Kota, Kec, Desa, SLS) tanpa menimpa kemendagri_code/geom
```

### 5.6 Laporan
```bash
GET  /api/reports?has_quality_flags=1&status=Submitted
POST /api/reports   # harvest_detail: yield_type, measurement_method, plot_weight_kg,
                    # price_quality, buyer_type, ksa_phase, ksa_segment_code
```

---

## 6. Alur Kerja End-to-End

```
[Admin/Operator] Impor KSA CSV ──► ksa_monthly (source=impor_bps, status_rilis)
        │
        ▼
[Petugas] Buat laporan (form Ubinan + fase/segmen + dampak statistik)
        │  ksa_phase ← /reference/ksa-phases ; komoditas ← /reference/commodities
        ▼
 Submit ──► PlausibilityCheckService ──► reports.quality_flags (tidak memblokir)
        │
        ▼
[Verifikator] Antrean: badge ⚠ Mutu + cek is_segment_mismatch ──► Diverifikasi
        │
        ▼
[Agregasi] PhenomenonFilter (tahun+komoditas+status) ──┬── laporan
                                                       └── KSA
        ├── AreaDeduplicator → raw_sum_ha / dedup_ha
        ├── weightedHarvestMetrics → ku/ha GKG & harga tertimbang
        ├── KsaCrossCheckService → ksa_crosscheck
        ├── PhenomenonNarrativeService → narasi q-to-q/y-on-y
        └── PdrbPhenomenonService / AnalyticsController
        │
        ▼
[Viewer] summary agregat (PII disembunyikan, n<3 → "≤n") + ekspor XLSX
```

---

## 7. Matriks Hak Akses (Tambahan)

| Aksi | Permission | superadmin | admin | operator | statistisi | petugas | viewer |
|---|---|---|---|---|---|---|---|
| Lihat ringkasan fenomena | `dashboard.view` | ✓ | ✓ | ✓ | ✓ | ✓ (own) | ✓ (agregat) |
| Ekspor CSV/XLSX agregat | `exports.generate` | ✓ | ✓ | ✓ | ✓ | ✓ (own) | ✓ (agregat) |
| Ekspor data mikro | `exports.microdata` | ✓ | ✓ | ✓ | ✓ | — | — |
| Impor KSA/LBS/rilis | `reference-data.manage` | ✓ | ✓ | ✓ | ✓ | — | — |
| Lihat referensi & metadata | `reference-data.view` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Beban kerja mitra | `reports.verify` | ✓ | ✓ | ✓ | ✓ | — | — |

---

## 8. Panduan Operasional per Peran

### Admin / Operator
1. **Impor KSA resmi** — unduh template `docs/bps/templates/ksa-import-template.csv`, isi, unggah via `POST /api/v1/reference/ksa/import`. Periksa `rejected`.
2. **Impor LBS** — CSV `kode_kecamatan,luas_baku_ha,sumber,tahun`.
3. **Impor rilis BPS** — CSV `indikator,komoditas,tahun,periode,nilai,status,sumber`.
4. **Kelola pengguna** — isi `mitra_code` untuk petugas (kode mitra, bukan data pribadi).
5. **Verifikasi** — perhatikan badge ⚠ Mutu pada antrean; flag tidak memblokir, tapi harus ditindaklanjuti sebelum rekonsiliasi.

### Statistisi
1. Buka **Rekap Fenomena** → tab **Fenomena PDRB** untuk arah & besaran perubahan q-to-q/y-on-y beserta penyebab dan nomor laporan.
2. Buka tab **Evaluasi Akurasi** untuk selisih estimasi internal vs rilis ARAM/ATAP.
3. Cek tabel **Validasi Silang KSA** — tindaklanjuti anomali Severity `tinggi` terlebih dahulu.
4. Unduh **XLSX Multi-Sheet** untuk bahan rapat: Metadata → Matriks → Data Mikro (anonim) → Narasi → Anomali → PDRB.

### Petugas / Mitra
1. Isi **Jenis hasil** (GKP/GKG) dan **Metode ukur** untuk panen padi (wajib saat submit).
2. Untuk ubinan: isi **berat plot (kg)**; luas plot default 6,25 m².
3. Pilih **Fase Amatan KSA** dan **Segmen KSA** dari dropdown referensi.
4. Isi **Kualitas harga** (GKP/GKG/lainnya) dan **Pembeli** (tengkulak/penggilingan/Bulog/lainnya).

### Viewer
- Hanya melihat agregat. Jika kecamatan memiliki < 3 laporan, angka ditampilkan `≤n` dan luas kosong.
- Koordinat dibulatkan 3 desimal; identitas petugas tidak tampil.

---

## 9. Pemeriksaan Mutu & Anomali

| Tipe | Pemicu | Severity |
|---|---|---|
| `under_reporting` | Puso KSA > 10 ha tanpa laporan relevan, atau luas lapangan < 25% puso KSA | tinggi / sedang |
| `over_reporting` | Luas lapangan > 10% LBS, atau ada laporan Puso/Berat sementara puso KSA = 0 | tinggi |
| `harvest_deviation` | Deviasi luas panen laporan vs KSA > 20% | tinggi (>40%) / sedang |
| `produktivitas_di_luar_kewajaran` | Di luar rentang `plausibility.productivity.<komoditas>` | flag |
| `harga_di_luar_hpp` | Harga di luar HPP ±25% | flag |
| `luas_melebihi_sls` | Luas laporan > `sls.luas × 100 × 100%` | flag |

Jika `lbs_ha` kosong, aturan berbasis LBS dilewati dan dicatat di `ksa_crosscheck_notes`.

---

## 10. Troubleshooting

| Gejala | Penyebab | Solusi |
|---|---|---|
| Banner "DATA KSA SIMULASI" tetap muncul | Data masih dari seeder | Impor KSA resmi; `source` berubah jadi `impor_bps` |
| Filter `subround` + `quarter` → 422 | Kombinasi dilarang (P0-2) | Pakai salah satu saja |
| Laporan `Submitted` ikut terhitung | Ada `?include_unverified=1` / alias lama | Hapus parameter; default hanya `Diverifikasi` |
| Angka kabupaten tidak berubah setelah dedup | Pemberat produktivitas masih pakai luas mentah | Sudah sesuai desain; dedup berlaku untuk luas terdampak/panen |
| Ekspor mikro ditolak (403) | Tanpa `exports.microdata` | Gunakan `GET /api/phenomena/export` (agregat) atau minta permission |
| Job WebAPI tidak melakukan apa-apa | `BPS_WEBAPI_KEY` kosong | Isi kunci di `.env`, jalankan `queue:work` + `schedule:run`; cek `laravel.log` |
| `ksa_phase` ditolak | Fase tidak ada di tabel & bukan label lama | Impor/`seed` `KsaPhaseSeeder` atau gunakan label lama |
| `is_segment_mismatch = true` | Prefiks segmen ≠ kode kecamatan | Sesuaikan kode segmen (saat ini hanya peringatan) |
| `HealthCheckTest` gagal 503 | Redis tidak berjalan | Jalankan `redis-server` lokal |

---

## 11. Glosarium

| Istilah | Arti |
|---|---|
| **KSA** | Kerangka Sampel Area — survei luas & produksi tanaman BPS |
| **GKP / GKG** | Gabah Kering Panen / Gabah Kering Giling |
| **Ubinan** | Pengukuran produktivitas menggunakan plot 2,5 × 2,5 m |
| **ku/ha** | Kuintal per hektar (1 ku = 100 kg) |
| **LBS** | Luas Baku Sawah (ATR/BPN) — penyebut validasi over-reporting |
| **ARAM / ATAP** | Angka Rilis/Angka Tetap AP BPS |
| **SLS** | Satuan Lingkungan Setempat — unit observasi/segmen BPS |
| **Romantik** | Aplikasi BPS untuk rekomendasi kegiatan statistik sektoral |
| **SDI** | Satu Data Indonesia (Perpres 39/2019) |
| **q-to-q / y-on-y** | Perubahan terhadap triwulan sebelumnya / triwulan tahun lalu |
| **Dedup** | Deduplikasi luas agar hamparan yang sama tidak dihitung dua kali |

---

## Alur Tambahan Tahap 3 (J-1…J-10)

### 1. Penutupan Periode (J-3)
1. Statistisi/admin membuka **Rekap Fenomena** → panel **Status Periode** → pilih jenis & nilai periode → **Tutup periode**.
2. Sistem menyimpan `snapshot_payload` (summary + PDRB) dan `snapshot_hash` SHA-256 ke `period_closures`.
3. Setelah itu, `summary`/`pdrb` mengembalikan **angka snapshot** dengan field `period_closed`, `closed_at`,
   `snapshot_hash`, dan `live_delta`; `?live=1` hanya untuk pemegang `periods.close`.
4. Laporan susulan pada periode tertutup tetap diterima tetapi diberi flag `quality_flags.late_for_closed_period`.
5. Buka kembali melalui tombol **Buka kembali** (wajib alasan ≥ 10 karakter).

### 2. Impor Data Referensi via UI (J-5)
1. Menu **Data Referensi BPS** → halaman **Impor Data Referensi BPS**.
2. Pilih jenis (KSA / LBS / Rilis BPS), unduh template CSV, isi, dan unggah.
3. Hasil menampilkan `inserted`/`updated`/`rejected` beserta nomor baris; tabel **Riwayat Impor** mencatat
   nama berkas, hash SHA-256, jumlah baris, dan nama importir.
4. Berkas dengan hash identik ditolak (409) kecuali centang **Timpa duplikat** (`?force=1`).

### 3. Monitoring Lapangan (J-7)
- Tab **Monitoring Lapangan** menampilkan 4 KPI (cakupan kecamatan, persentase terverifikasi, median lag
  verifikasi, backlog) dan tabel 31 kecamatan.
- Baris berflag `silent` (KSA panen/puso > 0 tetapi tanpa laporan) dan backlog > 0 disorot merah.
- Endpoint: `GET /api/v1/analytics/monitoring?year=&month=|quarter=` (permission `reports.verify`).

### 4. Struktur PDRB Kategori A (J-6, J-8)
- 9 subkategori A.1.a…A.3 selalu tampil; A.1.f/A.1.g/A.2/A.3 berlabel `tidak_tercakup`.
- Tiap subkategori tercakup memuat luas panen, produksi estimasi, harga produsen, perubahan q-to-q/y-on-y,
  `penyebab_rinci` terurut menurun berdasarkan luas, dan `kekuatan_bukti` (kuat/sedang/lemah).
- Filter musim tanam: `?musim_tanam=1..3&tahun_musim=` (MT I = Okt tahun N – Mar tahun N+1) tidak boleh
  digabung dengan bulan/subround/triwulan.

### 5. Data Strategis BPS (KSA, ATAP, Fase Tumbuh, Provitas, Ubinan, Fenomena)
- **Sumber data mentah (baca saja, di luar repo):** dikonfigurasi lewat `DATA_STRATEGIS_PATH` pada `.env` (contoh di `.env.example`).
- **Tabel baru:**
  - `bps_regional_stats`: statistik wilayah panjang (`wilayah_level`, `wilayah_kode`, `indikator`, `komoditas`, `tahun`, `periode_jenis`, `periode`, `nilai`, `satuan`, `status_rilis`, `data_version`, `source_file`, `source_sha256`).
  - `ubinan_samples`: data mikro ubinan Jember (tanpa PII petugas/responden/URL FASIH; `is_final=true` hanya untuk `APPROVED BY *` & `COMPLETED`).
  - `bps_field_phenomena`: arsip fenomena KSA & Ubinan khusus Jember (kolom nama & HP PCS/PMS dibuang saat pembacaan; baris uji coba ditolak).
  - Turunan `bps_releases` (Jember `SR1..SR3`, status `ATAP`) diisi otomatis oleh `atap-padi` untuk panel Evaluasi Akurasi; `ksa_monthly` Jan 2025 Jember diisi oleh `ksa-kecamatan` tanpa menghapus baris simulasi bulan lain.
- **Aturan presedensi upsert:** `atap > asem > sementara > potensi`; untuk status sama, vintage lebih baru menang.
- **Privasi & hak akses:** baca memerlukan `reference-data.view`. Untuk peran `viewer`, baris berstatus `sementara`/`potensi` disembunyikan, agregat ubinan dengan `0 < n < min_cell_count` disupresi, koordinat titik ubinan dibulatkan ke `bps.privacy.coord_decimals` (default 3 desimal) sekaligus `provitas_ku_ha` disupresi (`null`, `suppressed: true`) untuk grup `n < min_cell_count` di `StrategicDataController::ubinanPoints()`, dan `id_segmen` serta `nks` pada arsip fenomena disamarkan (`null`) di `StrategicDataController::bpsPhenomena()`.
- **Pembaruan bulanan (Artisan command idempoten):**
  ```powershell
  php artisan data-strategis:import all --dry-run
  php artisan data-strategis:import all
  php artisan data-strategis:import ubinan
  php artisan data-strategis:import fenomena
  ```
  Semua impor mencatat riwayat & deduplikasi SHA-256 di `reference_imports` (gunakan `--force` untuk impor ulang).

---

## Dokumen Terkait

- `CHANGELOG-BPS.md` — log 21 entri per tugas
- `PROGRES.md` — tabel checklist status
- `KONFIRMASI-METODOLOGI.md` — nilai yang menunggu konfirmasi BPS 3509
- `METADATA-SDI.md` — draft metadata kegiatan/variabel/indikator
- `KEBIJAKAN-KERAHASIAAN.md` — inventarisasi PII & aturan diseminasi
- `FASE-P{0,1,2,3}-RINGKASAN.md` — ringkasan per fase
- `LAPORAN-AKHIR-IMPLEMENTASI.md` — status, commit, verifikasi, deploy
- `templates/ksa-import-template.csv` — contoh berkas impor
