# Pasang Task Scheduler "JAGAPADI Laravel Scheduler": menjalankan `php artisan schedule:run`
# setiap menit (tanpa hak Administrator, atas nama pengguna saat ini, tanpa jendela konsol).
# schedule:run lalu menjalankan job terjadwal (BMKG, harga, iklim, inflasi, pekerja antrean).
# Instans paralel: penarikan yang lama (mis. BMKG ±5 menit) tidak menahan jadwal menit
# berikutnya; withoutOverlapping di routes/console.php mencegah perintah yang sama ganda.
# Jangan pakai runInBackground(): proses anak dihentikan saat tugas Task Scheduler selesai.
#
# Pemakaian:  powershell -ExecutionPolicy Bypass -File scripts\windows\pasang-penjadwal-laravel.ps1
# Hapus:      Unregister-ScheduledTask -TaskName 'JAGAPADI Laravel Scheduler' -Confirm:$false

param(
    [string]$Php = ''
)

$ErrorActionPreference = 'Stop'
. (Join-Path $PSScriptRoot '_jagapadi-env.ps1')
if (-not $Php) { $Php = Resolve-JagapadiPhp }

$apiDir = (Resolve-Path (Join-Path $PSScriptRoot '..\..\apps\api')).Path
$artisan = Join-Path $apiDir 'artisan'
if (-not (Test-Path $Php)) { throw "php.exe tidak ditemukan: $Php" }
if (-not (Test-Path $artisan)) { throw "artisan tidak ditemukan: $artisan" }

$log = Join-Path $apiDir 'storage\logs\scheduler.log'
$taskName = 'JAGAPADI Laravel Scheduler'

# conhost --headless menjalankan proses konsol tanpa memunculkan jendela setiap menit.
$cmd = "`"$Php`" `"$artisan`" schedule:run >> `"$log`" 2>&1"
$action = New-ScheduledTaskAction -Execute 'conhost.exe' -Argument "--headless cmd.exe /d /c `"$cmd`"" -WorkingDirectory $apiDir

$trigger = New-ScheduledTaskTrigger -Once -At (Get-Date).Date -RepetitionInterval (New-TimeSpan -Minutes 1)
$logon = New-ScheduledTaskTrigger -AtLogOn -User $env:USERNAME
$logon.Repetition = $trigger.Repetition

$settings = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries `
    -StartWhenAvailable -MultipleInstances Parallel -ExecutionTimeLimit (New-TimeSpan -Hours 3)
$principal = New-ScheduledTaskPrincipal -UserId $env:USERNAME -LogonType Interactive -RunLevel Limited

Register-ScheduledTask -TaskName $taskName -Action $action -Trigger @($trigger, $logon) `
    -Settings $settings -Principal $principal -Description 'JAGAPADI v3: php artisan schedule:run setiap menit' -Force | Out-Null

Start-ScheduledTask -TaskName $taskName
Write-Host "Task '$taskName' terpasang dan dijalankan. Log: $log" -ForegroundColor Green
