# Prompt: Rombak Tampilan Halaman Rekap Fenomena BPS (`/fenomena`) — Grafik, Peta, dan Ekspor Bergrafik

> Untuk dijalankan oleh AI agent coding (Gemini). Kerjakan dari hulu ke hilir tanpa berhenti bertanya untuk keputusan
> teknis yang bisa diputuskan sendiri. Repo: `C:\laragon\www\new-jagapadi-3509` (monorepo: `apps/api` Laravel 11 +
> PostgreSQL 16/PostGIS + PhpSpreadsheet 1.29, `apps/web` React 19 + TypeScript + Vite + TanStack Query + Tailwind 3 +
> Leaflet, PWA offline). Halaman: `https://jagapadi.my.id/fenomena` / `http://jagapadi.test/fenomena`
> (`jagapadi.test` melayani `apps/web/dist`, jadi **build wajib** sebelum uji manual).

## Tujuan

Halaman `/fenomena` saat ini hanya berisi tabel dan paragraf (0 grafik), sehingga monoton dan sulit dibaca. Ubah
menjadi halaman analitik yang visual **tanpa menghilangkan satu pun informasi yang ada**, dan pastikan **grafik ikut
masuk ke ekspor XLSX dan ke PDF** untuk laporan ke BPS.

Keputusan yang sudah diambil pemilik produk:
1. Pustaka grafik: **Recharts** (bukan Chart.js/ECharts, bukan SVG manual).
2. Grafik **wajib** ikut di ekspor **XLSX** (grafik native Excel) dan **PDF**.
3. Pembaca: pimpinan *dan* statistisi → ringkasan visual di atas, tabel detail tetap ada di bawah (boleh dilipat,
   default terbuka untuk pemegang `reports.verify`, terlipat untuk `viewer`).

## Kondisi sekarang (sudah dicek)

### Frontend — `apps/web/src/pages/PhenomenaPage.tsx` (688 baris, satu komponen)
| Baris (perkiraan) | Isi |
|---|---|
| 39–100 | State filter (tahun, bulan, subround, triwulan, komoditas, kecamatan), tab, query `getPhenomenaSummary`, `getPdrbPhenomena`, `getMonitoring`, `getAccuracy`, `listPeriodClosures` |
| 134–149 | Tab: Rekap Fenomena · Fenomena PDRB · Evaluasi Akurasi · Monitoring Lapangan |
| 153–207 | Panel filter 6 dropdown (grid) |
| 209–282 | Panel **Status Periode** + form tutup/buka periode — tampil *sebelum* isi utama |
| 284–300 | Banner periode ditutup (snapshot) & banner merah **DATA KSA SIMULASI** |
| 312–340 | Cakupan wilayah: 3 kotak angka + **deretan chip 30 kecamatan blank-spot** |
| 342–404 | Tabel validasi silang KSA + panel anomali KSA lawas |
| 406–444 | Generator narasi (paragraf), tombol Salin / Unduh CSV / Unduh XLSX |
| 446–503 | Matriks 15 kolom × 31 kecamatan (mayoritas 0) |
| 505–536 | Tabel harga produsen vs HPP |
| 540–606 | Tab PDRB (kartu teks per subkategori, `perubahan` q-to-q/y-on-y sebagai teks) |
| 607–651 | Tab Monitoring: 4 `KpiCard` + tabel per kecamatan |
| 652–685 | Tab Akurasi: kartu + progress bar |

Komponen yang bisa dipakai ulang: `components/Panel.tsx`, `components/KpiCard.tsx` (tone `green|amber|blue`),
`components/MapView.tsx` (react-leaflet), `components/EmptyState.tsx`. Tipe di `lib/api.ts` ±848–935
(`PhenomenonMatrixRow`, `PhenomenonSummary`). Fungsi `num()` di halaman sudah menangani nilai tersupresi berupa
string (mis. `"<3"`). Token warna Tailwind memakai CSS variable (`tailwind.config.js`: `cta`, `sawah*`, `padi`,
`chip.*`, `kpi.*`, `tinta*`, `garis`, `panel*`) dengan mode gelap (`lib/theme.tsx`, `ThemeToggle`).
Belum ada pustaka grafik di `apps/web/package.json`. Rute di `apps/web/src/App.tsx:64` (tidak lazy).

### Backend — `apps/api`
| File | Isi |
|---|---|
| `app/Http/Controllers/Api/PhenomenonController.php` `summary()` ±138–286 | Menyusun payload ringkasan. `comparisonMatrices()` ±679 **sudah menghitung** matriks periode sebelumnya (`previous_regency`, `previous_label`) dan tahun lalu (`year_ago_regency`, `year_ago_label`), tetapi **hanya dipakai untuk teks narasi**, tidak dikirim sebagai angka. Viewer: `PrivacyService::applyAggregationThreshold()` menyupresi nilai kecil. |
| `PhenomenonController::exportXlsx()` + `app/Services/PhenomenonXlsxExportService.php` | 6 sheet (Metadata, Matriks Kecamatan, Data Mikro, Narasi, Anomali KSA, Fenomena PDRB) via `fromArray`; writer `IOFactory::createWriter($spreadsheet, 'Xlsx')` **tanpa** `setIncludeCharts(true)`. |
| `app/Models/District.php` | Kolom `geom` & `centroid` (PostGIS) ada tetapi `$hidden`; **belum ada endpoint GeoJSON kecamatan** (yang ada hanya SLS: `SlsController` dengan `ST_AsGeoJSON(ST_SimplifyPreserveTopology(...))`). |
| `app/Support/PhenomenonFilter.php` | Filter periode/komoditas/kecamatan + aturan status data & kepemilikan petugas — **wajib dipakai ulang** di endpoint baru. |
| `routes/api.php` ±127–141 | Rute `phenomena/*` dengan middleware `permission:dashboard.view` / `exports.generate`. |

Kondisi data nyata saat ini sangat sedikit (2026: 8 laporan, 1 terverifikasi, 1 kecamatan melapor; KSA = simulasi).
**Semua grafik wajib punya keadaan kosong yang rapi** (pesan + ikon, bukan sumbu kosong / NaN / grafik rusak).

## Rancangan tampilan yang diminta (tab "Rekap Fenomena")

Urutan dari atas ke bawah:

1. **Header** (judul, chip status data) + **bar filter ringkas yang menempel** (`sticky top-…`) berisi 6 filter yang
   sama, tampil satu baris di desktop, dapat dilipat di ponsel; tampilkan ringkasan filter aktif sebagai chip.
2. **Banner** periode ditutup & KSA simulasi — tetap ada (wajib, jangan dihapus), dibuat ringkas satu baris.
3. **Baris KPI (5 kartu)**: Total laporan · % terverifikasi · Kecamatan melapor `x/31` (cincin progres) · Luas
   terdampak setelah deduplikasi (Ha) · Jumlah anomali KSA (merah bila > 0). Kartu 1, 2, 4 menampilkan **badge
   perubahan** ▲/▼ vs periode sebelumnya dan vs tahun lalu (dari data `comparison`, lihat Backend 1).
4. **Grid 2 kolom (desktop) / 1 kolom (ponsel)**:
   - **Peta choropleth kecamatan** (Leaflet, GeoJSON dari Backend 2): warna = jumlah laporan (skala berurutan;
     abu-abu bergaris = blank-spot), penanda ⚠ untuk kecamatan beranomali KSA, tooltip nama + angka, klik =
     set filter kecamatan. Legenda wajib. Daftar chip blank-spot dipindah ke dalam `<details>` di bawah peta.
   - **Donat komposisi 6 domain** (OPT, Irigasi, Pupuk, Panen, Cuaca, Alsintan) dari baris `regency`.
5. **Grafik tren bulanan** (Backend 3): garis/area bertumpuk jumlah laporan per domain Jan–Des tahun terpilih,
   + garis tipis tahun lalu sebagai pembanding. Bulan yang dipilih di filter di-*highlight*.
6. **Grafik KSA vs lapangan**: batang horizontal per kecamatan — Puso KSA (Ha) vs luas terdampak lapangan
   terverifikasi (Ha); hanya kecamatan dengan salah satu nilai > 0, urut selisih terbesar. Di bawahnya tabel
   validasi silang KSA yang sudah ada (tetap).
7. **Harga produsen vs HPP**: batang per kualitas (GKP/GKG/lainnya) dengan `ReferenceLine` HPP; bila volume 0
   tampilkan keadaan kosong.
8. **Narasi sebagai kartu**: kartu Kabupaten Jember paling atas & lebih menonjol; angka & kata "naik/turun" di-*highlight*
   (▲ hijau / ▼ merah, tetap terbaca tanpa warna); tombol salin per kartu + "Salin semua"; tombol unduh CSV/XLSX/PDF.
9. **Matriks per kecamatan** (dapat dilipat): header dikelompokkan (Laporan | Luas | KSA | Ubinan & Harga), kolom
   kecamatan `sticky left-0`, kolom dapat diurutkan, sel diberi *heatmap* tipis per kolom, toggle
   **"Sembunyikan kecamatan tanpa data"** (default aktif), baris footer total kabupaten. Catatan luas mentah/dedup &
   `ksa_level_note` tetap.
10. **Status Periode** dipindah dari atas ke panel/drawer **"Kelola periode"** (tombol di header, hanya untuk
    `periods.close`); daftar periode tertutup tetap terlihat (ringkas) untuk semua. Ganti `window.prompt` buka-kembali
    dengan dialog kecil yang memvalidasi minimal 10 karakter.

Tab lain:
- **Monitoring Lapangan**: 4 KPI tetap; tambah batang *backlog* verifikasi per kecamatan (hanya > 0) dan batang
  median lag lapor vs lag verifikasi; baris `silent` tetap disorot merah di tabel.
- **Evaluasi Akurasi**: ganti progress bar dengan **dumbbell/titik ganda** internal vs BPS per indikator + label
  selisih %; badge ARAM/ATAP tetap.
- **Fenomena PDRB**: kartu per subkategori tetap; tampilkan `perubahan` (q-to-q, y-on-y, dst.) sebagai chip ▲/▼
  berwarna dan batang kecil `penyebab_rinci` (luas Ha per penyebab).

## Langkah implementasi

### Frontend
1. Pasang `recharts` versi stabil terbaru yang **mendukung React 19** (Recharts 3.x). Bila memakai 2.x dan muncul
   konflik `react-is`, gunakan `overrides` — tapi utamakan 3.x. Jangan pasang pustaka grafik lain.
2. Jadikan `PhenomenaPage` **lazy** (`React.lazy` + `Suspense` di `App.tsx`) agar Recharts masuk *chunk* terpisah.
   Pastikan PWA (`vite.config.ts` `globPatterns` `**/*.{js,…}`) tetap mem-precache chunk tsb sehingga halaman jalan offline.
3. Pecah `PhenomenaPage.tsx` menjadi komponen di `apps/web/src/components/phenomena/` (mis. `PhenomenaFilterBar`,
   `PhenomenaKpiRow`, `DistrictChoropleth`, `DomainDonut`, `MonthlyTrendChart`, `KsaGapChart`, `PriceVsHppChart`,
   `NarrativeCards`, `PhenomenaMatrixTable`, `PeriodManager`, plus komponen tab Monitoring/Akurasi/PDRB). Halaman
   induk hanya mengatur state & query. Logika transformasi data (komposisi domain, gap KSA, delta %, skala warna)
   taruh di fungsi murni `apps/web/src/lib/phenomenaCharts.ts` agar bisa diuji vitest.
4. **Warna grafik & mode gelap**: atribut SVG `fill`/`stroke` Recharts **tidak andal** dengan `var(--…)`. Buat hook
   `useChartColors()` yang membaca CSS variable via `getComputedStyle(document.documentElement)` dan memperbarui saat
   tema berganti (dengarkan perubahan dari `lib/theme.tsx`). Palet 6 domain harus aman untuk buta warna (cek
   kontras ≥ 3:1 terhadap `panel`), konsisten di donat, tren, peta, XLSX, dan PDF.
5. **Nilai tersupresi (viewer)**: nilai bisa berupa string `"<3"` atau `suppressed: true`. Grafik **tidak boleh**
   mem-*parse* menjadi angka; tampilkan sebagai "tersupresi" (arsir/abu-abu + tooltip), peta mewarnai abu-abu
   berpola. Jangan pernah menampilkan angka di bawah ambang.
6. **Aksesibilitas**: tiap grafik dibungkus `<figure>` dengan `<figcaption>`, `role="img"` + `aria-label` ringkasan,
   dan tombol "Lihat sebagai tabel" (atau tabel tersembunyi `sr-only`). Jangan mengandalkan warna saja.
7. **Responsif**: `ResponsiveContainer`, tinggi tetap per grafik; di 375 px tidak ada scroll horizontal halaman
   (tabel boleh scroll di dalam kontainernya). Animasi dimatikan bila `prefers-reduced-motion`.
8. **PDF** — tambah tombol **"Unduh PDF"** yang membuka rute baru `/fenomena/cetak?<filter yang sama>`:
   halaman cetak khusus (tanpa sidebar/AppShell) berisi kop (BPS Kabupaten Jember, periode, status data, banner KSA
   simulasi bila ada, tanggal cetak), KPI, peta, semua grafik tab Rekap, narasi, matriks (lanskap), dan catatan
   metodologi. Recharts dengan `isAnimationActive={false}`; panggil `window.print()` setelah semua query selesai &
   peta termuat (tunggu event `load` tile/GeoJSON, beri batas waktu). Tambah CSS `@media print` + `@page { size: A4
   landscape; margin: 12mm }` di `index.css`, `break-inside: avoid` untuk kartu/grafik, paksa palet terang saat cetak.
   Instruksikan pengguna (teks kecil) memilih "Simpan sebagai PDF". Jangan menambah dependency PDF di frontend.
9. Hapus kode lama yang tergantikan; jangan biarkan dua versi tampilan.

### Backend
1. **Angka perbandingan** — di `PhenomenonController::summary()` tambahkan field
   `comparison: { previous_label, year_ago_label, previous: {total_reports, verified_reports, affected_pest_ha,
   impacted_weather_ha, dedup_ha, reporting_districts}, year_ago: {…sama…} }` dari `comparisonMatrices()` yang sudah
   ada (jangan hitung ulang dengan query baru). Untuk snapshot periode ditutup, ambil dari snapshot bila tersedia;
   bila tidak, kirim `null` dan frontend menyembunyikan badge. Terapkan aturan privasi viewer yang sama.
2. **GeoJSON kecamatan** — endpoint baru `GET /api/v1/phenomena/district-geo` (auth + `permission:dashboard.view`)
   → `FeatureCollection` 31 kecamatan, properti `id, code, name`, geometri
   `ST_AsGeoJSON(ST_SimplifyPreserveTopology(geom, ?), 5)` (default toleransi ±0,001°, bisa `?simplify=`), di-cache
   (`Cache::remember`, invalidasi bila data wilayah diimpor ulang) dan header `Cache-Control: private, max-age=86400`.
   Kecamatan tanpa `geom` dikirim dengan `geometry: null` + fallback `centroid` (frontend tampilkan sebagai titik).
3. **Tren bulanan** — endpoint baru `GET /api/v1/phenomena/trend?year=&commodity=&district_id=&include_submitted=`
   (auth + `permission:dashboard.view`) → `{ year, months: [{month:1..12, total, pest, irrigation, fertilizer,
   harvest, weather, equipment, affected_ha}], previous_year: [...sama...] }`. **Wajib** memakai `PhenomenonFilter`
   (status data, kepemilikan petugas, komoditas, kecamatan) dan basis tanggal yang sama dengan `summary`
   (`event_date`/`report_date` sesuai aturan yang berlaku — cek implementasi agregasi yang ada, jangan buat aturan
   baru). Satu query agregat `GROUP BY` bulan × `report_type` (manfaatkan index komposit yang ada), bukan loop per
   bulan. Viewer: terapkan ambang agregasi/supresi.
4. **XLSX bergrafik** — di `PhenomenonXlsxExportService`:
   - Tambah sheet **"Grafik"** (posisi kedua setelah Metadata) berisi tabel bantu kecil + grafik native
     `PhpOffice\PhpSpreadsheet\Chart\*`: (a) batang total laporan per kecamatan, (b) pai/donat komposisi 6 domain
     kabupaten, (c) batang berkelompok Puso KSA vs luas terdampak lapangan per kecamatan, (d) garis tren bulanan
     (bila data tren dikirim ke payload), (e) batang harga per kualitas vs HPP.
   - Referensi sel ke sheet bernama dengan spasi wajib dikutip: `'Matriks Kecamatan'!$B$2:$B$32`. Lebih aman:
     tulis tabel bantu di sheet "Grafik" sendiri dan rujuk dari sana.
   - Wajib `$writer->setIncludeCharts(true);`. Sertakan judul, label sumbu (Ha / laporan / Rp per kg), legenda,
     dan catatan "KSA SIMULASI — bukan angka BPS" di sheet Grafik bila `is_simulated`.
   - Data kosong: grafik tetap dibuat dengan tabel bantu bernilai 0 + catatan "Belum ada data", jangan error.
   - Jaga kompatibilitas: 6 sheet lama tetap ada dengan nama & kolom yang sama (urutan sheet lama tidak berubah
     selain disisipi "Grafik").
5. Perbarui OpenAPI & tipe bersama: `composer openapi:export` (di `apps/api`) lalu `npm run sync-types` (root). Bila
   gagal, catat sebagai keterbatasan — **jangan** edit `packages/shared/src/api-types.d.ts` manual. Tambahkan tipe
   baru di `apps/web/src/lib/api.ts` (`PhenomenonComparison`, `DistrictGeoCollection`, `PhenomenonTrend`) + fungsi
   `getDistrictGeo()`, `getPhenomenaTrend()`.

## Test yang wajib ditambah / disesuaikan

Backend (`apps/api/tests/Feature/`):
1. `PhenomenonTrendTest`: 12 bulan selalu ada; hitungan per domain benar; filter komoditas/kecamatan berlaku; hanya
   terverifikasi kecuali `include_submitted`; petugas hanya data miliknya; viewer tersupresi; 401 tanpa login.
2. `DistrictGeoTest`: 31 fitur, properti `code/name`, geometri valid; 403/401 sesuai permission.
3. `PhenomenonTest`/`PhenomenonFilterTest`: `comparison` ada dengan angka sama dengan basis narasi; viewer tidak
   melihat angka di bawah ambang.
4. `PhenomenonXlsxExportTest`: file punya sheet "Grafik" dan entri `xl/charts/chart1.xml` (buka sebagai ZIP via
   `ZipArchive`), 6 sheet lama masih ada; ekspor dengan data kosong tetap 200.

Frontend (`apps/web`, vitest): uji fungsi murni `lib/phenomenaCharts.ts` (komposisi domain, gap KSA terurut, delta %
termasuk pembagi 0 → `null`, penanganan nilai tersupresi string) dan render keadaan kosong komponen grafik.

## Verifikasi (wajib, jalankan sendiri)

1. Backend:
   ```bash
   cd apps/api && php artisan test --filter="Phenomen|DistrictGeo|Privacy|Rbac"
   php artisan test            # seluruh suite; HealthCheckTest boleh gagal HANYA bila Redis lokal mati — sebutkan
   vendor/bin/pint --test && vendor/bin/phpstan analyse --no-progress
   ```
2. Web:
   ```bash
   cd apps/web && npx tsc --noEmit && npm run lint && npx vitest run && npm run build
   ```
3. Uji manual di `http://jagapadi.test/fenomena` (Ctrl+F5 bila service worker menyimpan versi lama), dengan akun
   superadmin/statistisi **dan** viewer (`viewer@jagapadi.test`):
   - Semua grafik tampil, terang & gelap; keadaan kosong rapi untuk tahun/kecamatan tanpa data.
   - Klik kecamatan di peta → filter berubah & seluruh grafik ikut.
   - Viewer: tidak ada angka di bawah ambang di grafik/peta/tooltip; panel "Kelola periode" tidak muncul.
   - 375 px: tidak ada scroll horizontal halaman; filter bisa dilipat.
   - Unduh XLSX → buka di Excel/LibreOffice: sheet "Grafik" berisi grafik yang terbaca, 6 sheet lama utuh.
   - Unduh PDF → dialog cetak muncul setelah semua grafik & peta siap; hasil A4 lanskap, tidak ada grafik terpotong
     antarhalaman, banner KSA simulasi ikut tercetak.
   - Mode offline (DevTools → Offline) setelah sekali dibuka: halaman & grafik tetap tampil dari cache.
4. Bandingkan ukuran chunk sebelum/sesudah (`npm run build` output) dan laporkan; bundel utama tidak boleh
   bertambah karena Recharts (harus di chunk lazy).

## Batasan

- Jangan ubah rumus/metodologi angka BPS (deduplikasi, validasi silang KSA, narasi, ambang privasi) — hanya
  penyajian dan endpoint agregasi baru yang memakai aturan yang sama.
- Jangan hapus informasi yang ada saat ini (semua tabel, catatan, banner tetap dapat diakses).
- Jangan menambah dependency selain `recharts`. Jangan commit kecuali diminta; jangan revert/stash perubahan lain.
- Ikuti gaya kode yang ada (Tailwind token, `Panel`, `KpiCard`, komentar & teks UI Bahasa Indonesia, PHP
  `declare(strict_types=1)`).

## Dokumentasi

Tambah entri `[UI-8] Visualisasi Rekap Fenomena (grafik, peta, ekspor XLSX/PDF bergrafik)` di
`docs/bps/CHANGELOG-BPS.md` dengan format yang sama seperti entri lain (Status, Masalah, Perubahan
Backend/Database/Frontend/Konfigurasi, API baru `GET /api/v1/phenomena/trend` & `GET /api/v1/phenomena/district-geo`
serta field `comparison`, Test, Cara verifikasi manual, Catatan/Keterbatasan — termasuk bahwa PDF dibuat via cetak
browser). Laporkan di akhir: daftar file yang diubah, hasil semua perintah verifikasi (apa adanya, termasuk yang
gagal), ukuran chunk, dan tangkapan layar halaman (terang, gelap, ponsel) bila memungkinkan.
