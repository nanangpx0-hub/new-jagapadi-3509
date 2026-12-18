# Analisa & Rekomendasi — Buku Pedoman, Konsep, Definisi, dan Petunjuk Penggunaan JAGAPADI v3

Tanggal: 19 November 2026 · Status: rekomendasi, belum menjadi buku pedoman

Dokumen ini memetakan bahan yang sudah ada, menemukan celah/inkonsistensi, dan mengusulkan struktur serta cara kerja penyusunan **Buku Pedoman JAGAPADI** yang memuat (1) konsep & definisi, (2) kamus variabel & indikator, dan (3) petunjuk penggunaan per peran.

---

## 1. Kondisi saat ini

### 1.1 Bahan yang sudah ada (bisa dipakai ulang)

| Dokumen | Isi yang relevan | Kondisi |
|---|---|---|
| `docs/KONSEP-DAN-DEFINISI-JAGAPADI.md` | Konsep laporan vs kejadian, status, kamus 5 indikator, skenario penerimaan, keputusan terbuka | Draf, baru ±70 baris; belum mencakup variabel per domain |
| `docs/bps/METADATA-SDI.md` + `apps/api/config/sdi.php` | Metadata kegiatan, 13 variabel, 8 indikator format Satu Data Indonesia | Draf, menunggu rekomendasi Romantik BPS |
| `docs/DOKUMENTASI_APLIKASI_V3.md` | Fungsi, siklus laporan, peran, alur penggunaan per peran (bab 8) | Paling lengkap (661 baris), tapi bergaya dokumentasi teknis, bukan panduan pengguna |
| `docs/DOKUMENTASI_SISTEM_V3.md` | RBAC, 6 domain, fitur BPS, PWA | Tumpang tindih dengan dokumen di atas |
| `docs/bps/KEBIJAKAN-KERAHASIAAN.md` | Supresi <3, akses mikrodata | Siap dikutip |
| `docs/bps/KONFIRMASI-METODOLOGI.md` | Daftar hal yang menunggu konfirmasi BPS | Sumber bab "Keterbatasan" |
| `docs/PRD.md`, `docs/BLUEPRINT.md` | Aturan bisnis resmi | Rujukan normatif |
| `docs/offline-field-reports.md` | Alur PWA/offline | Bahan petunjuk petugas |

### 1.2 Sumber kebenaran variabel di kode

| Lapisan | Lokasi | Catatan |
|---|---|---|
| Skema data | `apps/api/app/Models/*` (26 model), 48 migrasi | Nama kolom = nama variabel |
| Nilai sah (enum) | Aturan validasi di `ReportController.php` (store ±293–396, update ±442–520, followup ±671) | Daftar pilihan resmi |
| Label & pilihan UI | `apps/web/src/components/ReportForm.tsx`, `lib/cropPhases.ts`, `lib/optCatalog.ts` | Daftar pilihan **ditulis ulang** di frontend |
| Master referensi | Seeder: Commodity, CropPhase, KsaPhase, Opt, District/Village, Sls | Kode komoditas, fase, OPT, wilayah |
| Metadata SDI | `config/sdi.php` (21 entri) | Sudah terstruktur, siap jadi basis kamus |
| Peran & izin | `RolePermissionSeeder.php` | 5 peran, 18 permission |

---

## 2. Temuan analisa

1. **Bahan tersebar dan tumpang tindih.** Konsep ada di 3–4 dokumen dengan tingkat kematangan berbeda; tidak ada satu buku yang bisa diserahkan ke petugas, verifikator, atau BPS.
2. **Kamus variabel belum lengkap.** METADATA-SDI hanya mencakup 13 variabel tingkat laporan; ±60 variabel detail domain (hama, irigasi, pupuk, panen, cuaca, alsintan, tindak lanjut OPT) belum punya definisi, satuan, nilai sah, dan aturan wajib-isi.
3. **Nilai sah tidak konsisten antara buat dan ubah laporan** (perlu diperbaiki sebelum dibakukan di buku):
   - Saat **membuat** laporan, `fertilizer_type`, `weather_condition`, `equipment_category`, `condition_status` dibatasi daftar `in:`; saat **mengubah** (update) keempatnya hanya `string` bebas → nilai di luar kamus bisa masuk lewat edit.
4. **Daftar pilihan diduplikasi** di backend (validasi), frontend (`ReportForm.tsx`), tipe bersama, dan command uji dummy. Jika buku ditulis manual, akan cepat basi ketika salah satu berubah.
5. **Variabel sisa/usang perlu diputuskan.** Contoh: `dosage_amount`/`dosage_unit` pupuk masih ada di model, tipe, dan halaman detail, padahal sudah ada rencana `PROMPT-HAPUS-TAKARAN-PUPUK.md`. Buku harus menyatakan statusnya (aktif / usang / dihapus).
6. **Campuran bahasa kode nilai.** Sebagian nilai berbahasa Indonesia berhuruf kapital (`Ringan`, `Hujan Lebat`), sebagian kode snake_case (`pipilan_kering`, `ubinan_2_5x2_5`, `luas_panen`). Buku perlu memisahkan **kode** (yang tersimpan) dan **label** (yang ditampilkan).
7. **Indikator turunan belum berumus lengkap.** Produktivitas gabungan, deduplikasi luas (`AreaDeduplicator`), blank spot, anomali KSA, supresi <3 — sebagian sudah didefinisikan, tapi tanggal acuan, status yang dihitung, dan perlakuan nol/kosong masih "keputusan terbuka".
8. **Petunjuk penggunaan belum berorientasi tugas.** Bab 8 DOKUMENTASI_APLIKASI menjelaskan alur per peran, tetapi tanpa langkah bernomor, tangkapan layar, pesan galat umum, dan FAQ.

---

## 3. Rekomendasi struktur buku

Satu buku, tiga bagian, dengan lampiran kamus yang **dihasilkan dari kode**.

**Judul:** *Buku Pedoman JAGAPADI v3 — Konsep, Definisi, dan Petunjuk Penggunaan* (Kabupaten Jember 3509)

### Bagian A — Pendahuluan & Konsep
1. Latar belakang, tujuan, dasar hukum (Perpres 39/2019 SDI; kerja sama Dinas Pertanian–BPS 3509)
2. Ruang lingkup: wilayah (31 kecamatan, 248 desa/kelurahan, 16.543 SLS), 6 domain, periodisitas
3. Konsep dasar: laporan vs kejadian, unit observasi (SLS/segmen KSA), tanggal observasi vs tanggal kejadian vs tanggal verifikasi, data lapangan vs data referensi (KSA, rilis ARAM/ATAP)
4. Siklus hidup laporan & status (Draf → Dikirim → Diverifikasi → Diarsipkan; Ditolak), siapa boleh apa
5. Peran pengguna & hak akses (admin, operator, statistisi, petugas, viewer × 18 permission)
6. Mutu data: flag kewajaran, ketidakcocokan koordinat/segmen, deduplikasi luas, penutupan periode (snapshot)
7. Kerahasiaan: supresi <3, mikrodata, privasi foto/koordinat

### Bagian B — Kamus Variabel & Indikator
8. Variabel identitas & lokasi laporan (`report_number`, `report_type`, `report_date`, `event_date`, wilayah, SLS, koordinat, `commodity`, `ksa_segment_code`, `ksa_phase`, `statistical_impacts`, …)
9. Variabel per domain — satu subbab per domain:
   - 9.1 Hama/OPT (+ tindak lanjut pengendalian)
   - 9.2 Irigasi · 9.3 Pupuk · 9.4 Panen & Ubinan · 9.5 Cuaca/Iklim · 9.6 Alsintan
10. Data referensi: komoditas (kode, grup, subkategori PDRB, KBLI), fase tanaman & fase KSA, katalog OPT (ETL, tingkat bahaya), master wilayah, KSA bulanan, rilis BPS
11. Indikator turunan: rumus, satuan, tanggal acuan, status yang dihitung, level wilayah, perlakuan nol/kosong, contoh hitung
12. Klasifikasi & kode baku (tabel kode ↔ label untuk semua pilihan)

**Format baku per variabel** (dipakai konsisten di seluruh Bagian B):

| Elemen | Contoh: `intensity_level` |
|---|---|
| Nama variabel / label | Tingkat Intensitas Serangan |
| Definisi | Tingkat keparahan serangan OPT pada petak yang diamati |
| Konsep / rujukan | Pedoman pengamatan OPT (konfirmasi Dinas/BPTPH) |
| Tipe & satuan | Kategori |
| Nilai sah (kode → label) | `Ringan`, `Sedang`, `Berat`, `Puso` + kriteria tiap kelas |
| Wajib isi | Wajib saat Kirim (domain Hama); boleh kosong saat Draf |
| Aturan validasi / kewajaran | — |
| Dipakai di indikator | Luas terdampak OPT, peta kluster |
| Kolom teknis | `report_pest_details.intensity_level` |
| Status | Aktif / Usang / Menunggu konfirmasi BPS |

### Bagian C — Petunjuk Penggunaan
13. Memulai: akses (jagapadi.my.id), login & ganti kata sandi pertama, tema, pasang PWA di HP
14. **Petugas lapangan**: buat laporan per domain (langkah bernomor + tangkapan layar), ambil GPS & pilih SLS, unggah foto, simpan draf, kirim, bekerja offline & sinkron, perbaiki laporan ditolak, catat tindak lanjut OPT, usulkan OPT baru
15. **Verifikator / statistisi**: antrean verifikasi, kriteria terima/tolak (catatan ≥5 karakter), membaca flag kewajaran, halaman Fenomena (matriks, peta, KSA, akurasi, PDRB), cetak & ekspor, tutup periode
16. **Operator / admin**: kelola pengguna, wilayah & SLS, katalog OPT & usulan, impor referensi KSA, log audit, status sistem
17. **Viewer**: dashboard, peta, membaca angka tersupresi
18. Pemecahan masalah & FAQ: GPS tidak akurat, foto gagal unggah, sinkron tertunda, pesan validasi umum, angka dashboard berbeda antar-peran

### Lampiran
- L1 Kamus variabel lengkap (tabel, dihasilkan otomatis)
- L2 Daftar kode baku (enum)
- L3 Daftar halaman aplikasi ↔ peran (`/`, `/reports`, `/reports/new`, `/peta`, `/fenomena`, `/fenomena/cetak`, `/opts`, `/wilayah`, `/referensi/import`, `/users`, `/audit-logs`, `/status`, `/akun`)
- L4 Matriks peran × permission
- L5 Hal yang menunggu konfirmasi BPS (dari `KONFIRMASI-METODOLOGI.md`)
- L6 Riwayat revisi buku

---

## 4. Draf awal kamus nilai sah (dari kode, per 19-11-2026)

| Domain | Variabel | Nilai sah |
|---|---|---|
| Umum | `report_type` | pest, irrigation, fertilizer, harvest, weather, equipment |
| Umum | `statistical_impacts` | luas_panen, produktivitas, jadwal_tanam, harga_petani, alih_fungsi_lahan |
| Hama | `intensity_level` | Ringan, Sedang, Berat, Puso |
| Hama (tindak lanjut) | `control_method` | Mekanis, Hayati, Kimiawi |
| Hama (tindak lanjut) | `outcome_status` | Terkendali, Menurun, Tetap, Meluas |
| Irigasi | `channel_type` | Primer, Sekunder, Tersier |
| Irigasi | `physical_condition` | Bagus, Sedang, Tidak Bagus, Rusak |
| Irigasi | `water_discharge_status` | Cukup, Kurang, Kering |
| Irigasi | `repair_status` | Normal, Belum Ditangani, Dalam Perbaikan, Selesai Diperbaiki |
| Pupuk | `fertilizer_type` | Urea, NPK Phonska, ZA, SP-36, Organik, Lainnya |
| Pupuk | `application_method` | Tebar, Kocor, Semprot, Benam |
| Pupuk | `availability_status` | Tersedia, Langka, Terlambat, Harga Tinggi |
| Pupuk | `dosage_unit` *(status perlu diputuskan)* | kg/ha, liter/ha, kuintal/ha, kg |
| Panen | `volume_unit` | ton, kuintal, kg |
| Panen | `yield_type` | GKP, GKG, pipilan_kering, tongkol_basah, segar, lainnya |
| Panen | `price_quality` | GKP, GKG, lainnya |
| Panen | `buyer_type` | tengkulak, penggilingan, Bulog, lainnya |
| Panen | `measurement_method` | ubinan_2_5x2_5, timbang, taksiran_petani |
| Cuaca | `weather_condition` | Cerah, Berawan, Hujan Ringan, Hujan Lebat, Angin Kencang, Banjir, Kekeringan |
| Alsintan | `equipment_category` | Traktor Roda 2, Traktor Roda 4, Pompa Air, Combine Harvester, Transplanter, Sprayer, Lainnya |
| Alsintan | `condition_status` | Baik, Rusak Ringan, Rusak Berat, Hilang/Tidak Aktif |

Variabel numerik per domain (perlu definisi + satuan + batas kewajaran di buku):
- **Hama:** `crop_age_days` (hari), `crop_phase`, `affected_area_ha`, `threatened_area_ha` (ha), `population_intensity` + `etl_unit`, `is_above_etl`, `control_recommendation`, `opt_id`, `crop_type`
- **Irigasi:** `irrigation_area_name`, `service_area_ha` (ha), `action_taken`
- **Panen:** `harvest_area_ha`, `harvest_volume`, `productivity_ton_ha`, `productivity_ku_ha_gkg`, `conversion_factor_used`, `plot_weight_kg`, `plot_size_m2`, `farmer_price_per_kg`, `variety`
- **Cuaca:** `temperature_c`, `humidity_pct`, `rainfall_mm`, `wind_speed_kmh`, `wind_direction`, `impacted_area_ha`
- **Alsintan:** `equipment_name`, `unit_count`, `ownership_group`
- **Tindak lanjut OPT:** `action_date`, `controlled_area_ha`, `chemicals_or_agents_used`

---

## 5. Rekomendasi cara penyusunan

1. **Jadikan kode sebagai sumber kebenaran kamus.** Perluas `config/sdi.php` (atau buat `config/kamus.php`) agar memuat *semua* variabel: label, definisi, satuan, nilai sah (kode→label), wajib-isi, status. Lalu:
   - aturan validasi `ReportController` dan pilihan di `ReportForm.tsx` membaca dari kamus yang sama (lewat endpoint metadata yang sudah ada / `packages/shared`);
   - Lampiran L1–L2 dibuat otomatis oleh perintah artisan (mis. `php artisan kamus:export --format=md`), sehingga buku tidak basi.
2. **Rapikan inkonsistensi dulu**, baru bakukan di buku: samakan aturan `in:` antara store dan update; putuskan nasib `dosage_amount`/`dosage_unit`; pisahkan kode vs label.
3. **Tulis Bagian A & C secara manual** (naratif), Bagian B semi-otomatis (tabel dari kamus + narasi definisi yang ditulis ahli/BPS).
4. **Terbitkan di dua tempat:** halaman **`/pedoman`** di aplikasi (selalu versi terbaru, bisa dicari, tautan kontekstual "?" di samping field formulir mengarah ke definisi variabelnya) dan **PDF bernomor versi** untuk arsip/pelatihan/rekomendasi Romantik.
5. **Libatkan BPS 3509 sebagai penelaah** untuk Bagian B (definisi, konsep, rumus indikator) dan Dinas Pertanian/BPTPH untuk kriteria intensitas OPT, ETL, dan kondisi irigasi.
6. **Tangkapan layar diambil dari data dummy** (`BusinessScenarioSeeder` / `uji:dummy`), bukan data nyata, agar tidak membocorkan identitas petugas atau lokasi petak.

### Urutan kerja yang disarankan

| Tahap | Keluaran | Perkiraan |
|---|---|---|
| 1. Pembersihan kamus di kode | Aturan store/update seragam, keputusan variabel usang, kamus terpusat | 1–2 hari |
| 2. Generator lampiran | Perintah ekspor kamus → Markdown/CSV | 1 hari |
| 3. Bagian A (konsep) | Gabungan & penyuntingan dokumen yang ada | 2 hari |
| 4. Bagian B (definisi) | Draf definisi tiap variabel & rumus indikator | 3–4 hari + telaah BPS |
| 5. Bagian C (petunjuk) | Panduan per peran + tangkapan layar + FAQ | 3 hari |
| 6. Publikasi | Halaman `/pedoman` + PDF v1.0 | 1–2 hari |

---

### Progres

- **Tahap 1 & 2 selesai (19-11-2026).** Kamus nilai sah terpusat di `apps/api/config/kamus.php` (helper `App\Support\Kamus`). Validasi buat/ubah/tindak lanjut di `ReportController` memakai kamus; enam aturan ubah yang tadinya teks bebas kini dibatasi kamus. `php artisan kamus:export` menghasilkan `apps/web/src/lib/kamus.generated.json` (dipakai formulir, peta, dan detail laporan lewat `lib/kamus.ts`) serta lampiran `docs/pedoman/LAMPIRAN-KODE-BAKU.md`. `KamusTest` menjaga hasil ekspor tetap sinkron. Takaran dan cara aplikasi pupuk ditandai **usang** (kolom tetap ada untuk data lama).

## 6. Keputusan yang perlu diambil pemilik produk

1. Format terbit utama: halaman di aplikasi, PDF, atau keduanya?
2. Satu buku gabungan, atau dipecah menjadi *Pedoman Konsep & Definisi* (untuk BPS/statistisi) dan *Petunjuk Penggunaan* (untuk petugas)?
3. Variabel takaran pupuk (`dosage_amount`, `dosage_unit`): tetap, usang, atau dihapus?
4. Keputusan terbuka di `KONSEP-DAN-DEFINISI-JAGAPADI.md` bagian 5 (status untuk rekap resmi, snapshot historis, tanggal acuan KPI, kunci pencocokan KSA) harus diputuskan sebelum Bab 11 difinalkan.
