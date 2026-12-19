# Pasang paket pembaruan JAGAPADI di server produksi (Windows + Laragon).
# Skrip ini ikut di dalam paket ZIP; jalankan dari folder hasil ekstrak, di PC server.
#
# Periksa saja : powershell -ExecutionPolicy Bypass -File .\pasang-pembaruan.ps1 -Periksa
# Pasang       : powershell -ExecutionPolicy Bypass -File .\pasang-pembaruan.ps1
# Batalkan     : powershell -ExecutionPolicy Bypass -File .\pasang-pembaruan.ps1 -Batalkan "<folder cadangan>"
#
# Pembatalan hanya mengembalikan berkas dan izin role; isi database tidak ditimpa.

param(
    [string]$Proyek = 'C:\laragon\www\new-jagapadi-3509',
    [string]$Database = 'jagapadi_v3',
    [string]$PgUser = 'postgres',
    [string]$PgBin = 'C:\laragon\bin\postgresql\postgresql-16\bin',
    [string]$Php = '',
    [string]$AlamatUji = 'http://127.0.0.1/api/health',
    [switch]$Periksa,
    [string]$Batalkan = ''
)

$ErrorActionPreference = 'Stop'
$api = Join-Path $Proyek 'apps\api'
$dist = Join-Path $Proyek 'apps\web\dist'

if (-not (Test-Path (Join-Path $api 'artisan'))) { throw "Proyek JAGAPADI tidak ditemukan di: $Proyek" }
if (-not $Php) {
    . (Join-Path $Proyek 'scripts\windows\_jagapadi-env.ps1')
    $Php = Resolve-JagapadiPhp
}

# Hash tanpa memedulikan CRLF/LF, karena git di Windows bisa mengubah akhir baris.
function Get-HashTeks([string]$Path) {
    $latin = [Text.Encoding]::GetEncoding(28591)
    $isi = $latin.GetString([IO.File]::ReadAllBytes($Path)).Replace("`r`n", "`n")
    $sha = [Security.Cryptography.SHA256]::Create()
    try { return ([BitConverter]::ToString($sha.ComputeHash($latin.GetBytes($isi))) -replace '-', '').ToLower() }
    finally { $sha.Dispose() }
}

function Invoke-Artisan([string[]]$Argumen) {
    Push-Location $api
    try {
        # stderr dari program luar tidak boleh dianggap galat fatal di PowerShell 5.1.
        $ErrorActionPreference = 'Continue'
        $keluaran = & $Php artisan @Argumen 2>&1 | Out-String
        if ($LASTEXITCODE -ne 0) { throw "artisan $($Argumen[0]) gagal:`n$keluaran" }
        return $keluaran
    } finally { Pop-Location }
}

function Assert-ApiSehat {
    # Di luar 2xx (mis. 503 karena Redis/database mati), Invoke-RestMethod melempar galat.
    $sehat = Invoke-RestMethod -Uri $AlamatUji -Headers @{ Host = 'jagapadi.my.id' } -TimeoutSec 30
    if ($sehat.status -ne 'ok') { throw "Status API: $($sehat.status)" }
}

function Copy-Berkas([string]$Dari, [string]$Ke) {
    New-Item -ItemType Directory -Force (Split-Path $Ke) | Out-Null
    Copy-Item -LiteralPath $Dari -Destination $Ke -Force
}

# Izin validasi role statistisi dicabut sesuai kebijakan validasi laporan (RolePermissionSeeder).
function Set-IzinStatistisi([bool]$Beri) {
    $aksi = if ($Beri) { 'givePermissionTo' } else { 'revokePermissionTo' }
    $kode = "`$r = Spatie\Permission\Models\Role::findByName('statistisi', 'web'); " +
        "`$ada = `$r->permissions()->where('name', 'reports.verify')->exists(); " +
        "`$r->$aksi('reports.verify'); echo `$ada ? 'SEMULA_ADA' : 'SEMULA_TIDAK';"
    return (Invoke-Artisan @('tinker', "--execute=$kode")) -match 'SEMULA_ADA'
}

function Restore-Cadangan([string]$Folder) {
    $catatan = Get-Content (Join-Path $Folder 'catatan.json') -Raw | ConvertFrom-Json
    foreach ($p in $catatan.berkasBaru) {
        $tujuan = Join-Path $Proyek $p
        if (Test-Path -LiteralPath $tujuan) { Remove-Item -LiteralPath $tujuan -Force }
    }
    $asal = Join-Path $Folder 'berkas'
    if (Test-Path $asal) { Copy-Item -Path (Join-Path $asal '*') -Destination $Proyek -Recurse -Force }
    if ($catatan.statistisiSemulaBisaValidasi) { Set-IzinStatistisi $true | Out-Null }
}

if ($Batalkan) {
    if (-not (Test-Path (Join-Path $Batalkan 'catatan.json'))) { throw "Bukan folder cadangan pembaruan: $Batalkan" }
    Restore-Cadangan (Resolve-Path $Batalkan).Path
    Write-Host 'Berkas versi lama sudah dikembalikan. Akun pengawas yang sudah diimpor tetap ada.' -ForegroundColor Yellow
    return
}

# --- 1. Pemeriksaan; belum ada yang diubah -------------------------------------------------
$isi = Join-Path $PSScriptRoot 'isi'
$manifes = Get-Content (Join-Path $PSScriptRoot 'manifes.json') -Raw | ConvertFrom-Json
$masalah = @()
$sudahBaru = 0
foreach ($b in $manifes.berkas) {
    if ((Get-HashTeks (Join-Path $isi $b.path)) -ne $b.baru) { $masalah += "paket rusak: $($b.path)"; continue }
    if ($b.path -like '*.php') {
        & $Php -l (Join-Path $isi $b.path) | Out-Null
        if ($LASTEXITCODE -ne 0) { $masalah += "sintaks PHP salah: $($b.path)"; continue }
    }
    $tujuan = Join-Path $Proyek $b.path
    if (-not (Test-Path -LiteralPath $tujuan)) {
        if (-not $b.bolehTidakAda) { $masalah += "tidak ada di server: $($b.path)" }
        continue
    }
    $h = Get-HashTeks $tujuan
    if ($h -eq $b.baru) { $sudahBaru++ }
    elseif (@($b.lama) -notcontains $h) { $masalah += "versi tidak dikenal (mungkin diubah langsung di server): $($b.path)" }
}
if ($masalah) {
    $masalah | ForEach-Object { Write-Host "  - $_" -ForegroundColor Red }
    throw 'Pemasangan dihentikan. Tidak ada yang diubah.'
}
if ((Invoke-Artisan @('migrate:status')) -match 'Pending') {
    throw 'Ada migrasi database yang belum dijalankan di server. Selesaikan dulu. Tidak ada yang diubah.'
}
try { Assert-ApiSehat } catch {
    throw "API server sudah bermasalah sebelum dipasang ($AlamatUji): $_ Tidak ada yang diubah."
}
$pgDump = Join-Path $PgBin 'pg_dump.exe'
if (-not (Test-Path $pgDump)) { throw "pg_dump.exe tidak ditemukan: $pgDump (isi -PgBin)." }
Write-Host "Pemeriksaan lulus: $(@($manifes.berkas).Count) berkas, $sudahBaru sudah versi baru, tidak ada migrasi tertunda." -ForegroundColor Green
if ($Periksa) { return }

# --- 2. Cadangan ---------------------------------------------------------------------------
$cadangan = Join-Path $Proyek ('backup\pembaruan-' + (Get-Date -Format 'yyyyMMdd-HHmmss'))
New-Item -ItemType Directory -Force $cadangan | Out-Null
& $pgDump -U $PgUser -h 127.0.0.1 -Fc -f (Join-Path $cadangan "$Database.dump") $Database
if ($LASTEXITCODE -ne 0) { throw 'Cadangan database gagal. Tidak ada yang diubah.' }

$berkasBaru = @()
foreach ($b in $manifes.berkas) {
    $tujuan = Join-Path $Proyek $b.path
    if (Test-Path -LiteralPath $tujuan) { Copy-Berkas $tujuan (Join-Path $cadangan "berkas\$($b.path)") }
    else { $berkasBaru += $b.path }
}
if (Test-Path $dist) {
    New-Item -ItemType Directory -Force (Join-Path $cadangan 'berkas\apps\web') | Out-Null
    Copy-Item $dist (Join-Path $cadangan 'berkas\apps\web\dist') -Recurse
}
$catatan = @{ berkasBaru = $berkasBaru; statistisiSemulaBisaValidasi = $false }
$simpan = { $catatan | ConvertTo-Json | Set-Content (Join-Path $cadangan 'catatan.json') -Encoding UTF8 }
& $simpan
Write-Host "Cadangan: $cadangan"

# --- 3. Pasang; bila gagal, berkas lama dikembalikan otomatis --------------------------------
try {
    foreach ($b in $manifes.berkas) { Copy-Berkas (Join-Path $isi $b.path) (Join-Path $Proyek $b.path) }
    # index.html dan sw.js terakhir, agar halaman tidak menunjuk aset yang belum tersalin.
    # Aset lama dibiarkan untuk pengguna yang halamannya masih terbuka.
    $distBaru = Join-Path $PSScriptRoot 'dist'
    Get-ChildItem $distBaru -Recurse -File |
        Sort-Object { $_.Name -in 'index.html', 'sw.js' }, FullName |
        ForEach-Object { Copy-Berkas $_.FullName (Join-Path $dist $_.FullName.Substring($distBaru.Length + 1)) }

    Invoke-Artisan @('optimize:clear') | Out-Null
    $catatan.statistisiSemulaBisaValidasi = Set-IzinStatistisi $false
    & $simpan
    Invoke-Artisan @('pengawas:import', '--help') | Out-Null
    Assert-ApiSehat
} catch {
    Write-Host "GAGAL: $_" -ForegroundColor Red
    Restore-Cadangan $cadangan
    throw "Pemasangan dibatalkan dan berkas lama dikembalikan. Cadangan: $cadangan"
}

Write-Host 'Pembaruan terpasang. Lanjutkan dengan impor akun pengawas (lihat BACA-DULU.md).' -ForegroundColor Green
