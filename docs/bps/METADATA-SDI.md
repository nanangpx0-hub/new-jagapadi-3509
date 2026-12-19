# Metadata Satu Data Indonesia (Draft) — JAGAPADI v3 / BPS 3509

**Tanggal:** 2026-11-18
**Status:** DRAFT — menunggu penelaahan BPS Kabupaten Jember (3509) sebagai **Pembina Data**.

Dokumen ini adalah draf metadata **kegiatan**, **variabel**, dan **indikator**
sesuai format Satu Data Indonesia (Perpres 39/2019). Sumber kebenaran mesin
adalah `apps/api/config/sdi.php`, yang disajikan read-only melalui
`GET /api/v1/reference/metadata`.

> [!IMPORTANT]
> Karena pengumpulan data dilakukan sebagai **statistik
> sektoral**, kegiatan ini perlu **rekomendasi kegiatan statistik melalui
> aplikasi Romantik BPS**. BPS 3509 berperan sebagai **Pembina Data** dan
> pendamping penyusunan metadata/kode klasifikasi.

---

## 1. Metadata Kegiatan

| Elemen | Isi |
|---|---|
| Nama kegiatan | Pengumpulan Fenomena Lapangan Pertanian Kabupaten Jember |
| Instansi penyelenggara | Pemerintah Kabupaten Jember |
| Pembina data | Badan Pusat Statistik Kabupaten Jember (3509) |
| Tujuan | Mendukung konfirmasi fenomena lapangan untuk KSA, Ubinan, dan PDRB Lapangan Usaha A |
| Cakupan wilayah | Kabupaten Jember (3509) — 31 kecamatan, 248 desa/kelurahan, 16.775 sub-SLS (16.541 SLS induk, master Wilkerstat v3 periode 2026-S1) |
| Periodisitas | Harian (laporan), bulanan (KSA), triwulan (PDRB) |
| Unit observasi | SLS / segmen KSA |
| Status rekomendasi | **Perlu rekomendasi Romantik BPS** (belum diperoleh) |

---

## 2. Metadata Variabel

Tabel lengkap ada di `config/sdi.php` (`sdi.variabel`). Ringkasan:

| Kode | Nama | Definisi (singkat) | Konsep | Satuan | Periodisitas | Level | Sumber |
|---|---|---|---|---|---|---|---|
| `report_number` | Nomor Laporan | Identitas unik laporan saat `Submitted` | Identifikasi transaksi | varchar | per kejadian | desa/SLS | JAGAPADI v3 |
| `report_date` | Tanggal Observasi | Tanggal kejadian di lapangan (Asia/Jakarta) | Waktu kejadian | tanggal | harian | desa/SLS | Petugas / EXIF |
| `report_type` | Domain Laporan | pest/irrigation/fertilizer/harvest/weather/equipment | Klasifikasi fenomena | kategori | per kejadian | desa/SLS | Form laporan |
| `district_code` | Kode Kecamatan | Kode wilayah BPS kecamatan | Wilayah administrasi | kode BPS | tetap | kecamatan | Master wilayah 3509 |
| `sls_id` | ID SLS | Unit observasi/segmen BPS | Kerangka sampel | ID SLS | pemutakhiran berkala | SLS | Master SLS / PostGIS |
| `commodity` | Komoditas | Komoditas terkait fenomena | Klasifikasi komoditas | kode | tetap | kecamatan | Tabel `commodities` |
| `ksa_segment_code` | Kode Segmen KSA | Identitas segmen amatan KSA | Kerangka sampel KSA | kode | berkala | segmen | Pedoman KSA (*konfirmasi*) |
| `ksa_phase` | Fase Amatan KSA | Fase tanaman/segmen saat amatan | Fase KSA | kode/label | bulanan | segmen | Tabel `ksa_phases` |
| `statistical_impacts` | Dampak Statistik | Indikator yang berpotensi terdampak | Dampak indikator | kategori | per kejadian | kecamatan | Form laporan |
| `status` | Status Laporan | Draf/Submitted/Diverifikasi/Ditolak/Diarsipkan | Siklus data | kategori | per kejadian | laporan | Mesin status |
| `yield_type` | Jenis Hasil Panen | GKP/GKG/pipilan kering/… | Metodologi Ubinan | kategori | per panen | laporan | Form panen |
| `farmer_price_per_kg` | Harga Petani | Harga jual per kg di tingkat petani | Harga produsen | Rp/kg | per panen | kecamatan | Form panen |
| `quality_flags` | Flag Kewajaran | Penanda outlier produktivitas/harga/luas | Mutu data | kode | saat submit | laporan | `PlausibilityCheckService` |

---

## 3. Metadata Indikator

Tabel lengkap ada di `config/sdi.php` (`sdi.indikator`). Ringkasan:

| Kode | Nama | Definisi (singkat) | Satuan | Periodisitas | Level | Sumber |
|---|---|---|---|---|---|---|
| `affected_pest_ha` | Luas Terdampak OPT | Luas serangan OPT terverifikasi (dedup) | Ha | bulanan | kecamatan | Laporan pest |
| `impacted_weather_ha` | Luas Terdampak Cuaca | Luas terdampak cuaca ekstrem (dedup) | Ha | bulanan | kecamatan | Laporan weather |
| `harvest_area_ha` | Luas Panen | Luas panen laporan/KSA | Ha | bulanan | kecamatan/kabupaten | Harvest & KSA |
| `avg_productivity_ku_ha_gkg` | Produktivitas Padi | Produktivitas tertimbang luas, ku/ha GKG | ku/ha GKG | bulanan | kecamatan/kabupaten | Detail panen |
| `avg_farmer_price_rp` | Harga Petani Rata-rata | Harga tertimbang volume | Rp/kg | bulanan | kecamatan/kabupaten | Detail panen |
| `dedup_ha` | Luas Setelah Deduplikasi | Max per SLS/desa per bulan | Ha | bulanan | kecamatan | `AreaDeduplicator` |
| `ksa_crosscheck` | Anomali KSA | Under/over-reporting & deviasi panen | kejadian | bulanan | kecamatan | `KsaCrossCheckService` |
| `accuracy_selisih_persen` | Selisih Akurasi | Selisih internal vs rilis ARAM/ATAP | % | triwulan | kabupaten | `AnalyticsController` |

---

## 4. Keterbatasan & Penandaan

- Angka KSA dari seeder adalah **simulasi** dan diberi banner peringatan; bukan angka BPS.
- Angka KSA tingkat kecamatan bersifat **indikatif**, bukan angka resmi yang dipublikasikan.
- Format ID segmen, kode fase, faktor konversi, dan batas kewajaran masih menunggu konfirmasi BPS 3509 — lihat `KONFIRMASI-METODOLOGI.md`.
- Metadata ini **draft**; belum melalui rekomendasi Romantik BPS.
