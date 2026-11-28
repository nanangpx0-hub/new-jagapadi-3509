# Jalankan seluruh layanan JAGAPADI v3 di Laragon (tanpa Docker).
# Komponen: PostgreSQL 16 + PostGIS 3.4, Redis, Laravel API (port 8000), Vite PWA (port 5173).

$Root      = 'C:\laragon\www\new-jagapadi-3509'
$ApiDir    = Join-Path $Root 'apps\api'
$LogDir    = Join-Path $Root 'logs'
. (Join-Path $PSScriptRoot '_jagapadi-env.ps1')
$Php       = Resolve-JagapadiPhp
$RedisPort = $JagapadiRedisPort
$PgBin     = 'C:\laragon\bin\postgresql\postgresql-16\bin'
$PgData    = 'C:\laragon\data\postgresql-16'
$RedisDir  = 'C:\laragon\bin\redis\redis-x64-5.0.14.1'
$Npm       = (Get-Command npm.cmd -ErrorAction SilentlyContinue).Source
if (-not $Npm) { $Npm = 'C:\Program Files\nodejs\npm.cmd' }

New-Item -ItemType Directory -Force -Path $LogDir | Out-Null

function Test-Port([int]$Port) {
    return [bool](Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue)
}

function Wait-Port([int]$Port, [int]$Seconds = 30) {
    for ($i = 0; $i -lt $Seconds; $i++) {
        if (Test-Port $Port) { return $true }
        Start-Sleep -Seconds 1
    }
    return $false
}

function Write-Step([string]$Text) {
    Write-Host "==> $Text" -ForegroundColor Cyan
}

# 1. PostgreSQL 16
if (Test-Port 5432) {
    Write-Step 'PostgreSQL sudah berjalan di port 5432.'
} else {
    Write-Step 'Menjalankan PostgreSQL 16...'
    Start-Process -FilePath (Join-Path $PgBin 'pg_ctl.exe') `
        -ArgumentList @('-D', $PgData, '-l', (Join-Path $LogDir 'postgres.log'), 'start') `
        -WindowStyle Hidden `
        -RedirectStandardOutput (Join-Path $LogDir 'pgctl.out.log') `
        -RedirectStandardError  (Join-Path $LogDir 'pgctl.err.log') | Out-Null
    if (-not (Wait-Port 5432 30)) { Write-Host 'PostgreSQL gagal start; lihat logs\postgres.log' -ForegroundColor Red }
}

# 2. Redis
if (Test-Port $RedisPort) {
    Write-Step "Redis sudah berjalan di port $RedisPort."
} else {
    Write-Step "Menjalankan Redis di 127.0.0.1:$RedisPort ..."
    Start-Process -FilePath (Join-Path $RedisDir 'redis-server.exe') `
        -ArgumentList @((Join-Path $RedisDir 'redis.windows.conf'), '--port', "$RedisPort", '--bind', '127.0.0.1') `
        -WorkingDirectory $RedisDir -WindowStyle Hidden | Out-Null
    if (-not (Wait-Port $RedisPort 15)) { Write-Host "Redis gagal start di port $RedisPort." -ForegroundColor Red }
}

# 3. Laravel API
if (Test-Port 8000) {
    Write-Step 'API Laravel sudah berjalan di port 8000.'
} else {
    Write-Step 'Menjalankan API Laravel di http://127.0.0.1:8000 ...'
    Start-Process -FilePath $Php `
        -ArgumentList @('artisan', 'serve', '--host=127.0.0.1', '--port=8000') `
        -WorkingDirectory $ApiDir -WindowStyle Hidden `
        -RedirectStandardOutput (Join-Path $LogDir 'api.out.log') `
        -RedirectStandardError  (Join-Path $LogDir 'api.err.log') | Out-Null
    if (-not (Wait-Port 8000 20)) { Write-Host 'API gagal start; lihat logs\api.err.log' -ForegroundColor Red }
}

# 4. Frontend Vite
if (Test-Port 5173) {
    Write-Step 'Frontend Vite sudah berjalan di port 5173.'
} else {
    Write-Step 'Menjalankan frontend Vite di http://127.0.0.1:5173 ...'
    Start-Process -FilePath $Npm `
        -ArgumentList @('run', 'dev:web') -WorkingDirectory $Root -WindowStyle Hidden `
        -RedirectStandardOutput (Join-Path $LogDir 'web.out.log') `
        -RedirectStandardError  (Join-Path $LogDir 'web.err.log') | Out-Null
    if (-not (Wait-Port 5173 40)) { Write-Host 'Frontend gagal start; lihat logs\web.err.log' -ForegroundColor Red }
}

# 5. Verifikasi
Write-Step 'Memeriksa kesehatan layanan...'
try {
    $health = Invoke-RestMethod -Uri 'http://127.0.0.1:8000/api/health' -TimeoutSec 20
    Write-Host ("Status API : {0}" -f $health.status) -ForegroundColor $(if ($health.status -eq 'ok') { 'Green' } else { 'Yellow' })
    foreach ($name in @('database', 'postgis', 'redis', 'storage')) {
        $c = $health.checks.$name
        Write-Host ("  - {0,-9}: {1}" -f $name, $c.status)
    }
} catch {
    Write-Host "Pemeriksaan kesehatan gagal: $($_.Exception.Message)" -ForegroundColor Red
}

Write-Host ''
Write-Host 'JAGAPADI v3 siap dipakai:' -ForegroundColor Green
Write-Host '  Aplikasi : http://127.0.0.1:5173'
Write-Host '  API      : http://127.0.0.1:8000/api'
Write-Host '  Login    : superadmin@jagapadi.test / password'
Write-Host ''
if (-not $env:JAGAPADI_NO_BROWSER) {
    Start-Process 'http://127.0.0.1:5173'
}
