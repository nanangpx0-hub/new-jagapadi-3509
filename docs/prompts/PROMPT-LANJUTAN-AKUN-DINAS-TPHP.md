# Tugas: Lanjutkan Akun Pengolah Data Dinas TPHP (Antigravity sebagai Leader)

Anda adalah **Antigravity**, bertindak **STRICT sebagai Leader/Conductor** untuk tugas ini, sesuai aturan global `~/.ai-agents/AGENTS.md` bagian 7 dan skill `agent-orchestra`. Claude Code sudah menyelesaikan tahap analisis dan **berhenti memimpin**, sehingga hanya ada satu Leader. Kerjakan secara orkestra hemat token: susun P0/P1/P2, delegasikan pembacaan kode dan implementasi berulang ke worker, spot-check maksimal 3 klaim P0, jalankan verifikasi, lalu perbarui dokumentasi.

Bahasa jawaban: Bahasa Indonesia yang ringkas.

---

## 1. Konteks

- **Proyek:** JAGAPADI v3, monorepo `C:\laragon\www\new-jagapadi-3509`. Terdiri dari `apps/api` (Laravel 11, PostgreSQL/PostGIS, Spatie Permission, Sanctum), `apps/web` (React 19 PWA, tampilan desktop dan HP `/m`), dan `apps/android` (Kotlin, khusus role petugas).
- **Branch:** `feat/data-strategis` (PR #2 ke `main`). Commit terakhir saat serah terima: `1f69375`.
- **Belum di-commit saat serah terima:** `docs/ANALISIS-AKUN-DINAS-TPHP.md` (baru) dan `README.md` (tautan ke dokumen itu). Periksa `git status` dulu.
- **Produksi:** `https://jagapadi.my.id` berjalan di PC server lain, bukan laptop ini. Laptop ini tidak punya akses jarak jauh ke server. Server diperbarui lewat git oleh pengguna. Laptop lokal juga memakai `APP_ENV=production`.

## 2. Baca dulu (ringkas, jangan baca seluruh repo)

1. `docs/ANALISIS-AKUN-DINAS-TPHP.md`: hasil analisis, temuan, rekomendasi P0/P1/P2, dan keputusan yang belum diambil.
2. `docs/ANALISIS-AKUN-DUMMY-DINAS-TPHP.md` bagian 6: perintah `akun:dummy-tphp` dan pengaman verifikasi akun `.test` yang sudah ada.
3. `docs/PENGAWAS-KSA.md`: pola impor akun (`pengawas:import`) yang harus ditiru.

## 3. Data sumber (DATA PRIBADI)

- Berkas: `data/TPHP/Pengolah Data - Sheet1.pdf`. Isinya dua tabel dengan kolom No, Wilayah Kerja, Nama, Email, No Hp.
  - Wilayah Kerja (Kabupaten): 3 orang, role `viewer`.
  - Wilayah Kerja (Kecamatan): 31 orang, satu per kecamatan, role `petugas` dengan kecamatan tugas (`assigned_district_id`).
- Ada 34 baris dan **33 orang unik**. Satu orang tercatat di tabel Kabupaten dan Kecamatan Umbulsari dengan email yang sama.
- Folder `data/` diabaikan git.

## 4. Aturan wajib

1. **Data pribadi tidak boleh keluar dari laptop ini.** Jangan kirim isi PDF atau turunannya (nama, email, nomor HP) ke worker cloud, layanan luar, commit, log, atau dokumen.
   - Worker hanya boleh menerima kode dan ringkasan anonim.
   - Jalankan worker pada salinan bersih `git archive HEAD ...` di `%TEMP%\orchestra\`, bukan folder proyek, karena folder proyek berisi `data/` dan `backup/`.
   - Pengolahan data dilakukan Leader secara lokal dengan skrip yang hanya mencetak jumlah.
2. **Sandi tidak boleh ditulis** ke kode, log, commit, dokumen, atau output. Sandi awal diminta lewat prompt tersembunyi atau environment, mengikuti trait `apps/api/app/Console/Commands/Concerns/AsksAccountPassword.php`.
3. **Jangan membaca atau menampilkan isi `.env`.**
4. **Jangan mengubah server produksi.** Siapkan perintahnya saja untuk dijalankan pengguna di PC server.
5. **Commit/push hanya bila pengguna meminta.** Jangan commit isi folder `data/` atau `backup/`.
6. **Jangan menimpa sandi atau menurunkan role akun yang sudah ada tanpa melaporkannya.**
7. **Data uji** memakai prefiks `DUMMY_`/`TEST_` dan dibersihkan sesudahnya.

## 5. Keputusan yang harus ditanyakan ke pengguna sebelum implementasi

Tanyakan satu kali, ringkas, lalu lanjutkan sesuai jawaban:

1. **Orang yang ada di dua tabel:** petugas Umbulsari, viewer kabupaten, atau **dobel role** (petugas + viewer)?
   - Dobel role saat ini **tidak berfungsi**. Akun itu diperlakukan sebagai petugas murni dan hanya melihat laporannya sendiri (`User::isFieldOfficerOnly`, `ReportController::reportScope`, `apps/web/src/lib/roles.ts`).
   - Bila dipilih, perlu lingkup gabungan: laporan miliknya sendiri di semua status, ditambah laporan resmi (Diverifikasi/Diarsipkan) semua orang dengan data pribadi pelapor disaring. Ekspor data mikro tetap hanya miliknya.
2. Siapa yang memvalidasi laporan petugas TPHP: pengawas KSA BPS seperti sekarang, atau validator dari Dinas?
3. Apakah Dinas setuju petugasnya menerima notifikasi peringatan BMKG (`BmkgFetchAlerts.php:152-165`)?
4. Sumber impor: Excel dari Google Sheet aslinya, atau PDF diubah menjadi Excel di laptop (simpan di `data/TPHP/`)?

## 6. Paket kerja

### P0
1. **Atribut instansi pada `users`** (misalnya `institution`: `bps` bawaan, `dinas_tphp`). Cakupan:
   - migrasi baru, `User::$fillable`;
   - validasi di `UserController` (store/update/payload);
   - form, tabel, dan filter di `apps/web/src/pages/UsersPage.tsx`, serta tipe di `apps/web/src/lib/api.ts`;
   - tes.
2. **Lindungi akun TPHP dari `petugas:import`.** `PetugasImportCommand.php:123-131` saat ini mengganti sandi semua petugas yang bukan validator dan menghapus kewajiban ganti sandi. Batasi ke `institution = bps`, lalu perbarui `PetugasImportCommandTest`.
3. **Lingkup gabungan petugas + viewer**, hanya bila pengguna memilih dobel role. Cakupan: API (laporan, metrik, peta, fenomena) dan web `roles.ts`, plus tes lingkup data.

### P1
4. **Perintah `tphp:import`** mengikuti pola `PengawasImportCommand.php`:
   - sumber Excel/CSV;
   - peran ditentukan dari judul tabel Kabupaten/Kecamatan;
   - kecamatan dicocokkan ke `districts`, nilai yang tidak cocok menggagalkan seluruh impor;
   - email dinormalkan ke huruf kecil, nomor HP disimpan ke `users.phone` dalam format `08…`;
   - `institution = dinas_tphp`;
   - `--dry-run`, satu transaksi, catatan audit;
   - sandi awal dari prompt atau environment, wajib diganti saat login pertama;
   - akun yang sudah ada tidak ditimpa sandi atau perannya.
5. **Keluarkan petugas TPHP dari rekap beban kerja mitra** (`AnalyticsController::mitraWorkload`). Tambahkan filter instansi pada daftar laporan bila tidak terlalu luas.
6. **Uji di lokal pada klon database**, bukan `jagapadi_v3` langsung:
   - buat klon dengan `createdb` dan `pg_dump | pg_restore` di `C:\laragon\bin\postgresql\postgresql-16\bin`;
   - lalu `DB_DATABASE=<klon> php artisan ...`;
   - impor, login satu viewer dan satu petugas, buat laporan, validasi.
   - Hapus klon sesudahnya.

### P2
7. Perbarui `docs/PRD.md` (matriks peran), `docs/PANDUAN-PENGGUNA-PETUGAS-PENGAWAS.md`, dan `docs/ANALISIS-AKUN-DINAS-TPHP.md` (status implementasi). Tambahkan langkah server untuk `tphp:import`.
8. Setelah akun nyata ada di produksi, sarankan `php artisan akun:dummy-tphp --purge` di server.

## 7. Cara orkestra

- Salinan kode bersih untuk worker:

```powershell
cd C:\laragon\www\new-jagapadi-3509; $w = "$env:TEMP\orchestra\jagapadi-tphp-src"; Remove-Item $w -Recurse -Force -ErrorAction SilentlyContinue; New-Item -ItemType Directory $w | Out-Null; git archive --format=zip -o "$w.zip" HEAD apps/api apps/web/src docs; Expand-Archive "$w.zip" $w; Remove-Item "$w.zip"
```

- Worker read-only memakai `run-orchestra.ps1 -Workspace "$env:TEMP\orchestra\jagapadi-tphp-src" -MaxParallel 2 -UseStandalone`. Setiap worker wajib punya field `agent`.
- Implementasi lewat worker mode tulis (`-AllowWrite`, file eksklusif per worker) atau `-Handoff`. Leader memeriksa `git diff --stat` dan menjalankan tes.

## 8. Verifikasi wajib sebelum melapor

Jalankan dari `apps/api`:

```powershell
php artisan test --filter='Report|Pengawas|Petugas|Dummy|Tphp|User'
```

```powershell
vendor/bin/pint --test
```

```powershell
composer analyse
```

Bila web berubah, jalankan dari `apps/web`:

```powershell
npm run typecheck; npm run lint; npm test
```

Catatan: `AuthTokenLifecycleTest`/`ReportDraftEditAndSessionTest` dan `UjiDummyCommandTest` sudah gagal di database lokal sebelum tugas ini, karena sandi bawaan akun `petugas@jagapadi.test` sudah diganti. `HealthCheckTest` butuh Redis. Laporkan kegagalan itu apa adanya, jangan dianggap regresi.

## 9. Laporan akhir

Laporkan:
- status P0/P1/P2;
- berkas yang diubah;
- hasil tes;
- hasil uji di klon database (dalam jumlah saja, tanpa nama atau email);
- perintah PowerShell untuk PC server (dry-run lalu impor);
- yang belum selesai atau belum terverifikasi;
- path `FINAL-REPORT.md` orkestra.
