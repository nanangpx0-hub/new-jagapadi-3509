# Adapter Orkestra Multi-Agent (7 Worker Agent + Gemini/Claude Conductor)

SSOT skill berada di `.github/skills/agent-orchestra/` dan disinkronkan ke seluruh agent workspace maupun global menggunakan:

```powershell
pwsh -File .github\skills\agent-orchestra\scripts\sync-orchestra.ps1 -Global
```

**Gemini (Antigravity IDE / Gemini CLI)** atau **Claude Code** bertindak sebagai **Conductor**, sementara **OpenCode, Kiro, Kilo Code, Cline, GitHub Copilot, Trae, dan Qoder** bertindak sebagai **Worker** (via CLI `run-orchestra.ps1` atau Board `.orchestra/board/<ID>.md`).

---

## 1. Peta Lokasi & Cara Menjalankan per Agent

| AI Agent | Peran Default | Lokasi Workspace | Lokasi Global (`-Global`) | Cara Memicu |
|---|---|---|---|---|
| **Gemini (Antigravity IDE)** | **Conductor** | `.agent/skills/agent-orchestra/`, `.agents/skills/agent-orchestra/`, `.gemini/skills/agent-orchestra/`, `GEMINI.md` | `~/.gemini/config/skills/`, `~/.gemini/antigravity/skills/`, `~/.gemini/skills/`, `~/.agents/skills/` | Minta Antigravity memimpin orkestra; buat kartu lewat `board.ps1` atau jalankan `run-orchestra.ps1`, lalu baca `digest.md`. |
| **Claude Code** | **Conductor** | `.claude/skills/agent-orchestra/`, `CLAUDE.md` | `~/.claude/skills/agent-orchestra/` | Panggil `/agent-orchestra` atau minta Claude membuat kartu `board.ps1` / menjalankan `run-orchestra.ps1`, lalu baca `digest.md`. |
| **OpenCode** | **Worker (CLI/TUI)** | `.opencode/skills/agent-orchestra/`, `.opencode/agents/*.md`, `AGENTS.md` | `~/.config/opencode/skills/agent-orchestra/` | Headless via `run-orchestra.ps1` (model gratis + fallback), atau TUI pilih agent (`@backend-auditor`, `@frontend-auditor`, `@implementer`, dll.) lalu ketik `Kerjakan kartu T01`. |
| **Kiro** | **Worker (IDE/CLI)** | `.kiro/skills/agent-orchestra/`, `.kiro/steering/orchestra.md`, `AGENTS.md` | `~/.kiro/skills/agent-orchestra/` | Di Kiro IDE (Autopilot/Specs): ketik `Kerjakan kartu T01`. Atau headless via `run-orchestra.ps1` dengan `"engine": "kiro"` (`kiro-cli`). |
| **Kilo Code** | **Worker (IDE)** | `.kilocode/skills/agent-orchestra/`, `.kilocode/rules/orchestra.md`, `AGENTS.md` | `~/.kilocode/skills/agent-orchestra/` | Buka Kilo Code (Code/Architect/Debug mode), ketik `Kerjakan kartu T01`. Aturan worker otomatis terbaca dari `.kilocode/rules/orchestra.md`. |
| **Cline** | **Worker (IDE)** | `.agents/skills/agent-orchestra/`, `.clinerules/orchestra.md`, `.clinerules/workflows/agent-orchestra.md`, `AGENTS.md` | `~/.agents/skills/agent-orchestra/` | Ketik `/agent-orchestra kerjakan kartu T01` atau langsung `Kerjakan kartu T01` di Plan/Act mode. |
| **GitHub Copilot** | **Worker (IDE)** | `.github/skills/agent-orchestra/`, `.github/instructions/orchestra.instructions.md`, `AGENTS.md` | `~/.agents/skills/agent-orchestra/` | Aktifkan **Agent Mode** di VS Code Copilot Chat, ketik `Kerjakan kartu T01`. Instruksi otomatis aktif dari `.github/instructions/orchestra.instructions.md`. |
| **Trae** | **Worker (IDE)** | `.trae/skills/agent-orchestra/`, `.trae/rules/orchestra.md`, `AGENTS.md` | `~/.trae/skills/agent-orchestra/` | Buka Builder/Solo Agent di Trae, ketik `Kerjakan kartu T01`. Aturan worker otomatis aktif dari `.trae/rules/orchestra.md`. |
| **Qoder** | **Worker (IDE)** | `.qoder/skills/agent-orchestra/`, `.qoder/rules/orchestra.md`, `AGENTS.md` | `~/.qoder/skills/agent-orchestra/` | Buka Quest/Agent Mode di Qoder, ketik `Kerjakan kartu T01`. Aturan worker otomatis aktif dari `.qoder/rules/orchestra.md`. |

---

## 2. Contoh Prompt Siap Pakai

### A. Untuk Conductor (Antigravity IDE / Gemini / Claude Code)
**Mode Board (Delegasi ke Kilo / Cline / Kiro / Copilot / Trae / Qoder):**
```text
Aktifkan skill agent-orchestra. Jadilah Conductor (hemat token).
Pecah tugas [deskripsi tugas] menjadi 3-4 kartu independen menggunakan board.ps1 -Action new
(tentukan mode READ/WRITE, scope, dan files eksklusif per kartu).
Jangan kerjakan sendiri; tampilkan daftar kartu dan instruksi singkat untuk saya jalankan di worker IDE.
```

**Mode Headless Fan-Out (Otomatis via OpenCode model gratis):**
```text
Aktifkan skill agent-orchestra. Jadilah Conductor (hemat token).
Buat .orchestra/tasks.json dari examples/tasks-jagapadi-template.json, validasi dengan -DryRun,
lalu jalankan run-orchestra.ps1 -MaxParallel 2.
Setelah selesai, baca HANYA summary.json dan digest.md, verifikasi temuan P0 di kode aktual, lalu susun laporan akhir.
```

**Setelah Worker Selesai (Tahap Sintesis):**
```text
Jalankan board.ps1 -Action status dan board.ps1 -Action digest.
Baca .orchestra/results/digest.md saja (hemat token), verifikasi butir P0 yang relevan, lalu berikan ringkasan keputusan dan langkah berikutnya.
```

### B. Untuk Worker (Kiro / Kilo Code / Cline / Copilot / Trae / Qoder / OpenCode TUI)
```text
Kerjakan kartu T01
```
*(Khusus Cline bisa juga: `/agent-orchestra kerjakan kartu T01`.)*

---

## 3. Catatan Praktis

1. **Jangan jalankan Gemini dan Claude sebagai Conductor bersamaan** untuk tugas yang sama agar keputusan tetap konsisten.
2. **Hemat token maksimal:** Conductor tidak perlu membaca file `.orchestra/results/<ID>.md` penuh kecuali ada temuan `[P0]` yang butuh verifikasi.
3. **Konflik edit:** Untuk tugas `MODE: WRITE` paralel di 2+ IDE sekaligus, pastikan daftar `FILES:` tiap kartu tidak saling tumpang tindih.
4. **Output sementara:** Folder `.orchestra/runs/` dan `.orchestra/results/` di-ignore oleh `.gitignore` agar tidak mengotori repositori.
