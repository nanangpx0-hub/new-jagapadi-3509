# Operasional Cloudflare Tunnel — JAGAPADI v3 (`jagapadi.my.id`)

**Status Terakhir:** Aktif & Berjalan (`Running`)  
**Domain Utama:** `https://jagapadi.my.id/`  
**Domain Alternatif:** `https://www.jagapadi.my.id/`  
**Tanggal Konfigurasi:** 18 November 2026  

---

## 1. Arsitektur & Alur Akses

```
[ Klien / HP Mitra BPS ]
          │ (HTTPS)
          ▼
[ Cloudflare Edge Network ] (jagapadi.my.id)
          │ (QUIC / Argo Smart Routing Tunnel)
          ▼
[ cloudflared.exe di Windows Host ] (Task Scheduler)
          │ (HTTP ke localhost:80)
          ▼
[ Apache Web Server (Laragon) ]
    ├── /           ──> apps/web/dist/ (React SPA / PWA JAGAPADI v3)
    ├── /api/       ──> apps/api/public/ (Laravel 11 REST API)
    └── /sanctum/   ──> apps/api/public/ (Sanctum SPA Auth & CSRF)
```

---

## 2. Identitas & Konfigurasi Tunnel

- **Nama Tunnel Cloudflare:** `jagapadi-v3`
- **ID Tunnel:** `7bd387ef-3aa2-4047-aafe-f5b71b009e46`
- **Lokasi Eksekusi:** `C:\Program Files (x86)\cloudflared\cloudflared.exe`
- **Penyimpanan Token & Sertifikat:**
  - Token: `%USERPROFILE%\.cloudflared\jagapadi-v3.token` (hak akses khusus pengguna, ACL `R,W`)
  - Sertifikat Asal: `%USERPROFILE%\.cloudflared\cert.pem`
  - Log Eksekusi: `%USERPROFILE%\.cloudflared\jagapadi-v3.log`
- **Ingress Rule Cloudflare:**
  - `jagapadi.my.id` → `http://localhost:80`
  - `www.jagapadi.my.id` → `http://localhost:80`
  - Catch-all → `http_status:404`

---

## 3. Otomasi Boot & Task Scheduler (Non-Admin Mode)

Tunnel didaftarkan sebagai Scheduled Task Windows agar berjalan mandiri di latar belakang tanpa memerlukan jendela terminal terbuka dan otomatis menyala setiap pengguna login ke PC:

- **Nama Task:** `JAGAPADI Cloudflare Tunnel`
- **Trigger:** *At log on of current user*
- **Aksi:** Menjalankan `cloudflared.exe tunnel --no-autoupdate --logfile "%USERPROFILE%\.cloudflared\jagapadi-v3.log" run --token-file "%USERPROFILE%\.cloudflared\jagapadi-v3.token"`
- **Pengaturan:** 
  - Tidak ada batas waktu eksekusi (*Indefinite*)
  - Otomatis restart jika gagal (interval 1 menit, hingga 999 kali)
  - Tetap berjalan pada kondisi daya baterai laptop

---

## 4. Perintah Operasional Cepat (PowerShell)

### A. Memeriksa Status Tunnel
```powershell
# Cek status Task Scheduler
Get-ScheduledTask -TaskName 'JAGAPADI Cloudflare Tunnel'

# Cek proses berjalan
Get-Process cloudflared -ErrorAction SilentlyContinue

# Cek koneksi tunnel ke Cloudflare Edge
& "C:\Program Files (x86)\cloudflared\cloudflared.exe" tunnel info jagapadi-v3
```

### B. Menjalankan / Menghentikan Manual
```powershell
# Memulai Tunnel
Start-ScheduledTask -TaskName 'JAGAPADI Cloudflare Tunnel'

# Menghentikan Tunnel
Stop-ScheduledTask -TaskName 'JAGAPADI Cloudflare Tunnel'
Stop-Process -Name cloudflared -Force -ErrorAction SilentlyContinue
```

### C. Menguji Akses dari Terminal
```powershell
# Uji Frontend
curl.exe -I https://jagapadi.my.id/

# Uji Backend API CSRF
curl.exe -I https://jagapadi.my.id/sanctum/csrf-cookie
```

---

## 5. Troubleshooting Cepat

| Gejala | Penyebab Umum | Solusi |
|---|---|---|
| **Error 1033 / 530** | `cloudflared` tidak aktif di PC lokal | Jalankan `Start-ScheduledTask -TaskName 'JAGAPADI Cloudflare Tunnel'` atau double-click `scripts/windows/jalankan-tunnel-tanpa-admin.cmd`. |
| **Error 502 Bad Gateway** | Apache Laragon (port 80) mati atau belum siap | Buka Laragon dan klik **Start All** (pastikan Apache menyala hijau). |
| **Error 404 pada API** | Konfigurasi VirtualHost Apache belum mencakup alias `/api` | Pastikan `C:\laragon\etc\apache2\sites-enabled\jagapadi.test.conf` terkonfigurasi dengan `Alias /api` dan `ServerAlias jagapadi.my.id`. |
