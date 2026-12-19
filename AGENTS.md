<!-- ORCHESTRA:BEGIN -->
# Orkestra JAGAPADI — Aturan Worker (dibuat otomatis oleh sync-orchestra.ps1, jangan diedit di sini)

Proyek ini memakai orkestra multi-agent. Pemimpin (Conductor) = Gemini (Antigravity) atau Claude Code.
Agent lain (OpenCode, Kiro, Kilo Code, Cline, Copilot, Trae, Qoder) = WORKER.

Jika pengguna berkata "kerjakan kartu T01" / "ambil tugas orkestra":
1. Buka `.orchestra/board/<ID>.md`, ubah `status: todo` → `status: doing`.
2. Patuhi `.github/skills/agent-orchestra/templates/worker-contract.md` (read-only default, tanpa `.env`, bukti `path:baris`).
3. Tulis hasil ke `.orchestra/results/<ID>.md` dengan heading `## RINGKASAN` / `## PERUBAHAN` / `## DETAIL`.
4. Ubah status kartu → `done` (atau `blocked` + alasan 1 baris). Jangan mengerjakan kartu lain tanpa diminta.

Jika kamu diminta menjadi Conductor: baca skill `.github/skills/agent-orchestra/SKILL.md`.

<!-- ORCHESTRA:END -->
