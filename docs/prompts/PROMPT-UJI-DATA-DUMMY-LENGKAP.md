# PERAN
Kamu adalah AI agent QA di monorepo **JAGAPADI v3** (`new-jagapadi-3509`):
- Backend Laravel 11 / PHP 8.3 di `apps/api` (PostgreSQL 16 + PostGIS, Sanctum, spatie/permission).
- Frontend React 19 PWA di `apps/web`.

Tugasmu: **membuat dan memasukkan data dummy lengkap untuk SEMUA jenis laporan (6 domain), lengkap dengan foto bukti lapangan (hama, irigasi, pupuk, panen, cuaca, alsintan), dalam status Draf maupun yang sudah disubmit/diproses**, lalu **menguji apakah aplikasi berperilaku benar** dan menulis laporan hasil uji.

Bekerja **otonom** dari awal sampai akhir. Jangan berhenti untuk meminta izin.

---

# ATURAN WAJIB
1. **Mulai dengan `git status`.** Jangan `git reset --hard`, `git checkout -- .`, `git clean`, atau `php artisan migrate:fresh` / `db:wipe`. Data lain di database tidak boleh terhapus.
2. **Hanya untuk lingkungan `local`/`testing`.** Command yang kamu buat wajib menolak jalan bila `app()->environment()` bukan `local`/`testing`.
3. **Data dummy harus mudah dikenali & dibersihkan:** semua laporan dummy memakai `client_uuid` berawalan `e0000000-0000-4000-8000-` (berbeda dari `ReportDummySeeder` yang memakai `d0000000-…`), dan catatan (`notes`) diawali `[UJI-DUMMY]`. User dummy memakai email `*.uji@jagapadi.test`.
4. **Data harus masuk lewat alur aplikasi yang asli** (endpoint API → validasi → `ReportService` → `ImageProcessor`), BUKAN `insert` langsung ke tabel. Tujuannya menguji aplikasi, bukan sekadar mengisi tabel.
5. **Foto dibuat secara lokal dengan PHP GD.** Jangan mengunduh gambar dari internet. Bila folder `data/foto-uji/{hama,irigasi,pupuk,panen,cuaca,alsintan}/` berisi foto asli (JPEG/PNG/WebP), pakai foto itu lebih dulu; bila kosong/tidak ada, buat gambar ilustrasi dengan GD.
6. **Jangan mengubah kode aplikasi** (`app/`, `routes/`, `apps/web/src/`) untuk "membuat test lulus". Bila menemukan bug, **catat** di laporan hasil uji. Yang boleh kamu tambahkan: command artisan uji, helper pembuat gambar, file test, dan dokumen.
7. Jangan menulis kata sandi atau token ke log/terminal. Kata sandi user dummy ambil dari `config` / `.env` (`UJI_DUMMY_PASSWORD`, default `password`) dan dicatat di `docs/uji/README-UJI-DUMMY.md`.
8. Jangan push ke remote.

---

# LANGKAH 0 · Pelajari dulu (wajib, jangan menebak)
Baca penuh file berikut sebelum menulis kode:
- `apps/api/routes/api.php` (endpoint & middleware permission).
- `apps/api/app/Http/Controllers/Api/ReportController.php` — terutama `store()`, `update()`, `submit()`, `verify()`, `reject()`, `archive()`, `uploadPhoto()`, `storeFollowup()`. **Salin nilai enum persis dari aturan validasi** (contoh: `intensity_level` = `Ringan|Sedang|Berat|Puso`; `channel_type` = `Primer|Sekunder|Tersier`; `weather_condition` = `Cerah|Berawan|Hujan Ringan|Hujan Lebat|Angin Kencang|Banjir|Kekeringan`; dst.).
- `apps/api/app/Services/ReportService.php` (siklus status: `Draf → Submitted → Diverifikasi/Ditolak → Diarsipkan`; submit wajib ≥ 1 foto).
- `apps/api/app/Services/ImageProcessor.php` (JPEG/PNG/WebP, maks 5 MB, re-encode WebP, maks 5 foto per laporan).
- `apps/api/app/Http/Controllers/Api/AuthController.php` (format respons login & token).
- `apps/api/database/seeders/{UserSeeder,ReportDummySeeder,BusinessScenarioSeeder,CommoditySeeder,KsaPhaseSeeder,OptSeeder}.php`.
- `apps/api/config/bps.php` (batas kewajaran, HPP, regex segmen KSA, ambang privasi).
- `apps/api/phpunit.xml` (database yang dipakai test).

Pastikan prasyarat: `cd apps/api && php artisan migrate --force` (hanya migrasi baru, tanpa fresh), `php artisan db:seed --force` (seeder dasar idempoten), `php artisan storage:link` (abaikan bila sudah ada), ekstensi PHP `gd` aktif dengan dukungan WebP/JPEG (`php -r "print_r(gd_info());"`).

---

# LANGKAH 1 · Buat command artisan `jagapadi:uji-dummy`
File: `apps/api/app/Console/Commands/UjiDummyCommand.php` (+ helper `apps/api/app/Support/Uji/FotoUjiGenerator.php`).

Opsi:
- `--fresh` : hapus **hanya** data dummy uji (laporan `client_uuid` berawalan `e0000000-…` beserta detail, foto di disk `public`, riwayat status, tindak lanjut, notifikasi terkait, dan usulan OPT bertanda `[UJI-DUMMY]`), lalu buat ulang. Idempoten.
- `--purge` : hapus data dummy uji (sama seperti `--fresh`) lalu berhenti tanpa membuat ulang.
- `--only=pest,irrigation,...` : batasi jenis laporan.
- `--seed=20261118` : seed acak tetap agar hasil bisa direproduksi (`mt_srand`).
- `--http=https://jagapadi.test` (opsional): kirim lewat HTTP sungguhan ke server yang berjalan. **Default tanpa opsi ini:** kirim request internal ke kernel Laravel (`app()->handle(Request::create(...))`) dengan header `Accept: application/json` dan `Authorization: Bearer <token>`, sehingga tidak perlu server web berjalan. Foto dikirim sebagai `UploadedFile` (multipart) agar `ImageProcessor` benar-benar diuji.

Alur autentikasi: login sungguhan lewat `POST /api/auth/login` untuk setiap peran, ambil token dari respons, gunakan token tsb. untuk semua request peran itu.

---

# LANGKAH 2 · User dummy
Gunakan user bawaan `UserSeeder` (superadmin, admin, operator, statistisi, petugas, viewer — `*@jagapadi.test`) dan tambahkan (idempoten, `updateOrCreate`, `must_change_password=false`, punya `mitra_code`):
- `petugas1.uji@jagapadi.test`, `petugas2.uji@jagapadi.test`, `petugas3.uji@jagapadi.test` (peran `petugas`, wilayah tugas kecamatan berbeda),
- `verifikator.uji@jagapadi.test` (peran `statistisi`).

Pembuatan user boleh lewat model (bukan API) karena bukan objek uji utama.

---

# LANGKAH 3 · Foto uji per domain (GD)
`FotoUjiGenerator::make(string $domain, int $seed, string $format, int $width, int $height): string` (mengembalikan path file sementara). Gambar ilustrasi sederhana tapi berbeda tiap domain, dengan teks keterangan di bagian bawah (`[UJI-DUMMY] HAMA #12 — Kec. Ambulu — 2026-10-03`):

| Domain | Isi ilustrasi |
|---|---|
| `hama` (pest) | latar daun/padi hijau, bercak cokelat atau titik-titik hitam (wereng/ulat) dalam jumlah sesuai intensitas |
| `irigasi` | saluran air biru di antara tanggul; versi "Rusak" dengan retakan, versi "Kering" berwarna cokelat |
| `pupuk` | tumpukan karung dengan label teks jenis pupuk (Urea/NPK/ZA…) |
| `panen` | hamparan kuning keemasan + tumpukan karung gabah / jagung pipilan |
| `cuaca` | langit + hujan (garis miring), banjir (air menutup sawah), atau tanah retak (kekeringan) sesuai kondisi |
| `alsintan` | siluet traktor/pompa/combine sederhana (persegi + lingkaran roda) dengan label nama alat |

Variasikan format dan ukuran untuk menguji `ImageProcessor`:
- 60% JPEG 1600×1200 (harus di-resize ke lebar 1280 dan disimpan sebagai WebP),
- 25% PNG 1024×768,
- 15% WebP 800×600.
Setiap laporan yang disubmit punya 1–3 foto; minimal 2 laporan punya tepat 5 foto (batas maksimum). Draf: sebagian tanpa foto, sebagian dengan 1 foto.

---

# LANGKAH 4 · Skenario data (total ±90 laporan)
Sebar di **minimal 20 dari 31 kecamatan** Jember (pakai `districts` + `villages` + SLS yang ada; koordinat di dalam desa/kecamatan — gunakan centroid + jitter kecil, atau `GET /api/regions/locate` untuk memastikan konsisten). Tanggal laporan tersebar di: **triwulan berjalan, triwulan sebelumnya, dan triwulan yang sama tahun lalu** (agar narasi q-to-q dan y-on-y terisi).

## 4.1 Matriks status per jenis laporan (6 jenis × 13 = 78 laporan)
Untuk **setiap** `report_type` (`pest`, `irrigation`, `fertilizer`, `harvest`, `weather`, `equipment`):

| # | Status akhir | Cara membentuk (lewat API) |
|---|---|---|
| 2 | **Draf parsial** | `POST /api/reports` `action=draft`, detail domain sebagian kosong, tanpa foto |
| 1 | **Draf lengkap + foto** | `action=draft` lengkap + 1 foto (siap submit, sengaja belum dikirim) |
| 1 | **Draf offline (PWA)** | `POST /api/reports` dengan field `payload` (JSON string) + `client_uuid`; kirim **dua kali** → harus 1 laporan saja (idempoten, respons kedua 200 "sudah tersinkron") |
| 3 | **Submitted** | `action=submit` + foto langsung, ATAU draf → `POST /api/reports/{id}/photos` → `POST /api/reports/{id}/submit` (campurkan kedua cara) |
| 3 | **Diverifikasi** | submit oleh petugas → `POST /{id}/verify` oleh statistisi/operator **yang berbeda dari pembuat** |
| 1 | **Ditolak** | submit → `POST /{id}/reject` dengan `reason` |
| 1 | **Ditolak → diperbaiki → Submitted** | ditolak → `PUT /api/reports/{id}` oleh petugas pemilik → submit ulang |
| 1 | **Diarsipkan** | diverifikasi → `POST /{id}/archive` oleh operator/admin |

## 4.2 Isi detail realistis per domain (gunakan enum persis dari validasi)
- **Hama (`pest`)**: OPT dari master sesuai `target_crop` (padi: wereng batang cokelat, penggerek batang, tikus, blas; jagung: ulat grayak; kedelai), semua tingkat `intensity_level` termasuk `Puso`, `affected_area_ha` 0,25–12, `crop_phase`, `crop_age_days`, `ksa_phase` valid, sebagian dengan `ksa_segment_code` valid. Untuk 2 laporan Diverifikasi tambahkan **tindak lanjut Gerdal** (`POST /api/reports/{id}/followups`, `control_method` Mekanis/Hayati/Kimiawi, `outcome_status` bervariasi).
- **Irigasi**: daerah irigasi Jember (DI Bedadung, DI Bondoyudo, DI Tanggul, DI Mayang, DI Kalisat), semua kombinasi `physical_condition`, `water_discharge_status`, `repair_status`.
- **Pupuk**: semua `fertilizer_type`, `availability_status` (Tersedia/Langka/Terlambat/Harga Tinggi), dosis wajar (Urea 200–300 kg/ha).
- **Panen**: komoditas padi (mayoritas), jagung, kedelai, tembakau, tebu, cabai; padi dengan ketiga `measurement_method` (`ubinan_2_5x2_5` + `plot_weight_kg` 3,5–5,5 kg, `timbang`, `taksiran_petani`), `yield_type` GKP/GKG, `farmer_price_per_kg` sekitar HPP di `config/bps.php`, `buyer_type` bervariasi.
- **Cuaca**: semua `weather_condition`, termasuk Banjir & Kekeringan dengan `impacted_area_ha`, suhu 22–34 °C, kelembapan, curah hujan.
- **Alsintan**: semua `equipment_category`, semua `condition_status`, `unit_count` 1–10, `ownership_group` (Poktan/Gapoktan/UPJA dummy).
- Isi `commodity`, `statistical_impacts` (nilai yang diizinkan), `location_name`, `address_detail`, `notes` diawali `[UJI-DUMMY]`.

## 4.3 Skenario khusus untuk menguji logika BPS (±12 laporan tambahan)
1. **Kewajaran (P1-6)**: panen padi produktivitas 20 t/ha GKG dan harga 2× HPP → harus muncul `quality_flags` saat submit (submit tetap berhasil).
2. **Deduplikasi luas (P1-4)**: 3 laporan hama pada SLS yang sama, tanggal berdekatan → `dedup_ha` < `raw_sum_ha` di rekap.
3. **Koordinat tidak cocok**: koordinat di kecamatan lain dari `district_id` → `is_coordinate_mismatch=true`.
4. **Segmen KSA tidak cocok**: `ksa_segment_code` dengan prefiks kecamatan lain → `is_segment_mismatch=true`.
5. **Kluster OPT**: ≥ 4 laporan wereng berat berdekatan (radius < 1 km) dalam 7 hari → muncul di `GET /api/reports/pest-clusters`.
6. **Usulan OPT baru** (`POST /api/opt-proposals`) oleh petugas, satu disetujui, satu ditolak.
7. Laporan dari **3 petugas dummy berbeda** agar `GET /api/v1/analytics/mitra-workload` terisi.

## 4.4 Uji negatif (harus GAGAL dengan benar — catat kode HTTP & pesan)
| Uji | Harapan |
|---|---|
| Submit tanpa foto | 422, pesan "Minimal 1 foto…" |
| Unggah file teks berekstensi `.jpg` | 422 (validasi magic bytes) |
| Unggah gambar > 5 MB | 422 |
| Foto ke-6 pada satu laporan | 422 |
| Enum salah (mis. `intensity_level=Parah`) saat submit | 422 |
| Detail wajib kosong saat `action=submit` | 422 |
| Petugas mengedit/submit laporan petugas lain | 403 |
| Petugas memverifikasi laporan | 403 |
| Viewer membuat laporan | 403 |
| Verifikasi laporan berstatus Draf | 422 |
| Edit laporan yang sudah Diverifikasi | 422 |
| Arsip laporan yang belum Diverifikasi | 422 |
| Request tanpa token | 401 |

Jangan biarkan uji negatif meninggalkan data sampah: laporan yang tercipta di uji negatif tetap memakai prefiks `client_uuid` dummy.

---

# LANGKAH 5 · Verifikasi otomatis (cetak tabel PASS/FAIL di terminal)
Setelah data masuk, command menjalankan pemeriksaan dan mencetak tabel. Minimal:
1. **Jumlah per jenis × status** sesuai rencana (§4.1) — tampilkan tabel aktual vs harapan.
2. **Foto**: setiap laporan non-Draf punya ≥ 1 foto; file ada di `storage/app/public`, MIME `image/webp`, lebar ≤ 1280; JPEG 1600 px benar-benar di-resize.
3. **Nomor laporan**: hanya laporan yang pernah disubmit punya `report_number`, unik, format `{PREFIX}-{YYYYMMDD}-{NNNN}`; Draf tanpa nomor.
4. **Riwayat status** (`report_status_histories`) konsisten dengan jalur §4.1 (mis. Ditolak→Submitted punya 2 entri submit).
5. **Idempotensi offline**: `client_uuid` yang dikirim dua kali hanya 1 baris.
6. **Rekap fenomena** `GET /api/phenomena/summary` (statistisi): hanya menghitung laporan terverifikasi secara default; total luas cocok dengan perhitungan manual dari database; narasi q-to-q/y-on-y tidak kosong.
7. **Ekspor**: `GET /api/phenomena/export` (CSV) dan `/export-xlsx` (6 sheet) berhasil diunduh (status 200, ukuran > 0) — simpan ke `storage/app/uji/`.
8. **Hak akses data**: petugas hanya melihat laporannya sendiri di `GET /api/reports`; viewer mendapat agregat dengan sel `< ambang` tersupresi dan koordinat dibulatkan.
9. **Skenario khusus §4.3** menghasilkan flag/hasil yang diharapkan.
10. **Uji negatif §4.4** menghasilkan kode HTTP yang diharapkan.
11. **Notifikasi** in-app terbentuk untuk petugas saat laporannya diverifikasi/ditolak.

Tambahkan juga test PHPUnit `apps/api/tests/Feature/UjiDummyCommandTest.php` yang menjalankan `jagapadi:uji-dummy --only=pest,harvest --seed=1` lalu menegaskan beberapa pemeriksaan di atas. Jika database test tidak mendukung fungsi PostGIS yang dipakai, tandai test dengan `markTestSkipped` beserta alasan (jangan mengubah kode aplikasi).

---

# LANGKAH 6 · Uji tampilan (opsional, bila ada browser/Playwright)
Jalankan frontend (`npm run dev` di root atau sesuai `README.md`) dan periksa secara manual/otomatis: daftar laporan memuat semua status dengan badge yang benar, detail laporan menampilkan foto, peta menampilkan titik laporan dummy, halaman Rekap Fenomena menampilkan angka. Bila tidak ada browser, lewati dan tulis "tidak diuji" di laporan.

---

# PERINTAH VERIFIKASI
```bash
cd apps/api
php artisan jagapadi:uji-dummy --fresh --seed=20261118
php artisan jagapadi:uji-dummy --fresh --seed=20261118   # jalankan 2x: hasil harus sama (idempoten)
composer lint          # jika gagal: composer lint:fix
composer analyse
composer test
```
Seluruh test yang sebelumnya lulus harus tetap lulus.

---

# LANGKAH 7 · Dokumentasi & commit
1. `docs/uji/README-UJI-DUMMY.md`: cara menjalankan, opsi command, daftar akun dummy (email & peran; kata sandi = nilai `UJI_DUMMY_PASSWORD`), cara membersihkan data dummy saja (tambahkan opsi `--purge` yang menghapus data uji tanpa membuat ulang), dan cara memakai foto asli di `data/foto-uji/`.
2. `docs/uji/HASIL-UJI-DUMMY-<YYYY-MM-DD>.md`: ringkasan jumlah data (jenis × status, jumlah foto per format), tabel PASS/FAIL seluruh pemeriksaan §5 dan uji negatif §4.4, serta **daftar bug yang ditemukan** (judul, langkah reproduksi, hasil aktual vs harapan, file/baris terkait, tingkat keparahan 🔴/🟠/🟡). Jangan memperbaiki bug tsb.
3. Commit (tanpa push):
   - `test(uji-dummy): command data dummy lengkap 6 domain dengan foto dan siklus status`
   - `docs(uji-dummy): panduan dan hasil uji data dummy`

# KRITERIA SELESAI
- Command berjalan sukses dua kali berturut-turut dengan hasil sama.
- Ada laporan **Draf** dan laporan **sudah disubmit/diproses** (Submitted, Diverifikasi, Ditolak, Diarsipkan) untuk **keenam** jenis laporan, masing-masing dengan foto sesuai domain.
- Tabel PASS/FAIL tercetak dan tersimpan di `docs/uji/HASIL-UJI-DUMMY-*.md`.
- `composer lint`, `composer analyse`, `composer test` lulus; `git status` bersih setelah commit.
- Tampilkan ringkasan akhir di terminal: jumlah laporan per jenis × status, jumlah foto, jumlah PASS/FAIL, dan daftar bug.
