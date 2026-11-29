# Batas SLS (RT/RW/Dusun) berbasis PostGIS

> **Fitur:** Menampilkan poligon batas SLS (*Satuan Lingkungan Setempat*) di peta aplikasi JAGAPADI v3.
> **Sumber data:** `data/poligon sls/3. kabupaten/sls_3509_Clean_final_fix.geojson` (16.543 poligon, ±40 MB).
> **Status:** Terpasang & terverifikasi pada 2026-11-18 (WIB).
> **Pembaruan 2026-11-21:** master diganti ke Wilkerstat **v3** (`sls_3509_Clean_final_fix_v3.geojson`) dengan unit **sub-SLS** — lihat §0. Angka 16.543 di bawah adalah catatan historis.

---

## 0. Master sub-SLS Wilkerstat v3 (2026-11-21)

- Satu baris tabel `sls` = satu **sub-SLS**. Kunci unik: `(idsubsls, period)`; `idsubsls` = `idsls` (14 digit) + `kdsubsls` (2 digit).
  SLS tanpa pemecahan memakai sub-SLS `00`.
- Cakupan periode 2026-S1: **16.775 sub-SLS** dari **16.541 SLS induk**. Angka di halaman /wilayah dibaca dari
  `GET /api/regions/summary`, tidak ditulis tetap di kode.
- **Pembaruan MFD `2026_1` (2026-11-29):** disinkronkan melalui `php artisan bps:import-mfd` dari `data/MFD/*.xlsx` (38 Provinsi, 38 Kab/Kota Jawa Timur, 31 Kecamatan, 248 Desa, serta penyelarasan SLS menjadi **16.772 sub-SLS aktif / 16.538 SLS induk**: +4 SLS baru di Kec. Tanggul, 141 pembaruan nama, dan 7 SLS dipensiunkan via `valid_to` + `sls_crosswalk` `retired_mfd` tanpa menghapus geometri PostGIS `16.775` maupun `kemendagri_code`).
- Selisih dengan master lama (16.543 SLS):
  - 150 SLS kini terpecah menjadi sub-SLS. Baris `…00` lama diganti `…01/…02/…`.
  - Tegal Besar `…0210` dan `…0211` digabung menjadi `35097100044042` (KAWASAN TERBANGUN PEMUKIMAN).
  - Bintoro `…0050` menjadi sub-SLS `3509730005004702`.
  - Ajung `3509030002 0019/0020` tukar RT sesuai v3.
  - Semua perubahan tercatat di `sls_crosswalk` (153 baris).
- Impor/pembaruan master (atribut + poligon sekaligus):

  ```powershell
  php -d memory_limit=3G artisan bps:import-sls "<path>\sls_3509_Clean_final_fix_v3.geojson" --period=2026-S1 --replace --dry-run
  php -d memory_limit=3G artisan bps:import-sls "<path>\sls_3509_Clean_final_fix_v3.geojson" --period=2026-S1 --replace
  ```

  `--replace` menghapus sub-SLS yang tidak ada di berkas. Bila sub-SLS itu dirujuk laporan, baris tidak dihapus
  tetapi dipensiunkan lewat `valid_to`. Jalankan `--dry-run` lebih dulu.
- Cadangan sebelum impor v3: `data/backups/sls_sebelum_v3_2026-11-21.dump` (`pg_restore -t sls -t sls_crosswalk`).

---

## 1. Ringkasan

Tabel `sls` menyimpan atribut SLS (16.543 baris) namun sebelumnya tidak memiliki geometri. Poligon batas SLS tersedia sebagai satu berkas GeoJSON kabupaten berukuran ±40 MB — terlalu besar untuk dikirim utuh ke browser.

Solusi yang dipakai:

1. **Simpan geometri di database** lewat kolom PostGIS `geom`/`centroid` pada tabel `sls`.
2. **Sajikan per wilayah** (per desa/kelurahan atau per kecamatan) melalui endpoint GeoJSON berfilter, dengan penyederhanaan geometri (`ST_SimplifyPreserveTopology`) agar muatan tetap ringan.
3. **Gambar layer** di frontend menggunakan Leaflet pada tiga lokasi: Peta Sebaran, Pemilih titik GPS (form laporan), dan Halaman Master Wilayah.

---

## 2. Prasyarat

- Koneksi database `pgsql` (PostgreSQL) dengan ekstensi **PostGIS** aktif — lihat `DB_CONNECTION=pgsql` pada `apps/api/.env`.
- Berkas GeoJSON batas SLS tersedia di `data/poligon sls/3. kabupaten/sls_3509_Clean_final_fix.geojson`.
- Pada database non-PostGIS, kolom tetap dibuat (tipe `GEOMETRY`/`POINT`) dan endpoint mengembalikan koleksi kosong (fitur tidak muncul, tanpa error).

---

## 3. Skema database

Ditambahkan lewat migrasi `apps/api/database/migrations/2026_11_18_000001_add_geometry_to_sls_table.php`:

| Kolom | Tipe (PostGIS) | Keterangan |
|---|---|---|
| `geom` | `geometry(MultiPolygon, 4326)` | Poligon batas SLS, SRID WGS84 |
| `centroid` | `geometry(Point, 4326)` | Titik pusat (`ST_Centroid`) untuk kebutuhan spasial lain |

Indeks: `sls_geom_gist` (GiST pada `geom`).

Migrasi bersifat idempoten untuk indeks (`CREATE INDEX IF NOT EXISTS`) dan menyediakan fallback tipe generik pada driver lain.

---

## 4. Impor geometri

Perintah Artisan: `apps/api/app/Console/Commands/ImportSlsGeometry.php`.

```sh
cd apps/api
php artisan sls:import-geometry
```

**Opsi:**

| Opsi | Default | Keterangan |
|---|---|---|
| `--path` | `data/poligon sls/3. kabupaten/sls_3509_Clean_final_fix.geojson` | Lokasi berkas GeoJSON |
| `--chunk` | `500` | Jumlah baris per batch INSERT |

**Cara kerja:**

1. Validasi driver `pgsql` (driver lain ditolak dengan pesan jelas).
2. Baca berkas, dekode `FeatureCollection`, dan kumpulkan pemetaan `idsls → geometry` untuk fitur bertipe `Polygon`/`MultiPolygon`.
3. Impor dalam satu transaksi melalui temp table `tmp_sls_geo` (chunked insert).
4. `UPDATE sls` dengan normalisasi `ST_Multi(ST_Force2D(ST_SetSRID(ST_GeomFromGeoJSON(...), 4326)))`, sekaligus mengisi `centroid = ST_Centroid(...)`.
5. Hanya geometri yang lolos `ST_IsValid` yang di-update.
6. Mencetak ringkasan: baris ter-update, `idsls` tak cocok, dan fitur yang dilewati.

**Hasil eksekusi (2026-11-18):**

```text
Mengimpor 16.543 poligon SLS …
Baris sls ter-update : 16.543
idsls tak cocok      : 0
Selesai.
```

---

## 5. API endpoint

Didefinisikan di `apps/api/routes/api.php` dan diimplementasikan di `apps/api/app/Http/Controllers/Api/SlsController.php`.

| Metode | Path | Method controller | Cakupan |
|---|---|---|---|
| GET | `/api/villages/{village}/sls-geo` | `geoByVillage` | SLS di bawah satu desa/kelurahan |
| GET | `/api/districts/{district}/sls-geo` | `geoByDistrict` | SLS di bawah satu kecamatan |

**Parameter query:**

| Nama | Default | Keterangan |
|---|---|---|
| `simplify` | `0.0001` | Toleransi generalisasi geometri (derajat) untuk `ST_SimplifyPreserveTopology` |

**Bentuk respons** (`FeatureCollection`):

```json
{
  "type": "FeatureCollection",
  "features": [
    {
      "type": "Feature",
      "properties": {
        "idsls": "35090100010001",
        "code": "001",
        "name": "RT 001 RW 001 DUSUN Bulurejo",
        "kk": 120,
        "muatan": 340,
        "luas": 12.5,
        "village_id": 1,
        "district_id": 1,
        "village_name": "Bulurejo",
        "district_name": "Tempurejo"
      },
      "geometry": { "type": "Polygon", "coordinates": [[[113.325786, -8.305315], "…"]] }
    }
  ],
  "meta": { "count": 72, "simplify": 0.0001 }
}
```

Pada driver non-PostGIS, respons tetap `FeatureCollection` namun `features: []` dan `meta.note` menjelaskan keterbatasan.

**Hasil uji (2026-11-18):**

| Permintaan | Hasil |
|---|---|
| `GET /api/villages/1/sls-geo?simplify=0.0002` | `count=72`, geometri `Polygon` |
| `GET /api/districts/1/sls-geo` | `count=625` |

---

## 6. Integrasi frontend

**Utilitas & tipe**

- `apps/web/src/components/SlsBoundaryLayer.tsx` — mengekspor:
  - `SlsBoundaryLayer` — layer poligon (`GeoJSON`) dengan popup nama SLS, desa, kecamatan, luas, dan KK.
  - `FitBoundsToSls` — menyesuaikan tampilan peta ke cakupan batas yang dimuat.
  - `SlsBoundaryMap` — peta mandiri (tile + layer + auto-fit) untuk halaman yang berdiri sendiri.
- `apps/web/src/lib/types.ts` — `SlsGeoProperties` dan `SlsGeoCollection`.
- `apps/web/src/lib/api.ts` — `villageSlsGeo(villageId, simplify?)` dan `districtSlsGeo(districtId, simplify?)`.

**Tiga lokasi tampilan**

| Lokasi | Berkas | Perilaku |
|---|---|---|
| Peta Sebaran | `apps/web/src/pages/MapPage.tsx` | Toggle "Tampilkan Batas SLS (RT/RW/Dusun)" memuat batas **per kecamatan** terpilih. Peta tetap tampil walau belum ada laporan. |
| Pemilih titik GPS (form laporan) | `apps/web/src/components/GpsMapPicker.tsx` + `ReportForm.tsx` | Batas **per desa** terpilih ditampilkan sebagai acuan penempatan titik. |
| Halaman Master Wilayah | `apps/web/src/pages/WilayahPage.tsx` | Peta batas SLS **per desa** di atas tabel daftar SLS. |

Layer digambar di bawah marker laporan agar titik tetap terlihat. Gaya: garis `#0f766e`, isian `#14b8a6` dengan opasitas 0,08.

**Caching:** React Query (`staleTime` 5 menit) untuk menghindari permintaan berulang.

---

## 7. Langkah pemasangan ulang (dari nol)

```sh
cd apps/api
php artisan migrate              # menambah kolom geom/centroid + indeks GiST
php artisan sls:import-geometry  # memuat 16.543 poligon dari GeoJSON

cd ../web
npm run typecheck                # verifikasi tipe
npm run lint                     # verifikasi gaya kode
```

Untuk melihat hasil: jalankan backend (`php artisan serve`, port 8000) dan frontend (`npm run dev`, port 5173).

---

## 8. Verifikasi yang sudah dilakukan

- `php artisan migrate` → migrasi kolom geometri sukses.
- `php artisan sls:import-geometry` → 16.543 baris ter-update, 0 `idsls` tak cocok.
- Query DB: `App\Models\Sls::whereNotNull('geom')->count()` → 16.543.
- Uji endpoint (HTTP) desa & kecamatan → GeoJSON valid.
- `npm run typecheck` dan `npm run lint` → lolos tanpa error.

Contoh audit manual:

```sql
SELECT count(*) FROM sls WHERE geom IS NOT NULL;
SELECT code, ST_IsValidReason(geom) FROM sls
WHERE geom IS NOT NULL AND NOT ST_IsValid(geom);
```

---

## 9. Catatan & batasan

- **Hanya PostGIS.** Fitur bergantung pada `DB_CONNECTION=pgsql`. Pada driver lain layer tidak akan tampil.
- **Penyederhanaan server-side.** Nilai `simplify` menyeimbangkan ketelitian vs ukuran muatan. Perkecil nilai (mis. `0.00005`) untuk lebih detail, perbesar (mis. `0.0005`) untuk muatan lebih ringan.
- **Bukan pengganti batas administrasi resmi.** Poligon SLS digunakan untuk konteks pelaporan lapangan, bukan penetapan batas hukum — lihat juga `docs/jember-gis.md`.
- **Impor ulang bersifat idempoten** terhadap `idsls`: menjalankan perintah kembali akan memperbarui geometri yang cocok tanpa menggandakan baris.

---

## 10. Troubleshooting

| Gejala | Kemungkinan sebab | Tindakan |
|---|---|---|
| Layer tidak muncul, `meta.count=0` | Driver bukan `pgsql`, atau `sls.geom` masih NULL | Pastikan `.env` `pgsql` + PostGIS, lalu jalankan `sls:import-geometry` |
| `Berkas GeoJSON tidak ditemukan` | Path default tidak sesuai | Jalankan dengan `--path="…"` menunjuk berkas yang benar |
| `Impor geometri SLS memerlukan koneksi PostgreSQL` | `DB_CONNECTION` bukan `pgsql` | Ubah konfigurasi database |
| Muatan respons besar/lambat | `simplify` terlalu kecil | Naikkan nilai `simplify` |
