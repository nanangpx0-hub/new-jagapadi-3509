# Orkestra AI Agent — JAGAPADI v3

Panduan memakai banyak AI agent sekaligus, dengan **Gemini (Antigravity)** atau **Claude Code** sebagai pemimpin
(Conductor) dan **OpenCode, Kiro, Kilo Code, Cline, Copilot, Trae, Qoder** sebagai pekerja (Worker), supaya token
Gemini/Claude tidak habis untuk membaca kode.

## 1. Ringkasan analisis proyek (dasar pembagian worker)

| Layer | Lokasi | Ukuran | Worker yang cocok |
|---|---|---|---|
| Backend Laravel 11 + PostGIS | `apps/api/app`, `routes`, `database/migrations` | ±117 file / 20 rb baris + 59 migrasi | `backend-auditor`, `gis-spatial-auditor` |
| Frontend React 19 PWA | `apps/web/src`, `packages/shared` | ±72 file / 17 rb baris | `frontend-auditor` |
| Sidecar AI Python | `apps/ai/jagapadi_ai` | 9 file / 1 rb baris | `ai-sidecar-auditor` |
| Test | `apps/api/tests`, `apps/web/src/__tests__`, `apps/ai/tests` | 76 file / 8 rb baris | `qa-verifier` |
| Dokumentasi | `docs/` | 65 file / 10 rb baris | `architect-analyst` |

Membaca semuanya langsung memakan ±400–600 rb token. Dengan orkestra, Conductor cukup membaca `digest.md` (beberapa KB).

## 2. Cara kerja

```
Gemini / Claude (Conductor)
   │ 1. rencana + tasks.json / kartu board
   ├──► run-orchestra.ps1 ──► OpenCode (model gratis), Kiro CLI   [otomatis, paralel]
   └──► .orchestra/board/T01.md ──► Kilo / Cline / Copilot / Trae / Qoder / Kiro IDE   [Anda ketik "kerjakan kartu T01"]
                       │
         hasil (format RINGKASAN/PERUBAHAN/DETAIL)
                       ▼
             digest.md  ──► Conductor verifikasi P0 + putuskan
```

## 3. Yang sudah dipasang

- **Skill (sumber tunggal)**: `.github/skills/agent-orchestra/` — disalin otomatis ke `.claude/`, `.agent/` (Antigravity), `.gemini/`, `.agents/`, `.opencode/`, `.kiro/`, `.kilocode/`, `.qoder/`, `.trae/`.
- **Aturan worker** (pendek, hemat konteks): `AGENTS.md`, `.kiro/steering/`, `.kilocode/rules/`, `.clinerules/`, `.qoder/rules/`, `.trae/rules/`, `.github/instructions/`.
- **Aturan Conductor**: `CLAUDE.md`, `GEMINI.md`.
- **7 subagent OpenCode**: `.opencode/agents/` (6 read-only + `implementer` untuk tulis kode di file yang ditentukan).
- **Script**: `run-orchestra.ps1` (fan-out headless), `board.ps1` (kartu tugas IDE + digest), `sync-orchestra.ps1` (sebarkan ulang).
- Folder kerja `.orchestra/` (di-ignore git).

Setelah mengubah skill, jalankan ulang:
```powershell
pwsh -File .github\skills\agent-orchestra\scripts\sync-orchestra.ps1
```
Tambahkan `-Global` bila ingin skill juga tersedia di semua proyek (folder home tiap tool).

## 4. Pemakaian sehari-hari

**A. Audit/analisis otomatis (paling hemat)** — ketik di Antigravity atau Claude Code:
```text
Pakai skill agent-orchestra sebagai Conductor. Tujuan: <tujuan>.
Jangan membaca codebase sendiri dulu. Buat .orchestra/tasks.json dari examples/tasks-jagapadi-template.json,
jalankan -DryRun lalu run-orchestra.ps1 -MaxParallel 2. Baca digest.md saja, verifikasi P0, lalu beri keputusan.
```

**B. Bagi pekerjaan ke IDE lain**:
```text
Pakai skill agent-orchestra sebagai Conductor. Buat kartu board untuk <pekerjaan>, T01=kilo, T02=cline, T03=copilot.
```
Lalu di tiap IDE ketik `kerjakan kartu T01` (dst.). Setelah selesai, kembali ke Conductor:
```text
Jalankan board.ps1 -Action status dan -Action digest, baca digest, verifikasi P0, lanjutkan.
```

**C. Pembagian pemimpin yang disarankan**
- Gemini (Antigravity): analisis luas, merangkum dokumen/pedoman, menyusun rencana & kartu.
- Claude Code: review diff penting, debugging sulit, keamanan, keputusan arsitektur.
- Hanya worker (`-RunSynthesis`): audit rutin, inventaris, dokumentasi → hampir tanpa token berbayar.
- Jangan jalankan dua pemimpin untuk tugas yang sama secara bersamaan.

## 5. Status uji (28 Nov 2026)

- OpenCode CLI v2.4.2 ditemukan di `%LOCALAPPDATA%\Programs\@opencode-aidesktop\resources\opencode-cli.exe`; model `opencode/*-free` berjalan tanpa login.
- Uji end-to-end 1 worker (`backend-auditor`, audit `routes/api.php`): selesai dalam 95 detik dan menghasilkan temuan P1 dengan bukti `path:baris`; digest berhasil dibuat.
- Kiro CLI terpasang tetapi **belum login** (`kiro-cli login` dulu bila ingin memakai `"engine": "kiro"`).
- Worker IDE (Kilo, Cline, Copilot, Trae, Qoder) belum diuji langsung; aturan dan skill sudah ditempatkan di lokasi yang dibaca masing-masing tool.
