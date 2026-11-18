# PROGRES — Checklist Implementasi Rekomendasi BPS 3509

> Sumber: `docs/ANALISIS-BPS-3509-2026-11-18.md`
> Status: **TODO** (belum dikerjakan) · **DONE** (lulus verifikasi & terdokumentasi) · **BLOCKED** (ada catatan alasan & langkah lanjut)
> Diperbarui: 2026-11-18

| ID | Tugas | Fase | Status | Catatan |
|---|---|---|---|---|
| BPS-000 | Baseline & kerangka dokumentasi | 0 | DONE | Baseline hijau (63 backend, 3 frontend) |
| P0-1 | Impor KSA resmi & penandaan data simulasi | P0 | DONE | CSV saja; XLSX tugas lanjutan; banner merah aktif |
| P0-2 | Sinkronkan filter periode & komoditas KSA vs laporan | P0 | DONE | DTO `PhenomenonFilter`; 422 untuk subround+quarter |
| P0-3 | Default hanya laporan "Diverifikasi" | P0 | DONE | `include_unverified`; alias deprecated |
| P0-4 | Rata-rata tertimbang | P0 | DONE | `averageColumn()` dihapus; kabupaten dari mikro |
| P0-5 | Hak akses ekspor & ringkasan | P0 | DONE | `exports.microdata`; viewer agregat saja |
| P0-6 | Label estimasi indikatif KSA kecamatan | P0 | DONE | `ksa_level_note` + catatan kaki & metadata CSV |
| P1-1 | Panen versi Ubinan (GKP/GKG, ku/ha) | P1 | DONE | `productivity_ku_ha_gkg`; faktor 0,83 default sementara |
| P1-2 | Kode fase & segmen KSA baku | P1 | DONE | Tabel `ksa_phases`; `is_segment_mismatch` (warning) |
| P1-3 | Validasi silang dua arah & berbasis besaran | P1 | DONE | `KsaCrossCheckService`; LBS CSV; `ksa_crosscheck` |
| P1-4 | Deduplikasi luas | P1 | DONE | `AreaDeduplicator`; `raw_sum_ha`/`dedup_ha` |
| P1-5 | Satu sumber kebenaran komoditas | P1 | DONE | Tabel `commodities`; auto-fill & cek konsistensi |
| P1-6 | Pemeriksaan kewajaran otomatis | P1 | DONE | `quality_flags` + badge ⚠ Mutu + filter |
| P2-1 | Template fenomena pendukung PDRB Lapangan Usaha A | P2 | DONE | Endpoint + tab UI "Fenomena PDRB" |
| P2-2 | Narasi komparatif | P2 | DONE | `PhenomenonNarrativeService`; rule-based; q-to-q & y-on-y |
| P2-3 | Ekspor XLSX multi-sheet | P2 | DONE | 6 sheet; CSV `with_metadata=0`; mitra anonim |
| P2-4 | Dukungan Harga Produsen Gabah & NTP | P2 | DONE | `price_quality`, `buyer_type`, panel HPP (NTP penuh menyusul) |
| P2-5 | Panel evaluasi akurasi | P2 | DONE | `bps_releases` + `/analytics/accuracy` + tab grafik |
| P3-1 | Metadata Satu Data Indonesia | P3 | DONE | `config/sdi.php`, endpoint metadata, draft SDI |
| P3-2 | Kerahasiaan data (UU 16/1997, UU 27/2022) | P3 | DONE | `PrivacyService`; koordinat 3 desimal; ambang n≥3 |
| P3-3 | Versi master wilayah & SLS | P3 | DONE | `sls.period`, snapshot, crosswalk, `bps:import-sls` |
| P3-4 | Manajemen mitra | P3 | DONE | `users.mitra_code`, `/analytics/mitra-workload` |
| P3-5 | Integrasi WebAPI BPS (bukan scraping) | P3 | DONE | `BpsWebApiClient` + job + scheduler |

## Ringkasan Fase

| Fase | Total | DONE | BLOCKED | TODO |
|---|---|---|---|---|
| P0 | 6 | 6 | 0 | 0 |
| P1 | 6 | 6 | 0 | 0 |
| P2 | 5 | 5 | 0 | 0 |
| P3 | 5 | 5 | 0 | 0 |

## Perbaikan Pasca-Review (`REVIEW-IMPLEMENTASI-2026-11-18.md`)

| ID | Perbaikan | Status | Commit |
|---|---|---|---|
| FIX-1 | Tuntaskan endpoint `sls-geo` & working tree | DONE | `f3f0c3b` |
| FIX-2 | Filter `commodity` — laporan non-panen tidak hilang | DONE | `ccc110d` |
| FIX-3 | Integrasi Ubinan ke agregat & cek kewajaran GKG | DONE | `d5b00fc` |
| FIX-4 | Supresi privasi `<N` & narasi tersupresi | DONE | `daec20d` |
| FIX-5 | `AreaDeduplicator` di cross-check + ringkas LBS | DONE | `ffe6e0c` |
| FIX-6 | Prefiks segmen KSA 7 digit | DONE | `77664c0` |
| FIX-7 | Narasi komparatif di matriks/CSV/XLSX | DONE | `40371cd` |
| FIX-8 | Dedup & filter petugas di PDRB | DONE | `63873b2` |
| FIX-9 | Eliminasi query N+1 | DONE | `f7ecd73` |

**Ringkasan:** 9/9 perbaikan DONE, 0 BLOCKED. Verifikasi akhir: backend 146 test / 721 assertion, frontend 3/3 test.
