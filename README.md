# JAGAPADI v3 — Monorepo (`new-jagapadi-3509`)

Sistem Pelaporan & Analitik Pertanian Kabupaten Jember (`3509`) — *Full-Stack Modern Rewrite* berbasis **Laravel 11 (PHP 8.3)**, **React 19 PWA (TypeScript + Vite)**, **PostgreSQL 16 + PostGIS 3.4**, dan **Redis 7**.

Platform ini mengintegrasikan pelaporan lapangan multi-domain pertanian dengan pengumpulan fenomena statistik untuk **Badan Pusat Statistik (BPS) Kabupaten Jember** (Survei KSA, Survei Ubinan, dan PDRB Pertanian).

---

## Fitur Utama

- **6 Domain Laporan Pertanian:** Hama/OPT, Irigasi, Ketersediaan Pupuk, Panen & Ubinan, Cuaca/Iklim, Alat & Mesin Pertanian (Alsintan).
- **Pengumpulan Fenomena Statistik BPS:** Dilengkapi atribut komoditas, kode segmen KSA, fase tumbuh KSA, klasifikasi dampak statistik, serta generator narasi fenomena otomatis dan ekspor CSV berstandar BPS.
- **Impor & Penandaan Data KSA:** Data KSA dapat diimpor dari CSV BPS (`POST /api/v1/reference/ksa/import`) dengan metadata `source`, `release_status`, dan `versi`. Data dari seeder ditandai **SIMULASI** dan ditampilkan dengan banner peringatan merah — **bukan angka resmi BPS**. Angka KSA tingkat kecamatan bersifat indikatif.
- **Metodologi BPS (P1–P3):** Panen versi Ubinan (GKP/GKG, ku/ha GKG), tabel fase/segmen KSA & komoditas, validasi silang dua arah, deduplikasi luas, pemeriksaan kewajaran otomatis, harga produsen gabah vs HPP, serta ambang agregasi & pembulatan koordinat untuk `viewer`.
- **Output BPS Siap Pakai:** Template fenomena PDRB Lapangan Usaha A, narasi komparatif q-to-q/y-on-y, ekspor **XLSX 6 sheet** (Metadata, Matriks Kecamatan, Data Mikro anonim, Narasi, Anomali KSA, Fenomena PDRB), dan panel evaluasi akurasi estimasi vs rilis BPS (ARAM/ATAP).
- **Tata Kelola Data:** Metadata Satu Data Indonesia (`GET /api/v1/reference/metadata`), rekomendasi Romantik BPS, versi master SLS + snapshot + crosswalk, kode mitra & rekap beban kerja, serta integrasi **WebAPI BPS** (bukan scraping) melalui queue job.
- **Validasi Silang KSA & Anomali Blank-Spot:** Perbandingan data luas panen & puso KSA bulanan dengan laporan lapangan untuk mendeteksi wilayah terdampak yang belum terlaporkan.
- **Sistem Geospasial PostGIS & Deteksi Kluster Outbreak:** Reverse-geocoding koordinat GPS otomatis ke 31 Kecamatan, 248 Desa/Kelurahan, dan 16.772 sub-SLS aktif (16.538 SLS induk, MFD `2026_1` + referensi 38 Provinsi & 38 Kab/Kota Jawa Timur via `php artisan bps:import-mfd`), disertai algoritma *spatial clustering* untuk peringatan dini ledakan hama.
- **Matriks Peran Berjenjang (RBAC 6 Peran):** `superadmin`, `admin`, `operator`, `statistisi`, `petugas` (mitra statistik), dan `viewer`.
- **Sistem Audit Log & Keamanan:** Pencatatan otomatis seluruh aktivitas (login, kelola pengguna, siklus laporan), *first-login password enforcement* (`must_change_password`), dan notifikasi in-app siklus laporan.
- **Alur Usulan Master OPT:** Alur pengajuan spesies OPT baru dari lapangan hingga verifikasi dan penerbitan kode master OPT aktif oleh operator/admin.
- **Progressive Web App (PWA):** Offline-first draft di IndexedDB, ekstraksi metadata koordinat EXIF kamera, dan sinkronisasi otomatis saat kembali online.

---

## Struktur Monorepo

```text
new-jagapadi-3509/
├── apps/
│   ├── api/                 # Backend API — Laravel 11 (PHP 8.3 LTS) + PostGIS
│   ├── web/                 # Frontend SPA & Field PWA — React 19 + TS + Vite
│   └── ai/                  # Sidecar AI (Python) — squad & agen pendamping
├── packages/
│   └── shared/              # Kontrak tipe TypeScript otomatis dari OpenAPI (`openapi-typescript`)
├── docker/                  # Konfigurasi kontainer & SQL inisialisasi PostGIS
├── docs/                    # Blueprint, PRD, Roadmap, Spesifikasi Server, & Panduan Sistem
├── docker-compose.yml       # PostgreSQL 16 + PostGIS 3.4, Redis 7, Mailpit
└── package.json             # Konfigurasi NPM Workspaces
```

---

## Spesifikasi Server Host (`DESKTOP-221G8EB`)

- **Model:** Lenovo ThinkStation `30BGS0LK00` (`DESKTOP-221G8EB`)
- **Prosesor:** Intel(R) Xeon(R) CPU E3-1220 v6 @ 3.00GHz (4 Core)
- **Memori:** 32.0 GB RAM @ 2400 MHz (PostgreSQL dituning dengan `shared_buffers=2GB`, `effective_cache_size=6GB`)
- **Penyimpanan:** 1.14 TB (tersisa ±335 GB)
- **GPU:** NVIDIA Quadro P600 (2 GB)
- **Sistem Operasi:** Windows 11 Pro 25H2 (OS Build `26200.6718`)

Detail lengkap perangkat keras dan alokasi memori WSL2 tersedia di [`docs/SERVER-HARDWARE-SPEC.md`](docs/SERVER-HARDWARE-SPEC.md).

---

## Cara Menjalankan Aplikasi

### 1. Prasyarat
- PHP 8.3+ dengan ekstensi `pdo_pgsql`, `pgsql`, `fileinfo`, `gd`, `intl`, `mbstring`.
- Node.js 22+.
- PostgreSQL 16 dengan PostGIS 3.4.
- Redis (opsional atau native Laragon).

### 2. Backend (Laravel 11)
```bash
cd apps/api
composer install
cp .env.example .env     # Sesuaikan koneksi DB
php artisan migrate
php artisan db:seed
php artisan serve
```

### 3. Frontend PWA (React 19)
```bash
cd apps/web
npm install
npm run dev              # Mode development
npm run build            # Build PWA produksi
```

### 4. Sinkronisasi Tipe OpenAPI
```bash
npm run sync-types       # Mengekspor skema OpenAPI dari Laravel dan mengompilasi TypeScript definitions
```

---

## Kredensial Pengujian Standar

| Peran | Email | Kata Sandi |
| :--- | :--- | :--- |
| **Superadmin** | `superadmin@jagapadi.test` | `password` |
| **Admin** | `admin@jagapadi.test` | `password` |
| **Operator** | `operator@jagapadi.test` | `password` |
| **Statistisi** | `statistisi@jagapadi.test` | `password` |
| **Petugas Lapangan** | `petugas@jagapadi.test` | `password` |
| **Viewer** | `viewer@jagapadi.test` | `password` |

## Keamanan Akun

- Akun yang wajib ganti sandi ditegakkan API: seluruh endpoint terautentikasi menjawab **403 `password_change_required`** kecuali `auth.me`, `auth.logout`, `auth.change-password`, `auth.theme` (middleware `EnsurePasswordChanged`).
- Reset sandi oleh admin (`POST /api/v1/users/{id}/reset-password`) menghasilkan sandi sementara acak 12 karakter, men-set `must_change_password=true`, mencabut sesi/token; sandi sementara hanya ditampilkan sekali.
- Seeder memakai sandi `password` hanya saat `APP_ENV=local/testing`; lingkungan lain memakai `SEED_DEFAULT_PASSWORD` atau sandi acak 16 karakter (dicetak sekali), dan akun baru wajib ganti sandi saat login pertama.

---

## Pengujian & Kualitas Kode

Sistem mematuhi standar *quality gate* yang ketat:
- **Backend Tests:** `cd apps/api && php artisan test` (77 file tes di `apps/api/tests/**/*Test.php`, 100% lulus)
- **PHPStan Static Analysis:** `cd apps/api && composer analyse` (0 error)
- **Laravel Pint (Lint):** `cd apps/api && composer lint` (lulus)
- **Frontend Typecheck:** `npm run typecheck` (0 error)
- **Frontend Lint:** `npm run lint` (0 error/warning)
- **Frontend Unit Tests:** `cd apps/web && npm test` (8 file tes di `apps/web/src/__tests__/*`)

---

## Dokumentasi Lengkap

Lihat panduan terinci pada folder `docs/`:
- **[`docs/bps/DOKUMENTASI-IMPLEMENTASI.md`](docs/bps/DOKUMENTASI-IMPLEMENTASI.md)** — **Panduan terpadu implementasi rekomendasi BPS 3509** (arsitektur, config, skema, API, alur kerja, operator)
- **[`docs/DOKUMENTASI_SISTEM_V3.md`](docs/DOKUMENTASI_SISTEM_V3.md)** — **Dokumentasi Utama Sistem & Integrasi BPS Jember**
- [`docs/PANDUAN-PENGGUNA-PETUGAS-PENGAWAS.md`](docs/PANDUAN-PENGGUNA-PETUGAS-PENGAWAS.md) — Panduan pakai untuk petugas, pengawas, dan admin
- [`docs/ANALISIS-AKUN-DINAS-TPHP.md`](docs/ANALISIS-AKUN-DINAS-TPHP.md) — Akun Pengolah Data Dinas TPHP (`institution`, dobel role `petugas` + `viewer`, dan perintah `tphp:import`)
- [`docs/ANALISIS-ANDROID-JAGAPADI.md`](docs/ANALISIS-ANDROID-JAGAPADI.md) — Analisis aplikasi Android JAGAPADI (Kotlin + Jetpack Compose) dan implementasi versi Flutter baru (`apps/flutter`)
- [`apps/flutter/README.md`](apps/flutter/README.md) — Aplikasi Flutter JAGAPADI Lapangan (Android + Web): fitur, perbaikan P1, dan cara menjalankan
- [`docs/ANALISIS-AKUN-DUMMY-DINAS-TPHP.md`](docs/ANALISIS-AKUN-DUMMY-DINAS-TPHP.md) — Akun dummy Dinas TPHP (petugas pelapor dan viewer): analisis, perintah `akun:dummy-tphp`, langkah produksi
- [`docs/PENGAWAS-KSA.md`](docs/PENGAWAS-KSA.md) — Akun pengawas KSA (petugas + operator): impor, hak akses, pemasangan
- [`docs/BLUEPRINT.md`](docs/BLUEPRINT.md) — Arsitektur & model data terpadu
- [`docs/PRD.md`](docs/PRD.md) — Matriks RBAC & spesifikasi 6 domain laporan
- [`docs/ROADMAP.md`](docs/ROADMAP.md) — Rencana eksekusi Fase 0 s.d. Fase 5
