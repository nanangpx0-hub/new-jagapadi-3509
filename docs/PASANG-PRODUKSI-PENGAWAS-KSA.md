# Memasang Pembaruan Pengawas KSA di Server Produksi

Disusun 15 Desember 2026. Semua langkah dijalankan di **PC server** (yang melayani `https://jagapadi.my.id`), bukan di laptop pengembangan.

> **Status 15 Desember 2026, 19.10 WIB:** web versi ganti foto dan jalur API-nya sudah terdeteksi aktif di `https://jagapadi.my.id`, dan health API normal. Server tampaknya diperbarui lewat git, bukan ZIP. Langkah pemasangan di bawah disimpan untuk server lain atau pemasangan ulang. Impor akun pengawas di server belum dipastikan.

## Baca dulu: yang ikut berubah

Web yang tayang di server sama dengan build commit `0d9a1c5`, sebelum pembaruan 12-15 Desember. Karena itu paket ini juga membawa pembaruan setelahnya:

| Perubahan | Dampak bagi pengguna |
|---|---|
| Pengawas KSA (petugas + operator) | Bisa membuat laporan dan memvalidasi laporan orang lain |
| Wajib validasi | Laporan **Dikirim** tidak lagi tampil di dashboard, peta, dan rekap sampai divalidasi. Angka di dashboard bisa turun setelah pemasangan. |
| Role statistisi | Tidak lagi bisa memvalidasi laporan; tetap bisa memantau |
| Ganti foto laporan | Foto lama pada laporan Draf/Ditolak bisa dihapus dan diganti. Sebelumnya foto baru hanya ditambahkan. |
| Tampilan mobile `/m` dan peta baru | Tampilan petugas di HP berubah |

Tidak ada migrasi database, perubahan `.env`, atau pemasangan Composer/npm.

## Langkah

Bila paket versi sebelumnya sudah terpasang, cukup langkah 1, 3, 4, lalu bagikan APK (langkah 8). Paket ini menggantikan paket sebelumnya dan mengenali kedua versi.

1. Salin `jagapadi-pembaruan-ganti-foto.zip` ke PC server dan ekstrak, misalnya ke `C:\pembaruan`.
2. Salin `Petugas KSA.xlsx` ke `C:\laragon\www\new-jagapadi-3509\data\daftar user\`. Berkas ini sengaja tidak ada di paket karena berisi data pribadi. Pindahkan langsung (USB), jangan lewat chat.
3. Buka PowerShell di folder yang berisi `pasang-pembaruan.ps1`, lalu periksa. Langkah ini tidak mengubah apa pun:

   ```powershell
   powershell -ExecutionPolicy Bypass -File .\pasang-pembaruan.ps1 -Periksa
   ```

4. Bila muncul "Pemeriksaan lulus", pasang. Skrip mencadangkan database dan berkas lama lebih dulu, dan mengembalikan berkas lama sendiri bila gagal. Catat folder cadangan yang ditampilkan.

   ```powershell
   powershell -ExecutionPolicy Bypass -File .\pasang-pembaruan.ps1
   ```

5. Lihat rencana impor. Hasil yang diharapkan: 53 baris sumber, 17 pengawas unik.

   ```powershell
   cd C:\laragon\www\new-jagapadi-3509\apps\api
   ```

   ```powershell
   php artisan pengawas:import --dry-run
   ```

6. Impor akun. Sandi awal diketik saat diminta dan tidak tampil di layar.

   ```powershell
   php artisan pengawas:import
   ```

7. Uji di `https://jagapadi.my.id`: satu pengawas login, mengganti sandi, dan melihat antrean Verifikasi Laporan.
8. Setelah itu baru bagikan `jagapadi-lapangan-1.1.1.apk`. Di HP, izinkan pemasangan dari sumber ini saat diminta.

## Mengganti sandi bersama petugas

`petugas:import` tidak punya sandi bawaan: sandi diminta lewat prompt tersembunyi atau environment `PETUGAS_SHARED_PASSWORD`. Perintah ini mengganti sandi **semua** akun petugas, kecuali pengawas. Beri tahu petugas sandi barunya lewat jalur pribadi.

```powershell
php artisan petugas:import
```

Lalu keluarkan semua perangkat petugas, agar sesi yang memakai sandi lama berakhir. Antrian laporan di HP tetap aman dan terkirim setelah login lagi.

```powershell
php artisan tinker --execute="App\Models\User::role('petugas')->get()->each(fn (`$u) => `$u->tokens()->delete());"
```

## Bila pemeriksaan berhenti

| Pesan | Arti dan tindakan |
|---|---|
| versi tidak dikenal / tidak ada di server | Berkas di server pernah diubah langsung atau versinya lebih lama. Jangan dipaksa; kirim daftar berkasnya untuk dicocokkan. |
| API server sudah bermasalah | Nyalakan Apache, PostgreSQL, dan Redis, lalu ulangi. |
| Ada migrasi yang belum dijalankan | Versi server berbeda dari dugaan; selesaikan dulu. |
| pg_dump.exe tidak ditemukan | Tambahkan `-PgBin "<folder bin PostgreSQL>"`. |
| `php` tidak dikenali (langkah 5) | Pakai terminal Laragon. |

## Membatalkan

```powershell
powershell -ExecutionPolicy Bypass -File .\pasang-pembaruan.ps1 -Batalkan "C:\laragon\www\new-jagapadi-3509\backup\pembaruan-<waktu>"
```

Berkas dan izin role statistisi kembali seperti semula. Data di database tidak ditimpa, jadi laporan baru tidak hilang dan akun pengawas tetap ada; nonaktifkan lewat Manajemen Pengguna bila perlu.

## Catatan

- Bila server memakai git, berkasnya akan tampak "berubah" setelah pemasangan. Sesudah perubahan ini di-commit dan di-push, samakan lagi server dengan repo.
- Folder cadangan berisi salinan database (data pribadi). Hapus bila sudah tidak diperlukan.
- Diuji pada salinan versi `0d9a1c5` dengan database lokal dan Windows PowerShell 5.1. Belum pernah dijalankan di PC server.
