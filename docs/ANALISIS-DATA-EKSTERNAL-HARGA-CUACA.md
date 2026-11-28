# Analisa & Rekomendasi — Data Eksternal Harga (SISKAPERBAPO) dan Cuaca Historis 2018–Sekarang

Tanggal: 19 November 2026 · Status: rekomendasi, belum diimplementasikan

## 1. Ringkasan

| Kebutuhan | Sumber terbaik | Ketersediaan 2018–sekarang | Cara ambil |
|---|---|---|---|
| Harga konsumen bahan pokok Jember | **SISKAPERBAPO** (Disperindag Jatim) | **Ada** — diuji: 15-01-2018 dan 19-11-2026 | Tidak ada API/ekspor; tabel HTML per tanggal (POST) → perlu *scraping* sopan |
| Harga produsen | SISKAPERBAPO | Ada, tetapi di Jember **hanya 1 titik** (cabai rawit, Pasar Tanjung); **tidak ada gabah** | Sama |
| Curah hujan historis | **CHIRPS** (satelit + pos hujan, grid ±5 km), validasi dengan **BMKG DataOnline** | Ada sejak 1981 | Unduh berkas grid, lalu rata-rata per poligon kecamatan (PostGIS/QGIS) |
| Suhu, kelembapan, angin historis | **Open-Meteo Historical** (reanalisis ERA5) atau **NASA POWER** | Ada sejak 1940 / 1981 | API JSON; sekitar 31 permintaan untuk seluruh kecamatan dan periode |
| Prakiraan ke depan | BMKG (sudah terpasang) | Hanya 3 hari ke depan; **tidak ada riwayat** | Sudah berjalan 2× sehari |

**Catatan penting:** API prakiraan BMKG yang sudah terpasang tidak menyimpan data masa lalu. Riwayat cuaca sejak 2018 harus diambil dari sumber lain. Data BMKG yang ditarik mulai hari ini akan menjadi arsip prakiraan ke depan.

---

## 2. SISKAPERBAPO — temuan uji

- **Alamat:** `https://siskaperbapo.jatimprov.go.id`. Menu Harga Konsumen (per area / per komoditas), Harga Produsen, Grafik, dan Tren. Cakupan 121 pasar di 38 kab/kota.
- **Mekanisme data:**
  - Harga konsumen: `POST /harga/tabel.nodesign` dengan `tanggal=YYYY-MM-DD`, `kabkota=jemberkab`, `pasar=` (kosong = rata-rata kabupaten). Hasilnya potongan HTML tabel.
  - Harga produsen: `POST /produsen/tabel.nodesign` dengan `tanggal=…` (seluruh Jatim).
  - Grafik: `GET /harga/grafik/?tanggal=&kabkota=&pasar=&bhnpokok=` menyimpan deret 30 hari sebagai JSON di dalam halaman. Bisa menjadi jalur cadangan per kelompok komoditas.
  - Tidak ada API resmi, tombol ekspor, atau `robots.txt` (404).
- **Hasil uji Jember:**

| Tanggal | Pasar terpantau | Contoh harga |
|---|---|---|
| 15-01-2018 | Tegal Besar, Kreongan, Tanjung | Beras medium Rp10.000/kg; gula Rp11.000; daging ayam ras Rp32.333 |
| 19-11-2026 | Tanjung, Mangli, Wirolegi, Kreongan, Tegal Besar | Beras medium Rp12.060/kg; beras premium Rp14.880; gula Rp18.000 |

- **Komoditas relevan untuk pertanian** (dari sekitar 70 item):
  - beras premium/medium, jagung pipilan kering, kedelai lokal/impor;
  - cabai merah keriting/besar/rawit, bawang merah/putih;
  - kacang hijau, kacang tanah, ketela pohon, kubis, kentang, tomat, wortel, buncis;
  - **pupuk non-subsidi** (Urea, NPK, ZA, SP-36, KCl).

  Item non-pertanian (semen, besi, paku, elpiji) dapat diabaikan.

**Keterbatasan:**

- Data berupa HTML, sehingga pengambilannya adalah *scraping*. Jaga beban server (jeda 2–3 detik, satu permintaan dalam satu waktu, jalankan malam hari, User-Agent jelas) dan simpan HTML mentah agar tidak perlu menarik ulang.
- Nilai `0` atau `-` berarti tidak ada data, bukan harga nol.
- **Susunan pasar berubah** (3 pasar pada 2018, 5 pasar pada 2026). Rata-rata kabupaten jadi tidak sepenuhnya sebanding antartahun, jadi catat daftar pasar per tanggal.
- **Harga gabah/GKP petani tidak tersedia** di SISKAPERBAPO. Pembanding harga petani yang lebih tepat:
  - isian `farmer_price_per_kg` dari laporan panen JAGAPADI sendiri;
  - Survei Harga Produsen Gabah BPS;
  - Panel Harga Badan Pangan Nasional (cakupan dan riwayatnya perlu dicek).
- **Disarankan:** kirim surat permohonan data atau akses API ke **Disperindag Jatim** untuk riwayat 2018–2025. Scraping dipakai sebagai jalan sementara dan untuk pembaruan harian.

---

## 3. Cuaca historis — pilihan sumber

| Sumber | Variabel | Resolusi | Lisensi | Catatan |
|---|---|---|---|---|
| **BMKG DataOnline** (`dataonline.bmkg.go.id`) | Curah hujan, suhu, kelembapan, penyinaran, angin (harian) | Per stasiun/pos | Data resmi BMKG; perlu registrasi | Paling resmi, tetapi unduh manual per stasiun dan periode. Ketersediaan stasiun di/dekat Jember perlu dicek |
| **CHIRPS v2/v3** (UCSB/USGS) | Curah hujan harian | 0,05° (±5,5 km) | Domain publik | Paling cocok untuk curah hujan per kecamatan; perlu pengolahan grid (QGIS sudah tersedia di PC ini, PostGIS di server) |
| **Open-Meteo Historical** (ERA5/ERA5-Land) | Hujan, suhu maks/min, kelembapan, angin, evapotranspirasi | ±9–25 km | CC BY 4.0; gratis **non-komersial**, ≤10.000 panggilan/hari | Diuji: titik Jember 1–5 Jan 2018 → hujan 2,8–33,8 mm, suhu 23–30 °C. Curah hujan reanalisis kurang tajam untuk hujan lokal |
| **NASA POWER** | Hujan, suhu, kelembapan, radiasi | 0,5° (±55 km) | Bebas dipakai | Diuji: HTTP 200. Terlalu kasar untuk beda antarkecamatan; cocok sebagai cadangan tingkat kabupaten |

**Rekomendasi:**

- CHIRPS untuk curah hujan per kecamatan.
- Open-Meteo (ERA5) untuk suhu, kelembapan, dan angin harian per titik pusat kecamatan.
- BMKG DataOnline sebagai pembanding resmi di stasiun terdekat.

Seluruh angka hasil olahan diberi label "estimasi satelit/reanalisis", bukan pengamatan BMKG.

---

## 4. Rancangan teknis

### 4.1 Tabel

| Tabel | Isi |
|---|---|
| `ext_price_observations` | `source` (siskaperbapo), `level` (konsumen/produsen), `date`, `kabkota`, `market` (null = rata-rata kab), `commodity_raw`, `commodity_code` (dipetakan), `unit`, `price`, `fetched_at`; unik (`source`, `level`, `date`, `kabkota`, `market`, `commodity_raw`) |
| `ext_price_commodity_map` | Pemetaan nama SISKAPERBAPO ke kode komoditas JAGAPADI (padi/beras, jagung, kedelai, cabai, bawang, pupuk …) |
| `ext_price_markets_daily` | Daftar pasar yang tercakup per tanggal (untuk membaca patahan deret) |
| `climate_daily` | `district_id`, `date`, `source` (chirps/era5/bmkg_station), `rain_mm`, `t_max_c`, `t_min_c`, `rh_mean_pct`, `wind_max_kmh`; unik (`district_id`, `date`, `source`) |
| `ext_fetch_runs` | Riwayat penarikan (sumber, rentang, jumlah ok/gagal), pola yang sama dengan `bmkg_fetch_runs` |

### 4.2 Perintah dan jadwal

| Perintah | Fungsi | Jadwal |
|---|---|---|
| `ext:siskaperbapo-backfill --from=2018-01-01 --to=… [--level=konsumen\|produsen] [--market]` | Isi ulang riwayat, dapat dilanjutkan bila terhenti (melewati tanggal yang sudah ada) | Sekali; ±3.250 tanggal × 1 permintaan, jeda 2 detik ≈ 2 jam (konsumen) + 2 jam (produsen) |
| `ext:siskaperbapo-daily` | Tarik hari ini dan kemarin | Setiap hari 19.00 WIB |
| `ext:climate-era5 --from=2018-01-01` | 31 titik pusat kecamatan; satu permintaan per kecamatan untuk seluruh rentang | Sekali, lalu mingguan (ERA5 tertunda ±5 hari) |
| `ext:climate-chirps --year=…` | Unduh grid harian, rata-rata per poligon kecamatan | Sekali per tahun 2018–2025, lalu bulanan (CHIRPS final tertunda ±3 minggu) |
| `ext:bmkg-station-import <csv>` | Impor CSV hasil unduhan DataOnline BMKG | Manual lewat halaman Data Referensi |

### 4.3 Pemanfaatan analisis

- Halaman **Rekap Fenomena**:
  - harga beras, jagung, kedelai, cabai, dan bawang bulanan terhadap luas panen/puso dan laporan OPT;
  - curah hujan bulanan per kecamatan terhadap luas terdampak cuaca dan banjir;
  - anomali curah hujan terhadap rata-rata 2018–2025.
- **PDRB:** tren harga sebagai bukti pendukung narasi fenomena.
- **Mutu data:**
  - harga petani dari laporan panen dibandingkan dengan harga konsumen beras/jagung;
  - laporan "Kekeringan/Banjir" dibandingkan dengan curah hujan historis.
- **Ekspor XLSX/CSV** deret harian/bulanan untuk statistisi.

Semua tampilan wajib memuat atribusi sumber (SISKAPERBAPO Disperindag Jatim, CHIRPS, Open-Meteo/ERA5, BMKG).

---

## 5. Risiko dan mitigasi

| Risiko | Mitigasi |
|---|---|
| Struktur HTML SISKAPERBAPO berubah | Simpan HTML mentah; pengurai diuji dengan contoh tetap; peringatan bila jumlah baris turun drastis |
| Beban server pemerintah/pemblokiran | Jeda ≥2 detik, satu koneksi, malam hari, User-Agent jelas; minta akses resmi ke Disperindag |
| Patahan deret karena pasar berubah | Simpan daftar pasar per tanggal; opsi deret per pasar (Tanjung/Kreongan/Tegal Besar ada sejak 2018) |
| Reanalisis/satelit ≠ pengamatan | Label "estimasi"; validasi silang dengan stasiun BMKG; jangan digabung dengan angka resmi |
| Lisensi Open-Meteo (non-komersial) | Layanan publik instansi pemerintah tanpa iklan umumnya termasuk non-komersial; konfirmasi ke Open-Meteo, atau pakai NASA POWER/CHIRPS yang bebas |

---

## 6. Tahapan dan perkiraan

| Tahap | Keluaran | Perkiraan |
|---|---|---|
| A. Harga SISKAPERBAPO | Tabel, pengurai + test, backfill 2018–sekarang (konsumen Jember), tarik harian, pemetaan komoditas | 2–3 hari (+±4 jam backfill) |
| B. Cuaca ERA5 | Tabel `climate_daily`, tarik 31 kecamatan 2018–sekarang, jadwal mingguan | 1 hari |
| C. Curah hujan CHIRPS | Unduh grid, rata-rata per poligon kecamatan (PostGIS), jadwal bulanan | 2–3 hari |
| D. Analitik | Grafik harga & curah hujan di Rekap Fenomena, anomali, ekspor | 2–3 hari |
| E. Stasiun BMKG (opsional) | Impor CSV DataOnline lewat Data Referensi | 1 hari |

### Progres

**Tahap A, harga SISKAPERBAPO (19-11-2026):**

- **Lingkup:** harga konsumen, rata-rata Kabupaten Jember, semua item (59 item ber-ID stabil `data-commodity-id`). 26 item dipetakan ke kode analisis di `config/siskaperbapo.php`.
- **Kode:**
  - `SiskaperbapoClient` (jeda 2 detik, coba ulang) dan `SiskaperbapoParser` (DOM).
  - Perintah `php artisan ext:siskaperbapo [--from --to --force --kabkota --max-failures]`. Bisa dilanjutkan bila terhenti; dua hari terakhir selalu ditarik ulang.
  - HTML mentah disimpan (gzip) di `storage/app/private/ext/siskaperbapo/`.
- **Tabel:** `ext_price_snapshots` (status dan daftar pasar per tanggal), `ext_price_observations` (harga), `ext_fetch_runs` (riwayat penarikan).
- **Jadwal:** setiap hari 19.00 WIB.
- **Endpoint:** `GET /api/v1/reference/prices/items` dan `GET /api/v1/reference/prices/series?kode=…|item_id=…&interval=bulanan|harian&from&to` (izin `reference-data.view`, dengan atribusi).
- **Test:** `SiskaperbapoTest` (7 test, fixture HTML 2018 dan 2026).
- **Backfill:** 01-01-2018 s.d. hari ini sedang berjalan (±3 jam, ±3,2 detik per tanggal).

**Tahap B, cuaca historis ERA5 (19-11-2026):**

- **Sumber:** Open-Meteo Historical Weather API, titik pusat 31 kecamatan. Variabel: hujan, suhu maks/min/rata, kelembapan, angin maks, ET0.
  - Satu permintaan per kecamatan untuk 2018 sampai kemarin. Jeda 20 detik karena rentang panjang dihitung sekitar 160 "panggilan" oleh Open-Meteo (batas 600/menit, 5.000/jam).
- **Tabel:** `climate_daily` (unik kecamatan + tanggal + sumber; siap untuk sumber `chirps`/`bmkg_station`).
- **Perintah:** `php artisan ext:climate-era5 [--from --to --district]`. Tanpa `--from`, penarikan lanjut dari data terakhir dikurangi 14 hari (jendela revisi). Jadwal mingguan Senin 03.00 WIB.
- **Endpoint:** `GET /api/v1/reference/climate/series?district_id=&interval=bulanan|harian&from&to`. Isi per bulan:
  - total hujan dan **normal bulanan**: rata-rata bulan kalender yang sama, bulan lengkap saja;
  - **anomali %**;
  - hari hujan (≥1 mm) dan hujan harian maksimum;
  - suhu, kelembapan, ET0.

  Tanpa `district_id`, hasilnya rata-rata 31 kecamatan (kabupaten).
- **Data:** 3.244 hari × 30 kecamatan (2018-01-01 s.d. 2026-11-18), tanpa nilai hujan kosong. 23 titik grid berbeda. Contoh rata-rata kabupaten Mei 2025: 324 mm, anomali +135% terhadap normal Mei.
- **Test:** `ClimateEra5Test` (3 test).

## 7. Keputusan yang perlu diambil

1. Lingkup harga: rata-rata kabupaten saja, atau juga **per pasar** (±5× lebih banyak permintaan)? Apakah harga produsen se-Jatim ikut diambil?
2. Bersedia mengirim surat permohonan data ke Disperindag Jatim, atau langsung backfill dengan scraping?
3. Untuk cuaca historis: setuju CHIRPS + ERA5 (estimasi), lalu BMKG DataOnline menyusul sebagai validasi?
4. Daftar komoditas prioritas yang ditampilkan di analisis (usulan: beras medium/premium, jagung pipilan, kedelai lokal, cabai rawit/merah, bawang merah, pupuk Urea/NPK non-subsidi).

## Sumber

- [SISKAPERBAPO — Disperindag Jatim](https://siskaperbapo.jatimprov.go.id/)
- [Open-Meteo — Terms](https://open-meteo.com/en/terms)
- [BMKG — Perka 4/2016 Pengamatan & Pengelolaan Data Iklim](https://iklim.bmkg.go.id/publikasi-klimat/ftp/regulasi-brosur/Perka_4.2016_Pengamatan_Pengelolaan_Data_Iklim.pdf)
- [BMKG — kamus elemen data harian (SACA&D)](https://sacad.bmkg.go.id/ID/dailydata/datadictionaryelement.php)
