# Konfigurasi bersama skrip Windows JAGAPADI (di-dot-source oleh jalankan/hentikan/pasang-*).
# Satu sumber kebenaran untuk path PHP dan port Redis agar skrip tidak saling berbeda.

# Port Redis HARUS sama dengan yang dipakai Laravel, agar skrip start/stop dan health check
# menunjuk service yang sama. Urutan: env JAGAPADI_REDIS_PORT -> REDIS_PORT di apps/api/.env
# -> 16379 (default .env.example; 6379 bisa terkena exclusion TCP Windows Hyper-V/WSL 6309-6408).
function Resolve-JagapadiRedisPort {
    if ($env:JAGAPADI_REDIS_PORT) { return [int]$env:JAGAPADI_REDIS_PORT }
    $apiEnv = Join-Path $PSScriptRoot '..\..\apps\api\.env'
    if (Test-Path $apiEnv) {
        $line = Select-String -Path $apiEnv -Pattern '^\s*REDIS_PORT\s*=\s*"?(\d+)"?\s*$' | Select-Object -First 1
        if ($line) { return [int]$line.Matches[0].Groups[1].Value }
    }
    return 16379
}
$JagapadiRedisPort = Resolve-JagapadiRedisPort

# Cari php.exe: env JAGAPADI_PHP -> PHP 8.3 terbaru di Laragon -> php di PATH.
function Resolve-JagapadiPhp {
    if ($env:JAGAPADI_PHP -and (Test-Path $env:JAGAPADI_PHP)) { return $env:JAGAPADI_PHP }

    $candidates = Get-ChildItem -Path 'C:\laragon\bin\php' -Directory -Filter 'php-8.3.*' -ErrorAction SilentlyContinue |
        Where-Object { Test-Path (Join-Path $_.FullName 'php.exe') } |
        Sort-Object { [version](($_.Name -replace '^php-([0-9.]+).*$', '$1')) } -Descending
    if ($candidates) { return (Join-Path $candidates[0].FullName 'php.exe') }

    $fromPath = (Get-Command php.exe -ErrorAction SilentlyContinue).Source
    if ($fromPath) { return $fromPath }

    throw 'php.exe (PHP 8.3) tidak ditemukan. Set env JAGAPADI_PHP ke path php.exe.'
}
