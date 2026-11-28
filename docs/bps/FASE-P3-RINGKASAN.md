# FASE P3 — Ringkasan: Tata Kelola & Kepatuhan

**Tanggal:** 2026-11-18
**Status:** SELESAI (5/5 tugas DONE, 0 BLOCKED)

Fase P3 menambahkan tata kelola statistik: metadata SDI, kerahasiaan data,
versi master SLS, manajemen mitra, dan integrasi WebAPI BPS.

| ID | Judul | Status | Ringkasan perubahan utama |
|---|---|---|---|
| P3-1 | Metadata SDI | DONE | `config/sdi.php`, endpoint metadata, draft `METADATA-SDI.md`, catatan Romantik BPS |
| P3-2 | Kerahasiaan data | DONE | `PrivacyService`, koordinat 3 desimal, ambang n≥3, kebijakan tertulis |
| P3-3 | Versi master wilayah & SLS | DONE | `sls.period`, snapshot laporan, `sls_crosswalk`, `bps:import-sls` |
| P3-4 | Manajemen mitra | DONE | `users.mitra_code`, `/analytics/mitra-workload` tanpa PII |
| P3-5 | Integrasi WebAPI BPS | DONE | `BpsWebApiClient`, `FetchBpsReleases`, scheduler, istilah "scraper" diganti |

## Verifikasi akhir fase

| Perintah | Hasil |
|---|---|
| `composer lint` | lulus |
| `composer analyse` | 0 error (57 file) |
| `composer test` | **134 lulus, 0 gagal (647 assertions)** |
| `npm run sync-types` | lulus |
| `npm run typecheck` | 0 error |
| `npm run lint` | 0 error/warning |
| `npm run test` | **3/3 lulus** |
| `npm run build` | lulus |

## Migrasi baru pada fase ini

- `2026_11_18_120844_add_period_to_sls_and_snapshots_to_reports.php`
- `2026_11_18_120845_create_sls_crosswalk_table.php`
- `2026_11_18_121942_add_mitra_code_to_users_table.php`

## Perintah & seeder baru

- `php artisan bps:import-sls {path} {--period=}`
- `UserSeeder` mengisi `mitra_code` untuk petugas.
- Job `FetchBpsReleases` dijadwalkan bulanan; kunci dari `BPS_WEBAPI_KEY`.

## Menunggu konfirmasi BPS 3509

- Rekomendasi kegiatan statistik via **Romantik BPS** (belum diperoleh).
- Presisi koordinat & ambang agregasi minimum.
- Format `periode` SLS & crosswalk pemekaran/penggabungan.
- Kontrak endpoint WebAPI BPS (path `/statistic` sementara).
