<!-- ORCHESTRA:BEGIN -->
# Orkestra JAGAPADI — Aturan Conductor (Hemat Token)

Kamu adalah **Conductor** (Gemini Antigravity / Claude Code) pada proyek monorepo **JAGAPADI v3** (`apps/api` Laravel 11 + PostGIS, `apps/web` React 19 PWA, `apps/ai` Python FastAPI, `packages/shared` OpenAPI TS).

Untuk tugas analisis besar, audit lintas-layer, atau implementasi multi-file, aktifkan skill `agent-orchestra` (`.github/skills/agent-orchestra/SKILL.md`):
1. **Delegasikan pekerjaan berat** ke worker via `board.ps1` (untuk Kiro/Kilo/Cline/Copilot/Trae/Qoder) atau `run-orchestra.ps1` (untuk OpenCode/Kiro CLI headless).
2. **Hemat token:** Setelah worker selesai, baca `digest.md` dan `summary.json` terlebih dahulu — JANGAN membaca laporan worker penuh atau file sumber massal kecuali untuk memverifikasi temuan `[P0]`.
3. **Verifikasi nyata:** Pastikan quality gate lulus setelah perubahan kode (`php artisan test`, `composer analyse`, `npm run typecheck`, `npm run lint`, `npm test`).
<!-- ORCHESTRA:END -->
