# PERAN
Kamu adalah AI coding agent di monorepo **JAGAPADI v3** (`new-jagapadi-3509` — Laravel 11 `apps/api`, React 19 + TS `apps/web`, `packages/shared`, PostgreSQL 16 + PostGIS).

Tugasmu adalah **memperbaiki seluruh 9 temuan bug & celah** hasil review di `docs/bps/REVIEW-IMPLEMENTASI-2026-11-18.md` secara berurutan (FIX-1 s/d FIX-9), memverifikasi setiap perbaikan dengan test otomatis, dan **memperbarui dokumentasi setelah setiap perbaikan**.

Bekerja **otonom** dari awal sampai akhir tanpa berhenti meminta izin.

---

# ATURAN WAJIB
1. **Baca sebelum mengedit:** baca penuh file target dan file test terkait sebelum mengubah kode.
2. **Jangan merusak pekerjaan di working tree:** saat ini ada perubahan *uncommitted* (fitur poligon batas SLS `sls-geo`). Jangan menjalankan `git checkout -- .`, `git reset --hard`, atau `git clean`. Tangani perubahan tersebut sesuai instruksi **FIX-1**.
3. **Jangan mengedit migrasi yang sudah pernah di-commit** kecuali file migrasi baru yang masih untracked (`2026_11_18_000001_add_geometry_to_sls_table.php`).
4. **Satu perbaikan = satu siklus:** ubah kode → tambah/perbarui test → jalankan verifikasi → perbarui dokumentasi → `git commit`.
5. **Semua nilai metodologi tetap di `apps/api/config/bps.php`** dengan komentar `KONFIRMASI BPS 3509`.
6. **Jangan push ke remote.**

---

# PERINTAH VERIFIKASI (wajib lulus di setiap FIX)

```bash
cd apps/api
composer lint          # jika gagal: composer lint:fix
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

---

# DAFTAR PERBAIKAN (kerjakan berurutan FIX-1 s/d FIX-9)

## FIX-1 · Bereskan route `sls-geo` & working tree yang belum ter-commit (Temuan 3.1 🔴)
**Masalah:** `routes/api.php` sudah meng-commit route `/districts/{district}/sls-geo` dan `/villages/{village}/sls-geo` yang memanggil `SlsController::geoByDistrict` & `geoByVillage`, tetapi implementasinya di `SlsController.php`, migrasi `2026_11_18_000001_add_geometry_to_sls_table.php`, `ImportSlsGeometry.php`, serta komponen peta frontend masih *uncommitted*.

**Tindakan:**
1. Periksa `git status` dan baca semua file yang *modified* / *untracked*.
2. Di `SlsController::geoResponse()`, pastikan filter memakai **SLS periode aktif** (`Sls::activePeriod()`, konsisten dengan P3-3) bila tersedia.
3. Pastikan migrasi `2026_11_18_000001_add_geometry_to_sls_table.php` aman dijalankan (`php artisan migrate`) dan *driver-aware* (pgsql vs non-pgsql).
4. Tambahkan feature test di `apps/api/tests/Feature/SlsSearchTest.php` (atau file test baru `SlsGeoTest.php`) yang memanggil `GET /api/districts/{id}/sls-geo` dan `GET /api/villages/{id}/sls-geo` serta memastikan status 200 & struktur `FeatureCollection`.
5. Jalankan verifikasi backend & frontend, dokumentasikan, lalu commit semua file terkait fitur batas SLS & dokumen analisis yang tersisa agar working tree bersih.
- **Commit:** `fix(bps-fix-1): tuntaskan endpoint sls-geo, migrasi geometri SLS, dan bersihkan working tree`

---

## FIX-2 · Perbaiki filter `commodity` agar laporan non-panen (`NULL` / `non_komoditas`) tidak hilang (Temuan 3.2 🔴)
**Masalah:**
- `PhenomenonFilter` selalu menerapkan `WHERE commodity = 'padi'` pada `reports` ketika parameter `commodity` kosong.
- Laporan domain infrastruktur/lingkungan (`irrigation`, `weather`, `fertilizer`, `equipment`) sering memiliki `commodity = NULL` atau `'non_komoditas'`, sehingga hilang seluruhnya dari rekap.
- Di `PhenomenaPage.tsx`, opsi `<option value="">Semua komoditas</option>` mengirim parameter kosong yang diam-diam diubah backend menjadi `padi`.

**Tindakan:**
1. Di `App\Support\PhenomenonFilter`:
   - Dukung nilai `commodity = 'all'` (atau `'semua'`) untuk menampilkan semua komoditas pada laporan dan KSA. Default tanpa parameter tetap `'padi'` agar sejalan dengan KSA padi.
   - Saat `commodity` spesifik dipilih (mis. `'padi'`), pada `applyToReportQuery()` gunakan klausa:
     ```php
     $query->where(function (Builder $q): void {
         $q->where('commodity', $this->commodity)
             ->orWhere(function (Builder $sub): void {
                 $sub->whereIn('report_type', ['irrigation', 'weather', 'fertilizer', 'equipment'])
                     ->where(function (Builder $c): void {
                         $c->whereNull('commodity')->orWhere('commodity', 'non_komoditas');
                     });
             });
     });
     ```
     Dengan demikian laporan panen & OPT difilter ketat sesuai komoditas, sedangkan laporan irigasi/cuaca/pupuk/alsintan umum di wilayah/periode tersebut tetap terhitung.
   - Jika `commodity === 'all'`, jangan memfilter kolom `commodity` baik di `applyToReportQuery()` maupun `applyToKsaQuery()`.
2. Di `apps/web/src/pages/PhenomenaPage.tsx`:
   - Ubah opsi dropdown komoditas agar jelas: `<option value="padi">Padi (Default KSA)</option>` sebagai default state awal (`useState('padi')`), dan sediakan `<option value="all">Semua komoditas</option>`.
3. Perbarui/tambahkan test di `PhenomenonFilterTest.php`:
   - Laporan `weather` / `irrigation` dengan `commodity = null` tetap terhitung saat filter default (`padi`).
   - Laporan `harvest` dengan `commodity = 'tembakau'` tetap TIDAK terhitung saat filter `padi`, tetapi terhitung saat `commodity=all` atau `commodity=tembakau`.
- **Commit:** `fix(bps-fix-2): sertakan laporan non-komoditas pada filter fenomena dan perjelas opsi UI`

---

## FIX-3 · Integrasikan hasil metode Ubinan ke agregat produktivitas & cek kewajaran GKG (Temuan 3.3 🔴)
**Masalah:**
- Di `PhenomenonController::weightedHarvestMetrics()`, `productivity_ton_ha` hanya dihitung dari `harvest_volume / harvest_area_ha`, dan `productivity_ku_ha_gkg` hanya dihitung bila `$area > 0`. Jika petugas melapor dengan `measurement_method = 'ubinan_2_5x2_5'` (mengisi `plot_weight_kg` tanpa volume total atau luas 0), nilai ubinan tidak masuk ke agregat.
- Di `PlausibilityCheckService::checkProductivity()`, yang diperiksa hanya `productivity_ton_ha` (campuran GKP/GKG), padahal batas di `config/bps.php` (`[1.0, 12.0]`) adalah ton/ha GKG.

**Tindakan:**
1. Di `ReportService::createDomainDetails()` & `updateDomainDetails()` (atau di `productivityTonHa()`):
   - Bila `productivity_ku_ha_gkg` berhasil dihitung dari ubinan dan `productivity_ton_ha` bernilai `null` (atau `harvest_volume` = 0), isi `productivity_ton_ha = round($productivity_ku_ha_gkg / 10, 2)`.
   - Bila `harvest_volume` = 0 tetapi `harvest_area_ha > 0` dan `productivity_ku_ha_gkg !== null`, estimasikan `harvest_volume` (atau gunakan di agregator: `volumeTon = ($detail->productivity_ku_ha_gkg / 10) * $area`).
2. Di `PhenomenonController::weightedHarvestMetrics()`:
   - Untuk `productivity_ku_ha_gkg`: gunakan bobot `$area` bila `$area > 0`; jika seluruh laporan ubinan pada kelompok tersebut memiliki `$area == 0`, gunakan bobot `1.0` per plot ubinan (rata-rata antarplot ubinan) agar nilai ubinan tidak hilang menjadi `null`.
   - Jika `$volumeTon <= 0` tetapi `$detail->productivity_ku_ha_gkg !== null && $area > 0`, hitung `$volumeTon = ($detail->productivity_ku_ha_gkg / 10.0) * $area`.
3. Di `PlausibilityCheckService::checkProductivity()`:
   - Untuk komoditas yang punya `productivity_ku_ha_gkg !== null`, gunakan `$valueTonHa = (float) $detail->productivity_ku_ha_gkg / 10.0` sebagai nilai yang dibandingkan dengan rentang `config('bps.plausibility.productivity.'.$commodity)`; jika `null`, fallback ke `productivity_ton_ha`.
4. Tambahkan test di `UbinanProductivityTest.php` dan `PlausibilityCheckTest.php` untuk skenario laporan ubinan murni (plot_weight_kg diisi) pada summary & cek kewajaran.
- **Commit:** `fix(bps-fix-3): integrasikan produktivitas ubinan ke agregat dan cek kewajaran GKG`

---

## FIX-4 · Perbaiki supresi privasi `<3` dan cegah kebocoran sel untuk `viewer` (Temuan 3.4 🟠)
**Masalah:**
- `PrivacyService::applyAggregationThreshold()` mengganti sel `$count < $minimum` (ambang 3) menjadi `'≤'.$count` (`'≤1'`, `'≤2'`, `'≤0'`), yang justru membocorkan angka eksaknya.
- Sel dengan `$count === 0` tidak mengandung data individu (0 laporan), tetapi ikut diubah menjadi `'≤0'` dan `suppressed = true`.

**Tindakan:**
1. Di `App\Services\PrivacyService::applyAggregationThreshold()`:
   - Jika `$count === 0` atau `$count >= $minimum`, biarkan baris apa adanya (`$count === 0` bukan data rahasia).
   - Jika `0 < $count && $count < $minimum`, ganti field hitungan dengan string seragam `'<' . $minimum` (mis. `'<3'`), set field luas/produktivitas/harga ke `null`, dan set `$row['narrative'] = 'Data disupresi (jumlah laporan di bawah ambang minimum kerahasiaan).'` serta `$row['suppressed'] = true`.
2. Di `PhenomenonController::summary()`:
   - Bila user memiliki role `viewer`, supresi juga entri pada `$narratives` untuk kecamatan yang `suppressed = true` agar narasi tidak membocorkan angka yang baru saja disupresi di matriks.
3. Perbarui `PrivacyTest.php` untuk memastikan nilai yang keluar pada `count = 1` dan `count = 2` keduanya sama persis `'<3'`, sedangkan `count = 0` tetap `0`.
- **Commit:** `fix(bps-fix-4): seragamkan label supresi privasi <N dan sembunyikan narasi sel tersupresi`

---

## FIX-5 · Gunakan `AreaDeduplicator` di `KsaCrossCheckService` & ringkas catatan LBS (Temuan 3.5 🟠)
**Masalah:**
- `KsaCrossCheckService` menjumlahkan `affected_area_ha`, `impacted_area_ha`, dan `harvest_area_ha` secara mentah tanpa deduplikasi, sehingga dua laporan pada SLS yang sama dapat memicu *false positive* `over_reporting` / `harvest_deviation`.
- Catatan `"LBS kecamatan ... belum tersedia"` dibuat per kecamatan (31 kalimat berulang).

**Tindakan:**
1. Injeksi `AreaDeduplicator` ke `KsaCrossCheckService::__construct(private readonly AreaDeduplicator $areaDeduplicator)`.
2. Hitung luas per kecamatan dari laporan `Diverifikasi` menggunakan `$areas = $this->areaDeduplicator->areas($verified)`:
   - `$fieldAffected = $areas['pest'] + $areas['weather']`
   - `$reportHarvest = $areas['harvest']`
3. Kumpulkan kode kecamatan yang `lbs_ha === null || lbs_ha <= 0` ke dalam array `$missingLbsCodes`, lalu setelah loop selesai tambahkan **satu** catatan ringkas saja bila tidak kosong:
   `"Luas Baku Sawah (LBS) belum tersedia pada ".count($missingLbsCodes)." kecamatan; aturan over-reporting berbasis LBS dilewati untuk kecamatan tersebut."`
4. Perbarui `KsaCrossCheckTest.php` (termasuk test bahwa 2 laporan di SLS sama tidak memicu over-reporting palsu dan `notes` hanya 1 elemen).
- **Commit:** `fix(bps-fix-5): gunakan AreaDeduplicator pada KsaCrossCheckService dan ringkas catatan LBS`

---

## FIX-6 · Sesuaikan panjang prefiks kode segmen KSA dengan kode kecamatan 7 digit (Temuan 3.6 🟠)
**Masalah:**
- `districts.code` di database berformat 7 digit (`3509010`), sedangkan `config('bps.ksa.segment_prefix_length')` bernilai `6`.

**Tindakan:**
1. Di `apps/api/config/bps.php`, ubah default `'segment_prefix_length' => (int) env('BPS_KSA_SEGMENT_PREFIX_LENGTH', 7)` dan sesuaikan komentarnya.
2. Di `ReportService::segmentMismatch()`, gunakan `min($length, strlen((string) $district->code), strlen($segmentCode))` dan bila segmen memakai 6 digit (`350901...`) sementara `district->code` 7 digit berakhiran `0` (`3509010`), terima baik kecocokan 7 digit penuh maupun 6 digit awal terhadap `substr($district->code, 0, 6)` agar tetap kompatibel dengan kedua konvensi penomoran segmen BPS.
3. Perbarui `docs/bps/KONFIRMASI-METODOLOGI.md` dan test di `KsaPhaseTest.php`.
- **Commit:** `fix(bps-fix-6): sesuaikan pencocokan prefiks segmen KSA dengan kode kecamatan 7 digit`

---

## FIX-7 · Salurkan narasi komparatif (termasuk luas panen/terdampak) ke matriks, CSV, dan XLSX (Temuan 3.7 🟠)
**Masalah:**
- `matrixRow()` memanggil `$this->narrativeService->generate($row, $periodLabel, null, null, [])` tanpa data periode pembanding & anomali, sehingga `matrix[].narrative`, ekspor CSV, dan sheet `Narasi` di XLSX tidak memuat perbandingan q-to-q, y-on-y, dan anomali.
- `comparisonMatrices()` untuk `previous_regency` dan `year_ago_regency` hanya mengisi `total_reports` (tidak menyertakan `harvest_area_ha`, `affected_pest_ha`, `impacted_weather_ha`).
- `PhenomenonNarrativeService::generate()` hanya membandingkan `Jumlah laporan`, belum membandingkan perubahan luas panen / luas terdampak.

**Tindakan:**
1. Di `PhenomenonNarrativeService::generate()`:
   - Selain `Jumlah laporan`, tambahkan perbandingan `Luas panen` (`harvest_area_ha`) terhadap `$previous['harvest_area_ha']` (q-to-q) dan `$yearAgo['harvest_area_ha']` (y-on-y) bila salah satu > 0.
2. Di `PhenomenonController`:
   - Pada `comparisonMatrices()`, lengkapi `previous_regency` dan `year_ago_regency` dengan `harvest_area_ha`, `affected_pest_ha`, dan `impacted_weather_ha` (penjumlahan kolom matriks pembanding).
   - Buat helper yang memperkaya `$matrix` dengan narasi komparatif lengkap (menggunakan `$comparison` dan `$crosscheck['anomalies']`), lalu gunakan `$matrix` yang sudah diperkaya tersebut secara konsisten di `summary()`, `export()` (CSV), dan `exportXlsx()` (sheet `Narasi`), termasuk menambahkan baris Kabupaten Jember di sheet `Narasi` XLSX.
   - Hindari rekursi tak hingga: `comparisonMatrices()` memanggil `buildMatrix(..., withComparison: false)` tanpa menghitung perbandingan lagi.
3. Perbarui `ComparativeNarrativeTest.php`, `PhenomenonNarrativeServiceTest.php`, dan `PhenomenonXlsxExportTest.php`.
- **Commit:** `fix(bps-fix-7): terapkan narasi komparatif lengkap pada matriks, CSV, dan XLSX`

---

## FIX-8 · Deduplikasi luas & filter role `petugas` pada `PdrbPhenomenonService` (Temuan 3.8 🟠)
**Masalah:**
- `PdrbPhenomenonService::metric()` menjumlahkan `harvest_area_ha`, `affected_area_ha`, dan `impacted_area_ha` secara mentah tanpa `AreaDeduplicator`.
- Ketika endpoint `/api/v1/phenomena/pdrb` dipanggil oleh role `petugas`, query tidak membatasi `user_id`.

**Tindakan:**
1. Injeksi `AreaDeduplicator` ke `PdrbPhenomenonService`.
2. Tambahkan parameter opsional `?int $ownerId = null` pada `build(int $year, int $quarter, ?int $ownerId = null)` dan `metric(...)`. Bila `$ownerId !== null`, tambahkan `->where('user_id', $ownerId)` pada query `Report`, dan pada mode khusus petugas jangan menimpa dengan angka KSA kabupaten.
3. Di `PhenomenonController::pdrb()` dan `exportXlsx()`, teruskan `$ownerId = $user !== null && $user->hasRole('petugas') ? (int) $user->id : null`.
4. Di `PdrbPhenomenonService::metric()`, hitung luas dengan `$areas = $this->areaDeduplicator->areas($reports)`:
   - `$harvestArea = $areas['harvest']`
   - `$affectedArea = round($areas['pest'] + $areas['weather'], 2)`
5. Perbarui `PdrbPhenomenonTest.php` untuk menguji deduplikasi luas pada PDRB dan pembatasan `petugas`.
- **Commit:** `fix(bps-fix-8): gunakan AreaDeduplicator dan filter petugas pada PdrbPhenomenonService`

---

## FIX-9 · Hilangkan query N+1 pada `AnalyticsController::mitraWorkload` & optimalkan `PhenomenonController` (Temuan 3.9 🟡)
**Masalah:**
- `AnalyticsController::mitraWorkload()` melakukan query `Report::where('user_id', ...)` di dalam loop mitra, lalu 2 query `ReportStatusHistory` di dalam loop laporan.
- `PhenomenonController::buildMatrix()` memanggil `District::orderBy('code')->get()` berulang kali.

**Tindakan:**
1. Di `AnalyticsController::mitraWorkload()`:
   - Ambil seluruh mitra sekaligus: `$mitras = User::role('petugas')->get(['id', 'mitra_code']);`
   - Ambil seluruh laporan milik para mitra dalam **1 query**: `$allReports = Report::whereIn('user_id', $mitras->pluck('id'))->get(['id', 'user_id', 'status', 'report_date'])->groupBy('user_id');`
   - Ambil seluruh riwayat status `Submitted` dan `Diverifikasi` untuk laporan berstatus `Diverifikasi` dalam **1 query**:
     ```php
     $verifiedIds = $allReports->flatten(1)->where('status', 'Diverifikasi')->pluck('id');
     $histories = ReportStatusHistory::whereIn('report_id', $verifiedIds)
         ->whereIn('to_status', ['Submitted', 'Diverifikasi'])
         ->orderBy('created_at')
         ->get(['report_id', 'to_status', 'created_at'])
         ->groupBy('report_id');
     ```
   - Hitung metrik di memori tanpa query tambahan di dalam loop.
2. Di `PhenomenonController`:
   - Teruskan koleksi `$districts` ke `buildMatrix()` dan `comparisonMatrices()` agar `District::orderBy('code')->get()` hanya dipanggil **1 kali** per request.
3. Pastikan `MitraWorkloadTest.php` tetap lulus dan tambahkan assertion jumlah query (`DB::enableQueryLog()` → maksimal ≤ 6 query walau ada banyak laporan).
- **Commit:** `perf(bps-fix-9): eliminasi query N+1 pada mitraWorkload dan rekap fenomena`

---

# DOKUMENTASI AKHIR (wajib setelah FIX-9)

1. Tambahkan bagian baru di `docs/bps/CHANGELOG-BPS.md` untuk `FIX-1` s/d `FIX-9` (masalah, file yang diubah, hasil test).
2. Perbarui `docs/bps/PROGRES.md` (tambahkan tabel "Perbaikan Pasca-Review FIX-1..FIX-9" dengan status DONE).
3. Perbarui `docs/bps/LAPORAN-AKHIR-IMPLEMENTASI.md` (jumlah test terbaru, daftar commit FIX-1..FIX-9, dan konfirmasi bahwa 9 temuan di `docs/bps/REVIEW-IMPLEMENTASI-2026-11-18.md` telah ditutup).
4. Jalankan seluruh perintah verifikasi sekali lagi, pastikan `git status` bersih, lalu commit:
   `docs(bps-fix-final): dokumentasi penyelesaian 9 temuan review BPS 3509`

Mulai sekarang dari **FIX-1**.
