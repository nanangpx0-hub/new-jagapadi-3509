# FASE P1 — Ringkasan: Selaras Metodologi BPS

**Tanggal:** 2026-11-18
**Status:** SELESAI (6/6 tugas DONE, 0 BLOCKED)

Fase P1 menyelaraskan cara hitung dan validasi lapangan dengan metodologi BPS
(Ubinan GKP/GKG, fase/segmen KSA, validasi silang dua arah, deduplikasi luas,
satu sumber komoditas, dan pemeriksaan kewajaran).

| ID | Judul | Status | Ringkasan perubahan utama |
|---|---|---|---|
| P1-1 | Panen versi Ubinan | DONE | `productivity_ku_ha_gkg`; konversi GKP→GKG 0,83; plot 6,25 m²; validasi padi wajib jenis hasil |
| P1-2 | Kode fase & segmen KSA baku | DONE | Tabel `ksa_phases` (18 baris), regex segmen, `is_segment_mismatch` sebagai peringatan |
| P1-3 | Validasi silang dua arah | DONE | `KsaCrossCheckService` + LBS CSV + `ksa_crosscheck` (deprecated: `ksa_anomalies`) |
| P1-4 | Deduplikasi luas | DONE | `AreaDeduplicator` per SLS/desa per bulan; `raw_sum_ha` & `dedup_ha` |
| P1-5 | Satu sumber kebenaran komoditas | DONE | Tabel `commodities` (10 kode), auto-fill & cek konsistensi, normalisasi data lama |
| P1-6 | Pemeriksaan kewajaran otomatis | DONE | `PlausibilityCheckService` → `reports.quality_flags`; badge ⚠ Mutu; filter `has_quality_flags` |

## Verifikasi akhir fase

| Perintah | Hasil |
|---|---|
| `composer lint` | lulus |
| `composer analyse` | 0 error (46 file) |
| `composer test` | **107 lulus, 0 gagal (510 assertions)** |
| `npm run sync-types` | lulus |
| `npm run typecheck` | 0 error |
| `npm run lint` | 0 error/warning |
| `npm run test` | **3/3 lulus** |
| `npm run build` | lulus |

## Migrasi baru pada fase ini

- `2026_11_18_101212_add_ubinan_fields_to_report_harvest_details_table.php`
- `2026_11_18_102149_create_ksa_phases_table.php`
- `2026_11_18_102150_add_is_segment_mismatch_to_reports_table.php`
- `2026_11_18_103158_add_lbs_fields_to_districts_table.php`
- `2026_11_18_105345_create_commodities_table.php`
- `2026_11_18_105347_normalize_commodities_in_report_harvest_details.php`
- `2026_11_18_110232_add_quality_flags_to_reports_table.php`

## Seeder yang perlu dijalankan

`KsaPhaseSeeder`, `CommoditySeeder` (keduanya juga dipanggil `DatabaseSeeder`).

## Menunggu konfirmasi BPS 3509

- Faktor konversi GKP→GKG (0,83), ukuran plot ubinan (6,25 m²).
- Kode numerik fase KSA & daftar fase jagung.
- Format prefiks segmen & kebijakan warning/reject.
- Ambang validasi silang, ambang deduplikasi, dan sumber LBS.
- Kode KBLI per komoditas (`commodities.bps_kbli` masih kosong).
- Satuan `sls.luas` (faktor konversi ke hektar sementara 100).
- Rentang kewajaran produktivitas & harga/HPP.
