<#
.SYNOPSIS
    Sebarkan skill agent-orchestra (SSOT: .github/skills/agent-orchestra) ke lokasi tiap AI agent.
.DESCRIPTION
    Workspace (default):
      skill  -> .claude/skills, .agent/skills (Antigravity), .gemini/skills, .agents/skills,
                .opencode/skills, .kiro/skills, .kilocode/skills, .qoder/skills, .trae/skills
      agent  -> .opencode/agents/*.md (subagent OpenCode)
      rule   -> AGENTS.md (blok penanda), .kiro/steering, .kilocode/rules, .clinerules,
                .clinerules/workflows, .qoder/rules, .trae/rules, .github/instructions
    -Global  juga menyalin skill ke ~/.claude/skills, ~/.gemini/config/skills, ~/.gemini/antigravity/skills,
             ~/.gemini/skills, ~/.agents/skills, ~/.config/opencode/skills, ~/.kiro/skills, ~/.kilocode/skills,
             ~/.qoder/skills, ~/.trae/skills
    Aman dijalankan berulang (idempoten). Hanya menimpa file milik orkestra.
.EXAMPLE
    pwsh -File .github\skills\agent-orchestra\scripts\sync-orchestra.ps1
    pwsh -File .github\skills\agent-orchestra\scripts\sync-orchestra.ps1 -Global
#>
[CmdletBinding()]
param(
    [string]$Workspace = (Resolve-Path (Join-Path $PSScriptRoot '..\..\..\..')).Path,
    [switch]$Global,
    [switch]$WhatIf
)
Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
$utf8 = [System.Text.UTF8Encoding]::new($false)
$src = Split-Path -Parent $PSScriptRoot          # .github/skills/agent-orchestra
$name = 'agent-orchestra'
$rule = Get-Content -LiteralPath (Join-Path $src 'templates\worker-rule.md') -Raw -Encoding UTF8

function Copy-Skill([string]$destRoot) {
    $dest = Join-Path $destRoot $name
    if ((Resolve-Path -LiteralPath $src).Path -eq $dest) { return }
    if ($WhatIf) { Write-Host "[skill] $dest"; return }
    if (Test-Path -LiteralPath $dest) { Remove-Item -LiteralPath $dest -Recurse -Force }
    New-Item -ItemType Directory -Force -Path $destRoot | Out-Null
    Copy-Item -LiteralPath $src -Destination $dest -Recurse -Force
    Write-Host "[skill] $dest"
}
function Write-Rule([string]$path, [string]$header = '') {
    if ($WhatIf) { Write-Host "[rule ] $path"; return }
    New-Item -ItemType Directory -Force -Path (Split-Path -Parent $path) | Out-Null
    [System.IO.File]::WriteAllText($path, $header + $rule, $utf8)
    Write-Host "[rule ] $path"
}
function Set-MarkedBlock([string]$path, [string]$content = $rule) {
    # Sisipkan/ganti blok di antara penanda tanpa menyentuh isi lain file (AGENTS.md, CLAUDE.md, GEMINI.md)
    $begin = '<!-- ORCHESTRA:BEGIN -->'; $end = '<!-- ORCHESTRA:END -->'
    $block = "$begin`n$content`n$end"
    $text = if (Test-Path -LiteralPath $path) { Get-Content -LiteralPath $path -Raw -Encoding UTF8 } else { '' }
    if ($text -match [regex]::Escape($begin)) {
        $text = [regex]::Replace($text, "(?s)$([regex]::Escape($begin)).*?$([regex]::Escape($end))", [System.Text.RegularExpressions.MatchEvaluator] { param($m) $block })
    } else { $text = ($text.TrimEnd() + "`n`n" + $block + "`n").TrimStart() }
    if ($WhatIf) { Write-Host "[block] $path"; return }
    [System.IO.File]::WriteAllText($path, $text, $utf8)
    Write-Host "[block] $path"
}

$ws = (Resolve-Path -LiteralPath $Workspace).Path
Write-Host "Workspace: $ws"

# 1) Skill folder per agent (workspace)
foreach ($d in '.claude\skills', '.agent\skills', '.gemini\skills', '.agents\skills', '.opencode\skills', '.kiro\skills', '.kilocode\skills', '.qoder\skills', '.trae\skills') {
    Copy-Skill (Join-Path $ws $d)
}

# 2) Subagent OpenCode
$agDest = Join-Path $ws '.opencode\agents'
if (-not $WhatIf) { New-Item -ItemType Directory -Force -Path $agDest | Out-Null }
foreach ($f in Get-ChildItem -LiteralPath (Join-Path $src 'opencode-agents') -Filter *.md) {
    if (-not $WhatIf) { Copy-Item -LiteralPath $f.FullName -Destination (Join-Path $agDest $f.Name) -Force }
    Write-Host "[agent] .opencode\agents\$($f.Name)"
}

# 3) Rule/instruksi pendek per agent
$conductorRule = @'
# Orkestra JAGAPADI — Aturan Conductor (Hemat Token)

Kamu adalah **Conductor** (Gemini Antigravity / Claude Code) pada proyek monorepo **JAGAPADI v3** (`apps/api` Laravel 11 + PostGIS, `apps/web` React 19 PWA, `apps/ai` Python FastAPI, `packages/shared` OpenAPI TS).

Untuk tugas analisis besar, audit lintas-layer, atau implementasi multi-file, aktifkan skill `agent-orchestra` (`.github/skills/agent-orchestra/SKILL.md`):
1. **Delegasikan pekerjaan berat** ke worker via `board.ps1` (untuk Kiro/Kilo/Cline/Copilot/Trae/Qoder) atau `run-orchestra.ps1` (untuk OpenCode/Kiro CLI headless).
2. **Hemat token:** Setelah worker selesai, baca `digest.md` dan `summary.json` terlebih dahulu — JANGAN membaca laporan worker penuh atau file sumber massal kecuali untuk memverifikasi temuan `[P0]`.
3. **Verifikasi nyata:** Pastikan quality gate lulus setelah perubahan kode (`php artisan test`, `composer analyse`, `npm run typecheck`, `npm run lint`, `npm test`).
'@

Set-MarkedBlock (Join-Path $ws 'AGENTS.md') $rule                             # OpenCode, Kilo, Copilot, Cline, Qoder, Trae
Set-MarkedBlock (Join-Path $ws 'CLAUDE.md') $conductorRule                    # Claude Code (Conductor)
Set-MarkedBlock (Join-Path $ws 'GEMINI.md') $conductorRule                    # Antigravity IDE / Gemini CLI (Conductor)
Write-Rule (Join-Path $ws '.kiro\steering\orchestra.md') "---`ninclusion: always`n---`n"
Write-Rule (Join-Path $ws '.kilocode\rules\orchestra.md')
Write-Rule (Join-Path $ws '.clinerules\orchestra.md')
Write-Rule (Join-Path $ws '.qoder\rules\orchestra.md')
Write-Rule (Join-Path $ws '.trae\rules\orchestra.md')
Write-Rule (Join-Path $ws '.github\instructions\orchestra.instructions.md') "---`napplyTo: '**'`n---`n"
# Workflow slash-command Cline: /agent-orchestra
$wf = "# /agent-orchestra`n`nBaca dan ikuti ``.github/skills/agent-orchestra/SKILL.md``. Jika kamu worker, kerjakan kartu yang disebut pengguna dari ``.orchestra/board/``.`n"
if (-not $WhatIf) { New-Item -ItemType Directory -Force -Path (Join-Path $ws '.clinerules\workflows') | Out-Null; [System.IO.File]::WriteAllText((Join-Path $ws '.clinerules\workflows\agent-orchestra.md'), $wf, $utf8) }
Write-Host "[flow ] .clinerules\workflows\agent-orchestra.md"

# 4) Folder kerja orkestra
foreach ($d in '.orchestra\board', '.orchestra\results', '.orchestra\runs') { if (-not $WhatIf) { New-Item -ItemType Directory -Force -Path (Join-Path $ws $d) | Out-Null } }

# 5) Global (opsional)
if ($Global) {
    foreach ($d in "$HOME\.claude\skills", "$HOME\.gemini\config\skills", "$HOME\.gemini\antigravity\skills", "$HOME\.gemini\skills", "$HOME\.agents\skills", "$HOME\.config\opencode\skills", "$HOME\.kiro\skills", "$HOME\.kilocode\skills", "$HOME\.qoder\skills", "$HOME\.trae\skills") {
        Copy-Skill $d
    }
}
Write-Host "Selesai."
