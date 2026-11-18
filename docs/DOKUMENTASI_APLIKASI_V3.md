# Dokumentasi Aplikasi JAGAPADI v3

**Jember Agrikultur Gapai Prestasi Digital**  
Kabupaten Jember — BPS 3509

> Status: Dokumentasi analisis aplikasi  
> Tanggal: 18 November 2026

---

## 1. Gambaran Umum

JAGAPADI v3 adalah aplikasi pelaporan lapangan, verifikasi, analitik geospasial, dan pengumpulan fenomena pertanian untuk Kabupaten Jember. Aplikasi menghubungkan kebutuhan operasional petugas pertanian dan BPS dalam satu platform yang dapat digunakan melalui browser desktop maupun Progressive Web App (PWA) pada perangkat lapangan.

Produk ini dibangun untuk:

- mencatat kondisi pertanian melalui enam domain laporan;
- memetakan kejadian lapangan dengan koordinat GPS;
- memverifikasi laporan secara berjenjang;
- membandingkan data lapangan dengan referensi KSA/BPS;
- menghasilkan ringkasan dan narasi fenomena statistik;
- mendukung kerja lapangan saat jaringan tidak tersedia;
- membatasi akses data berdasarkan peran pengguna.

JAGAPADI v3 merupakan penulisan ulang modern dari sistem lama dan aplikasi lapangan sebelumnya menjadi satu monorepo dengan backend Laravel, frontend React, dan basis data geospasial.

---

## 2. Tujuan dan Lingkup Bisnis

### 2.1 Tujuan utama

1. Menyediakan alur pelaporan lapangan yang konsisten untuk enam jenis kondisi pertanian.
2. Menyediakan mekanisme verifikasi dengan jejak status dan audit.
3. Menyediakan informasi sebaran kejadian berdasarkan kecamatan, desa, SLS, dan koordinat.
4. Mendukung survei KSA, Ubinan, dan PDRB Pertanian BPS.
5. Mendukung deteksi blank spot, anomali, dan kluster serangan hama.
6. Menjaga akses data secara berjenjang melalui role-based access control.
7. Memungkinkan petugas menyimpan draft dan mengirim laporan tanpa koneksi internet.

### 2.2 Lingkup pengguna

Sistem ditujukan bagi:

- Mitra statistik BPS Kabupaten Jember;
- PPL atau petugas pertanian Dinas TPHP;
- operator data kecamatan;
- statistisi dan verifikator BPS;
- administrator Dinas/BPS;
- pimpinan yang memerlukan ringkasan dan peta;
- pengguna internal yang membutuhkan data referensi, ekspor, atau monitoring.

Wilayah operasional yang tercakup adalah Kabupaten Jember, meliputi 31 kecamatan, 248 desa, dan ribuan SLS.

---

## 3. Fungsionalitas Inti

### 3.1 Enam domain laporan

Aplikasi menyediakan laporan untuk enam domain:

| Domain | Informasi utama |
|---|---|
| Hama/OPT | Jenis OPT, komoditas, fase tanaman, intensitas, populasi, luas terdampak, luas terancam |
| Irigasi | Nama daerah irigasi, tipe saluran, kondisi fisik, debit air, luas layanan, status perbaikan |
| Pupuk | Jenis pupuk, dosis, unit, metode aplikasi, status ketersediaan |
| Panen/Ubinan | Komoditas, varietas, luas dan volume panen, unit, harga petani, metode ubinan |
| Cuaca | Kondisi cuaca, suhu, kelembapan, curah hujan, angin, luas terdampak |
| Alsintan | Kategori alat, nama alat, jumlah unit, kondisi, kepemilikan atau kelompok |

Setiap laporan disimpan dalam tabel induk `reports` dengan tabel detail terpisah untuk masing-masing domain. Pendekatan ini menjaga data yang umum tetap terpusat sambil memberi struktur validasi yang spesifik untuk setiap jenis laporan.

### 3.2 Siklus hidup laporan

Status laporan yang tersedia adalah:

```text
Draf
  -> Submitted
  -> Diverifikasi
  -> Diarsipkan

Submitted
  -> Ditolak

Ditolak
  -> Submitted
```

Aturan utamanya:

- laporan `Draf` dapat disimpan meskipun field tidak lengkap;
- laporan `Submitted` harus lolos validasi lengkap pada semua field wajib domain;
- laporan yang ditolak wajib memiliki catatan verifikasi;
- laporan ditolak dapat diperbaiki dan dikirim ulang;
- petugas tidak dapat mengubah laporan yang sudah dikirim, terverifikasi, atau diarsipkan;
- nomor laporan dibentuk hanya saat pertama kali laporan dikirim;
- pengiriman ulang laporan ditolak mempertahankan nomor laporan lama.

Format nomor menggunakan tipe dan tanggal:

| Tipe | Prefix |
|---|---|
| Hama/OPT | `LH` |
| Irigasi | `LI` |
| Pupuk | `LP` |
| Panen | `LPA` |
| Cuaca | `LC` |
| Alsintan | `LAS` |

Contoh: `LH-20261118-0001`.

### 3.3 Geolokasi dan wilayah

Setiap laporan dapat memiliki:

- kecamatan;
- desa;
- SLS;
- nama lokasi;
- detail alamat;
- lintang dan bujur;
- geometry titik PostGIS;
- indikator ketidaksesuaian koordinat.

Metode pengisian lokasi:

- GPS perangkat;
- pemilihan titik pada peta;
- input koordinat manual;
- koordinat GPS yang diekstrak dari metadata EXIF foto.

Saat koordinat dipilih, aplikasi dapat menentukan kecamatan, desa, dan SLS terdekat. Server juga mengevaluasi apakah titik yang dipilih masih berada di dalam poligon atau radius wilayah yang dipilih pengguna.

### 3.4 Peta dan kluster hama

Modul peta menyediakan:

- titik laporan berdasarkan jenis;
- filter jenis laporan;
- filter tingkat intensitas;
- filter komoditas;
- filter SR dan triwulan;
- filter kecamatan;
- zona batas SLS;
- kluster serangan hama;
- rincian jumlah titik dan luas terdampak pada kluster.

Kluster dihitung melalui PostGIS DBSCAN dengan jarak sekitar 2 km dan minimum dua titik. Laporan hama berstatus `Submitted` atau terverifikasi, pada rentang intensitas `Sedang`, `Berat`, dan `Puso`, dapat ditampilkan sebagai zona waspada dengan radius 2.000 meter.

### 3.5 Data referensi dan master BPS

Modul referensi mengelola atau menyediakan:

- kecamatan dan desa;
- SLS;
- komoditas;
- fase pertumbuhan tanaman;
- fase dan segmen KSA;
- OPT;
- data KSA bulanan;
- rilis BPS;
- harga produsen;
- metadata Satu Data Indonesia;
- crosswalk dan versi master SLS;
- penutupan periode.

Impor data dapat mencatat sumber, status rilis, dan versi. Data dari seeder ditandai sebagai simulasi sehingga tidak terlihat sebagai angka resmi BPS.

### 3.6 Fenomena BPS

Halaman rekap fenomena mendukung:

- penyaringan tahun, bulan, subround, triwulan, komoditas, dan kecamatan;
- matriks kecamatan;
- narasi KSA/Ubinan/PDRB berbasis aturan;
- ekspor CSV;
- ekspor XLSX dengan metadata, matriks, narasi, data mikro, dan anomali;
- template fenomena PDRB Lapangan Usaha A;
- evaluasi akurasi estimasi terhadap rilis BPS;
- monitoring lapangan;
- penutupan dan pembukaan kembali periode.

Sistem dapat mendeteksi kecamatan yang memiliki data puso pada referensi KSA tetapi tidak memiliki laporan lapangan. Data demikian ditampilkan sebagai blank spot untuk tindak lanjut.

### 3.7 Usulan OPT

Petugas dapat mengajukan OPT baru. Informasi yang dilampirkan mencakup nama, nama ilmiah, nama lokal, kategori, komoditas sasaran, tanda serangan, dan deskripsi.

Usulan memiliki status:

- `Menunggu`;
- `Disetujui`;
- `Ditolak`.

Persetujuan operator atau admin menerbitkan usulan sebagai master OPT aktif.

### 3.8 Fitur pendukung

Fitur pendukung meliputi:

- KPI dashboard;
- pencarian halaman;
- notifikasi in-app;
- riwayat status laporan;
- catatan tindak lanjut hama;
- audit log;
- manajemen pengguna;
- reset kata sandi;
- perubahan tema;
- unduhan template impor;
- status kesehatan database, PostGIS, Redis, dan penyimpanan;
- saldo atau kemajuan sinkronisasi draft lapangan.

---

## 4. Desain dan Antarmuka Pengguna

### 4.1 Layout utama

Antarmuka memakai pola aplikasi administrasi modern:

- sidebar desktop yang dapat diperkecil;
- drawer menu pada perangkat mobile;
- topbar sticky;
- breadcrumb halaman;
- pencarian cepat menu;
- dropdown notifikasi;
- menu berdasarkan hak akses;
- konten responsif.

Komponen visual utama meliputi:

- kartu KPI;
- panel berbingkai;
- tabel desktop;
- kartu daftar untuk mobile;
- badge status;
- empty state;
- indikator proses;
- filter berbentuk tab atau dropdown;
- peta Leaflet;
- ikon Lucide.

### 4.2 Tema

Terdapat tiga tema:

| Tema | Karakter |
|---|---|
| Sawah | Hijau tua sebagai identitas utama dengan latar hijau pucat |
| White | Permukaan putih, border abu-abu, dan kontras slate |
| Dark | Latar hijau gelap dengan warna teks dan chip berkontras |

Pengguna dapat menyimpan preferensi tema pada profil.

### 4.3 Dashboard

Dashboard menyesuaikan isi berdasarkan peran:

- petugas melihat laporan miliknya, draft, dan laporan yang perlu diperbaiki;
- verifikator melihat laporan masuk dan antrean verifikasi;
- pengguna statistik melihat ringkasan kabupaten;
- pengguna dengan hak viewer melihat data resmi yang sudah disaring.

Dashboard menampilkan peta sebaran, jumlah laporan, jumlah menunggu verifikasi, jumlah terverifikasi, laporan terbaru, dan notifikasi.

### 4.4 Form pelaporan

Form pelaporan mendukung:

- pemilihan jenis laporan;
- pemilihan wilayah;
- pemilihan GPS atau peta;
- tanggal kejadian;
- catatan lapangan;
- field domain sesuai jenis laporan;
- foto bukti;
- kompresi foto;
- penyimpanan draf;
- submit langsung atau sinkronisasi antrian.

Pada laporan hama, form juga menampilkan hasil perbandingan populasi dengan ambang ekonomi OPT. Pada laporan panen, sistem dapat menghitung produktivitas berdasarkan luas dan volume/hasil ubinan.

### 4.5 Responsivitas

Desktop memakai sidebar tetap dan tabel penuh. Pada ukuran mobile:

- sidebar berubah menjadi drawer;
- tabel diubah menjadi kartu;
- filter menjadi scroller horizontal;
- target kontrol berukuran sentuh;
- tombol aksi utama tetap mudah dijangkau.

---

## 5. PWA dan Sinkronisasi Offline

### 5.1 Penyimpanan lokal

Frontend menyimpan data lapangan pada IndexedDB dengan dua struktur utama:

- **draft**: data yang masih dapat diedit;
- **outbox**: snapshot pengiriman yang tidak dapat diubah setelah antrian dibuat.

Draft menyimpan payload laporan dan foto yang sudah dikompresi.

### 5.2 Sinkronisasi

Sistem sinkronisasi memiliki:

- UUID klien;
- idempotency key;
- lease sinkronisasi;
- status queued/syncing/failed/synced;
- retry dengan exponential backoff;
- pembatasan jumlah percobaan;
- pencocokan pemilik akun;
- penghapusan foto setelah HTTP sukses;
- sinkronisasi saat browser kembali online.

Jaringan dan perubahan sesi divalidasi sebelum pengiriman. Foto dikirim melalui multipart form dan tidak disimpan sebagai token autentikasi pada outbox.

### 5.3 Instalasi PWA

Aplikasi dapat diinstal sebagai PWA mandiri dengan:

- `start_url` ke halaman utama;
- service worker Workbox;
- cache aplikasi dan aset;
- mode tampilan `standalone`;
- pembaruan aplikasi secara otomatis.

---

## 6. Arsitektur Teknis

### 6.1 Struktur monorepo

```text
apps/
  api/                  Backend Laravel
  web/                  Frontend React PWA
packages/
  shared/               Kontrak OpenAPI dan tipe TypeScript
docker/
docs/
tools/
data/
```

### 6.2 Backend

Backend menggunakan:

- PHP 8.3;
- Laravel 11;
- Laravel Sanctum;
- Spatie Laravel Permission;
- Spatie Activity Log;
- PhpSpreadsheet;
- Predis;
- Dedoc Scramble;
- queue Laravel.

API memakai route autentikasi dan route publik referensi. Mutasi data dilindungi oleh middleware autentikasi dan permission.

### 6.3 Frontend

Frontend menggunakan:

- React 19;
- TypeScript;
- Vite;
- React Router;
- TanStack Query;
- Tailwind CSS;
- Leaflet dan React Leaflet;
- IndexedDB;
- Vitest;
- vite-plugin-pwa.

Tipe API dibangun dari kontrak OpenAPI Laravel. Perintah sinkronisasi tersedia melalui workspace shared.

### 6.4 Database

Database utama adalah PostgreSQL 16 dengan PostGIS 3.4.

Data geospasial mencakup:

- titik laporan;
- poligon kecamatan;
- poligon desa;
- geometry SLS;
- centroid wilayah;
- hasil buffer kluster;
- reverse-geocoding administratif.

Redis menyediakan cache dan queue. Mailpit dapat digunakan sebagai SMTP pengujian.

### 6.5 Infrastruktur

Lingkungan Docker Compose mencakup:

- PostgreSQL/PostGIS;
- Redis;
- Mailpit;
- Laravel melalui Laragon atau PHP development server;
- Vite frontend melalui workspace npm.

PostgreSQL dapat dijalankan di kontainer maupun Laragon, sedangkan frontend memproksikan `/api` dan `/sanctum` ke Laravel.

### 6.6 Kontrak API

API utama dikelompokkan sebagai berikut:

- `/api/auth/*`: login, sesi, profil, tema, kata sandi;
- `/api/districts/*`: master kecamatan, desa, dan SLS;
- `/api/regions/locate`: reverse-geocoding;
- `/api/opts/*`: master dan pencarian OPT;
- `/api/reports/*`: laporan, foto, verifikasi, follow-up, dan kluster;
- `/api/v1/reference/*`: data referensi dan impor;
- `/api/v1/periods/*`: penutupan periode;
- `/api/v1/analytics/*`: akurasi, beban kerja, dan monitoring;
- `/api/phenomena/*`: fenomena dan ekspor;
- `/api/notifications/*`: notifikasi;
- `/api/users/*`: manajemen pengguna;
- `/api/audit-logs`: audit log.

---

## 7. Model Peran dan Hak Akses

### 7.1 Peran

| Peran | Fungsi utama |
|---|---|
| Superadmin | Semua hak sistem dan konfigurasi global |
| Admin | Pengguna, master, verifikasi, arsip, referensi, audit |
| Operator | Verifikasi, master OPT, referensi, arsip |
| Statistisi | Analitik, verifikasi statistik, monitoring, ekspor |
| Petugas | Pembuatan laporan, foto, GPS, draft offline, usulan OPT |
| Viewer | Pembacaan informasi resmi, dashboard, peta, ekspor terbatas |

### 7.2 Pembatasan data

Pembatasan utama:

- petugas hanya melihat dan mengubah laporan miliknya;
- petugas tidak dapat mengakses laporan milik petugas lain;
- viewer hanya melihat laporan berstatus resmi;
- viewer tidak menerima koordinat atau identitas mikro secara berlebihan;
- verifikator dapat melihat laporan dari seluruh wilayah;
- admin dan operator dapat mengelola master;
- export data mikro hanya diberikan kepada role yang memiliki permission terkait.

### 7.3 Permission utama

Contoh permission aplikasi:

- `users.manage`;
- `audit.view`;
- `regions.view`;
- `opts.manage`;
- `opt-proposals.create`;
- `opt-proposals.review`;
- `reports.create`;
- `reports.update`;
- `reports.submit`;
- `reports.verify`;
- `reports.archive`;
- `reports.delete`;
- `dashboard.view`;
- `reference-data.view`;
- `reference-data.manage`;
- `exports.generate`;
- `exports.microdata`;
- `periods.close`.

---

## 8. Alur Penggunaan

### 8.1 Petugas lapangan

1. Login ke aplikasi.
2. Ganti kata sandi jika diminta.
3. Membuka **Buat Laporan Baru**.
4. Memilih jenis laporan.
5. Memilih atau mendeteksi wilayah.
6. Menentukan titik GPS, peta, atau EXIF.
7. Mengisi detail domain.
8. Menambahkan foto.
9. Menyimpan sebagai draf atau mengirim laporan.
10. Jika offline, laporan masuk queue dan dikirim saat koneksi kembali.
11. Memperbaiki laporan jika ditolak.

### 8.2 Verifikator

1. Membuka dashboard atau antrean verifikasi.
2. Memfilter laporan berdasarkan status atau wilayah.
3. Membuka detail laporan.
4. Memeriksa foto, koordinat, isian domain, dan peringatan kualitas.
5. Memverifikasi atau menolak laporan.
6. Mengisi catatan penolakan bila diperlukan.
7. Mengarsipkan laporan terverifikasi bila periode berakhir.

### 8.3 Statistisi atau operator

1. Membuka rekap fenomena.
2. Memilih periode, komoditas, dan wilayah.
3. Membandingkan data lapangan dengan referensi KSA.
4. Memeriksa blank spot dan anomali.
5. Meninjau narasi dan evaluasi akurasi.
6. Menutup periode bila validasi selesai.
7. Mengekspor CSV atau XLSX.

### 8.4 Admin

1. Mengelola pengguna dan role.
2. Mengelola master wilayah dan OPT.
3. Mengimpor referensi BPS/KSA.
4. Memantau health check.
5. Meninjau audit log.
6. Mengarsipkan dan mengelola laporan.
7. Membuka kembali periode apabila dibutuhkan.

---

## 9. Keamanan dan Tata Kelola Data

Kontrol keamanan meliputi:

- cookie autentikasi HttpOnly dan CSRF token;
- proteksi endpoint mutasi;
- permission di route API;
- pembatasan kepemilikan pada petugas;
- first-login password enforcement;
- audit log dengan pelaku dan perubahan;
- soft delete;
- validasi input server;
- pembatasan ukuran dan jenis foto;
- konversi dan pemampatan foto;
- sanitasi data untuk viewer;
- pembulatan atau penyembunyian koordinat sesuai kebijakan;
- duplikasi identifier untuk sinkronisasi aman;
- penanganan idempotensi pada submit offline.

Kualitas data didukung melalui:

- quality flags;
- pemeriksaan kewajaran;
- pencegahan luas tidak logis;
- mismatch segmen kecamatan;
- mismatch koordinat;
- deduplikasi area;
- cross-check KSA;
- aturan ambang ETL OPT;
- snapshot periode tertutup.

---

## 10. Pengujian dan Validasi

Backend memiliki pengujian feature dan unit untuk autentikasi, RBAC, laporan, KSA, Ubinan, PDRB, privasi, offline, cross-check, period closure, geolokasi, dan alur status.

Validasi teknis mencakup:

- PHPUnit/Laravel test;
- PHPStan;
- Laravel Pint;
- TypeScript typecheck;
- frontend ESLint;
- Vitest;
- build PWA produksi;
- sinkronisasi tipe OpenAPI.

Pengujian sebaiknya mencakup:

- validasi draft dan submit;
- hak akses per role;
- idempotensi sinkronisasi;
- kegagalan dan retry jaringan;
- perubahan akun saat queue aktif;
- ketepatan geometry;
- deteksi mismatch koordinat;
- format dan isi ekspor;
- snapshot periode tertutup;
- respons viewport mobile.

---

## 11. Instalasi dan Menjalankan

### 11.1 Prasyarat

- PHP 8.3+;
- ekstensi PostgreSQL, GD, Intl, Mbstring, dan Fileinfo;
- Node.js 22+;
- PostgreSQL 16;
- PostGIS 3.4;
- Redis.

### 11.2 Backend

```bash
cd apps/api
composer install
cp .env.example .env
php artisan migrate
php artisan db:seed
php artisan serve
```

### 11.3 Frontend

```bash
cd apps/web
npm install
npm run dev
```

Frontend development menggunakan alamat default `127.0.0.1:5173` dan memproksikan API ke Laravel.

### 11.4 Sinkronisasi tipe

```bash
npm run sync-types
```

### 11.5 Kontainer

```bash
docker compose up -d
```

Kontainer utama adalah PostgreSQL/PostGIS, Redis, dan Mailpit.

---

## 12. Posisi dan Nilai Produk

JAGAPADI v3 menggabungkan empat lapisan yang biasanya terpisah:

1. **Operasional lapangan** untuk pencatatan kondisi pertanian.
2. **Workflow verifikasi** untuk kontrol mutu.
3. **GIS dan geospasial** untuk pemetaan serta deteksi kluster.
4. **Analitik BPS** untuk fenomena, akurasi, dan ekspor.

Nilai utama aplikasi terletak pada kemampuannya menyatukan pelaporan, verifikasi, offline PWA, geometri wilayah, dan kebutuhan keluaran BPS dalam satu alur.

Produk ini cocok bagi organisasi pertanian atau statistik yang membutuhkan:

- pelaporan lapangan berjejak;
- pemetaan titik dan wilayah;
- validasi berjenjang;
- integrasi data referensi;
- mode offline;
- narasi dan ekspor statistik;
- pembatasan akses berdasarkan role.
