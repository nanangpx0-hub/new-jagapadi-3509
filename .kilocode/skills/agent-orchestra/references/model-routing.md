# Model Routing Worker (OpenCode gratis)

Diverifikasi dengan `opencode-cli.exe models` (OpenCode v2.4.2) pada 28 Nov 2026 di mesin ini.
Tersedia: `beam-free`, `big-pickle`, `deepseek-v4.1-flash-free`, `flint-40b-free`, `hy4-flash-free`,
`iceman-free`, `mimo-v2.6-flash-free`, `nemotron-3.5-lightning-free`, `nemotron-3.5-super-vl-free`,
`seaglass-alpha-free`, `tidepool-alpha-free` (semua prefix `opencode/`).

| Peran | Agent | Model utama | Fallback |
|---|---|---|---|
| Backend Laravel/PostGIS | `backend-auditor` | `deepseek-v4.1-flash-free` | `tidepool-alpha-free`, `beam-free` |
| Frontend React/TS | `frontend-auditor` | `mimo-v2.6-flash-free` | `hy4-flash-free`, `beam-free` |
| GIS / spasial | `gis-spatial-auditor` | `deepseek-v4.1-flash-free` | `tidepool-alpha-free`, `beam-free` |
| Sidecar AI Python | `ai-sidecar-auditor` | `tidepool-alpha-free` | `deepseek-v4.1-flash-free`, `beam-free` |
| Arsitektur / docs / sintesis draf | `architect-analyst` | `beam-free` | `big-pickle`, `tidepool-alpha-free` |
| QA / test | `qa-verifier` | `mimo-v2.6-flash-free` | `nemotron-3.5-lightning-free`, `beam-free` |
| Implementasi kecil (WRITE) | `implementer` | `deepseek-v4.1-flash-free` | `beam-free` |
| Screenshot/UI visual | (ad-hoc) | `nemotron-3.5-super-vl-free` | `beam-free` |

## Aturan runtime
- `-MaxParallel 2` (maks 4). Model gratis mudah kena rate-limit; 2 paling stabil.
- `-TimeoutSeconds 420` per percobaan; gagal/timeout → model berikutnya.
- Output valid = exit 0 dan ≥ 100 karakter. Gagal total tetap menghasilkan `<id>.md` berstatus `gagal` agar digest jujur.
- Mode `--standalone` aktif bawaan (server privat per worker); `-NoStandalone` jika background service stabil.
- Katalog model berubah-ubah. Jika semua worker gagal: jalankan `opencode-cli.exe models`, perbarui ID di tasks.json, uji satu worker dengan `-Only <id>`.
