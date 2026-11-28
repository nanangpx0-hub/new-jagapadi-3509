<#
.SYNOPSIS
    Papan tugas orkestra berbasis file untuk worker IDE (Kilo, Cline, Copilot, Trae, Qoder, Kiro, OpenCode TUI).
.DESCRIPTION
    -Action new    : buat kartu tugas  .orchestra/board/<Id>.md
    -Action status : tabel status semua kartu (output kecil, hemat token conductor)
    -Action digest : gabungkan bagian "## RINGKASAN" dari semua hasil ke digest.md
.EXAMPLE
    pwsh -File board.ps1 -Action new -Id T01 -Title "Audit RBAC" -Assignee kilo -Scope "apps/api/app/Http" -Prompt "Periksa ..."
    pwsh -File board.ps1 -Action status
    pwsh -File board.ps1 -Action digest
#>
[CmdletBinding()]
param(
    [ValidateSet('new', 'status', 'digest')]
    [string]$Action = 'status',
    [string]$Workspace = (Get-Location).Path,
    [string]$Id,
    [string]$Title,
    [string]$Assignee = 'any',
    [string]$Scope = '',
    [ValidateSet('READ', 'WRITE')]
    [string]$Mode = 'READ',
    [string]$Files = '',
    [string]$Prompt = '',
    # Folder hasil yang akan di-digest (default .orchestra/results). Runner memakai OutDir run-nya.
    [string]$ResultsDir
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8
$utf8 = [System.Text.UTF8Encoding]::new($false)

$root = Join-Path $Workspace '.orchestra'
$boardDir = Join-Path $root 'board'
if (-not $ResultsDir) { $ResultsDir = Join-Path $root 'results' }

function Get-Ringkasan([string]$text, [int]$maxLines = 16) {
    $m = [regex]::Match($text, '(?ms)^##\s*RINGKASAN\s*\r?\n(.*?)(?=^##\s|\z)')
    if ($m.Success) { $body = $m.Groups[1].Value.Trim() }
    else { $body = (($text -split "`r?`n") | Where-Object { $_.Trim() } | Select-Object -First 12) -join "`n" }
    return (($body -split "`r?`n") | Select-Object -First $maxLines) -join "`n"
}

switch ($Action) {
    'new' {
        if (-not $Id -or -not $Title) { throw "-Id dan -Title wajib untuk -Action new" }
        New-Item -ItemType Directory -Force -Path $boardDir, $ResultsDir | Out-Null
        $card = Join-Path $boardDir "$Id.md"
        if (Test-Path -LiteralPath $card) { throw "Kartu sudah ada: $card" }
        $resultRel = ".orchestra/results/$Id.md"
        $content = @"
---
id: $Id
title: $Title
status: todo
assignee: $Assignee
mode: $Mode
scope: $Scope
files: $Files
output: $resultRel
---

# $Id — $Title

MODE: $Mode
SCOPE: $Scope
FILES: $Files

## Instruksi
$Prompt

## Cara mengerjakan (untuk worker)
1. Ubah ``status: todo`` menjadi ``status: doing`` di kartu ini.
2. Ikuti kontrak worker: ``.github/skills/agent-orchestra/templates/worker-contract.md``.
3. Tulis hasil ke ``$resultRel`` dengan format RINGKASAN / PERUBAHAN / DETAIL.
4. Ubah ``status`` menjadi ``done`` (atau ``blocked`` + alasan 1 baris).
"@
        [System.IO.File]::WriteAllText($card, $content, $utf8)
        Write-Host "Kartu dibuat: .orchestra/board/$Id.md -> hasil: $resultRel"
    }
    'status' {
        if (-not (Test-Path -LiteralPath $boardDir)) { Write-Host "(board kosong)"; return }
        $rows = foreach ($f in Get-ChildItem -LiteralPath $boardDir -Filter *.md | Sort-Object Name) {
            $t = Get-Content -LiteralPath $f.FullName -Raw -Encoding UTF8
            $get = { param($k) $m = [regex]::Match($t, "(?m)^${k}:\s*(.*)$"); if ($m.Success) { $m.Groups[1].Value.Trim() } else { '' } }
            $id = & $get 'id'
            $res = Join-Path $ResultsDir "$id.md"
            [pscustomobject]@{
                id       = $id
                status   = & $get 'status'
                assignee = & $get 'assignee'
                mode     = & $get 'mode'
                hasil    = if (Test-Path -LiteralPath $res) { 'ada' } else { '-' }
                title    = & $get 'title'
            }
        }
        $rows | Format-Table -AutoSize | Out-String -Width 200 | Write-Host
    }
    'digest' {
        if (-not (Test-Path -LiteralPath $ResultsDir)) { throw "Folder hasil tidak ada: $ResultsDir" }
        $sb = [System.Text.StringBuilder]::new()
        [void]$sb.AppendLine("# DIGEST ORKESTRA — $(Get-Date -Format 'yyyy-MM-dd HH:mm')")
        [void]$sb.AppendLine("Conductor: baca file ini dulu. Buka laporan penuh HANYA untuk butir P0 yang perlu diverifikasi.")
        [void]$sb.AppendLine()
        $resultFiles = Get-ChildItem -LiteralPath $ResultsDir -Filter *.md |
            Where-Object { $_.Name -notmatch '^(_|digest\.md$|FINAL-REPORT)' } | Sort-Object Name
        foreach ($f in $resultFiles) {
            $t = Get-Content -LiteralPath $f.FullName -Raw -Encoding UTF8
            [void]$sb.AppendLine(("## {0}  ({1}, {2} KB)" -f $f.BaseName, $f.Name, [math]::Round($f.Length/1KB,1)))
            [void]$sb.AppendLine((Get-Ringkasan $t))
            [void]$sb.AppendLine()
        }
        $out = Join-Path $ResultsDir 'digest.md'
        [System.IO.File]::WriteAllText($out, $sb.ToString(), $utf8)
        Write-Host "Digest: $out ($(@($resultFiles).Count) laporan)"
    }
}
