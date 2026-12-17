# Analisis Akun Dummy Dinas TPHP (Petugas Pelapor dan Viewer Kabupaten)

Disusun 18 Desember 2026 atas permintaan analisis dan rekomendasi. Atas keputusan pengguna (akun dummy di **lokal dan produksi**), P0 sudah dikerjakan; lihat bagian 6. P1 dan P2 belum.

Metode: dua worker read-only (OpenCode dan Kilo) menganalisis salinan kode commit `ab7f312` yang hanya berisi berkas git, tanpa `.env`, Excel daftar pengguna, atau cadangan database. Temuan utama diperiksa ulang langsung di kode.

## 1. Kondisi saat ini

| Aspek | `petugas` | `viewer` |
|---|---|---|
| Izin (`RolePermissionSeeder.php`) | Buat, ubah, kirim, hapus (Draf) laporan; dashboard; referensi; ekspor | Lihat wilayah, OPT, laporan, dashboard, referensi; ekspor |
| Laporan yang terlihat (`ReportController::reportScope`) | Hanya miliknya (`own`) | Hanya **Diverifikasi/Diarsipkan** (`official`) |
| Data pribadi pelapor | Miliknya sendiri | Disaring `PrivacyService` |
| Ekspor data mikro fenomena (`PhenomenonController.php:486,602`) | Ya, khusus laporannya sendiri (cek nama role `petugas`) | Tidak |
| Web | Diarahkan ke tampilan HP `/m` | Tampilan desktop; menu Fenomena, Harga & Iklim, Data Strategis, Wilayah |
| Android (`JagapadiApp.kt:58`) | Bisa masuk | **Ditolak**: "Aplikasi ini khusus petugas lapangan" |

Tidak ada atribut instansi pada tabel `users` maupun `reports`. Sistem tidak bisa membedakan petugas Dinas TPHP dari mitra KSA BPS.

Akun uji bawaan sudah ada untuk kedua role: `petugas@jagapadi.test` dan `viewer@jagapadi.test` (`UserSeeder.php`). Di lingkungan local/testing sandinya bawaan; di lingkungan lain sandinya acak dan wajib diganti.

## 2. Temuan penting

1. **Laporan petugas Dinas tercampur dengan mitra KSA BPS.** Laporan mereka masuk dashboard, peta, rekap, dan ekspor tanpa penanda asal. Petugas Dinas juga ikut dihitung dalam rekap beban kerja mitra (`AnalyticsController::mitraWorkload`), karena semua petugas yang bukan validator dianggap mitra.
2. **Viewer hanya melihat laporan yang sudah divalidasi.** Di database tanpa laporan terverifikasi, akun viewer dummy akan tampak kosong.
3. **Viewer tidak bisa memakai aplikasi Android**, hanya web.
4. **Data dummy di produksi berisiko masuk statistik resmi.** Laporan dummy yang terverifikasi ikut dashboard, rekap, dan ekspor.
5. **Role baru (`petugas_tphp`, `viewer_tphp`) tidak disarankan.** Nama role `petugas` dan `viewer` dipakai langsung di lingkup data API, rekap mitra, ekspor data mikro, menu dan guard rute web (`App.tsx:50`, `AppShell.tsx`), serta login Android. Role baru menuntut perubahan di semua titik itu dan rawan celah akses.

## 3. Rekomendasi

### P0: akun dummy memakai role yang sudah ada

| Akun | Role | Nama | Email |
|---|---|---|---|
| Petugas pelapor Dinas TPHP | `petugas`, dengan kecamatan tugas | `DUMMY_Petugas Dinas TPHP` | `dummy.petugas.tphp@jagapadi.test` |
| Pegawai Dinas TPHP kabupaten | `viewer` | `DUMMY_Viewer Dinas TPHP` | `dummy.viewer.tphp@jagapadi.test` |

- Domain `.test` tidak bisa menerima email sungguhan, jadi aman.
- Buat lewat perintah artisan khusus yang hanya jalan di `local`/`testing`, mengikuti pola `UjiDummyCommand.php:99`. Sertakan opsi `--purge` yang menghapus akun, laporan, foto, notifikasi, dan token akun dummy. `UjiDummyCommand --purge` yang ada tidak menghapus akun.
- Sandi dari prompt atau environment, sama seperti `pengawas:import`, bukan ditulis di kode.
- Agar viewer dummy punya data untuk dilihat, isi laporan dummy lewat `UjiDummyCommand` dan validasi sebagian.

### P0: akun dummy di produksi tidak boleh mencemari statistik resmi

Rekomendasi awal: tidak membuat akun dummy di produksi. Pengguna memutuskan akun dummy tetap dibuat di produksi, sehingga dipasang pengaman: laporan dari akun berdomain `.test` **tidak bisa diverifikasi** di luar lingkungan local/testing. Laporan itu tetap bisa ditolak, dan tetap terlihat di antrean validasi pengawas.

### P1: atribut instansi, sebelum akun Dinas TPHP sungguhan dipakai

Tambahkan kolom `institution` pada `users` (misalnya `bps` atau `dinas_tphp`, bawaan `bps`). Laporan mewarisi nilai itu saat dibuat, atau dibaca lewat relasi pelapor. Lalu:
- keluarkan petugas `dinas_tphp` dari rekap beban kerja mitra;
- tambahkan filter dan kolom instansi pada daftar laporan, rekap, dan ekspor;
- tampilkan dan izinkan pengisian instansi di Manajemen Pengguna (`UsersPage.tsx`, `UserController`);
- tambahkan tes lingkup data untuk kedua instansi.

Petugas Dinas tetap memakai Android dan alur validasi yang sama. Siapa yang memvalidasi laporan Dinas (pengawas BPS atau validator dari Dinas) perlu diputuskan pemilik program sebelum P1 dikerjakan.

### P2

- Ganti pengecekan nama role `petugas` pada ekspor data mikro dengan izin yang jelas (`PhenomenonController.php:486,602`).
- Bila viewer Dinas perlu memakai HP, buat tampilan baca di Android atau arahkan ke web. Saat ini Android menolak viewer secara sengaja.
- Perbarui `PRD.md` (matriks RBAC) dan `PANDUAN-PENGGUNA-PETUGAS-PENGAWAS.md` dengan peran Dinas TPHP bila P1 dikerjakan. Istilah "Dinas TPHP" belum dipakai di dokumentasi.

## 4. Keputusan yang dibutuhkan

1. Apakah akun dummy cukup di lokal, atau juga diperlukan di produksi untuk demo?
2. Apakah petugas Dinas TPHP sungguhan akan memakai sistem? Bila ya, P1 perlu dikerjakan lebih dulu.
3. Siapa yang memvalidasi laporan petugas Dinas TPHP?

## 5. Catatan worker

Sintesis worker merekomendasikan role baru `petugas_tphp` dan `viewer_tphp` sebagai P0. Rekomendasi itu tidak dipakai karena alasan pada temuan 5. Laporan mentah ada di `%TEMP%\orchestra\out-dummy-tphp\` dan tidak ikut repositori.

## 6. Implementasi P0 (18 Desember 2026)

| Berkas | Isi |
|---|---|
| `apps/api/app/Console/Commands/DummyTphpCommand.php` | Perintah `akun:dummy-tphp` |
| `apps/api/app/Services/ReportService.php` | `assertNotTestAccountReport`: tolak verifikasi laporan akun `.test` di luar local/testing |
| `apps/api/config/bps.php` | `BPS_ALLOW_TEST_ACCOUNT_VERIFICATION` (bawaan `false`), hanya untuk server pelatihan |
| `apps/api/tests/Feature/DummyTphpCommandTest.php` | 4 tes: pembuatan, idempoten, tolak email bukan dummy, pengaman verifikasi, `--purge` |

Perilaku `akun:dummy-tphp`:

- Membuat `DUMMY_Petugas Dinas TPHP` (role `petugas`) dan `DUMMY_Viewer Dinas TPHP` (role `viewer`), hanya satu role per akun. Opsi `--district=<kode atau nama>` menetapkan kecamatan tugas petugas.
- Sandi dari prompt tersembunyi atau environment `DUMMY_TPHP_PASSWORD`, wajib diganti saat login pertama (kecuali `--no-force-change`).
- Diulang: sandi tidak diubah, role dipulihkan menjadi satu role. `--reset-password` mengatur ulang sandi dan mengeluarkan perangkat.
- Berhenti tanpa mengubah apa pun bila emailnya dipakai akun yang namanya tidak berawalan `DUMMY_`.
- Di `APP_ENV=production` meminta konfirmasi, kecuali `--force`.
- `--purge` menghapus permanen kedua akun, laporannya, foto, token, dan notifikasi. Catatan audit tetap disimpan.

### Status lingkungan

| Lingkungan | Status |
|---|---|
| Lokal (laptop, `jagapadi_v3`) | Dua akun dibuat; login lewat API lokal berhasil, wajib ganti sandi. Sandi tersimpan di `apps/api/storage/app/private/akun-dummy-tphp.txt` (diabaikan git). Laptop ini memakai `APP_ENV=production`, jadi pengaman verifikasi juga aktif di sini. |
| Produksi (`jagapadi.my.id`) | `[LENGKAPI: belum dipasang]`. Butuh kode terbaru di server, lalu langkah di bawah. |

### Langkah di PC server

Setelah kode terbaru ada di server (git pull), jalankan dari PowerShell. Perintah pertama membersihkan cache konfigurasi, perintah kedua membuat akun (konfirmasi produksi dan sandi diminta di layar):

```powershell
cd C:\laragon\www\new-jagapadi-3509\apps\api; & (Get-ChildItem 'C:\laragon\bin\php\php-8.3*\php.exe' | Select-Object -Last 1).FullName artisan optimize:clear
```

```powershell
cd C:\laragon\www\new-jagapadi-3509\apps\api; & (Get-ChildItem 'C:\laragon\bin\php\php-8.3*\php.exe' | Select-Object -Last 1).FullName artisan akun:dummy-tphp
```

Menghapus akun dummy beserta laporannya:

```powershell
cd C:\laragon\www\new-jagapadi-3509\apps\api; & (Get-ChildItem 'C:\laragon\bin\php\php-8.3*\php.exe' | Select-Object -Last 1).FullName artisan akun:dummy-tphp --purge
```

### Batasan yang tetap berlaku

- Viewer dummy hanya melihat laporan nyata yang sudah divalidasi, dan tidak bisa masuk aplikasi Android.
- Laporan petugas dummy yang berstatus Dikirim tetap muncul di antrean validasi pengawas. Tolak laporan itu, atau hapus dengan `--purge`.
- Petugas dummy masih ikut terhitung di rekap beban kerja mitra sampai atribut instansi (P1) dikerjakan.
- Pengaman berlaku juga untuk akun uji bawaan `@jagapadi.test` (misalnya `petugas@jagapadi.test`) bila ada di produksi.

