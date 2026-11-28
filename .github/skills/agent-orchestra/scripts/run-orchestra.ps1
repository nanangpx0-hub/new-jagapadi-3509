<#
.SYNOPSIS
    Runner orkestra: fan-out worker headless (OpenCode / Kiro CLI) secara paralel terbatas.
.DESCRIPTION
    - Engine per worker: "opencode" (default, model gratis) atau "kiro" (kiro-cli, perlu login).
    - Kontrak worker (templates/worker-contract.md) otomatis ditempel di depan setiap prompt.
    - Fallback model otomatis, timeout per percobaan, -SkipExisting untuk melanjutkan run.
    - Selesai run: summary.json + digest.md (hanya bagian RINGKASAN) untuk dibaca Conductor.
    - Sintesis default DIMATIKAN: Gemini/Claude yang menyintesis. Pakai -RunSynthesis bila
      ingin sintesis oleh OpenCode juga (hemat token maksimal, kualitas lebih rendah).
.EXAMPLE
    pwsh -File run-orchestra.ps1 -TasksFile .orchestra\tasks.json -DryRun
    pwsh -File run-orchestra.ps1 -TasksFile .orchestra\tasks.json -MaxParallel 2
#>
[CmdletBinding()]
param(
    [string]$Workspace = (Get-Location).Path,
    [Parameter(Mandatory)]
    [string]$TasksFile,
    [string]$OutDir,
    [ValidateRange(1, 4)]
    [int]$MaxParallel = 2,
    [int]$TimeoutSeconds = 420,
    [switch]$RunSynthesis,
    [switch]$NoStandalone,
    [switch]$SkipExisting,
    [string]$Only,          # jalankan sebagian worker saja, mis. -Only "backend-api,qa"
    [switch]$DryRun
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8
$OutputEncoding = [System.Text.Encoding]::UTF8
$utf8 = [System.Text.UTF8Encoding]::new($false)

$skillRoot = Split-Path -Parent $PSScriptRoot
if (-not (Test-Path -LiteralPath $Workspace)) { throw "Workspace tidak ditemukan: $Workspace" }
if (-not (Test-Path -LiteralPath $TasksFile)) { throw "TasksFile tidak ditemukan: $TasksFile" }
$WorkspaceResolved = (Resolve-Path -LiteralPath $Workspace).Path
if (-not $OutDir) { $OutDir = Join-Path $WorkspaceResolved (".orchestra\runs\" + (Get-Date -Format 'yyyyMMdd-HHmmss')) }

# ---------- Resolusi binary ----------
function Resolve-OpenCode {
    $candidates = @()
    if ($env:OPENCODE_BIN) { $candidates += $env:OPENCODE_BIN }
    $cmd = Get-Command opencode -ErrorAction SilentlyContinue
    if ($cmd) {
        $dir = Split-Path -Parent $cmd.Source
        $candidates += (Join-Path $dir 'node_modules\@opencode\cli\bin\opencode.exe')
        $candidates += $cmd.Source
    }
    $candidates += (Join-Path $env:LOCALAPPDATA 'Programs\@opencode-aidesktop\resources\opencode-cli.exe')
    $candidates += (Join-Path $HOME '.opencode\bin\opencode.exe')
    foreach ($c in $candidates) { if ($c -and (Test-Path -LiteralPath $c)) { return $c } }
    return $null
}
function Resolve-Kiro {
    $cmd = Get-Command kiro-cli -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }
    $p = Join-Path $env:LOCALAPPDATA 'Kiro-Cli\kiro-cli.exe'
    if (Test-Path -LiteralPath $p) { return $p }
    return $null
}

$tasksConfig = Get-Content -LiteralPath $TasksFile -Raw -Encoding UTF8 | ConvertFrom-Json
if (-not $tasksConfig.PSObject.Properties['workers'] -or @($tasksConfig.workers).Count -eq 0) {
    throw "TasksFile tidak memiliki daftar 'workers' yang valid."
}
$workers = @($tasksConfig.workers)
if ($Only) {
    $onlySet = $Only -split ',' | ForEach-Object { $_.Trim() }
    $workers = @($workers | Where-Object { $onlySet -contains $_.id })
}

$contractPath = Join-Path $skillRoot 'templates\worker-contract.md'
$contract = if (Test-Path -LiteralPath $contractPath) { Get-Content -LiteralPath $contractPath -Raw -Encoding UTF8 } else { '' }
$shared = if ($tasksConfig.PSObject.Properties['sharedContext']) { [string]$tasksConfig.sharedContext } else { '' }

$ocBin = Resolve-OpenCode
$kiroBin = Resolve-Kiro

function Test-AgentExists([string]$name) {
    if (-not $name) { return $false }
    foreach ($d in @("$WorkspaceResolved\.opencode\agents", "$WorkspaceResolved\.opencode\agent", "$HOME\.config\opencode\agents", "$HOME\.config\opencode\agent")) {
        if (Test-Path -LiteralPath (Join-Path $d "$name.md")) { return $true }
    }
    return $false
}

# Normalisasi worker -> objek datar (aman untuk -Parallel)
$jobs = foreach ($w in $workers) {
    $prop = { param($n, $def) if ($w.PSObject.Properties[$n] -and $null -ne $w.$n) { $w.$n } else { $def } }
    $engine = ([string](& $prop 'engine' 'opencode')).ToLowerInvariant()
    $agent = [string](& $prop 'agent' '')
    if ($engine -eq 'opencode' -and $agent -and -not (Test-AgentExists $agent)) {
        Write-Warning "Agent OpenCode '$agent' tidak ditemukan (jalankan sync-orchestra.ps1). Worker '$($w.id)' memakai agent default."
        $agent = ''
    }
    $scope = [string](& $prop 'scope' '')
    $mode = [string](& $prop 'mode' 'READ')
    $files = @(& $prop 'files' @()) -join ', '
    $body = "ID: $($w.id)`nPERAN: $(& $prop 'role' $w.id)`nMODE: $mode`nSCOPE: $scope`nFILES: $files`n`n"
    if ($shared) { $body += "KONTEKS PROYEK:`n$shared`n`n" }
    $body += "INSTRUKSI:`n" + [string]$w.prompt
    [pscustomobject]@{
        Id        = [string]$w.id
        Role      = [string](& $prop 'role' $w.id)
        Engine    = $engine
        Agent     = $agent
        Models    = @(@([string](& $prop 'model' '')) + @(& $prop 'fallbacks' @()) | Where-Object { $_ } | Select-Object -Unique)
        Prompt    = $contract + "`n" + $body
        Bin       = if ($engine -eq 'kiro') { $kiroBin } else { $ocBin }
    }
}

foreach ($j in $jobs) {
    if (-not $j.Bin) { throw "Binary engine '$($j.Engine)' untuk worker '$($j.Id)' tidak ditemukan. OpenCode: set env OPENCODE_BIN atau install OpenCode Desktop/CLI. Kiro: install kiro-cli lalu 'kiro-cli login'." }
}

if ($DryRun) {
    Write-Host "[Orchestra:DryRun] OK"
    Write-Host "  OpenCode  : $ocBin"
    Write-Host "  Kiro CLI  : $(if ($kiroBin) { $kiroBin } else { '(tidak ada)' })"
    Write-Host "  Workspace : $WorkspaceResolved"
    Write-Host "  OutDir    : $OutDir"
    Write-Host "  Parallel  : $MaxParallel | Timeout ${TimeoutSeconds}s | Standalone $(-not $NoStandalone) | Synthesis $([bool]$RunSynthesis)"
    foreach ($j in $jobs) {
        Write-Host ("  - {0,-16} engine={1,-8} agent={2,-18} models=[{3}] prompt={4} chars" -f $j.Id, $j.Engine, ($(if ($j.Agent) { $j.Agent } else { '(default)' })), ($j.Models -join ', '), $j.Prompt.Length)
    }
    exit 0
}

New-Item -ItemType Directory -Force -Path $OutDir | Out-Null
$OutDirResolved = (Resolve-Path -LiteralPath $OutDir).Path

# ---------- Eksekusi satu worker ----------
$invokeWorker = {
    param($Job, [string]$WorkspacePath, [string]$OutPath, [int]$TimeoutSec, [bool]$Standalone, [bool]$SkipExistingFlag, [string[]]$ExtraFiles)
    $utf8 = [System.Text.UTF8Encoding]::new($false)
    $sw = [System.Diagnostics.Stopwatch]::StartNew()
    $id = $Job.Id
    $outMd = Join-Path $OutPath "$id.md"
    $promptFile = Join-Path $OutPath "_prompt_$id.md"
    $errLog = Join-Path $OutPath "_$id.stderr.log"

    if ($SkipExistingFlag -and (Test-Path -LiteralPath $outMd)) {
        $it = Get-Item -LiteralPath $outMd
        $head = (Get-Content -LiteralPath $outMd -TotalCount 1 -Encoding UTF8) -join ''
        if ($it.Length -ge 200 -and $head -notmatch '^# GAGAL') {
            return [pscustomobject]@{ id = $id; role = $Job.Role; engine = $Job.Engine; status = 'done (cached)'; model_used = '(cached)'; duration_sec = 0; bytes = $it.Length; output_file = $outMd; attempts = @() }
        }
    }
    [System.IO.File]::WriteAllText($promptFile, $Job.Prompt, $utf8)

    $models = @($Job.Models); if ($models.Count -eq 0) { $models = @('') }
    $attempts = @(); $ok = $false; $used = $null; $final = ''

    foreach ($mdl in $models) {
        $swA = [System.Diagnostics.Stopwatch]::StartNew()
        $psi = [System.Diagnostics.ProcessStartInfo]::new()
        $psi.WorkingDirectory = $WorkspacePath
        $psi.UseShellExecute = $false; $psi.CreateNoWindow = $true
        $psi.RedirectStandardInput = $true; $psi.RedirectStandardOutput = $true; $psi.RedirectStandardError = $true
        $psi.StandardOutputEncoding = [System.Text.Encoding]::UTF8; $psi.StandardErrorEncoding = [System.Text.Encoding]::UTF8
        $bin = $Job.Bin
        $argv = [System.Collections.Generic.List[string]]::new()
        if ($bin -match '\.(cmd|bat)$') { $psi.FileName = 'cmd.exe'; $argv.Add('/c'); $argv.Add($bin) } else { $psi.FileName = $bin }

        if ($Job.Engine -eq 'kiro') {
            $argv.Add('chat'); $argv.Add('--no-interactive'); $argv.Add('--trust-tools=fs_read')
            if ($mdl) { $argv.Add('--model'); $argv.Add($mdl) }
            $argv.Add($Job.Prompt)
        } else {
            # Catatan: flag --archived dihapus (tidak dikenal OpenCode v2.0.32 -> semua worker gagal).
            $argv.Add('run'); $argv.Add('--auto')
            if ($Standalone) { $argv.Add('--standalone') }
            if ($Job.Agent) { $argv.Add('--agent'); $argv.Add($Job.Agent) }
            if ($mdl) { $argv.Add('--model'); $argv.Add($mdl) }
            $argv.Add('--title'); $argv.Add("orchestra:$id")
            $argv.Add('-f'); $argv.Add($promptFile)
            foreach ($ef in @($ExtraFiles)) { if ($ef -and (Test-Path -LiteralPath $ef)) { $argv.Add('-f'); $argv.Add($ef) } }
            $argv.Add("Ikuti seluruh instruksi pada berkas terlampir _prompt_$id.md. Balas HANYA dengan laporan markdown sesuai format kontrak.")
        }
        foreach ($a in $argv) { [void]$psi.ArgumentList.Add($a) }

        $p = [System.Diagnostics.Process]::new(); $p.StartInfo = $psi
        $stdout = ''; $stderr = ''; $exit = -1; $timedOut = $false
        try {
            [void]$p.Start()
            try { $p.StandardInput.Close() } catch {}
            $to = $p.StandardOutput.ReadToEndAsync(); $te = $p.StandardError.ReadToEndAsync()
            if (-not $p.WaitForExit($TimeoutSec * 1000)) { $timedOut = $true; try { $p.Kill($true) } catch {}; $exit = 124 }
            else { $p.WaitForExit(); $exit = $p.ExitCode }
            try { $stdout = $to.GetAwaiter().GetResult() } catch {}
            try { $stderr = $te.GetAwaiter().GetResult() } catch {}
        } finally { $p.Dispose() }
        $swA.Stop()

        $clean = ($stdout -replace '\x1b\[[0-9;?]*[ -/]*[@-~]', '' -replace '\r', '')
        # OpenCode mencetak output tool lalu banner "> agent · model" sebelum jawaban akhir: ambil setelah banner terakhir.
        $banners = [regex]::Matches($clean, '(?m)^>\s+\S+\s+·\s+[^\n]+\n')
        if ($banners.Count -gt 0) { $last = $banners[$banners.Count - 1]; $clean = $clean.Substring($last.Index + $last.Length) }
        # Jika ada heading RINGKASAN, buang semua teks sebelum heading itu.
        $ri = [regex]::Match($clean, '(?m)^##\s*RINGKASAN')
        if ($ri.Success) { $clean = $clean.Substring($ri.Index) }
        $clean = $clean.Trim()
        $cleanErr = ($stderr -replace '\x1b\[[0-9;?]*[ -/]*[@-~]', '').Trim()
        if ($cleanErr) { [System.IO.File]::AppendAllText($errLog, "=== model=$mdl exit=$exit timeout=$timedOut ===`n$cleanErr`n`n", $utf8) }

        $attempts += [pscustomobject]@{ model = $mdl; exit_code = $exit; timed_out = $timedOut; duration_sec = [math]::Round($swA.Elapsed.TotalSeconds, 1); output_chars = $clean.Length }
        if (-not $timedOut -and $exit -eq 0 -and $clean.Length -ge 100) { $ok = $true; $used = $mdl; $final = $clean; break }
    }
    $sw.Stop()
    if ($ok) { [System.IO.File]::WriteAllText($outMd, $final + "`n", $utf8) }
    else { [System.IO.File]::WriteAllText($outMd, "# GAGAL: $id ($($Job.Role))`n`n## RINGKASAN`n- STATUS: gagal — semua model gagal/timeout (lihat _$id.stderr.log)`n", $utf8) }
    [pscustomobject]@{
        id = $id; role = $Job.Role; engine = $Job.Engine
        status = if ($ok) { 'done' } else { 'failed' }
        model_used = $used; duration_sec = [math]::Round($sw.Elapsed.TotalSeconds, 1)
        bytes = (Get-Item -LiteralPath $outMd).Length; output_file = $outMd; attempts = $attempts
    }
}

Write-Host "[Orchestra] $($jobs.Count) worker | parallel=$MaxParallel | out=$OutDirResolved"
$fnDef = $invokeWorker.ToString()
$standalone = -not $NoStandalone
$results = @($jobs | ForEach-Object -ThrottleLimit $MaxParallel -Parallel {
    $fn = [scriptblock]::Create($using:fnDef)
    & $fn -Job $_ -WorkspacePath $using:WorkspaceResolved -OutPath $using:OutDirResolved -TimeoutSec $using:TimeoutSeconds -Standalone $using:standalone -SkipExistingFlag ([bool]$using:SkipExisting) -ExtraFiles @()
})
foreach ($r in $results) { Write-Host ("[Orchestra] {0,-16} {1,-14} model={2} {3}s {4}B" -f $r.id, $r.status, $r.model_used, $r.duration_sec, $r.bytes) }

$syn = $null
if ($RunSynthesis -and $tasksConfig.PSObject.Properties['synthesizer'] -and $tasksConfig.synthesizer) {
    $s = $tasksConfig.synthesizer
    $sjob = [pscustomobject]@{
        Id = 'FINAL-REPORT'; Role = 'Synthesizer'; Engine = 'opencode'
        Agent = $(if ($s.PSObject.Properties['agent'] -and (Test-AgentExists ([string]$s.agent))) { [string]$s.agent } else { '' })
        Models = @(@([string]$s.model) + @($(if ($s.PSObject.Properties['fallbacks']) { $s.fallbacks } else { @() })) | Where-Object { $_ })
        Prompt = [string]$s.prompt; Bin = $ocBin
    }
    Write-Host "[Orchestra] Sintesis OpenCode..."
    $syn = & $invokeWorker -Job $sjob -WorkspacePath $WorkspaceResolved -OutPath $OutDirResolved -TimeoutSec $TimeoutSeconds -Standalone $standalone -SkipExistingFlag $false -ExtraFiles @($results | ForEach-Object { $_.output_file })
}

$summary = [pscustomobject]@{ generated_at = (Get-Date).ToString('o'); workspace = $WorkspaceResolved; tasks_file = (Resolve-Path -LiteralPath $TasksFile).Path; out_dir = $OutDirResolved; workers = $results; synthesizer = $syn }
[System.IO.File]::WriteAllText((Join-Path $OutDirResolved 'summary.json'), ($summary | ConvertTo-Json -Depth 8), $utf8)

& (Join-Path $PSScriptRoot 'board.ps1') -Action digest -Workspace $WorkspaceResolved -ResultsDir $OutDirResolved
Write-Host "[Orchestra] Conductor: baca $OutDirResolved\digest.md (bukan laporan penuh)."

if (@($results | Where-Object { $_.status -notlike 'done*' }).Count -gt 0 -or ($syn -and $syn.status -notlike 'done*')) { exit 2 }
exit 0
