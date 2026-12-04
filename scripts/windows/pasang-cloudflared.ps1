# Pasang Cloudflare Tunnel (cloudflared) sebagai Windows service untuk JAGAPADI v3.
# Jalankan lewat pasang-cloudflared.cmd (klik dua kali) - skrip meminta hak Administrator sendiri.
# Token tunnel diminta lewat input tersembunyi dan TIDAK disimpan ke file mana pun.

$ErrorActionPreference = 'Stop'

$isAdmin = ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole(
    [Security.Principal.WindowsBuiltInRole]::Administrator)
if (-not $isAdmin) {
    Write-Host 'Meminta hak Administrator... klik "Yes" pada jendela Windows yang muncul.' -ForegroundColor Yellow
    try {
        Start-Process -FilePath 'powershell.exe' -Verb RunAs -ArgumentList @(
            '-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', "`"$PSCommandPath`"")
        Write-Host 'Jendela Administrator dibuka. Lanjutkan di jendela baru tersebut.' -ForegroundColor Green
        Start-Sleep -Seconds 3
    } catch {
        Write-Host 'Izin Administrator tidak diberikan / dibatalkan.' -ForegroundColor Red
        Write-Host 'Cara lain: klik kanan pasang-cloudflared.cmd -> "Run as administrator".' -ForegroundColor Yellow
        Read-Host 'Tekan Enter untuk menutup' | Out-Null
    }
    exit
}

function Pause-Exit([int]$code) {
    Write-Host ''
    Read-Host 'Tekan Enter untuk menutup jendela ini' | Out-Null
    exit $code
}

$exe = @(
    "${env:ProgramFiles(x86)}\cloudflared\cloudflared.exe",
    "$env:ProgramFiles\cloudflared\cloudflared.exe"
) | Where-Object { Test-Path $_ } | Select-Object -First 1

if (-not $exe) {
    Write-Host 'cloudflared.exe tidak ditemukan. Pasang dulu cloudflared-windows-amd64.msi dari Cloudflare.' -ForegroundColor Red
    Pause-Exit 1
}
Write-Host "cloudflared: $exe"
& $exe --version

$existing = Get-Service -Name 'Cloudflared' -ErrorAction SilentlyContinue
if ($existing) {
    Write-Host "Service Cloudflared sudah ada (status: $($existing.Status))." -ForegroundColor Yellow
    $jawab = Read-Host 'Pasang ulang dengan token baru? (y/n)'
    if ($jawab -ne 'y') {
        if ($existing.Status -ne 'Running') { Start-Service Cloudflared }
        Get-Service Cloudflared | Format-Table Name, Status, StartType -AutoSize
        Pause-Exit 0
    }
    & $exe service uninstall
    Start-Sleep -Seconds 2
}

Write-Host ''
Write-Host 'Di dashboard Cloudflare (Tunnels > jagapadi-v3 > Overview), klik ikon salin di kanan perintah' -ForegroundColor Cyan
Write-Host '"cloudflared.exe service install eyJh...". Lalu tempel di sini (klik kanan) dan tekan Enter.' -ForegroundColor Cyan
Write-Host 'Boleh menempel seluruh perintah atau tokennya saja. Isian tidak ditampilkan di layar.' -ForegroundColor Cyan
$secure = Read-Host 'Token tunnel' -AsSecureString
$plain = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure))
$token = ($plain -split '\s+' | Where-Object { $_ -match '^eyJ' } | Select-Object -Last 1)
$plain = $null

if (-not $token) {
    Write-Host 'Token tidak dikenali (harus diawali "eyJ"). Ulangi dan pastikan seluruh perintah tersalin.' -ForegroundColor Red
    Pause-Exit 1
}

Write-Host 'Memasang service...'
& $exe service install $token
$token = $null
Start-Sleep -Seconds 3

$svc = Get-Service -Name 'Cloudflared' -ErrorAction SilentlyContinue
if (-not $svc) {
    Write-Host 'Service gagal dibuat. Periksa pesan di atas.' -ForegroundColor Red
    Pause-Exit 1
}
if ($svc.Status -ne 'Running') { Start-Service Cloudflared; Start-Sleep -Seconds 3 }
Set-Service -Name Cloudflared -StartupType Automatic
Get-Service Cloudflared | Format-Table Name, Status, StartType -AutoSize

Write-Host 'Menguji https://jagapadi.my.id ...'
Start-Sleep -Seconds 5
try {
    $r = Invoke-WebRequest -Uri 'https://jagapadi.my.id/' -UseBasicParsing -TimeoutSec 20
    Write-Host "HTTP $($r.StatusCode) - tunnel tersambung." -ForegroundColor Green
} catch {
    Write-Host "Belum bisa diakses: $($_.Exception.Message). Tunggu 30 detik lalu buka situsnya di browser." -ForegroundColor Yellow
}
Pause-Exit 0
