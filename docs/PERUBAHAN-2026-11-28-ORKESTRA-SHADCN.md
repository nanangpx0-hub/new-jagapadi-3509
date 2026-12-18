# Catatan Perubahan — 28 November 2026

Ringkasan tiga paket pekerjaan hari ini:

1. Pengaturan **orkestra AI multi-agent**, untuk menghemat token Gemini/Claude.
2. Migrasi **seluruh tampilan web ke shadcn/ui**.
3. Migrasi **semua dropdown ke komponen Select shadcn**.

> **Batasan yang dijaga:** backend (`apps/api`), sidecar AI (`apps/ai`), `packages/shared`, `apps/web/src/lib/*`, dan `apps/web/src/offline/*` **tidak diubah**. Di frontend, yang berubah hanya markup JSX dan `className`. Hook, pemanggilan API, handler, validasi, teks, `aria-*`, dan `data-testid` tetap sama.

---

## 1. Orkestra AI multi-agent

Panduan lengkap ada di [`docs/ORKESTRA-AI-AGENT.md`](ORKESTRA-AI-AGENT.md).

| Komponen | Lokasi |
|---|---|
| Skill sumber (SSOT) | `.github/skills/agent-orchestra/` (SKILL.md, templates, scripts, references, contoh tasks) |
| Runner headless (OpenCode / Kiro CLI) | `.github/skills/agent-orchestra/scripts/run-orchestra.ps1` |
| Papan tugas worker IDE (Kiro, Kilo, Cline, Copilot, Trae, Qoder) | `.github/skills/agent-orchestra/scripts/board.ps1` |
| Sinkronisasi skill ke semua agen | `.github/skills/agent-orchestra/scripts/sync-orchestra.ps1` |
| Agen spesialis OpenCode | `.opencode/agents/*.md`: backend-, frontend-, ai-sidecar-, gis-spatial-auditor, architect-analyst, qa-verifier, implementer |
| Aturan per-IDE | `AGENTS.md`, `CLAUDE.md`, `GEMINI.md`, `.kiro/steering`, `.kilocode/rules`, `.clinerules`, `.qoder/rules`, `.trae/rules`, `.github/instructions` |

Alur kerjanya:

1. **Conductor** (Claude Code atau Gemini Antigravity) memecah tugas.
2. **Worker** mengerjakan bagiannya dan menulis hasil.
3. Conductor hanya membaca `digest.md` dan `summary.json`, lalu memverifikasi temuan `[P0]`.

Folder runtime `.orchestra/` tidak di-commit (`.gitignore`).

---

## 2. Tampilan web → shadcn/ui (style *new-york*)

### Fondasi
- **Dependensi baru:** `@radix-ui/react-*` (avatar, checkbox, dialog, dropdown-menu, label, popover, radio-group, scroll-area, select, separator, slot, switch, tabs, tooltip), `class-variance-authority`, `tailwindcss-animate`.
- **`apps/web/components.json`:** konfigurasi shadcn CLI.
- **Alias import `@/*` → `src/*`:** di `tsconfig.json`, `vite.config.ts`, dan `vitest.config.ts`.
- **`src/lib/utils.ts`:** helper `cn()`.
- **`tailwind.config.js`:** token warna shadcn (`background`, `card`, `popover`, `primary`, `muted`, `accent`, `destructive`, `border`, `ring`, …) dan radius. Plugin `tailwindcss-animate` aktif, dan dark mode memakai kelas `.theme-dark`.
- **`src/index.css`:** variabel shadcn dipetakan ke variabel tema JAGAPADI yang sudah ada (`--latar`, `--cta`, `--garis`, `--focus`, …). Akibatnya tema **sawah / white / dark** otomatis ikut. Aturan global `min-height` pada `button` dihapus karena ukuran tombol sekarang diatur komponen `Button`.

### Komponen UI (`src/components/ui/`)
alert, avatar, badge, button, card, checkbox, dialog, dropdown-menu, input, label, popover, radio-group, scroll-area, select, **select-field**, separator, sheet, skeleton, switch, table, tabs, textarea, tooltip.

Komponen `Button` disesuaikan untuk aplikasi lapangan dengan target sentuh yang besar: `default` h-11, `sm` h-9, `lg` h-12, `icon` 44×44, `icon-sm` 36×36.

### File yang dimigrasikan (±45)
- `App.tsx`
- `components/`: AppErrorBoundary, AppShell, BmkgForecastPanel, CascadingRegionSelect, EmptyState, GpsMapPicker, MapView, OptFormModal, Panel, ReportForm, SlsBoundaryLayer, StatusBadge, ThemeToggle, WeatherComparisonPanel, dan 13 komponen `phenomena/*`
- `pages/`: Akun, AuditLogs, ExternalData, Home, Login, Map, Opts, Phenomena, PhenomenaPrint, ReferenceImport, ReportDetail, Reports, Status, StrategicData, Users, Wilayah

Pola migrasinya: `<button>` → `Button`, panel → `Card`, `<table>` → `Table`, chip → `Badge`, pesan → `Alert`, input dan textarea → `Input`/`Textarea`/`Label`. Sidebar mobile kini memakai `Sheet`.

Yang **sengaja dipertahankan**: modal custom, tab Fenomena, grafik Recharts, peta Leaflet, dan struktur halaman cetak (`print-page`, `no-print`).

---

## 3. Dropdown → shadcn Select

### Adapter `SelectField` (`src/components/ui/select-field.tsx`)
Radix Select memiliki API berbeda dengan `<select>` native. Supaya **tidak ada handler yang berubah**, dibuat adapter dengan API yang sama persis:

```tsx
<SelectField id="kec" value={kec} onChange={(e) => setKec(e.target.value)}>
  <option value="">Semua kecamatan</option>
  <option value={7}>Kencong</option>
</SelectField>
```

- Anak `<option>`, `<optgroup>`, dan fragment dibaca lalu dirender sebagai `SelectItem` / `SelectGroup`.
- `onChange` menerima objek mirip `ChangeEvent` dengan `target.value`, `target.name`, dan `target.id`.
- Opsi bernilai `""` didukung lewat sentinel internal `__kosong__`, karena Radix menolak nilai kosong. Nilai angka/`null` dan opsi `disabled` juga didukung.
- Atribut `aria-*`, `data-*`, `id`, `onBlur`, dan `onFocus` diteruskan ke tombol pemicu, sehingga label dan test tetap bekerja.
- Ada pembungkus `relative w-full min-w-0` supaya tata letaknya sama dengan `<select>` lama di baris flex.
- Test: `src/__tests__/select-field.test.tsx`.

### Hasil
- **57 dropdown** di 15 file kini memakai `SelectField`. Perubahannya hanya penggantian nama tag.
- **ThemeToggle** → `DropdownMenu` + `DropdownMenuRadioGroup`.
- **AppShell:**
  - Menu profil dan menu notifikasi → `DropdownMenu`.
  - Handler "klik di luar" untuk kedua menu itu dihapus karena sudah ditangani Radix, yang merender menu di portal. Handler untuk pencarian tetap ada.
- **Autocomplete** (pencarian SLS/OPT) tetap berupa input + listbox supaya fokus ketik tidak hilang. Hanya gaya daftarnya yang diubah ke gaya popover shadcn.

---

## Verifikasi

| Pemeriksaan | Hasil |
|---|---|
| `npm run typecheck` | 0 error |
| `npm run lint` | bersih |
| `npm test` (web) | 25 test lulus (8 file) |
| `npm run build` | sukses; CSS produksi memuat token shadcn |
| Diff logika vs backup (skrip pembanding atribut perilaku & baris logika) | Hanya perubahan yang memang direncanakan: handler klik-luar menu profil/notifikasi dan penyesuaian event Radix |
| Backend / AI / shared | tidak tersentuh |

### Catatan operasional
- Dev server Vite yang sudah berjalan **sebelum** `tailwind.config.js` diubah tidak membuat kelas warna shadcn, sehingga kartu dan panel dropdown tampil transparan. **Restart `npm run dev:web`** setelah menarik perubahan ini.
- Login hanya berfungsi di `127.0.0.1:5173`, karena itulah satu-satunya domain stateful Sanctum.
- Backup lokal sebelum migrasi ada di `.orchestra/backup-web-20261128-100049/` (sebelum shadcn) dan `.orchestra/backup-web-20261128-105820/` (sebelum dropdown). Folder ini tidak di-commit.

### Belum dilakukan
- Verifikasi visual di browser setelah dev server di-restart: warna kartu/panel, dropdown filter, menu tema, dan notifikasi.
