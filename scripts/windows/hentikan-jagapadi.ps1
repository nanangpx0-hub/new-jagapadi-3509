# Hentikan layanan JAGAPADI v3 (API, Vite, PostgreSQL 16, Redis).
$PgBin    = 'C:\laragon\bin\postgresql\postgresql-16\bin'
$PgData   = 'C:\laragon\data\postgresql-16'

function Stop-Port([int]$Port, [string]$Label) {
    $conns = @(Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue)
    $seen = @()
    foreach ($conn in $conns) {
        $procId = [int]$conn.OwningProcess
        if ($procId -gt 0 -and $seen -notcontains $procId) {
            $seen += $procId
            Stop-Process -Id $procId -Force -ErrorAction SilentlyContinue
            Write-Host "Dihentikan: $Label (PID $procId, port $Port)"
        }
    }
}

Stop-Port 5173 'Frontend Vite'
Stop-Port 8000 'API Laravel'
. (Join-Path $PSScriptRoot '_jagapadi-env.ps1')
Stop-Port $JagapadiRedisPort 'Redis'

Write-Host 'Menghentikan PostgreSQL 16...'
Start-Process -FilePath (Join-Path $PgBin 'pg_ctl.exe') `
    -ArgumentList @('-D', $PgData, 'stop', '-m', 'fast') `
    -WindowStyle Hidden -Wait `
    -RedirectStandardOutput "$env:TEMP\jagapadi-pgstop.out.log" `
    -RedirectStandardError  "$env:TEMP\jagapadi-pgstop.err.log" | Out-Null
Write-Host 'Selesai.'
