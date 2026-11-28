---
name: agent-orchestra
description: >-
  Orkestrasi multi-agent hemat token (Conductor -> Specialist Workers -> Digest/Verify).
  Dipimpin oleh Gemini (Antigravity IDE / Gemini CLI) atau Claude Code sebagai Conductor;
  pekerjaan berat (audit codebase, baca banyak file, implementasi rutin) didelegasikan ke
  worker AI di OpenCode, Kiro, Kilo Code, Cline, GitHub Copilot, Trae, dan Qoder.
  Gunakan saat ingin menghemat token Gemini/Claude pada analisis besar atau pekerjaan lintas-layer.
---

# Agent Orchestra — Orkestrasi Multi-Agent Hemat Token

Pola **Conductor → Specialist Workers → Digest & Verify**:
- **Conductor (Pemimpin):** **Gemini (Antigravity IDE)** atau **Claude Code** (pilih salah satu per sesi, jangan bersamaan). Hanya melakukan: *perencanaan, pemecahan tugas, membaca `digest.md`, verifikasi temuan kritis (P0), dan keputusan akhir*.
- **Specialist Workers (Eksekutor):** **OpenCode** (headless CLI / TUI, model gratis), **Kiro**, **Kilo Code**, **Cline**, **GitHub Copilot**, **Trae**, dan **Qoder**. Worker mengerjakan baca file banyak, audit, dan implementasi terisolasi, lalu menulis laporan terkompresi (`## RINGKASAN` ≤ 12 butir).

---

## 1. Strategi Hemat Token untuk Conductor (Wajib)

1. **Jangan baca banyak file mentah di Conductor.** Pecah tugas ke worker dengan ruang lingkup (`scope`) dan file eksklusif (`files`) yang jelas.
2. **Baca `digest.md` terlebih dahulu**, bukan laporan penuh `<worker>.md`. Buka laporan penuh atau kode sumber **hanya** untuk memverifikasi temuan `[P0]` atau konflik antar-worker.
3. **Kontrak output padat:** Semua worker wajib mematuhi `templates/worker-contract.md` (`## RINGKASAN` ≤ 12 butir, kutipan kode ≤ 3 baris, bukti `path:baris`, dilarang baca `.env`, `vendor/`, `node_modules/`, `data/`).
4. **Sintesis dilakukan Conductor secara default** (runner tidak menjalankan synthesizer tambahan kecuali `-RunSynthesis` diaktifkan).

---

## 2. Dua Mode Eksekusi

### Mode A — Headless CLI Fan-Out (Otomatis via OpenCode / Kiro CLI)
Cocok untuk audit paralel & tugas batch tanpa membuka IDE lain.

1. Salin & sesuaikan template tugas (mis. `.github/skills/agent-orchestra/examples/tasks-jagapadi-template.json`) ke `.orchestra/tasks.json`.
2. Validasi dulu dengan `-DryRun`:
   ```powershell
   pwsh -File .github\skills\agent-orchestra\scripts\run-orchestra.ps1 `
     -TasksFile .orchestra\tasks.json `
     -DryRun
   ```
3. Jalankan paralel terbatas (`-MaxParallel 2`, default `--standalone`, sintesis OFF agar Conductor yang memimpin):
   ```powershell
   pwsh -File .github\skills\agent-orchestra\scripts\run-orchestra.ps1 `
     -TasksFile .orchestra\tasks.json `
     -MaxParallel 2
   ```
   Opsi berguna:
   - `-Only "backend-api,qa-docs"` — jalankan sebagian worker saja.
   - `-SkipExisting` — lanjutkan run sebelumnya tanpa mengulang worker yang sudah selesai.
   - `-TimeoutSeconds 420` — batas waktu per percobaan model sebelum pindah ke fallback.
   - `-NoStandalone` — gunakan server latar OpenCode jika sudah berjalan stabil.
   - `-RunSynthesis` — delegasikan sintesis ke OpenCode juga (hemat token maksimal).
4. Setelah selesai, Conductor cukup membaca:
   - `.orchestra/runs/<timestamp>/summary.json` (status & model yang dipakai)
   - `.orchestra/runs/<timestamp>/digest.md` (ringkasan padat semua worker)

### Mode B — File-Based Task Board (Untuk Worker IDE: Kiro, Kilo Code, Cline, Copilot, Trae, Qoder, OpenCode TUI)
Cocok untuk mendelegasikan tugas ke agent IDE mana pun (termasuk implementasi `MODE: WRITE` dengan daftar file eksklusif agar tidak bentrok).

1. **Conductor membuat kartu tugas** di `.orchestra/board/<ID>.md`:
   ```powershell
   pwsh -File .github\skills\agent-orchestra\scripts\board.ps1 -Action new `
     -Id T01 -Title "Audit RBAC API" -Assignee kilo -Mode READ `
     -Scope "apps/api/routes, apps/api/app/Http" `
     -Prompt "Audit middleware/policy per route di routes/api.php. Klasifikasikan P0/P1/P2."
   ```
   Untuk tugas modifikasi kode (`WRITE`), wajib tentukan `-Files` eksklusif per worker:
   ```powershell
   pwsh -File .github\skills\agent-orchestra\scripts\board.ps1 -Action new `
     -Id T02 -Title "Fix validasi filter" -Assignee cline -Mode WRITE `
     -Scope "apps/api/app/Http/Requests" `
     -Files "apps/api/app/Http/Requests/ReportFilterRequest.php" `
     -Prompt "Tambahkan validasi range tanggal dan enum status."
   ```
2. **Pengguna memicu Worker di IDE pilihan** cukup dengan 1 baris prompt:
   > `Kerjakan kartu T01` (atau di Cline: `/agent-orchestra kerjakan kartu T01`)
   
   Worker otomatis membaca aturan di file rules/steering masing-masing, mengubah `status: todo → doing`, menulis hasil ke `.orchestra/results/<ID>.md`, lalu mengubah status ke `done`.
3. **Conductor cek status & bangun digest hemat token**:
   ```powershell
   pwsh -File .github\skills\agent-orchestra\scripts\board.ps1 -Action status
   pwsh -File .github\skills\agent-orchestra\scripts\board.ps1 -Action digest
   ```
4. **Conductor membaca `.orchestra/results/digest.md`**, memverifikasi temuan kritis / menjalankan test (`php artisan test`, `npm run typecheck`, `npm run lint`, `npm test`, `pytest`), lalu menyusun keputusan/laporan akhir.

---

## 3. Sinkronisasi Lintas-Agent (SSOT)

Sumber tunggal (SSOT) berada di `.github/skills/agent-orchestra/`. Setiap kali mengubah skill, kontrak, atau rule, sinkronkan ke seluruh agent workspace (dan opsional global) dengan:

```powershell
# Workspace saja
pwsh -File .github\skills\agent-orchestra\scripts\sync-orchestra.ps1

# Workspace + Global (~/.gemini, ~/.claude, ~/.config/opencode, ~/.kiro, ~/.kilocode, ~/.qoder, dll.)
pwsh -File .github\skills\agent-orchestra\scripts\sync-orchestra.ps1 -Global
```

---

## 4. Aturan Keamanan & Kualitas

- **Larangan Rahasia:** Worker dilarang membaca `.env`, `.env.*` (kecuali `.env.example`), token, kredensial, `data/`, `*.sql` besar, `vendor/`, `node_modules/`.
- **Berbasis Bukti:** Setiap temuan wajib menyertakan `path/file.ext:baris`.
- **Isolasi Write:** Jangan pernah menugaskan 2 worker `MODE: WRITE` pada file yang sama secara bersamaan.
- **Verifikasi Nyata:** Setelah worker `WRITE` selesai, pastikan quality gate proyek lulus (`composer analyse`, `composer lint`, `php artisan test`, `npm run typecheck`, `npm run lint`, `npm test`).

---

## 5. Referensi Pendukung

- Peta lokasi & cara pakai per AI agent (OpenCode, Kiro, Kilo Code, Cline, Copilot, Trae, Qoder, Gemini/Antigravity, Claude Code): `references/agent-adapters.md`
- Model routing OpenCode gratis & fallback: `references/model-routing.md`
- Kontrak output padat worker: `templates/worker-contract.md`
- Template tugas JAGAPADI v3: `examples/tasks-jagapadi-template.json`
