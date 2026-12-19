# Review Pekerjaan Agent HY4 Flash Free — Rekomendasi BPS 3509

**Cakupan review:** 24 commit (`388ca2d`..`d410db9`), 101 file (+11.210 / −819 baris), 13 migrasi baru, 20 file test baru, dan 12 dokumen di `docs/bps/`.

---

## 1. Hasil Pemeriksaan Otomatis (saya jalankan langsung)

| Pemeriksaan | Hasil |
|---|---|
| `composer lint` (Pint) | ✅ Lulus |
| `composer analyse` (PHPStan, 57 file) | ✅ 0 error |
| `composer test` (PHPUnit) | ✅ **134 test lulus, 647 assertions** (naik dari 63 test) |
| `npm run typecheck` (`web` & `shared`) | ✅ 0 error |
| `npm run lint` (ESLint `--max-warnings 0`) | ✅ 0 error / warning |
| `npm run test` (Vitest) | ✅ 3/3 lulus |

---

## 2. Apa yang Sudah Dikerjakan dengan Baik

1. **Kepatuhan aturan prompt tinggi:** tidak ada migrasi lama yang diedit (13 migrasi baru punya `up()`/`down()`), semua nilai metodologi dipusatkan di [config/bps.php](file:///c:/laragon/www/new-jagapadi-3509/apps/api/config/bps.php) dengan komentar `KONFIRMASI BPS 3509`, dan setiap tugas di-commit terpisah dengan test serta dokumentasi di [CHANGELOG-BPS.md](file:///c:/laragon/www/new-jagapadi-3509/docs/bps/CHANGELOG-BPS.md) dan [LAPORAN-AKHIR-IMPLEMENTASI.md](file:///c:/laragon/www/new-jagapadi-3509/docs/bps/LAPORAN-AKHIR-IMPLEMENTASI.md).
2. **P0 tuntas:** metadata & impor KSA CSV + banner merah simulasi ([PhenomenaPage.tsx#L182-L190](file:///c:/laragon/www/new-jagapadi-3509/apps/web/src/pages/PhenomenaPage.tsx#L182-L190)), DTO filter tunggal [PhenomenonFilter.php](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Support/PhenomenonFilter.php), default hanya `Diverifikasi`, rata-rata produktivitas & harga tertimbang dari data mikro ([PhenomenonController.php#L692-L742](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Http/Controllers/Api/PhenomenonController.php#L692-L742)), middleware permission & `exports.microdata`, serta label indikatif KSA kecamatan.
3. **P1–P3 terstruktur rapi:** perhitungan Ubinan `ku/ha GKG`, validasi silang 2 arah ([KsaCrossCheckService.php](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Services/KsaCrossCheckService.php)), deduplikasi luas ([AreaDeduplicator.php](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Support/AreaDeduplicator.php)), cek kewajaran saat submit ([PlausibilityCheckService.php](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Services/PlausibilityCheckService.php)), XLSX 6 sheet, PDRB, evaluasi akurasi, versi SLS + snapshot + crosswalk, privasi viewer, dan klien WebAPI BPS dengan `Http::fake()`.

---

## 3. Temuan Bug & Celah yang Perlu Diperbaiki

### 🔴 Kritis — Berdampak langsung pada kebenaran angka / berpotensi 500 error

#### 3.1 Route `sls-geo` ter-commit tanpa method controller-nya (working tree kotor)
- Di commit `2bd5162` (P2-3), [routes/api.php#L34-L37](file:///c:/laragon/www/new-jagapadi-3509/apps/api/routes/api.php#L34-L37) ikut meng-commit route `GET /districts/{district}/sls-geo` dan `GET /villages/{village}/sls-geo` yang memanggil `SlsController::geoByDistrict` & `geoByVillage`.
- Namun implementasi kedua method tersebut di [SlsController.php](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Http/Controllers/Api/SlsController.php), migrasi geometri SLS, command `ImportSlsGeometry`, serta perubahan di 6 file frontend **masih belum di-commit** (`git status` kotor).
- **Risiko:** jika kode yang ter-commit di-deploy apa adanya, pemanggilan endpoint `sls-geo` akan menghasilkan error 500 (`Method SlsController::geoByDistrict does not exist`).

#### 3.2 Filter default `commodity='padi'` membuat laporan non-panen hilang dari rekap
- [PhenomenonFilter.php#L79-L81](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Support/PhenomenonFilter.php#L79-L81) & [#L135](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Support/PhenomenonFilter.php#L135) selalu menjalankan `WHERE commodity = 'padi'` pada tabel `reports` ketika parameter `commodity` kosong.
- Padahal pada form dan data existing, `reports.commodity` bersifat `nullable` dan untuk laporan **irigasi, cuaca, pupuk, alsintan** sering bernilai `NULL` atau `non_komoditas`. Bahkan di UI [PhenomenaPage.tsx#L166](file:///c:/laragon/www/new-jagapadi-3509/apps/web/src/pages/PhenomenaPage.tsx#L166) opsi default tertulis **"Semua komoditas"** (`value=""`), tetapi backend diam-diam memfilternya menjadi hanya `padi`.
- **Akibat:** seluruh laporan irigasi/cuaca/alsintan yang `commodity IS NULL` tidak pernah masuk rekap, dan pilihan "Semua komoditas" di UI menipu pengguna.
- **Perbaikan:** jika `commodity` dipilih (mis. `padi`), untuk domain infrastruktur (`irrigation`, `weather`, `equipment`) sertakan juga baris dengan `commodity IS NULL` atau `non_komoditas`; atau bedakan opsi `commodity=all` vs `commodity=padi`.

#### 3.3 Produktivitas dari metode Ubinan (`plot_weight_kg`) tidak masuk ke rata-rata kecamatan/kabupaten bila `harvest_volume` kosong
- Pada [ReportService.php#L250-L260](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Services/ReportService.php#L250-L260), laporan dengan `measurement_method = 'ubinan_2_5x2_5'` menghitung `productivity_ku_ha_gkg` dari `plot_weight_kg / plot_size_m2` (tanpa membutuhkan `harvest_area_ha` maupun `harvest_volume`).
- Sebaliknya, agregator di [PhenomenonController.php#L720-L733](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Http/Controllers/Api/PhenomenonController.php#L720-L733) menghitung:
  - `productivity_ton_ha` hanya dari `harvest_volume / harvest_area_ha` (tidak memakai hasil ubinan bila volume total tidak diisi), dan
  - `productivity_ku_ha_gkg` hanya jika `$area > 0`.
- Selain itu, [PlausibilityCheckService.php#L51](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Services/PlausibilityCheckService.php#L51) hanya memeriksa `productivity_ton_ha` (dalam GKP/campuran), **bukan** `productivity_ku_ha_gkg / 10`, padahal batas di `config/bps.php` (`[1.0, 12.0]`) dinyatakan dalam GKG.
- **Perbaikan:** saat ubinan dipakai dan `harvest_volume` kosong, turunkan estimasi produksi dari `productivity_ku_ha_gkg × harvest_area_ha`, dan di `PlausibilityCheckService` gunakan `productivity_ku_ha_gkg / 10` bila tersedia.

---

### 🟠 Sedang — Ketidaksesuaian logika / kebocoran informasi

#### 3.4 Kebocoran jumlah laporan pada sel yang disupresi untuk `viewer` (P3-2)
- [PrivacyService.php#L59-L63](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Services/PrivacyService.php#L59-L63): ketika `$count < $minimum` (ambang 3), nilai diganti menjadi `'≤'.$count` (mis. `'≤1'` atau `'≤2'`), dan `regency` tetap menampilkan penjumlahan eksak sebelum supresi ([#L108-L128](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Http/Controllers/Api/PhenomenonController.php#L108-L128)).
- Menulis `'≤1'` untuk `$count = 1` dan `'≤0'` untuk `$count = 0` **membocorkan angka eksaknya**. Seharusnya semua sel `0 < count < minimum` ditulis seragam `'<' . $minimum` (mis. `'<3'`), sedangkan `0` tetap `0`.

#### 3.5 `KsaCrossCheckService` menjumlahkan luas mentah (belum dideduplikasi) dan membanjiri 31 catatan LBS
- [KsaCrossCheckService.php#L64-L78](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Services/KsaCrossCheckService.php#L64-L78) menjumlahkan `affected_area_ha`, `impacted_area_ha`, dan `harvest_area_ha` secara langsung tanpa lewat `AreaDeduplicator`. Akibatnya, laporan ganda pada SLS yang sama masih bisa memicu *false positive* `over_reporting` atau `harvest_deviation`.
- Baris [#L115-L116](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Services/KsaCrossCheckService.php#L115-L116) menambahkan kalimat catatan untuk **setiap kecamatan** yang `lbs_ha`-nya kosong (31 kalimat sekaligus di UI). Cukup ringkas menjadi 1 catatan ("LBS belum tersedia pada N kecamatan").

#### 3.6 Pencocokan prefiks `ksa_segment_code` 6 digit vs kode kecamatan 7 digit (P1-2)
- `districts.code` di database berformat **7 digit** (`3509010`), sedangkan `config('bps.ksa.segment_prefix_length')` diset `6` ([ReportService.php#L172-L176](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Services/ReportService.php#L172-L176)).
- Bila ID segmen KSA BPS memakai 7 digit kode kecamatan (`3509010xx`), memotong 6 digit (`350901`) akan mencocokkan kecamatan `3509010` dengan segmen dari kecamatan lain yang kebetulan berawalan sama, atau sebaliknya gagal bila segmen memakai kode 6 digit Kemendagri/BPS versi berbeda. Panjang default sebaiknya `7` (sesuai `districts.code`).

#### 3.7 Narasi per kecamatan di matriks & ekspor tidak memakai perbandingan periode (P2-2)
- Di [PhenomenonController.php#L622](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Http/Controllers/Api/PhenomenonController.php#L622) (`matrixRow`), `narrativeService->generate($row, $periodLabel, null, null, [])` dipanggil dengan `$previous = null`, `$yearAgo = null`, dan `$anomalies = []`.
- Hanya array `narratives` di `summary()` ([#L133-L152](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Http/Controllers/Api/PhenomenonController.php#L133-L152)) yang diberi data komparatif, sedangkan `matrix[].narrative`, ekspor CSV ([#L224](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Http/Controllers/Api/PhenomenonController.php#L224)), dan sheet `Narasi` di XLSX ([#L384](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Http/Controllers/Api/PhenomenonController.php#L384)) kehilangan kalimat q-to-q, y-on-y, dan anomali.
- Selain itu, untuk tingkat kabupaten (`regency`), `comparisonMatrices()` ([#L561-L562](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Http/Controllers/Api/PhenomenonController.php#L561-L562)) hanya mengisi `total_reports` (tanpa luas panen/OPT periode lalu), dan `PhenomenonNarrativeService` hanya membandingkan **jumlah laporan**, belum membandingkan **luas panen/puso KSA atau luas terdampak**.

#### 3.8 `PdrbPhenomenonService` tidak memakai `AreaDeduplicator` dan mengabaikan filter pengguna
- [PdrbPhenomenonService.php#L116-L128](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Services/PdrbPhenomenonService.php#L116-L128) menjumlahkan luas panen dan luas terdampak tanpa deduplikasi per SLS.
- Bila dipanggil oleh `petugas`, service ini mengambil seluruh laporan kabupaten (tidak membatasi `user_id`), berbeda dengan `PhenomenonFilter`.

---

### 🟡 Ringan — Performa & Kerapian

#### 3.9 Query N+1 pada `AnalyticsController::mitraWorkload` dan `PhenomenonController::summary`
- [AnalyticsController.php#L26-L49](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Http/Controllers/Api/AnalyticsController.php#L26-L49) menjalankan query `Report` per mitra lalu 2 query `ReportStatusHistory` **per laporan terverifikasi**. Jika ada 100 mitra × 50 laporan = ~10.000 query.
- `buildMatrix()` memanggil `District::orderBy('code')->get()` berulang kali (3× dalam satu request `summary` karena `comparisonMatrices`), dan `export()` memanggil `matrixRow()` di dalam loop 31 kecamatan.

---

## 4. Rekomendasi Tindak Lanjut

1. **Bereskan git working tree (Temuan 3.1):** putuskan apakah fitur poligon SLS (`sls-geo`, migrasi geometri SLS, `SlsBoundaryLayer.tsx`) mau diselesaikan + ditest + di-commit, atau route `sls-geo` di `routes/api.php` dihapus dulu agar commit bersih.
2. **Perbaiki 5 poin logika inti (Temuan 3.2–3.7):**
   - Penanganan `commodity` untuk domain non-panen & opsi "Semua komoditas".
   - Integrasi hasil `ubinan_2_5x2_5` ke agregat produktivitas & cek kewajaran GKG.
   - Supresi privasi `<3` (bukan `≤1`).
   - Pakai `AreaDeduplicator` di `KsaCrossCheckService` & `PdrbPhenomenonService` + ringkas catatan LBS.
   - Salurkan narasi komparatif (termasuk perubahan luas panen/terdampak) ke `matrix` dan ekspor CSV/XLSX.
3. **Optimalkan query N+1** di `mitraWorkload()` dengan eager loading / `whereIn`.
