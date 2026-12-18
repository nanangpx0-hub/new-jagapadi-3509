# Analisis Akun Pengolah Data Dinas TPHP Kabupaten Jember

Disusun 18 Desember 2026; **implementasi P0–P2 selesai dan diuji pada klon database (18 Desember 2026).**

## 1. Sumber dan metode

- Sumber: `data/TPHP/Pengolah Data - Sheet1.pdf`, satu halaman berjudul "Pengolah Data Kabupaten Jember" (ekspor Google Sheet). Folder `data/` diabaikan git karena berisi data pribadi. Dokumen ini sengaja tidak memuat nama, email, atau nomor HP.
- Tabel diekstrak dan diperiksa di laptop ini. Hasilnya dicocokkan dengan tabel `districts` dan `users` di database lokal `jagapadi_v3`.
- Satu worker orkestra (OpenCode, read-only) menganalisis kode impor akun. Worker hanya menerima salinan kode git dan ringkasan anonim (nama kolom dan jumlah baris), tanpa isi data. Temuan pentingnya diperiksa ulang langsung di kode.

## 2. Isi data

| Tabel | Jumlah | Role yang diminta | Wilayah |
|---|---|---|---|
| Wilayah Kerja (Kabupaten) | 3 orang | `viewer` | Kabupaten (label: Timker, Dinas, Kabupaten) |
| Wilayah Kerja (Kecamatan) | 31 orang | `petugas` (pengirim laporan) | Satu orang per kecamatan |

Kolom: No, Wilayah Kerja, Nama, Email, No Hp.

**Hasil pemeriksaan mutu:**

| Pemeriksaan | Hasil |
|---|---|
| Nama kecamatan cocok dengan tabel `districts` | 31 dari 31; semua 31 kecamatan Jember terisi, tanpa kecamatan ganda |
| Email | Semua terisi dan valid, semuanya `gmail.com` |
| No HP | Semua terisi |
| Nama | 33 dari 34 baris memakai gelar setelah koma |
| Email yang sudah ada di sistem | 0 |
| Nama (tanpa gelar) yang sudah ada di sistem | 0 |
| **Orang yang sama di dua tabel** | **1 orang**: tercatat di tabel Kabupaten dan Kecamatan Umbulsari, dengan nama dan email yang sama |

Jadi ada 34 baris tetapi **33 akun unik**: 2 viewer, 30 petugas, dan 1 orang yang perlu diputuskan perannya.

## 3. Temuan pada sistem

1. **`petugas:import` akan menimpa sandi petugas TPHP.** Perintah itu mengganti sandi semua akun `petugas` yang bukan validator dan menghapus kewajiban ganti sandi (`PetugasImportCommand.php:123-131`). Setelah 31 petugas TPHP diimpor, menjalankan `petugas:import` untuk mitra KSA akan ikut mengubah sandi mereka.
2. **Satu akun tidak bisa memegang petugas dan viewer sekaligus.** Akun seperti itu diperlakukan sebagai petugas murni dan hanya melihat laporannya sendiri, sehingga akses viewer-nya hilang (`User::isFieldOfficerOnly`, `ReportController::reportScope`, `apps/web/src/lib/roles.ts`).
3. **Tidak ada atribut instansi.** Laporan petugas TPHP tercampur dengan laporan mitra KSA BPS di dashboard, peta, rekap, dan ekspor. Mereka juga ikut dihitung sebagai mitra di rekap beban kerja (`AnalyticsController::mitraWorkload`).
4. **Notifikasi peringatan BMKG** otomatis terkirim ke petugas aktif sesuai kecamatan tugasnya (`BmkgFetchAlerts.php:152-165`). Ini cocok untuk petugas kecamatan, tetapi sebaiknya diketahui Dinas.
5. **Validasi laporan TPHP** saat ini dilakukan pengawas KSA, operator, atau admin BPS, karena semua laporan berstatus Dikirim masuk antrean yang sama.
6. **Viewer TPHP** hanya melihat laporan yang sudah divalidasi, tanpa data pribadi pelapor, dan tidak bisa memakai aplikasi Android.
7. **Format PDF tidak cocok untuk impor berulang.** Perintah impor yang ada membaca Excel (PhpSpreadsheet).

## 4. Rekomendasi

### P0: sebelum impor

1. **Lindungi akun TPHP dari `petugas:import`.** Batasi sinkronisasi sandinya agar tidak menyentuh akun TPHP, atau jadikan opsional. Tes `PetugasImportCommandTest` diperbarui.
2. **Tambahkan atribut instansi** pada `users`, misalnya `institution` dengan nilai `bps` (bawaan) atau `dinas_tphp`. Atribut ini juga dipakai untuk P0 nomor 1.
3. **Putuskan peran orang yang ada di dua tabel.** Saran: `petugas` Umbulsari, karena dari sisi data dia pengirim laporan. Pimpinan Dinas yang lain tetap menjadi viewer.

### P1: impor

4. **Perintah `tphp:import`** mengikuti pola `pengawas:import`:
   - Sumber Excel atau CSV. Minta unduhan Excel dari Google Sheet aslinya, atau ubah PDF ini menjadi Excel di laptop (tetap di folder `data/`).
   - Peran ditentukan dari judul tabel: Kabupaten menjadi `viewer`, Kecamatan menjadi `petugas` dengan kecamatan tugas.
   - Kecamatan dicocokkan ke tabel `districts`; nilai yang tidak cocok menggagalkan seluruh impor.
   - Email dinormalkan ke huruf kecil. Nomor HP disimpan ke `users.phone` dalam format `08…`.
   - Ada `--dry-run`, satu transaksi, dan catatan audit.
   - Sandi awal bersama diminta lewat prompt atau environment, dan wajib diganti saat login pertama.
   - Akun yang sudah ada tidak ditimpa sandi atau perannya.
5. **Uji di lokal dulu**, lalu jalankan di server dengan `--dry-run` sebelum impor sungguhan.
6. **Keluarkan petugas TPHP dari rekap beban kerja mitra**, dan tambahkan filter instansi pada daftar laporan, rekap, dan ekspor.
7. **Akun dummy Dinas TPHP di produksi** tidak diperlukan lagi setelah akun nyata ada. Hapus dengan `akun:dummy-tphp --purge`.

### P2

8. Bila nanti diperlukan, batasi petugas agar hanya melapor di kecamatan tugasnya. Saat ini kecamatan tugas hanya dipakai untuk notifikasi.
9. Bila viewer Dinas juga perlu melihat laporan petugas TPHP sebelum divalidasi, diperlukan lingkup data per instansi.
10. Perbarui `PRD.md` (matriks peran) dan panduan pengguna dengan peran Dinas TPHP.

## 5. Keputusan yang dibutuhkan

1. Peran orang yang tercatat di tabel Kabupaten dan Kecamatan Umbulsari: petugas atau viewer?
2. Siapa yang memvalidasi laporan petugas TPHP: pengawas KSA BPS seperti sekarang, atau validator dari Dinas?
3. Apakah Dinas setuju petugasnya menerima notifikasi peringatan BMKG?
4. Bagaimana sandi awal disampaikan ke 33 orang (saran: satu sandi awal lewat jalur pribadi, wajib diganti saat login pertama)?

## 6. Catatan orkestra

Laporan worker analisis awal (`%TEMP%\orchestra\out-tphp-import\`) dan implementasi (`%TEMP%\orchestra\out-tphp-write\FINAL-REPORT.md`) tidak ikut repositori.

---

## 7. Keputusan & Implementasi P0–P2 (18 Desember 2026)

### Keputusan pemilik sistem

| Pertanyaan | Keputusan |
|---|---|
| Orang di dua tabel (Kabupaten & Kec. Umbulsari) | **Dobel role (`petugas` + `viewer`)** dengan kecamatan tugas Umbulsari, disertai lingkup data gabungan |
| Validator laporan petugas Dinas TPHP | Pengawas KSA / Operator / Admin BPS (antrean validasi sama) |
| Notifikasi peringatan dini BMKG | Aktif untuk petugas TPHP sesuai kecamatan tugasnya |
| Sumber impor | `data/TPHP/Pengolah Data - Sheet1.pdf` dikonversi lokal menjadi `data/TPHP/Pengolah Data.xlsx` |

### Ringkasan implementasi

| Paket | Perubahan utama | Berkas utama |
|---|---|---|
| **P0.1** Atribut instansi | Kolom `users.institution` (`bps` bawaan, `dinas_tphp`), filter & form Manajemen Pengguna, dan `DummyTphpCommand` | `2026_12_18_000001_add_institution_to_users_table.php`, `User.php`, `AuthController.php`, `UserController.php`, `UsersPage.tsx`, `Models.kt`, `Account.kt` |
| **P0.2** Proteksi `petugas:import` | Sinkronisasi sandi dan pembaruan di `petugas:import` dibatasi ke `institution = bps` dan non-`viewer` (baik loop per-baris maupun loop sinkronisasi) | `PetugasImportCommand.php`, `PetugasImportCommandTest.php` |
| **P0.3** Lingkup gabungan dobel role | `petugas`+`viewer` melihat semua laporannya sendiri (utuh) + laporan resmi orang lain (disaring `PrivacyService`), ekspor mikrodata tetap hanya miliknya; aplikasi Android & web selaras mengecualikan role global | `User.php`, `ReportController.php`, `PhenomenonController.php`, `PestClusterController.php`, `StrategicDataController.php`, `OptProposalController.php`, `BpsRegionalStat.php`, `roles.ts`, `AppShell.tsx`, `ReportsPage.tsx`, `MobileReportsPage.tsx`, `Models.kt`, `Reference.kt`, `ReportList.kt`, `MapReports.kt`, `Home.kt`, `ReportAccessTest.kt` |
| **P1.4** Perintah `tphp:import` | Impor Excel/CSV 2 seksi tabel, gabung email sama jadi dobel role, normalisasi HP `08…`, validasi ketat seluruh baris sebelum transaksi, `--dry-run`, `--redact-output`, audit log | `TphpImportCommand.php`, `TphpAccountTest.php` |
| **P1.5** Eksklusi rekap mitra & filter | Petugas `dinas_tphp` dikecualikan dari `mitraWorkload`; filter `?institution=` tersedia di daftar & metrik laporan | `AnalyticsController.php`, `ReportController.php`, `ReportsPage.tsx` |
| **P2** Dokumentasi | Pembaruan matriks peran, alur dobel role, dan panduan pengguna (web & Android) | `docs/PRD.md`, `docs/PANDUAN-PENGGUNA-PETUGAS-PENGAWAS.md`, `docs/ANALISIS-AKUN-DINAS-TPHP.md`, `apps/android/README.md` |

### Verifikasi Menyeluruh & Audit Orkestra Tahap 2

- **Orkestra tahap 2** (`%TEMP%\orchestra\out-tphp-phase2\FINAL-REPORT.md`): sinkronisasi 8 berkas modul `apps/android` (`android-tphp-sync`) dan audit QA lintas-layer (`cross-layer-tphp-qa`) serta penguatan pengecualian `viewer` di `PetugasImportCommand` dan role global di `roles.ts` / `Models.kt`.
- **Backend (`apps/api`):** `pint --test` lulus, `composer analyse` (PHPStan `129/129`) 0 error, suite terfokus (`HealthCheckTest`, `PetugasImportCommandTest`, `TphpAccountTest`) lulus `15 passed (129 assertions)` dengan Redis aktif; suite penuh `php artisan test` pada `jagapadi_v3` sebelumnya lulus `359` tes, dan 3 kelas tes yang memakai kredensial seeder `petugas@jagapadi.test` (`AuthTokenLifecycleTest`, `ReportDraftEditAndSessionTest`, `UjiDummyCommandTest`) terverifikasi lulus `7 passed (69 assertions)` pada klon DB sementara `jagapadi_v3_phpunit_clone` yang langsung dihapus (`dropdb`).
- **Frontend Web (`apps/web`):** `typecheck`, `lint`, `vitest` (`23` berkas / `78` tes), dan `npm run build` (`2263` modul → `apps/web/dist/`) seluruhnya lulus.
- **Android (`apps/android`):** `./gradlew.bat testDebugUnitTest assembleDebug --no-daemon` berstatus `BUILD SUCCESSFUL` dengan `34` unit test JUnit (`ApiClientTest`, `OutboxTest`, `ReportAccessTest`, `ReportDraftTest`) lulus dan `app-debug.apk` terbentuk.
- **Penghapusan Wajib Ganti Sandi Paksa (18 Desember 2026):** Atas keputusan pemilik sistem, fitur wajib ganti kata sandi saat login pertama / reset sandi (`EnsurePasswordChanged` blok `password_change_required`, redirect ke `/akun`, banner peringatan di `AkunPage.tsx`, dan layar kunci `ChangePasswordScreen(forced = true)` di Android) telah **dihapus**. Migrasi `2026_12_18_000002_disable_forced_password_change_on_users.php` mereset `must_change_password = false` di DB, sementara ganti kata sandi sukarela via menu **Akun** tetap dipertahankan.

### Hasil uji pada klon database (`jagapadi_v3_tphp_clone`)

- Konversi lokal PDF → `data/TPHP/Pengolah Data.xlsx`: `3` baris Kabupaten + `31` baris Kecamatan = `34` baris sumber, `33` akun unik (`2` viewer murni, `30` petugas murni, `1` dobel role di Kecamatan Umbulsari), seluruh `31` kecamatan cocok.
- Impor ke klon DB (`tphp:import --dry-run --redact-output` & impor nyata): `33` dibuat, `0` gagal.
- Uji login API (`1` viewer, `1` petugas, `1` dobel role): ketiga akun login dengan sandi awal, wajib ganti sandi (`must_change_password = true`), lalu berhasil login ulang dengan sandi baru.
- Uji siklus laporan & privasi pada klon:
  - Petugas TPHP mengirim laporan uji (`201`, `Submitted`); belum terlihat oleh viewer maupun dobel role lain.
  - Akun dobel role membuat draf sendiri (`201`), melihat draf sendiri lengkap beserta `notes`, melihat laporan resmi orang lain dengan `notes` & PII tersaring.
  - Validator BPS memverifikasi laporan petugas TPHP (`200`, `Diverifikasi`), lalu laporan tampil ter-sanitasi pada viewer dan akun dobel role.
  - `GET /api/v1/analytics/mitra-workload`: `0` akun `dinas_tphp` di dalam rekap beban kerja mitra.
- Klon `jagapadi_v3_tphp_clone` langsung dihapus (`dropdb`) setelah uji selesai; database lokal `jagapadi_v3` tidak diubah.

### Perintah di PC server produksi

Setelah kode terbaru diambil (`git pull`) dan berkas Excel `data\TPHP\Pengolah Data.xlsx` ditempatkan di server:

```powershell
cd C:\laragon\www\new-jagapadi-3509\apps\api
php artisan migrate --force
php artisan optimize:clear
php artisan tphp:import "C:\laragon\www\new-jagapadi-3509\data\TPHP\Pengolah Data.xlsx" --dry-run
php artisan tphp:import "C:\laragon\www\new-jagapadi-3509\data\TPHP\Pengolah Data.xlsx"
```

Setelah akun nyata Dinas TPHP terverifikasi berjalan di produksi, hapus akun dummy pelatihan:

```powershell
cd C:\laragon\www\new-jagapadi-3509\apps\api
php artisan akun:dummy-tphp --purge
```
