# Migrasi Server JAGAPADI v3 ke PC Baru (Windows 11)

**Tanggal paket:** 2026-12-13
**PC lama:** `DESKTOP-221G8EB` (tetap disimpan sebagai **cadangan manual**)
**PC tujuan:** PC Windows 11 baru (menjadi server utama)
**Domain publik:** `https://jagapadi.my.id` (tidak berubah)

---

## 1. Prinsip Dasar (penting)

1. **Ingress Cloudflare mengarah ke `http://localhost:80`** milik PC yang menjalankan `cloudflared`.
   Artinya tidak ada yang perlu diubah di dashboard Cloudflare saat pindah PC.
2. **Hanya satu PC yang boleh menjalankan tunnel `jagapadi-v3` pada satu waktu.**
   Bila dua PC menjalankan tunnel yang sama, Cloudflare membagi koneksi ke keduanya dan
   pengguna akan acak mendapat 502 dari PC yang Apache-nya mati. Hentikan tunnel di PC lama
   sebelum/saat menyalakan di PC baru.
3. **Jangan memindahkan PC lama ke peran lain sebelum PC baru terbukti sehat** (uji lokal dulu,
   baru uji publik).
4. Token tunnel bersifat rahasia (`%USERPROFILE%\.cloudflared\jagapadi-v3.token`).
   Jangan di-commit, jangan dikirim lewat chat/email. Transfer secara langsung antar PC.

---

## 2. Inventaris yang Dipindahkan

| # | Item | Lokasi di PC lama | Cara pindah |
|---|------|-------------------|-------------|
| 1 | Proyek monorepo (± 230 MB, termasuk vendor & node_modules) | `C:\laragon\www\new-jagapadi-3509` | Salin folder **dengan path yang sama** |
| 2 | Database `jagapadi_v3` | PostgreSQL 16 Laragon | Sudah didump: `backup\migrasi-server-2026-12-13\jagapadi_v3-*.dump` + `globals-*.sql` |
| 3 | Foto/dokumen laporan (± 11,5 MB, ± 3.500 file) | `apps\api\storage\app` | Ikut tersalin bersama folder proyek |
| 4 | Konfigurasi environment | `apps\api\.env` (+ `.env` lain bila ada) | Ikut tersalin bersama folder proyek; jaga kerahasiaannya |
| 5 | Token tunnel Cloudflare | `%USERPROFILE%\.cloudflared\jagapadi-v3.token` | Salin manual ke PC baru (path yang sama) |
| 6 | VirtualHost Apache | `C:\laragon\etc\apache2\sites-enabled\jagapadi.test.conf` | Salin ke path yang sama |
| 7 | Sertifikat SSL lokal `jagapadi.test` (opsional, untuk HTTPS LAN) | `C:\laragon\etc\ssl\jagapadi.test.crt` / `.key` | Salin bila ingin `https://jagapadi.test` tetap jalan |
| 8 | Scheduled Task `JAGAPADI Cloudflare Tunnel` | Task Scheduler | Pasang ulang via skrip (lihat §8) |
| 9 | Scheduled Task `JAGAPADI Laravel Scheduler` | Task Scheduler | Pasang ulang via skrip (lihat §9) |
| 10 | Konfigurasi Cloudflare (WAF, cache, rate limit, SSL) | Dashboard Cloudflare | **Tidak perlu dipindah** (tetap di akun Cloudflare) |

---

## 3. Perangkat Lunak yang Harus Ada di PC Baru

| Komponen | Versi di PC lama | Keterangan |
|---|---|---|
| Windows | 11 Pro | Aktifkan *Power on after AC loss* di BIOS |
| Laragon | 6.0.0 | Termasuk Apache + PHP + PostgreSQL + Redis |
| Apache | httpd-2.4.54-win64-VS16 | Modul aktif: `headers`, `rewrite`, `ssl`, `proxy`, `proxy_http`, PHP mod_php |
| PHP | 8.3.36 (x64) | Ekstensi: `fileinfo, gd, intl, mbstring, exif, openssl, pdo_pgsql, pgsql, pdo_sqlite, sqlite3, xsl, zip` (+ `mysqli`, `pdo_mysql` legacy) |
| PostgreSQL | 16 (Laragon, `C:\laragon\bin\postgresql\postgresql-16`) | **Wajib ada PostGIS** di `share\extension` |
| Redis | 5.0.14.1 | Opsional (aplikasi kini memakai `CACHE_STORE=file`), tapi disiapkan |
| Node.js | v24.11.0 | Hanya bila ingin build ulang frontend |
| Composer | 2.8.12 | Bila perlu `composer install` |
| Git | 2.37.3 | Opsional |
| cloudflared | 2026.11.1 | Pasang dari MSI `cloudflared-windows-amd64.msi` |

> **Penting:** pastikan PostgreSQL di PC baru benar-benar memiliki ekstensi PostGIS
> (`Test-Path 'C:\laragon\bin\postgresql\postgresql-16\share\extension\postgis.control'`).

---

## 4. Langkah A — Salin Proyek

Dari PC baru (jalankan PowerShell):

```powershell
# Lewat share admin (PC lama harus menyediakan share C$), atau lewat USB.
robocopy "\\DESKTOP-221G8EB\c$\laragon\www\new-jagapadi-3509" "C:\laragon\www\new-jagapadi-3509" /E /R:2 /W:2
```

> Path tujuan **disarankan sama persis** (`C:\laragon\www\new-jagapadi-3509`) karena vhost
> Apache dan beberapa skrip memakai path absolut. Bila berbeda, sesuaikan `jagapadi.test.conf`.

---

## 5. Langkah B — Siapkan Database

```powershell
$pg = 'C:\laragon\bin\postgresql\postgresql-16\bin'
$dump = Get-ChildItem 'C:\laragon\www\new-jagapadi-3509\backup\migrasi-server-2026-12-13\jagapadi_v3-*.dump' | Select-Object -First 1
$glob = Get-ChildItem 'C:\laragon\www\new-jagapadi-3509\backup\migrasi-server-2026-12-13\globals-*.sql' | Select-Object -First 1

# 1) Pastikan server PostgreSQL berjalan (Laragon → Start PostgreSQL)
& "$pg\psql.exe" -U postgres -h 127.0.0.1 -c "SELECT version();"

# 2) Pulihkan role/global (aman bila role sudah ada? periksa pesan 'already exists')
& "$pg\psql.exe" -U postgres -h 127.0.0.1 -d postgres -f $glob.FullName

# 3) Buat database kosong (nama & owner sesuai .env: lihat DB_DATABASE / DB_USERNAME)
& "$pg\createdb.exe" -U postgres -h 127.0.0.1 -T template0 -O postgres jagapadi_v3

# 4) Restore dump
& "$pg\pg_restore.exe" -U postgres -h 127.0.0.1 -d jagapadi_v3 --no-owner --no-privileges $dump.FullName

# 5) Verifikasi
& "$pg\psql.exe" -U postgres -h 127.0.0.1 -d jagapadi_v3 -c "SELECT postgis_version();"
& "$pg\psql.exe" -U postgres -h 127.0.0.1 -d jagapadi_v3 -c "SELECT count(*) AS laporan FROM reports;"
& "$pg\psql.exe" -U postgres -h 127.0.0.1 -d jagapadi_v3 -c "SELECT count(*) AS sls FROM sls;"
```

Catatan:
- Bila `globals.sql` mengeluh role sudah ada, itu wajar — lanjutkan.
- Bila restore mengeluh `extension "postgis" is not available`, PostGIS belum terpasang di PostgreSQL PC baru (lihat §3).
- `pg_restore` boleh menampilkan beberapa warning untuk extension/komentar; pastikan tidak ada error pada tabel `reports`, `sls`, `users`.

---

## 6. Langkah C — Konfigurasi Aplikasi

`.env` sudah ikut tersalin bersama proyek. Periksa hanya bagian ini:

```powershell
Get-Content 'C:\laragon\www\new-jagapadi-3509\apps\api\.env' |
  Select-String '^(APP_ENV|APP_URL|DB_HOST|DB_PORT|DB_DATABASE|DB_USERNAME|QUEUE_CONNECTION|CACHE_STORE)='
```

Nilai penting yang harus tetap sama seperti PC lama:
- `APP_ENV=production`, `APP_URL=https://jagapadi.my.id`
- `DB_HOST=127.0.0.1`, `DB_PORT=5432`, `DB_DATABASE=jagapadi_v3`
- `APP_KEY` **jangan diganti** (kalau diganti, data terenkripsi tidak bisa dibuka)
- Domain publik di `SANCTUM_STATEFUL_DOMAINS`

Lalu dari `apps\api`:

```powershell
cd C:\laragon\www\new-jagapadi-3509\apps\api
php artisan storage:link     # jika public\storage belum ada
php artisan config:clear
php artisan optimize:clear
php artisan migrate:status  # pastikan tidak ada migrasi "Pending"
```

---

## 7. Langkah D — Apache VirtualHost

1. Salin `jagapadi.test.conf` ke `C:\laragon\etc\apache2\sites-enabled\` di PC baru.
2. (Opsional) Salin sertifikat `jagapadi.test.crt/.key` ke `C:\laragon\etc\ssl\`.
3. Pastikan modul Apache `headers`, `rewrite`, `ssl` aktif (Laragon default sudah).
4. Restart Apache: Laragon → *Stop All* → *Start All*.
5. Uji lokal:
   ```powershell
   curl.exe -s -o NUL -w "HTTP %{http_code}`n" -H "Host: jagapadi.my.id" http://localhost/
   curl.exe -s -o NUL -w "HTTP %{http_code}`n" -H "Host: jagapadi.my.id" http://localhost/api/health
   ```

> Frontend dilayani dari `apps\web\dist` (build produksi). Bila `dist` hilang:
> `cd apps\web; npm ci; npm run build`.

---

## 8. Langkah E — Pindahkan Tunnel Cloudflare

**Urutan wajib (downtime singkat ± 1–2 menit):**

1. **Hentikan tunnel di PC lama** (dari PC lama):
   ```powershell
   Stop-ScheduledTask -TaskName 'JAGAPADI Cloudflare Tunnel' -ErrorAction SilentlyContinue
   Stop-Process -Name cloudflared -Force -ErrorAction SilentlyContinue
   # Karena PC lama jadi cadangan manual, matikan juga autostart-nya:
   Disable-ScheduledTask -TaskName 'JAGAPADI Cloudflare Tunnel' -ErrorAction SilentlyContinue
   ```
   (Bila memakai Windows service: `Stop-Service Cloudflared; Set-Service Cloudflared -StartupType Manual`.)

2. **Pasang tunnel di PC baru**:
   - Pasang `cloudflared-windows-amd64.msi`.
   - Salin `jagapadi-v3.token` dari `%USERPROFILE%\.cloudflared\` PC lama ke path yang sama di PC baru.
   - Jalankan salah satu skrip proyek:
     - **Service (24 jam, perlu admin):** `scripts\windows\pasang-cloudflared.cmd`
     - **Tanpa admin (aktif saat login):** `scripts\windows\jalankan-tunnel-tanpa-admin.cmd`
       (pilih "pakai token tersimpan" = `y`)

3. Verifikasi:
   ```powershell
   curl.exe -I https://jagapadi.my.id/
   ```
   Dashboard Cloudflare → Tunnels → `jagapadi-v3` → **Healthy**.

---

## 9. Langkah F — Scheduled Task Laravel

```powershell
cd C:\laragon\www\new-jagapadi-3509
powershell -ExecutionPolicy Bypass -File scripts\windows\pasang-penjadwal-laravel.ps1
```

Task ini menjalankan `php artisan schedule:run` tiap menit (BMKG, harga, iklim, inflasi, queue).
Log: `apps\api\storage\logs\scheduler.log`.

---

## 10. Verifikasi Akhir (checklist)

| # | Uji | Harapan |
|---|-----|---------|
| 1 | `http://localhost/` dengan Host `jagapadi.my.id` | HTTP 200 (SPA) |
| 2 | `http://localhost/api/health` | JSON status sehat |
| 3 | Login akun uji di `http://jagapadi.test` | Berhasil, dashboard tampil |
| 4 | Laporan + peta + foto (`/storage/...`) | Data & foto tampil |
| 5 | `https://jagapadi.my.id/` | HTTP 200 via tunnel |
| 6 | `https://jagapadi.my.id/api/health` | JSON sehat |
| 7 | Dashboard Cloudflare → Tunnels | `jagapadi-v3` Healthy |
| 8 | `Get-ScheduledTask 'JAGAPADI*'` | Tunnel & Scheduler `Running/Ready` |
| 9 | Login ulang PWA di HP | Berfungsi, service worker normal |
| 10 | Restart PC baru | Tunnel & scheduler otomatis menyala lagi |

---

## 11. Rollback (PC lama kembali jadi server)

```powershell
# Di PC BARU: matikan tunnel
Stop-ScheduledTask -TaskName 'JAGAPADI Cloudflare Tunnel' -ErrorAction SilentlyContinue
Stop-Process -Name cloudflared -Force -ErrorAction SilentlyContinue

# Di PC LAMA: nyalakan lagi
Enable-ScheduledTask -TaskName 'JAGAPADI Cloudflare Tunnel'
Start-ScheduledTask -TaskName 'JAGAPADI Cloudflare Tunnel'
# Pastikan Laragon (Apache + PostgreSQL) menyala
```

DNS, ingress, token, dan sertifikat Cloudflare **tidak berubah** saat rollback.

---

## 12. Keamanan

- Token tunnel & `.env` tidak boleh dimasukkan ke repo/backup cloud publik.
- Hapus paket migrasi (`backup\migrasi-server-2026-12-13`) dari PC baru setelah restore diverifikasi.
- Pertimbangkan rotasi token (Dashboard → `jagapadi-v3` → Rotate token) setelah migrasi selesai dan stabil.
- Aktifkan HSTS di Cloudflare setelah beberapa hari stabil.
