# Kebijakan Kerahasiaan Data — JAGAPADI v3 / BPS 3509

**Tanggal:** 2026-11-18
**Dasar hukum:** UU No. 16/1997 tentang Statistik; UU No. 27/2022 tentang
Pelindungan Data Pribadi; Perpres 39/2019 tentang Satu Data Indonesia.

## 1. Inventarisasi kolom data pribadi / lokasi presisi

| Kolom | Tabel | Risiko | Perlakuan untuk `viewer` & kanal publik |
|---|---|---|---|
| `user.name`, `user.email` | `users` (relasi `reports.user_id`) | Identitas petugas/mitra | Disembunyikan; diganti kode mitra/hash di ekspor |
| `verified_by`, `verifiedByUser` | `reports` | Identitas verifikator | Disembunyikan |
| `location_name`, `address_detail` | `reports` | Lokasi/patokan lahan persil | Disembunyikan |
| `notes`, `verification_notes` | `reports` | Dapat memuat nama petani/pemilik | Disembunyikan |
| `submitted_ip`, `client_uuid` | `reports` | Metadata perangkat/pengirim | Disembunyikan |
| `latitude`, `longitude` | `reports`, `sls`, `villages` | Koordinat presisi persil | Dibulatkan ke `bps.privacy.coord_decimals` (default 3) |
| `photos` (`file_path`, wajah) | `report_photos` | Foto wajah/lahan | Disembunyikan |
| `followups.user` | `report_pest_followups` | Identitas petugas Gerdal | Disembunyikan |

Implementasi: `App\Services\PrivacyService::sanitizeReport()` dan
`applyAggregationThreshold()`.

## 2. Aturan diseminasi

1. **Identitas:** untuk `viewer`, endpoint `GET /api/reports` dan
   `GET /api/reports/{id}` tidak mengembalikan field identitas pada tabel di atas.
2. **Koordinat:** dibulatkan menjadi 3 desimal (≈110 m) sebelum dikirim ke
   `viewer`/publik. Data presisi tetap tersimpan di database untuk keperluan
   verifikasi internal.
3. **Ambang agregasi minimum:** `bps.privacy.min_cell_count` = 3. Sel dengan
   `total_reports < 3` pada matriks kecamatan disajikan sebagai `≤n` untuk
   hitungan dan `null` untuk luas/nilai, ditandai `suppressed: true`.
4. **Ekspor:** XLSX/CSV untuk viewer hanya berisi data agregat; sheet Data Mikro
   berisi placeholder. Ekspor mikro dibatasi permission `exports.microdata`.
5. **Kanal publik:** belum ada endpoint publik di baseline JAGAPADI v3. Saat
   dibangun, wajib memakai service yang sama dan hanya data `Diverifikasi`.

## 3. Catatan implementasi

- Kelola akses melalui `spatie/laravel-permission` (lihat `docs/PRD.md` matriks RBAC).
- Jangan commit `.env`, kredensial, atau data pribadi ke repositori.
- Audit Log (`activity_log`) mencatat siapa mengakses/mengubah data, tetapi tidak
  boleh memuat nilai data pribadi dalam `properties`.

## 4. Penyetujuan

Kebijakan ini adalah **draft internal**; perlu ditelaah BPS 3509 selaku Pembina
Data dan disesuaikan dengan pedoman diseminasi statistik sektoral.
