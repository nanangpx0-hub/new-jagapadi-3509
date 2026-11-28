# Analisa & Rekomendasi — Integrasi Data Cuaca BMKG ke JAGAPADI v3

Tanggal: 19 November 2026 · Status: rekomendasi, belum diimplementasikan

## 1. Ringkasan

BMKG menyediakan **API data terbuka resmi** (JSON/XML), jadi tidak perlu dan tidak disarankan *scraping* halaman web. Rekomendasinya adalah integrasi API, sama seperti pola WebAPI BPS yang sudah ada (`FetchBpsReleases`, "integrasi WebAPI BPS (bukan scraping)").

Dua sumber paling berguna untuk JAGAPADI:

1. **Prakiraan cuaca per desa**, untuk 3 hari ke depan dengan interval 3 jam.
2. **Peringatan dini cuaca (nowcasting)** per kecamatan.

Kedua sumber sudah diuji langsung untuk desa di Jember dan berfungsi.

Ada dua hambatan yang harus dibereskan lebih dulu:

- **Kode Kemendagri wilayah masih kosong.** Di database, 0 dari 248 desa punya `kemendagri_code`, padahal API BMKG memakai kode Kemendagri.
- **Penjadwal Laravel (`schedule:run`) tidak dijalankan oleh Windows.** Akibatnya job terjadwal yang sudah ada (`FetchBpsReleases`) juga tidak pernah berjalan.

---

## 2. Sumber data BMKG

| Dataset | Endpoint | Format | Cakupan | Pembaruan | Batas |
|---|---|---|---|---|---|
| Prakiraan cuaca | `https://api.bmkg.go.id/publik/prakiraan-cuaca?adm4={kode_desa}` | JSON | Desa/kelurahan (adm4, kode Kepmendagri 100.1.1-6117/2022) | 2× sehari; 3 hari × 8 slot (3 jam) | 60 permintaan/menit/IP |
| Peringatan dini cuaca | RSS `https://www.bmkg.go.id/alerts/nowcast/id`, detail `.../{kode}_alert.xml` | RSS + CAP XML | Provinsi s.d. kecamatan | Setiap saat | 60 permintaan/menit/IP |
| Data iklim historis (curah hujan harian per stasiun) | DataOnline BMKG (`dataonline.bmkg.go.id`) | CSV, unduh manual | Stasiun/pos | Harian | Perlu registrasi; bukan API publik |

**Kewajiban:** BMKG mewajibkan pencantuman **"Sumber: BMKG"** yang ditampilkan di aplikasi.

### Hasil uji langsung (19-11-2026)

| adm4 | Desa (kecamatan) | HTTP | Contoh slot |
|---|---|---|---|
| `35.09.20.1001` | Banjarsengon (Patrang) | 200 | 23 °C, kelembapan 98%, `tp` 1 mm, Berawan |
| `35.09.21.1001` | Kebonsari (Sumbersari) | 200 | 25 °C, `tp` 1,4 mm, Hujan Ringan |
| `35.09.01.2001` | Padomasan (Jombang) | 200 | 26 °C, `tp` 2,2 mm, Hujan Ringan |
| `35.09.22.1001` | — | 404 | "Data cuaca tidak ditemukan" (kode tidak ada) |

Isian per slot yang tersedia:

| Isian | Arti |
|---|---|
| `datetime`, `local_datetime` | Waktu slot (UTC dan waktu lokal) |
| `t` | Suhu (°C) |
| `hu` | Kelembapan (%) |
| `tp` | Curah hujan (mm) |
| `weather`, `weather_desc` | Kode dan deskripsi kondisi cuaca |
| `ws`, `wd`/`wd_deg` | Kecepatan angin (km/jam) dan arahnya |
| `tcc` | Tutupan awan (%) |
| `vs_text` | Jarak pandang |
| `analysis_date` | Waktu produksi prakiraan |

Respons juga menyertakan koordinat dan nama desa/kecamatan.

---

## 3. Kondisi aplikasi saat ini

| Aspek | Temuan | Dampak |
|---|---|---|
| Domain Cuaca | Laporan petugas: kondisi cuaca (kamus 7 nilai), suhu, kelembapan, curah hujan, angin, luas terdampak | Data BMKG bisa menjadi **pembanding** isian petugas |
| Kode wilayah | Kolom `districts.kemendagri_code` & `villages.kemendagri_code` sudah ada, plus perintah `bps:import-kemendagri-codes {csv}`; **isinya kosong (0/248 desa)** | **Penghambat utama**: tanpa kode adm4 tidak bisa memanggil API |
| Penjadwal | `routes/console.php` berisi `FetchBpsReleases` bulanan; `php artisan schedule:list` mendaftarkannya, tetapi **tidak ada Task Scheduler Windows untuk `schedule:run`** | Job terjadwal tidak pernah jalan, dan job BMKG nanti pun tidak akan jalan |
| Pola klien API | `App\Services\BpsWebApiClient` (Http + timeout) | Pola yang bisa ditiru untuk `BmkgClient` |
| Notifikasi | Model `AppNotification` sudah ada | Bisa dipakai untuk peringatan dini ke petugas |
| Data referensi | Halaman impor: KSA, LBS, rilis BPS (belum ada iklim) | Iklim historis dapat ditambahkan sebagai jenis impor CSV |
| Tugas lama | Task Scheduler **"JAGAPADI Curah Hujan Scraper"** (23.00) dan **"Curah Hujan Monitor"** (06.00) memanggil `C:\laragon\www\jagapadi\scripts\*.bat`; folder itu **sudah tidak ada**, jadi kedua tugas gagal setiap hari (hasil 1) | Sisa aplikasi lama: hapus, atau ganti dengan integrasi baru |

---

## 4. Rekomendasi

### 4.1 Pemanfaatan (diurutkan dari nilai tertinggi)

1. **Pembanding laporan cuaca (mutu data).** Saat petugas mengirim laporan cuaca, bandingkan dengan prakiraan BMKG untuk desa dan jam yang sama. Bila sangat berbeda, misalnya petugas melapor "Banjir/Hujan Lebat" padahal BMKG memprakirakan cerah dengan `tp` 0, tambahkan flag kewajaran baru `cuaca_berbeda_bmkg`. Flag ini hanya **peringatan untuk verifikator**, bukan penolakan, karena prakiraan bukan observasi.
2. **Peringatan dini ke petugas.** Bila ada CAP nowcast untuk kecamatan di Jember (hujan lebat, angin kencang), kirim notifikasi in-app ke petugas di kecamatan tersebut (`assigned_district_id`), meminta mereka memantau dan melapor dampaknya.
3. **Widget prakiraan 3 hari** di Beranda dan Peta: ringkasan per kecamatan (curah hujan total, kondisi dominan), dengan label "Sumber: BMKG".
4. **Lapisan peringatan di Peta** dan penanda di **Rekap Fenomena**, misalnya "BMKG mengeluarkan N peringatan dini hujan lebat di X kecamatan pada periode ini". Narasi harus menyebut **prakiraan/peringatan**, bukan kejadian.
5. **(Tahap lanjut) Iklim historis** dari DataOnline BMKG, diimpor bulanan sebagai CSV lewat halaman Data Referensi, untuk analisis anomali curah hujan terhadap puso/OPT.

### 4.2 Rancangan teknis

| Komponen | Isi |
|---|---|
| `config/bmkg.php` | URL dasar, batas laju (default 50/menit, di bawah 60), timeout, User-Agent generik, retensi data, saklar aktif/nonaktif |
| `App\Services\BmkgClient` | `forecast(string $adm4)`, `nowcastFeed()`, `nowcastDetail(string $url)`; throttle ±1 permintaan/detik, retry eksponensial untuk 429/5xx, 404 dicatat lalu dilewati |
| Tabel `bmkg_forecasts` | `village_id`, `district_id`, `adm4`, `valid_at` (UTC), `analysis_at`, `t_c`, `hu_pct`, `tp_mm`, `weather_code`, `weather_desc`, `ws_kmh`, `wd`, `tcc_pct`, `fetched_at`; unik (`adm4`, `valid_at`, `analysis_at`) |
| Tabel `bmkg_daily_summaries` | Agregat per kecamatan per tanggal (Σ `tp`, maks `t`, kondisi dominan) untuk analitik jangka panjang; slot 3-jam mentah cukup disimpan 14–30 hari |
| Tabel `bmkg_alerts` | `identifier` (unik CAP), `event`, `severity`, `urgency`, `certainty`, `effective`, `expires`, `headline`, `description`, `area_desc`, poligon (PostGIS, sudah tersedia), relasi kecamatan terdampak |
| Job `FetchBmkgForecasts` | ±248 desa × 1 permintaan ≈ 5 menit; jadwal 2× sehari (mis. 07.30 dan 19.30 WIB, setelah `analysis_date` 00 dan 12 UTC); antre di queue database yang sudah ada |
| Job `FetchBmkgNowcast` | Tiap 10–15 menit: ambil RSS, saring Jawa Timur/Jember, simpan CAP baru, picu notifikasi |
| `PlausibilityCheckService` | Tambah `cuaca_berbeda_bmkg` dengan ambang yang bisa diatur di config |
| API & UI | `GET /api/v1/reference/bmkg/forecast?district_id=…`, `GET /api/v1/reference/bmkg/alerts`; widget Beranda, lapisan Peta, panel di detail laporan cuaca ("Prakiraan BMKG saat itu: …"); selalu dengan label "Sumber: BMKG" |
| Status Sistem | Tambahkan waktu tarik terakhir dan jumlah gagal ke `/api/health` atau `/status` |

**Pemetaan kondisi cuaca.** Deskripsi BMKG lebih rinci daripada kamus aplikasi:

| Deskripsi BMKG | Kode kamus |
|---|---|
| Cerah | `Cerah` |
| Cerah Berawan, Berawan, Berawan Tebal | `Berawan` |
| Hujan Ringan | `Hujan Ringan` |
| Hujan Sedang, Hujan Lebat, Hujan Petir | `Hujan Lebat` |

Simpan deskripsi asli BMKG apa adanya. Pemetaan ke kamus hanya dipakai untuk pembandingan, dan pemetaannya ditaruh di `config/bmkg.php` agar bisa disetujui BPS/Dinas.

### 4.3 Prasyarat (wajib sebelum mulai)

1. **Isi kode Kemendagri 31 kecamatan dan 248 desa.**
   - Siapkan CSV `kode_bps,kode_kemendagri`, lalu jalankan `php artisan bps:import-kemendagri-codes`. Kode desa BPS dan Kemendagri **berbeda penomoran**, jadi harus dicocokkan dengan tabel resmi Kepmendagri 100.1.1-6117/2022.
   - Untuk mempercepat, pencocokan nama desa dapat dibantu respons BMKG, yang memuat nama desa dan kecamatan, lalu diperiksa manual.
2. **Jalankan penjadwal Laravel.** Buat Task Scheduler Windows yang menjalankan `php artisan schedule:run` setiap menit, ditambah worker `queue:work` yang tetap hidup, dengan pola yang sama seperti tugas "JAGAPADI Cloudflare Tunnel". Ini juga memperbaiki `FetchBpsReleases` yang selama ini tidak jalan.
3. **Bersihkan dua tugas lama** "JAGAPADI Curah Hujan Scraper/Monitor" yang menunjuk folder yang sudah tidak ada.

### 4.4 Batasan dan risiko

- **Prakiraan bukan observasi.** Jangan dijumlahkan dengan luas terdampak laporan, dan jangan dipakai sebagai angka resmi. Beri label "prakiraan" di semua tampilan.
- **Ketergantungan layanan eksternal.** Bila BMKG tidak bisa diakses, aplikasi tetap berjalan normal. Tampilkan data terakhir beserta waktu tariknya.
- **Batas laju bersifat per IP.** Semua permintaan keluar lewat satu IP server, jadi throttle wajib. Untuk 248 desa 2× sehari masih jauh di bawah batas.
- **Kode desa tidak ditemukan (404).** Catat, lalu tampilkan desa tersebut di laporan status agar kodenya diperbaiki.
- **Ketentuan penggunaan.** Cantumkan atribusi BMKG. Kebutuhan data historis resmi atau volume besar sebaiknya lewat permohonan data/PTSP BMKG.
- **Privasi.** Data BMKG tidak memuat data pribadi; aturan kerahasiaan yang ada tidak berubah.

### 4.5 Tahapan dan perkiraan

| Tahap | Keluaran | Perkiraan |
|---|---|---|
| 0. Prasyarat | Kode Kemendagri terisi; penjadwal & worker aktif; tugas lama dibersihkan | 1–2 hari (terutama pencocokan kode desa) |
| 1. Prakiraan | `BmkgClient`, tabel & job prakiraan, endpoint, widget Beranda/Peta, atribusi | 2–3 hari |
| 2. Mutu data | Flag `cuaca_berbeda_bmkg`, panel pembanding di detail laporan cuaca | 1–2 hari |
| 3. Peringatan dini | Tabel & job CAP nowcast, notifikasi petugas, lapisan Peta | 2–3 hari |
| 4. Analitik | Ringkasan harian per kecamatan, penanda di Rekap Fenomena & ekspor | 1–2 hari |
| 5. (Opsional) Iklim historis | Jenis impor "Iklim BMKG" di Data Referensi | 1–2 hari |

Setiap tahap disertai test fitur dengan respons BMKG tiruan (`Http::fake`), tanpa memanggil BMKG sungguhan di CI.

---

### 4.6 Progres

**Tahap 0 selesai (19-11-2026):**

- **Kode Kemendagri.** 31 kecamatan dan 248 desa diisi dari daftar Kepmendagri 300.2.2-2138/2025, dicocokkan berdasarkan nama per kecamatan.
  - Enam desa beda ejaan dicocokkan manual: Sumberrejo→Sumberejo, Kelungkung→Klungkung, Kemuningllor→Kemuninglor, Sumber Ketempah→Sumberketempa, Plereyan→Plerean, Keranjingan→Kranjingan.
  - Data disimpan di `apps/api/database/data/kemendagri-codes-3509.csv` dan dimuat oleh `KemendagriCodeSeeder` (bagian dari `DatabaseSeeder`).
  - `KemendagriCodeTest` menjaga jumlah, keunikan, dan hierarki kode.
- **Penjadwal.** Task Scheduler Windows **"JAGAPADI Laravel Scheduler"** menjalankan `php artisan schedule:run` setiap menit tanpa jendela (`scripts/windows/pasang-penjadwal-laravel.ps1`, log di `storage/logs/scheduler.log`). `routes/console.php` menambah pekerja antrean `queue:work --stop-when-empty` setiap menit.
- **Tugas lama.** "JAGAPADI Curah Hujan Scraper" dan "JAGAPADI Curah Hujan Monitor" **dinonaktifkan**, tidak dihapus.

**Tahap 1 selesai (19-11-2026), prakiraan cuaca:**

- **Pengaturan:** `config/bmkg.php` memuat URL, jeda 1,1 detik antar-permintaan, coba ulang 3× untuk 429/5xx, User-Agent generik, retensi 30 hari, jadwal 07.30 & 19.30 WIB, dan teks atribusi.
- **Tabel:** `bmkg_forecasts` (slot 3 jam per desa, unik per desa+waktu; prakiraan baru menimpa yang lama) dan `bmkg_fetch_runs` (riwayat dan status penarikan).
- **Penarik data:** `App\Services\BmkgClient` dan perintah `php artisan bmkg:fetch-forecasts [--district=] [--limit=]`, dijadwalkan 2× sehari dengan `runInBackground` + `withoutOverlapping`.
  - Penarikan perdana: **248/248 desa ok, 4.468 slot**, sekitar 5 menit.
- **Endpoint:** `GET /api/v1/reference/bmkg/forecast?district_id=&days=` (izin `reference-data.view`). Isinya ringkasan per kecamatan dan kabupaten per hari WIB:
  - hujan rata-rata dan tertinggi beserta desanya,
  - suhu minimum dan maksimum, kelembapan,
  - kondisi dominan,
  - jumlah desa berpotensi hujan lebat/petir.

  `meta` berisi atribusi, waktu tarik, waktu analisis BMKG, dan penanda kedaluwarsa (>18 jam).
- **Widget:** `BmkgForecastPanel` di Beranda (default kecamatan tugas petugas) dan Peta (mengikuti filter kecamatan), dengan label "Sumber: BMKG · prakiraan, bukan hasil pengamatan lapangan".
- **Test:** `BmkgForecastTest` (6 test, `Http::fake`) dan `bmkg-forecast.test.tsx` (3 test).

**Tahap 2 selesai (19-11-2026), pembanding mutu data:**

- `WeatherComparisonService` membandingkan laporan cuaca dengan prakiraan BMKG, CHIRPS, dan ERA5.
- Flag `cuaca_berbeda_estimasi` dibuat saat submit, hanya bila semua sumber sepakat bertentangan.
- Panel "Pembanding Cuaca Eksternal" tampil di detail laporan cuaca, dengan endpoint `GET /api/reports/{id}/weather-comparison`.

**Tahap 3 selesai (19-11-2026), peringatan dini:**

- `bmkg:fetch-alerts` berjalan tiap 15 menit: RSS nowcast, lalu detail CAP Jawa Timur.
- Kecamatan terdampak ditentukan dari irisan poligon CAP dengan poligon SLS Jember.
- Notifikasi in-app `bmkg_peringatan` dikirim ke petugas di kecamatan terdampak.
- Endpoint `GET /api/v1/reference/bmkg/alerts`, dan banner peringatan aktif di panel prakiraan.

## 5. Keputusan yang perlu diambil

1. Pemanfaatan mana yang jadi prioritas: pembanding mutu data, peringatan dini ke petugas, atau widget informasi?
2. Ambang perbedaan laporan terhadap BMKG yang memicu flag. Usulan awal: petugas melapor hujan lebat/banjir sementara total `tp` BMKG ±6 jam sekitar waktu laporan < 1 mm, atau sebaliknya.
3. Lama penyimpanan slot mentah (usulan 30 hari) dan ringkasan harian (permanen).
4. Siapa yang menerima notifikasi peringatan dini: petugas per kecamatan saja, atau juga verifikator/statistisi?

## Sumber

- [Data Prakiraan Cuaca — data.bmkg.go.id](https://data.bmkg.go.id/prakiraan-cuaca/)
- [Data Peringatan Dini Cuaca — data.bmkg.go.id](https://data.bmkg.go.id/peringatan-dini-cuaca/)
- [Repositori infoBMKG/data-cuaca (GitHub)](https://github.com/infoBMKG/data-cuaca)
