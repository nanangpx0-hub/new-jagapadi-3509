# Panduan Pengguna JAGAPADI: Petugas, Pengawas, dan Admin

Berlaku untuk web `https://jagapadi.my.id` dan aplikasi Android JAGAPADI Lapangan 1.1.1. Disusun 15 Desember 2026.

| Anda adalah | Baca bagian |
|---|---|
| Petugas | 1, 2, 3, 5 |
| Petugas / Pengolah Data Dinas TPHP | 1, 2, 3, 5, 7 |
| Pengawas KSA | 1 sampai 5 |
| Admin | 5, 6, 7 |

## 1. Masuk dan sandi

1. Buka `https://jagapadi.my.id` di peramban, atau buka aplikasi JAGAPADI Lapangan.
2. Isi email dan kata sandi dari admin, lalu pilih **Masuk**. Huruf besar dan kecil pada sandi berpengaruh.

Untuk mengganti sandi sendiri secara sukarela, buka **Akun**, lalu **Ganti kata sandi**. Setelah diganti, perangkat Android lain yang memakai akun itu harus masuk lagi.

### Memasang aplikasi Android

1. Terima berkas `jagapadi-lapangan-1.1.1.apk` dari admin, lalu buka di HP.
2. Izinkan pemasangan dari sumber ini bila diminta.
3. Bila versi 1.1.0 sudah terpasang, pasang langsung di atasnya. **Jangan hapus aplikasi lama**, karena laporan yang belum terkirim ikut terhapus.

## 2. Membuat laporan

1. Pilih **Buat Laporan**, lalu tentukan jenis laporan.
2. Isi lokasi, tanggal, dan rincian. Bila memungkinkan, ambil titik GPS di lokasi.
3. Tambahkan 1 sampai 5 foto bukti.
4. Pilih **Kirim Laporan**. Bila belum lengkap, simpan dulu sebagai draf.

Bila sinyal putus, laporan **baru** masuk ke **Antrian** dan dikirim saat internet kembali. Jangan hapus aplikasi atau datanya selama Antrian belum kosong.

### Arti status

| Status | Arti | Masih bisa diubah pelapor |
|---|---|---|
| Draf | Belum dikirim | Ya |
| Dikirim | Menunggu validasi | Tidak |
| Ditolak | Perlu diperbaiki, lihat alasannya | Ya |
| Diverifikasi | Sudah sah dan masuk rekap | Tidak |

Laporan yang masih berstatus Dikirim belum masuk dashboard, peta, dan rekap.

## 3. Memperbaiki laporan yang ditolak dan mengganti foto

1. Buka laporan berstatus **Ditolak** dan baca alasannya.
2. Buka form perbaikan: pilih **Perbaiki** di web HP, atau **Edit** di web desktop dan Android.
3. Pada bagian foto, foto lama tampil dengan tombol hapus. Hapus foto yang ingin diganti.
4. Tambahkan foto baru.
5. Kirim ulang: **Kirim Ulang untuk Verifikasi** di web, atau **Kirim Laporan** di Android.

Yang perlu diketahui:

- Di form perbaikan, foto lama baru benar-benar terhapus saat laporan disimpan atau dikirim. Sebelum itu, pilih **Urungkan** untuk mengembalikannya.
- Di halaman detail web desktop, tombol hapus pada foto **langsung** menghapus setelah konfirmasi.
- Minimal satu foto harus tersisa agar laporan bisa dikirim.
- Perbaikan laporan membutuhkan internet dan tidak masuk Antrian.
- Foto tidak bisa diubah setelah laporan dikirim, kecuali laporannya ditolak.

## 4. Memvalidasi laporan (pengawas)

Pengawas dapat membuat laporan seperti petugas, sekaligus memvalidasi laporan orang lain.

1. Di Beranda, buka kartu **Validasi Laporan**. Di web desktop, buka menu **Verifikasi Laporan**.
2. Buka satu laporan. Periksa pelapor, foto, lokasi, tanggal, dan rinciannya.
3. Tentukan hasilnya:
   - **Verifikasi** bila sudah benar. Catatan boleh dikosongkan.
   - **Tolak** bila perlu diperbaiki. Tulis alasan minimal 5 karakter yang jelas bagi pelapor, misalnya "Foto buram, ambil ulang dari jarak dekat".

**Laporan sendiri tidak bisa divalidasi sendiri.** Laporan itu harus divalidasi pengawas lain, operator, atau admin. Laporan buatan petugas Dinas TPHP juga divalidasi oleh pengawas KSA atau operator BPS; petugas Dinas TPHP tidak memiliki tombol validasi.

Untuk melihat laporan buatan sendiri saja, ubah pilihan **Semua laporan** menjadi **Laporan saya**.

## 5. Bila ada kendala

| Kendala | Yang dilakukan |
|---|---|
| Tidak bisa masuk | Periksa email dan huruf besar/kecil sandi. Bila tetap gagal, minta admin memeriksa akun atau mereset sandi. |
| Lupa sandi | Hubungi admin. Sandi lama tidak bisa dilihat siapa pun, hanya bisa direset. |
| Tombol hapus foto lama tidak ada di web | Tutup semua tab JAGAPADI, lalu buka lagi. Pastikan status laporan Draf atau Ditolak. |
| Tombol hapus foto lama tidak ada di Android | Pasang aplikasi versi 1.1.1. |
| Foto lama dan baru tampil bersamaan | Laporan diperbaiki dengan versi lama. Selama masih Ditolak, hapus foto lamanya lewat form perbaikan. |
| "Server belum mendukung penghapusan foto" | Hubungi admin; server belum memakai versi terbaru. |
| "Perbaikan laporan membutuhkan koneksi internet" | Cari sinyal, lalu kirim lagi. Jangan tutup halamannya agar isian tidak hilang. |
| "Laporan dari akun uji/dummy tidak dapat diverifikasi" | Laporan dibuat akun dummy. Tolak laporan itu; data dummy tidak boleh masuk statistik resmi. |
| Tombol Verifikasi dan Tolak tidak ada | Laporan itu milik Anda sendiri, statusnya bukan Dikirim, atau akun Anda bukan pengawas. |
| Tidak menerima notifikasi peringatan dini BMKG | Notifikasi dikirim ke akun ber-role `petugas` yang aktif dan punya **Kecamatan Tugas**. Minta admin mengisi kecamatan tugas Anda, dan pastikan internet aktif agar notifikasi masuk. |

## 6. Tugas admin

### Reset sandi satu orang

1. Buka **Manajemen Pengguna** dan cari akunnya.
2. Pilih **Reset sandi** (berupa ikon di layar lebar), lalu konfirmasi.
3. Salin sandi sementara yang muncul. Sandi ini **hanya tampil sekali**.
4. Sampaikan ke pengguna lewat jalur pribadi. Pengguna wajib menggantinya saat masuk.

Semua perangkat pengguna itu otomatis keluar.

### Menonaktifkan akun

Di **Manajemen Pengguna**, pilih **Nonaktifkan**. Akun bisa diaktifkan lagi kapan saja. Utamakan cara ini daripada menghapus.

### Pekerjaan di PC server

| Pekerjaan | Panduan |
|---|---|
| Mengimpor akun pengawas | [PENGAWAS-KSA.md](PENGAWAS-KSA.md#mengimpor-akun) |
| Menyamakan sandi semua pengawas | [PENGAWAS-KSA.md](PENGAWAS-KSA.md#menyamakan-sandi-semua-pengawas) |
| Membuat atau menghapus akun dummy Dinas TPHP | [ANALISIS-AKUN-DUMMY-DINAS-TPHP.md](ANALISIS-AKUN-DUMMY-DINAS-TPHP.md#langkah-di-pc-server) |
| Mengganti sandi bersama petugas | [PASANG-PRODUKSI-PENGAWAS-KSA.md](PASANG-PRODUKSI-PENGAWAS-KSA.md#mengganti-sandi-bersama-petugas) |
| Memasang atau membatalkan pembaruan | [PASANG-PRODUKSI-PENGAWAS-KSA.md](PASANG-PRODUKSI-PENGAWAS-KSA.md) |
| Membuat APK baru dan menjaga kunci rilis | [README Android](../apps/android/README.md) |

### Aturan keamanan

- Jangan menulis sandi di dokumen, kode, atau grup chat. Repositori GitHub proyek ini bersifat publik.
- Berkas Excel daftar pengguna berisi data pribadi. Pindahkan langsung (misalnya USB) dan jangan masukkan ke git.
- Sandi awal yang dipakai bersama hanya untuk masuk pertama kali.

## 7. Akun Dinas TPHP, dobel role, dan notifikasi BMKG

### Akun Pengolah Data Dinas TPHP

Petugas dari Dinas TPHP dapat memakai JAGAPADI untuk mengirim laporan lapangan. Saat admin membuat atau mengubah akun di **Manajemen Pengguna**, isi **Instansi** dengan **Dinas TPHP** (bukan BPS, yang merupakan bawaan). Daftar pengguna dapat disaring dengan filter **Instansi**, dan setiap akun menampilkan badge instansi.

Laporan yang dibuat akun Dinas TPHP membawa penanda instansi tersebut. Di halaman **Laporan**, gunakan filter **Instansi** untuk memisahkan **Semua**, **BPS**, atau **Dinas TPHP**; badge instansi juga tampil di samping nama pelapor.

### Akun dobel role (petugas + viewer)

Sebagian pegawai Dinas TPHP perlu melapor di lapangan sekaligus memantau dashboard kabupaten. Untuk itu akun dapat memiliki dua role sekaligus: **petugas** dan **viewer**.

- Role **petugas** memberi hak membuat, mengirim, dan memperbaiki laporan lapangan sendiri.
- Role **viewer** memberi hak membaca analitik, peta sebaran, data strategis, dan mengekspor laporan resmi.
- Hak akses akun dobel role adalah gabungan keduanya: menu **Buat Laporan Baru** dan **Lapor Lapangan (Mobile)** tetap tampil di samping menu analitik viewer.
- Di daftar laporan (web desktop maupun HP), pilih **Semua laporan** untuk melihat seluruh kabupaten atau **Laporan saya** untuk melihat laporan sendiri saja. Akun petugas murni selalu hanya melihat laporannya sendiri.

Akun Dinas TPHP **tidak** memvalidasi laporan. Validasi (Verifikasi atau Tolak) tetap dilakukan oleh pengawas KSA atau operator BPS, dan laporan tidak dapat divalidasi oleh pembuatnya sendiri.

### Notifikasi peringatan dini BMKG

Peringatan dini cuaca BMKG dikirim sebagai notifikasi in-app (ikon lonceng) kepada akun aktif ber-role **petugas** yang **Kecamatan Tugas**-nya termasuk wilayah terdampak. Notifikasi hanya tampil bila akun memiliki kecamatan tugas; periksa atau minta admin melengkapinya. Prakiraan cuaca BMKG juga tampil di Beranda dan Peta beserta atribusi **Sumber: BMKG**.
