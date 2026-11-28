# Alternatif tanpa hak Administrator: jalankan Cloudflare Tunnel (jagapadi-v3) atas nama pengguna saat ini
# dan daftarkan Task Scheduler "saat login" agar otomatis menyala lagi setelah restart.
# Token disimpan di %USERPROFILE%\.cloudflared\jagapadi-v3.token dengan izin baca HANYA untuk akun ini.
# Kekurangan dibanding Windows service: tunnel hanya aktif selama akun ini login di PC server.
# Jalankan lewat jalankan-tunnel-tanpa-admin.cmd (klik dua kali).

$ErrorActionPreference = 'Stop'

function Pause-Exit([int]$code) {
    Write-Host ''
    Read-Host 'Tekan Enter untuk menutup jendela ini' | Out-Null
    exit $code
}

try {
    $exe = @(
        "${env:ProgramFiles(x86)}\cloudflared\cloudflared.exe",
        "$env:ProgramFiles\cloudflared\cloudflared.exe"
    ) | Where-Object { Test-Path $_ } | Select-Object -First 1
    if (-not $exe) { throw 'cloudflared.exe tidak ditemukan. Pasang dulu cloudflared-windows-amd64.msi.' }
    Write-Host "cloudflared: $exe"

    $dir = Join-Path $env:USERPROFILE '.cloudflared'
    $tokenFile = Join-Path $dir 'jagapadi-v3.token'
    New-Item -ItemType Directory -Force -Path $dir | Out-Null

    $useExisting = $false
    if (Test-Path $tokenFile) {
        $useExisting = (Read-Host 'Token tersimpan sebelumnya ditemukan. Pakai token itu? (y/n)') -eq 'y'
    }

    if (-not $useExisting) {
        Write-Host ''
        Write-Host 'Di dashboard Cloudflare (Tunnels > jagapadi-v3 > Overview), klik ikon salin di kanan perintah' -ForegroundColor Cyan
        Write-Host '"cloudflared.exe service install eyJh...". Tempel di sini (klik kanan) lalu Enter. Isian disembunyikan.' -ForegroundColor Cyan
        $secure = Read-Host 'Token tunnel' -AsSecureString
        $plain = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure))
        $token = ($plain -split '\s+' | Where-Object { $_ -match '^eyJ' } | Select-Object -Last 1)
        $plain = $null
        if (-not $token) { throw 'Token tidak dikenali (harus diawali "eyJ"). Pastikan seluruh perintah tersalin.' }

        Set-Content -Path $tokenFile -Value $token -NoNewline -Encoding ascii
        $token = $null
        # Batasi akses file token hanya untuk akun ini.
        icacls $tokenFile /inheritance:r /grant:r "$($env:USERNAME):(R,W)" | Out-Null
        Write-Host "Token disimpan (hanya bisa dibaca akun $env:USERNAME)."
    }

    # Hentikan instance lama yang dijalankan skrip ini, lalu jalankan ulang di latar belakang.
    Get-CimInstance Win32_Process -Filter "Name='cloudflared.exe'" |
        Where-Object { $_.CommandLine -match 'jagapadi-v3\.token' } |
        ForEach-Object { Stop-Process -Id $_.ProcessId -Force }

    $cfArgs = "tunnel --no-autoupdate run --token-file `"$tokenFile`""
    Start-Process -FilePath $exe -ArgumentList $cfArgs -WindowStyle Hidden
    Write-Host 'Tunnel dijalankan di latar belakang.' -ForegroundColor Green

    # Task Scheduler per-pengguna (tidak butuh Administrator): jalan otomatis saat login.
    $taskName = 'JAGAPADI Cloudflare Tunnel'
    $action = New-ScheduledTaskAction -Execute $exe -Argument $cfArgs
    $trigger = New-ScheduledTaskTrigger -AtLogOn -User "$env:USERDOMAIN\$env:USERNAME"
    $settings = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries `
        -ExecutionTimeLimit ([TimeSpan]::Zero) -RestartCount 999 -RestartInterval (New-TimeSpan -Minutes 1)
    Register-ScheduledTask -TaskName $taskName -Action $action -Trigger $trigger -Settings $settings -Force | Out-Null
    Write-Host "Task Scheduler '$taskName' terdaftar (otomatis saat login)." -ForegroundColor Green

    Write-Host 'Menguji https://jagapadi.my.id ...'
    Start-Sleep -Seconds 10
    $r = Invoke-WebRequest -Uri 'https://jagapadi.my.id/' -UseBasicParsing -TimeoutSec 20
    Write-Host "HTTP $($r.StatusCode) - tunnel tersambung." -ForegroundColor Green
    Pause-Exit 0
} catch {
    Write-Host "Gagal: $($_.Exception.Message)" -ForegroundColor Red
    Pause-Exit 1
}
