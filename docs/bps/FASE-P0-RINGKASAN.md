# FASE P0 — Ringkasan: Koreksi Angka

**Tanggal:** 2026-11-18
**Status:** SELESAI (6/6 tugas DONE, 0 BLOCKED)

Fase P0 menghilangkan risiko penggunaan angka KSA simulasi sebagai bahan resmi dan
membenarkan empat bug metodologis utama yang ditemukan dalam analisis BPS.

| ID | Judul | Status | Ringkasan perubahan utama |
|---|---|---|---|
| P0-1 | Impor KSA resmi & penandaan data simulasi | DONE | Metadata `source`/`release_status`/`versi` pada `ksa_monthly`; endpoint impor CSV & daftar; banner merah "DATA KSA SIMULASI" |
| P0-2 | Sinkronkan filter periode & komoditas | DONE | `PhenomenonFilter` sebagai satu sumber kebenaran; default tahun berjalan + padi; 422 untuk subround+quarter |
| P0-3 | Default hanya laporan Diverifikasi | DONE | `include_unverified`; alias deprecated; `data_status` + badge UI |
| P0-4 | Rata-rata tertimbang | DONE | Produktivitas tertimbang luas, harga tertimbang volume; angka kabupaten dari data mikro; `averageColumn()` dihapus |
| P0-5 | Hak akses ekspor & ringkasan | DONE | Middleware permission; `exports.microdata`; viewer hanya ekspor agregat |
| P0-6 | Label estimasi indikatif KSA | DONE | `ksa_level_note` di summary, catatan kaki UI, baris metadata CSV |

## Verifikasi akhir fase

| Perintah | Hasil |
|---|---|
| `composer lint` | lulus |
| `composer analyse` | 0 error (41 file) |
| `composer test` | **79 lulus, 0 gagal (420 assertions)** |
| `npm run sync-types` | lulus |
| `npm run typecheck` | 0 error |
| `npm run lint` | 0 error/warning |
| `npm run test` | **3/3 lulus** |
| `npm run build` | lulus |

## Migrasi baru pada fase ini

- `2026_11_18_094437_add_import_metadata_to_ksa_monthly_table.php`

## Endpoint baru/berubah pada fase ini

- `POST /api/v1/reference/ksa/import` (baru)
- `GET /api/v1/reference/ksa` (baru)
- `GET /api/phenomena/summary` (field baru: `ksa_meta`, `data_status`, `ksa_level_note`; filter & status default berubah)
- `GET /api/phenomena/export` (middleware + ekspor agregat untuk viewer + metadata CSV)
- `GET /api/phenomena/export-microdata` (baru)

## Menunggu konfirmasi BPS 3509

- Format ID segmen & daftar kode fase (P1-2), faktor konversi GKP→GKG (P1-1),
  ambang validasi silang, batas kewajaran, HPP, dan teks label indikatif.
- Dukungan XLSX untuk impor KSA (belum ada library di `composer.json`).
