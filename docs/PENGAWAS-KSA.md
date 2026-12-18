# Akun Pengawas KSA (petugas + operator)

Berlaku sejak 15 Desember 2026. Pengawas KSA memegang **dua role sekaligus**: `petugas` (membuat laporan) dan `operator` (memvalidasi laporan).

Cara pakai untuk petugas, pengawas, dan admin ada di [PANDUAN-PENGGUNA-PETUGAS-PENGAWAS.md](PANDUAN-PENGGUNA-PETUGAS-PENGAWAS.md).

## Yang bisa dilakukan pengawas

| Tindakan | Laporan sendiri | Laporan orang lain |
|---|---|---|
| Melihat | Ya | Ya, semua status |
| Membuat dan mengirim | Ya | – |
| Mengubah (Draf/Ditolak) dan menghapus (Draf) | Ya | Tidak |
| Memverifikasi atau menolak | **Tidak** | Ya, yang berstatus Dikirim |

Laporan milik pengawas harus divalidasi pengawas lain, operator, atau admin. Server menolak validasi atas laporan sendiri dengan HTTP 422 (`BPS_ALLOW_SELF_VERIFICATION=false`, nilai bawaan).

Role `operator` juga membawa izin lain: mengarsipkan laporan, mengelola master OPT dan usulan OPT, mengimpor data referensi, dan mengekspor data mikro.

## Mengimpor akun

Sumber: `data/daftar user/Petugas KSA.xlsx`, sheet `Jagung` dan `Padi`, kolom F (`Pengawas`). Tiap pengawas menempati dua baris: nama, lalu email. Berkas ini berisi data pribadi dan tidak ikut git.

Jalankan dari `apps/api`. Cadangkan database lebih dulu.

```powershell
php artisan pengawas:import --dry-run   # lihat rencana, tidak menulis apa pun
php artisan pengawas:import             # sandi awal diminta lewat prompt tersembunyi
```

Untuk menjalankan tanpa prompt, isi environment `PENGAWAS_INITIAL_PASSWORD` lalu hapus setelah selesai. Sandi sengaja tidak diterima sebagai opsi perintah.

| Kondisi akun | Yang dilakukan |
|---|---|
| Belum ada | Dibuat aktif dengan dua role langsung siap digunakan |
| Sudah ada, role kurang | Role ditambah; sandi dan role lama tidak diubah |
| Sudah ada dan lengkap | Tidak diubah |
| Nonaktif atau terhapus | Dilewati dan dilaporkan |

Impor aman diulang. Bila sumber bermasalah (nama tanpa email, email tidak valid, satu email dengan dua nama), seluruh impor dibatalkan. Opsi `--no-force-change` dipertahankan sebagai opsi kompatibilitas (wajib ganti sandi sudah dinonaktifkan).

`petugas:import` tidak lagi menyentuh akun pengawas, sehingga sandi bersama petugas tidak menimpa sandi mereka.

### Menyamakan sandi semua pengawas

Impor tidak mengubah sandi akun yang sudah ada. Untuk mengatur ulang sandi semua pengawas sekaligus, jalankan satu baris ini di PC server, lalu ketik sandinya saat diminta:

```powershell
cd C:\laragon\www\new-jagapadi-3509\apps\api; $env:SANDI_PENGAWAS = Read-Host 'Sandi pengawas'; & (Get-ChildItem 'C:\laragon\bin\php\php-8.3*\php.exe' | Select-Object -Last 1).FullName artisan tinker --execute="`$p = getenv('SANDI_PENGAWAS'); if (strlen(`$p) < 8) { echo 'Sandi minimal 8 karakter'; return; } `$u = App\Models\User::role('petugas')->get()->filter(fn (`$x) => `$x->hasRole('operator')); `$u->each(function (`$x) use (`$p) { `$x->forceFill(['password' => `$p, 'must_change_password' => false])->save(); `$x->tokens()->delete(); }); echo 'Sandi diatur untuk ' . `$u->count() . ' pengawas';"; Remove-Item Env:SANDI_PENGAWAS
```

Semua akun yang punya role petugas **dan** operator ikut berubah, termasuk yang sudah mengganti sandinya sendiri. Aplikasi Android mereka keluar dan mereka dapat langsung masuk kembali memakai sandi baru tersebut. Sandi terlihat di layar saat diketik. Untuk satu orang, pakai **Reset sandi** di Manajemen Pengguna.

## Perubahan sistem

- **API**: pembatasan "hanya laporan sendiri" kini hanya untuk petugas murni (`User::isFieldOfficerOnly()`). Ini berlaku pada daftar dan detail laporan, metrik, klaster hama, usulan OPT, serta fenomena/PDRB.
- **API**: parameter `mine=1` pada `GET /api/reports` dan `GET /api/reports/metrics` menyaring laporan milik sendiri.
- **API**: pengirim laporan tidak lagi menerima notifikasi "menunggu verifikasi" atas laporannya sendiri. Pengawas tidak dihitung dalam rekap beban kerja mitra.
- **Web**: dashboard dan peta tidak lagi dibatasi ke laporan sendiri untuk pengawas. Tampilan mobile `/m` punya kartu **Validasi Laporan**, pilihan Semua laporan/Laporan saya, serta tombol Verifikasi dan Tolak.
- **Ganti foto** (web dan Android 1.1.1): saat memperbaiki laporan Draf/Ditolak, foto lama tampil dan bisa dihapus. Penghapusan baru berlaku saat disimpan atau dikirim (`DELETE /api/reports/{id}/photos/{foto}`).
- **Android 1.1.0** (versionCode 2): kartu **Validasi Laporan** di Beranda, pilihan Semua laporan/Laporan saya, nama pelapor, serta tombol Verifikasi dan Tolak (alasan minimal 5 karakter).

## Memasang di server produksi

Ikuti [PASANG-PRODUKSI-PENGAWAS-KSA.md](PASANG-PRODUKSI-PENGAWAS-KSA.md). Server harus diperbarui sebelum APK dibagikan: pada server lama, pengawas belum bisa melihat laporan orang lain.

## Membatalkan

Nonaktifkan akun lewat Manajemen Pengguna. Untuk mencabut hak validasi saja, jalankan di `php artisan tinker`:

```php
App\Models\User::where('email', 'EMAIL')->sole()->removeRole('operator');
```

Form Edit Pengguna hanya menampilkan satu role. Menyimpannya tanpa mengubah role tidak menghilangkan role kedua, tetapi memilih role ketiga (misalnya `viewer`) mengganti keduanya.

## Pengujian

```powershell
php artisan test tests/Feature/PengawasKsaTest.php   # di apps/api
npm test                                             # di apps/web
.\gradlew assembleDebug testDebugUnitTest            # di apps/android
```

Tes API memakai database pada `.env`. `AuthTokenLifecycleTest` dan `UjiDummyCommandTest` butuh sandi bawaan akun `petugas@jagapadi.test`; `HealthCheckTest` butuh Redis.

### Uji alur nyata (15 Desember 2026, salinan database lokal, akun uji)

| Alur | Hasil |
|---|---|
| Web mobile: antrean, Verifikasi, Tolak dengan alasan | Berhasil |
| Web desktop: dashboard se-kabupaten; tombol validasi hanya pada laporan orang lain | Berhasil |
| Android (emulator): login pertama dan ganti sandi wajib | Berhasil |
| Android (emulator): buat laporan dengan GPS dan foto galeri, lalu kirim | Berhasil |
| Laporan pengawas dari Android divalidasi pengawas lain di web | Berhasil |
| Web mobile dan Android (emulator): ganti foto laporan ditolak, lalu kirim ulang | Berhasil, hanya foto baru yang tersisa |

APK rilis 1.1.0 diuji dengan varian yang hanya berbeda alamat server (server uji lokal): login, ganti sandi, buat laporan, Verifikasi, Tolak, katalog, dan peta berhasil.

Belum diuji: HP fisik, kamera, dan APK rilis terhadap server produksi.

Angka "laporan menunggu validasi" menghitung semua laporan berstatus Dikirim, termasuk milik pengawas itu sendiri yang harus divalidasi orang lain.
