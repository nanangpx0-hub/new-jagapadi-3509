# Catatan Setup Lokal JAGAPADI v3 (Laragon, Tanpa Docker)

Tanggal setup: **26 November 2026**
Lokasi proyek: `C:\laragon\www\new-jagapadi-3509`

---

## 1. Status Akhir

| Komponen | Status | Keterangan |
|---|---|---|
| PHP | ✅ | `8.3.36` NTS x64 di `C:\laragon\bin\php\php-8.3.36-nts-Win32-vs16-x64` |
| PostgreSQL | ✅ | `16.6` di `C:\laragon\bin\postgresql\postgresql-16`, port `5432` |
| PostGIS | ✅ | `3.4.2` (kompatibel dengan PG 16.6) |
| Redis | ✅ | `5.0.14.1` di `C:\laragon\bin\redis\redis-x64-5.0.14.1`, port `6379` |
| Database | ✅ | `jagapadi_v3` — 57 tabel, 16.775 SLS, 10 user |
| Backend API | ✅ | Laravel 11 di `http://127.0.0.1:8000` |
| Frontend PWA | ✅ | React 19 + Vite di `http://127.0.0.1:5173` |
| Health check | ✅ | `http://127.0.0.1:8000/api/health` → `status: ok` |
| Build produksi | ✅ | `npm run build` berhasil, `apps/web/dist` diperbarui |
| Autostart | ✅ | Aktif saat login Windows |

---

## 2. Yang Diubah / Dipasang

### a. PHP 8.3.36
- Diunduh dari arsip resmi PHP, diekstrak ke folder `bin\php` Laragon.
- `php.ini` dibuat dari `php.ini-development` dan diaktifkan:
  `pdo_pgsql`, `pgsql`, `gd`, `intl`, `mbstring`, `fileinfo`, `zip`, `openssl`, `curl`, `exif`.
- `memory_limit=512M`, `upload_max_filesize=64M`, `post_max_size=64M`,
  `max_execution_time=300`, `date.timezone=Asia/Jakarta`.
- `C:\laragon\usr\laragon.ini` diarahkan ke PHP 8.3.36.

### b. PostgreSQL 16.6 + PostGIS
- Binari PostgreSQL 16.6 dipasang ke `C:\laragon\bin\postgresql\postgresql-16`.
- Cluster baru dibuat di `C:\laragon\data\postgresql-16`
  (user `postgres`, autentikasi lokal `trust`, encoding UTF8).
- PostGIS **3.4.2** dipasang ke folder PostgreSQL 16.
  > Catatan: PostGIS 3.7.0 yang terbaru gagal dimuat di PostgreSQL 16.6
  > (`postgis-3.dll` tidak kompatibel). Versi 3.4.2 terbukti kompatibel.
- PostgreSQL 14 lama di `C:\laragon\data\postgresql-14` **tidak dihapus**,
  hanya dihentikan. `laragon.ini` sekarang menunjuk PostgreSQL 16.

### c. Database
- Database `jagapadi_v3` dibuat ulang, ekstensi `postgis` aktif.
- Restore dari `C:\jagapadi\database\jagapadi_v3.dump` (custom format PG 16)
  dengan `pg_restore --no-owner --no-privileges` → **exit code 0, tanpa error**.
- Verifikasi: 57 tabel, 10 user, 31 kecamatan, 16.775 SLS.

### d. Konfigurasi backend (`apps/api/.env`)
Dibuat dari `.env.example` dengan penyesuaian lokal:
```env
APP_URL=http://127.0.0.1:8000
FRONTEND_URL=http://127.0.0.1:5173

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=jagapadi_v3
DB_USERNAME=postgres
DB_PASSWORD=postgres

REDIS_CLIENT=predis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
CACHE_STORE=redis
QUEUE_CONNECTION=redis

MAIL_MAILER=log   # agar tidak error karena Mailpit tidak dijalankan
```
`APP_KEY` sudah digenerate. `storage:link`, `config:clear`, `cache:clear`,
`route:clear`, dan `view:clear` sudah dijalankan. Semua migrasi berstatus **Ran**.

### e. Frontend
- `npm install` di root monorepo (656 paket).
- `npm run build` berhasil (PWA + service worker tergenerate).
- Node yang dipakai: **v24.13.0** (system-wide, memenuhi syarat `>= 22`).

---

## 3. Cara Menjalankan

### Cara cepat (klik dua kali)
```
C:\laragon\www\new-jagapadi-3509\scripts\windows\jalankan-jagapadi.cmd
```

Atau dari PowerShell:
```powershell
powershell -ExecutionPolicy Bypass -File "C:\laragon\www\new-jagapadi-3509\scripts\windows\jalankan-jagapadi.ps1"
```

Script akan:
1. Menjalankan PostgreSQL 16 (jika belum jalan)
2. Menjalankan Redis (jika belum jalan)
3. Menjalankan API Laravel di port 8000
4. Menjalankan Vite di port 5173
5. Memeriksa `/api/health` dan membuka browser

### Cara berhenti
```
C:\laragon\www\new-jagapadi-3509\scripts\windows\hentikan-jagapadi.cmd
```

### Autostart
File berikut aktif dan akan menjalankan semua layanan secara diam-diam saat login:
```
%APPDATA%\Microsoft\Windows\Start Menu\Programs\Startup\jagapadi-autostart.vbs
```
Untuk menonaktifkan, hapus file tersebut.

### Manual (sesuai spesifikasi)
```powershell
# Terminal 1 — API
cd C:\laragon\www\new-jagapadi-3509\apps\api
C:\laragon\bin\php\php-8.3.36-nts-Win32-vs16-x64\php.exe artisan serve --host=127.0.0.1 --port=8000

# Terminal 2 — Frontend
cd C:\laragon\www\new-jagapadi-3509
npm run dev:web
```

---

## 4. URL & Kredensial

| Layanan | URL |
|---|---|
| Aplikasi | http://127.0.0.1:5173 |
| API | http://127.0.0.1:8000/api |
| Health check | http://127.0.0.1:8000/api/health |

| Peran | Email | Kata sandi |
|---|---|---|
| Superadmin | `superadmin@jagapadi.test` | `password` |
| Admin | `admin@jagapadi.test` | `password` |
| Operator | `operator@jagapadi.test` | `password` |
| Statistisi | `statistisi@jagapadi.test` | `password` |
| Petugas Lapangan | `petugas@jagapadi.test` | `password` |
| Viewer | `viewer@jagapadi.test` | `password` |

> Ganti kata sandi default sebelum dipakai di jaringan produksi.

---

## 5. Verifikasi yang Sudah Dilakukan

- `GET /api/health` → HTTP 200, `database/postgis/redis/storage` semuanya `ok`.
- Login `superadmin@jagapadi.test` via `POST /api/auth/login` → token + permission lengkap.
- Login melalui UI di `http://127.0.0.1:5173` → dashboard tampil dengan data nyata
  (9 laporan, prakiraan cuaca, peta wilayah), tanpa error console.
- Endpoint terautentikasi `/api/reports`, `/api/users`, `/api/districts` → HTTP 200.
- `npm run build` → sukses, PWA service worker tergenerate.
- Uji hentikan → jalankan ulang seluruh layanan → health tetap `ok`.

---

## 6. Log & Troubleshooting

Log ada di `C:\laragon\www\new-jagapadi-3509\logs`:
- `api.out.log`, `api.err.log` — Laravel
- `web.out.log`, `web.err.log` — Vite
- `postgres.log`, `pgctl.out.log`, `pgctl.err.log` — PostgreSQL
- Log aplikasi Laravel: `apps\api\storage\logs\laravel.log`

Masalah umum:
- **Port sudah dipakai** → jalankan `hentikan-jagapadi.cmd` lalu start ulang.
- **PostGIS error saat restore** → pastikan memakai PostGIS 3.4.2 untuk PG 16.6.
- **`php artisan` versi salah** → gunakan path PHP 8.3.36 di atas, atau pilih
  PHP 8.3.36 dari menu Laragon.
- **Frontend tidak terbuka** → cek `logs\web.err.log`; pastikan `npm install` selesai.

---

## 7. File Instalasi (Cache Offline)

Unduhan installer disimpan di `C:\jagapadi\setup-downloads` (~1,1 GB):
- `php-8.3.36-nts.zip`
- `postgresql-16.6-binaries.zip`
- `postgis-bundle-pg16-3.4.2x64.zip`
- `postgis-bundle-pg16-3.7.0x64.zip` (tidak dipakai, tidak kompatibel dengan PG 16.6)

Folder tersebut boleh dihapus jika tidak diperlukan.
