# Tugas: Pasang Cloudflare Tunnel (cloudflared) di PC Server JAGAPADI sampai tuntas

Anda adalah AI agent dengan akses terminal PowerShell penuh di **PC server Windows 11**. Kerjakan seluruh tugas ini **secara otonom dari awal sampai selesai**: jangan berhenti untuk meminta konfirmasi pada keputusan teknis, jangan bertanya "apakah saya boleh…", cukup kerjakan, verifikasi, dan laporkan. Satu-satunya hal yang boleh Anda minta ke pengguna: **token tunnel (rahasia)** dan **elevasi Administrator** bila belum tersedia.

---

## Konteks

- **Proyek:** JAGAPADI v3 di `C:\laragon\www\new-jagapadi-3509` (Laravel 11 + React PWA, dilayani Apache Laragon di port 80).
- **Domain publik:** `https://jagapadi.my.id` dan `https://www.jagapadi.my.id`.
- **Tunnel:** `jagapadi-v3` (ID `7bd387ef-3aa2-4047-aafe-f5b71b009e46`), dikelola dari dashboard Cloudflare dengan ingress ke `http://localhost:80`. **Karena itu semua konfigurasi Cloudflare sudah selesai dan tidak boleh diubah dari PC ini.**
- **Token tunnel:** file rahasia `%USERPROFILE%\.cloudflared\jagapadi-v3.token` (mungkin sudah ada bila disalin dari PC lama; bila belum, pengguna akan menempelkannya sekali).
- **Skrip proyek yang sudah tersedia** (rujukan perilaku, bukan wajib dipakai):
  - `scripts\windows\pasang-cloudflared.cmd` → service Windows (butuh admin)
  - `scripts\windows\jalankan-tunnel-tanpa-admin.cmd` → Task Scheduler per-pengguna
  - Runbook migrasi: `docs\MIGRASI-SERVER-PC-BARU.md` bagian §8

---

## Aturan wajib

1. **Otonom.** Selesaikan sendiri: unduh, pasang, konfigurasi, jalankan, uji, perbaiki bila gagal. Jangan berhenti di tengah dengan pertanyaan teknis.
2. **Rahasia.** Token tunnel dan isi `.env` tidak boleh dicetak ke layar, log, laporan, atau file di luar `%USERPROFILE%\.cloudflared\`. Saat meminta token, gunakan input tersembunyi (`Read-Host -AsSecureString`).
3. **Jangan menyentuh dashboard Cloudflare.** Jangan membuat tunnel baru, jangan mengubah DNS/ingress, jangan rotate token.
4. **Hanya satu PC yang boleh menjalankan tunnel `jagapadi-v3`.** Sebelum menyalakan tunnel di PC ini, pastikan tunnel di PC lama sudah berhenti. Jika Anda tidak dapat memastikan itu, catat sebagai peringatan di laporan akhir (jangan abaikan).
5. **Jangan mengubah keamanan sistem**: jangan mematikan firewall/antivirus, jangan mengubah registry sistem di luar kebutuhan pemasangan service, jangan menonaktifkan Windows Update.
6. **Idempoten & aman diulang.** Periksa dulu apa yang sudah ada (cloudflared, service/task, token) sebelum memasang; jangan membuat duplikat tugas/service.

---

## Langkah kerja

### 0. Pra-cek (laporkan singkat hasilnya)

```powershell
# Harus Administrator; bila tidak, elevasi sendiri lalu lanjutkan di jendela baru.
([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole(
  [Security.Principal.WindowsBuiltInRole]::Administrator)

# cloudflared sudah ada?
Get-Command cloudflared -ErrorAction SilentlyContinue
Test-Path "$env:ProgramFiles(x86)\cloudflared\cloudflared.exe"

# Apache port 80 hidup?
curl.exe -s -o NUL -w "HTTP %{http_code}`n" http://localhost/
```

- Jika **Apache mati** (koneksi ditolak): nyalakan Laragon (Apache + PostgreSQL) atau perintah yang setara, lalu ulangi. Tunnel tetap bisa dipasang, tetapi verifikasi akhir akan gagal 502 tanpa Apache.
- Jika **cloudflared belum ada**: lanjut langkah 1.
- Jika **service/task sudah ada**: periksa statusnya; jangan pasang ulang kecuali konfigurasinya rusak.

### 1. Pasang cloudflared

```powershell
winget install --id Cloudflare.cloudflared --silent --accept-package-agreements --accept-source-agreements
# Alternatif tanpa winget:
Invoke-WebRequest 'https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-windows-amd64.msi' -OutFile "$env:TEMP\cloudflared.msi"
Start-Process msiexec -ArgumentList "/i `"$env:TEMP\cloudflared.msi`" /qn" -Wait
```

Verifikasi: `& "$env:ProgramFiles(x86)\cloudflared\cloudflared.exe" --version`.

### 2. Siapkan token (rahasia)

```powershell
$dir = Join-Path $env:USERPROFILE '.cloudflared'
New-Item -ItemType Directory -Force -Path $dir | Out-Null
$tokenFile = Join-Path $dir 'jagapadi-v3.token'
```

- Bila file token **sudah ada** → pakai (jangan tampilkan isinya).
- Bila **belum ada** → minta pengguna menempel token sekali secara tersembunyi, simpan tanpa menampilkannya, lalu batasi akses:

```powershell
$secure = Read-Host 'Tempel token tunnel jagapadi-v3 (tidak akan tampil)' -AsSecureString
$plain  = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure))
$token  = ($plain -split '\s+' | Where-Object { $_ -match '^eyJ' } | Select-Object -Last 1)
$plain  = $null
if (-not $token) { throw 'Token tidak dikenali (harus diawali eyJ).' }
Set-Content -Path $tokenFile -Value $token -NoNewline -Encoding ascii
icacls $tokenFile /inheritance:r /grant:r "$($env:USERNAME):(R,W)" | Out-Null
```

### 3. Jalankan tunnel 24/7

**Prioritas utama — Windows service** (tetap jalan tanpa login):

```powershell
$exe = "$env:ProgramFiles(x86)\cloudflared\cloudflared.exe"
$token = (Get-Content $tokenFile -Raw).Trim()
& $exe service install $token
$token = $null
Start-Service cloudflared
Set-Service cloudflared -StartupType Automatic
```

**Fallback tanpa admin — Scheduled Task** (aktif saat pengguna login):

```powershell
$cfArgs = "tunnel --no-autoupdate --logfile `"$dir\jagapadi-v3.log`" run --token-file `"$tokenFile`""
$action   = New-ScheduledTaskAction -Execute $exe -Argument $cfArgs
$trigger  = New-ScheduledTaskTrigger -AtLogOn -User "$env:USERDOMAIN\$env:USERNAME"
$settings = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries `
  -ExecutionTimeLimit ([TimeSpan]::Zero) -RestartCount 999 -RestartInterval (New-TimeSpan -Minutes 1)
Register-ScheduledTask -TaskName 'JAGAPADI Cloudflare Tunnel' -Action $action -Trigger $trigger -Settings $settings -Force
Start-ScheduledTask -TaskName 'JAGAPADI Cloudflare Tunnel'
```

### 4. Verifikasi sampai tuntas (ulangi maksimal 2 menit)

```powershell
Get-Service cloudflared            # atau: Get-ScheduledTask -TaskName 'JAGAPADI Cloudflare Tunnel'
Get-Process cloudflared -ErrorAction SilentlyContinue
Get-Content "$dir\jagapadi-v3.log" -Tail 40 -ErrorAction SilentlyContinue   # cari "Registered tunnel connection"
curl.exe -s -o NUL -w "lokal  /api/health : HTTP %{http_code}`n" http://localhost/api/health
curl.exe -s -o NUL -w "publik /api/health : HTTP %{http_code}`n" https://jagapadi.my.id/api/health
curl.exe -s -o NUL -w "publik /            : HTTP %{http_code}`n" https://jagapadi.my.id/
```

Kriteria lulus: cloudflared berjalan, log menunjukkan koneksi terdaftar, dan URL publik menjawab **HTTP 200** (Health API mengembalikan JSON sehat).

### 5. Jika gagal, debug sendiri dan ulangi

| Gejala | Periksa | Perbaikan |
|---|---|---|
| Error 1033 / 530 | `Get-Process cloudflared`, log tunnel | Tunnel mati → start service/task, baca log |
| Error 502 | `curl http://localhost/` | Apache Laragon mati → nyalakan Apache |
| 404 dari API | Vhost Apache tidak memuat alias `/api` | Periksa `C:\laragon\etc\apache2\sites-enabled\jagapadi.test.conf` |
| Tunnel tidak terdaftar | Log `%USERPROFILE%\.cloudflared\*.log`, Event Viewer | Token salah/kedaluwarsa → minta pengguna token baru (jangan rotate sendiri) |
| Tidak bisa keluar jaringan | Firewall/outbound | cloudflared butuh outbound 443/TCP dan 7844/UDP; jangan matikan firewall, cukup pastikan koneksi keluar |

Perbaiki akar masalah, lalu ulangi langkah 4. Jangan menambal gejala.

### 6. Selesai

- Pastikan autostart benar (`Automatic` untuk service, atau task `AtLogOn`).
- Opsional: bila pengguna mengizinkan, uji dengan restart PC lalu ulangi verifikasi. **Jangan restart PC tanpa izin eksplisit.**

---

## Format laporan akhir (wajib)

```
## RINGKASAN
(1-3 baris: hasil akhir berhasil/gagal dan endpoint yang terpasang)

## YANG DIKERJAKAN
- [langkah] → [hasil]
- ...

## VERIFIKASI
| Uji | Perintah | Hasil |
|---|---|---|
| cloudflared berjalan | Get-Process cloudflared | OK / gagal |
| Tunnel terdaftar | log: Registered tunnel connection | OK / gagal |
| Lokal /api/health | curl http://localhost/api/health | HTTP ... |
| Publik /api/health | curl https://jagapadi.my.id/api/health | HTTP ... |
| Autostart | Get-Service / Get-ScheduledTask | Automatic / AtLogOn |

## PERINGATAN / BELUM SELESAI
- [mis. tunnel di PC lama masih berjalan → harus dihentikan; atau token belum tersedia]
```

Kerjakan sekarang sampai selesai.
