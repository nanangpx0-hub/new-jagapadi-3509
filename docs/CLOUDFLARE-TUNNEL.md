# Akses Publik via Cloudflare Tunnel — `https://jagapadi.my.id`

Status: **aktif** sejak 2026-11-19. Server: PC Windows (Laragon) tanpa IP publik / port terbuka.

```
Pengguna (HP/PWA) ─HTTPS→ Cloudflare (WAF, cache, rate limit) ─tunnel→ cloudflared (PC server)
                                                                     └→ Apache http://localhost:80 (vhost jagapadi.test
                                                                        + ServerAlias jagapadi.my.id www.jagapadi.my.id)
                                                                        ├ /        → apps/web/dist (SPA/PWA)
                                                                        ├ /api     → apps/api/public (Laravel)
                                                                        └ /storage → apps/api/public/storage
```

## Cloudflare (akun pemilik domain)

| Bagian | Nilai |
|---|---|
| Tunnel | **`jagapadi-v3`** (ID `7bd387ef-3aa2-4047-aafe-f5b71b009e46`), dikelola dari dashboard |
| Rute | `jagapadi.my.id` dan `www.jagapadi.my.id` → `http://localhost:80` |
| DNS | Record Tunnel `jagapadi.my.id`, `www` → `jagapadi-v3` (proxied) |
| Tunnel lama | `jagapadi-server` (dikelola file lokal di komputer lama, status Down) — **tidak diubah**; masih memegang `sipandhalu.my.id` |
| SSL/TLS | Always Use HTTPS **on**, Minimum TLS **1.2**, TLS 1.3 on, Automatic HTTPS Rewrites on. HSTS **belum** (aktifkan setelah stabil) |
| Cache Rule | *JAGAPADI - bypass cache API, foto laporan, service worker*: bypass untuk `/api/*`, `/sanctum/*`, `/storage/*`, `/sw.js`, `/registerSW.js`, `/manifest.webmanifest`, `/index.html` |
| Rate limit | *JAGAPADI - batasi percobaan login*: `POST /api/auth/login` > 10 req / 10 dtk per IP → blok 10 dtk |
| Speed | Rocket Loader & Content Optimization **off** (jangan dinyalakan — merusak SPA/PWA) |

## Server (PC Laragon)

- `cloudflared` 2026.11.1 terpasang di `C:\Program Files (x86)\cloudflared\`.
- **Jalur utama (direkomendasikan):** dipasang sebagai Windows service dengan hak Administrator lewat
  `scripts/windows/pasang-cloudflared.ps1` (klik kanan → *Run as administrator*); aktif 24 jam tanpa login.
  Token: `%USERPROFILE%\.cloudflared\jagapadi-v3.token` (izin baca hanya akun pemilik; **jangan di-commit / dibagikan**).
  Log: `%USERPROFILE%\.cloudflared\jagapadi-v3.log`.
- **Alternatif (tanpa Administrator):** Task Scheduler per-pengguna "JAGAPADI Cloudflare Tunnel" via
  `scripts/windows/jalankan-tunnel-tanpa-admin.ps1` / `.cmd`, otomatis saat login; tunnel hanya aktif
  selama akun Windows tersebut login.
- Apache: `C:\laragon\etc\apache2\sites-enabled\jagapadi.test.conf` vhost `*:80` memuat
  `ServerAlias jagapadi.my.id www.jagapadi.my.id` (cadangan: `C:\laragon\etc\apache2\jagapadi.test.conf.bak-2026-11-18`).
- Laravel `apps/api/.env`: `APP_DEBUG=false`, `LOG_LEVEL=warning`, `APP_URL=https://jagapadi.my.id`, domain publik di
  `SANCTUM_STATEFUL_DOMAINS` (cadangan `.env.bak-2026-11-18-cloudflare`).
- `apps/api/bootstrap/app.php`: `trustProxies(at: ['127.0.0.1','::1'])` → `$request->ip()` = IP asli pengguna
  (rate limit login & audit log), `isSecure()` benar; header forwarded dari klien LAN/internet diabaikan
  (`tests/Feature/TrustedProxyTest.php`).
- Frontend publik: sajikan dari build produksi (`cd apps/web && npm run build`, lalu `vite preview`/server statis),
  **bukan** dev server, karena mode dev menampilkan panel akun demo.
- Login: daftar akun demo + password demo **hanya** ada di mode pengembangan (`npm run dev`) atau build dengan
  `VITE_SHOW_DEMO_LOGIN=true`; build produksi tidak memuatnya.

## Operasional

| Tugas | Cara |
|---|---|
| Cek status | Service utama: `Get-Service -Name cloudflared`; alternatif task: `Get-ScheduledTask -TaskName 'JAGAPADI Cloudflare Tunnel'`; dashboard → Tunnels → `jagapadi-v3` (Healthy) |
| Restart tunnel | Service utama: `Restart-Service cloudflared`; alternatif: Task Scheduler → *JAGAPADI Cloudflare Tunnel* → End lalu Run (atau jalankan ulang skrip) |
| Deploy frontend | `cd apps/web && npm run build` (dist dilayani langsung; cache Cloudflare tidak menahan `index.html`/`sw.js`) |
| Ubah `.env` | `php artisan config:clear` (atau `config:cache` setelah deploy — jangan saat menjalankan test) |
| Error 1033/530 | `cloudflared` tidak berjalan → cek task/log; Error 502 → Apache mati (Laragon) |
| Rotasi token | Dashboard → `jagapadi-v3` → Rotate token, lalu jalankan ulang skrip pemasang dengan token baru |

## Tindak lanjut keamanan (wajib sebelum dipakai petugas)

1. ✅ (2026-11-20) **Semua 10 akun** yang masih memakai kata sandi bawaan `password` ditandai
   `must_change_password=true`. Ditegakkan di server oleh middleware `password.changed`
   (`app/Http/Middleware/EnsurePasswordChanged.php`): seluruh API terautentikasi menjawab **403
   `password_change_required`** kecuali `auth.me`, `auth.logout`, `auth.change-password`, `auth.theme`; frontend
   mengarahkan ke `/akun`. Kata sandi baru wajib ≥ 8 karakter dan berbeda dari yang lama. `UserSeeder` tidak lagi
   menimpa kata sandi/flag akun yang sudah ada (akun baru otomatis wajib ganti). Tes: `MustChangePasswordTest`.
   **Catatan:** tes backend berjalan di database yang sama dengan aplikasi (hanya rollback transaksi);
   `tests/TestCase.php` mematikan flag di dalam transaksi tes saja. Sebaiknya siapkan database tes terpisah.
   Sisa tindakan: tiap pemilik akun login lalu mengganti kata sandi; nonaktifkan akun yang tidak dipakai
   (mis. `*.uji@jagapadi.test`).
2. Purge data uji: `php apps/api/artisan jagapadi:uji-dummy --purge` (hapus permanen 93 laporan uji).
3. Aktifkan HSTS setelah beberapa hari stabil; pertimbangkan Cloudflare Access untuk halaman admin.
4. Perbarui PHP Laragon (Cloudflare memberi peringatan *php2shell*).
5. UPS + BIOS "power on after AC loss" + backup PostgreSQL terjadwal (server = PC kantor).
