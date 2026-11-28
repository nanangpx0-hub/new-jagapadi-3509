# Panduan Uji Data Dummy JAGAPADI (`jagapadi:uji-dummy`)

Dokumen ini menjelaskan cara memakai command artisan `jagapadi:uji-dummy` untuk
membuat **data dummy lengkap 6 domain laporan** (hama, irigasi, pupuk, panen,
cuaca, alsintan) beserta foto bukti, lalu menguji perilaku aplikasi dan menulis
laporan hasil uji.

Data dimasukkan **lewat alur aplikasi asli** (endpoint API → validasi →
`ReportService` → `ImageProcessor`), bukan `insert` langsung ke tabel, sehingga
validasi dan logika bisnis benar-benar teruji.

- Command: [UjiDummyCommand.php](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Console/Commands/UjiDummyCommand.php)
- Pembuat foto (GD): [FotoUjiGenerator.php](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Support/Uji/FotoUjiGenerator.php)
- Klien pengirim request: [UjiHttpClient.php](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Support/Uji/UjiHttpClient.php)
- Test PHPUnit: [UjiDummyCommandTest.php](file:///c:/laragon/www/new-jagapadi-3509/apps/api/tests/Feature/UjiDummyCommandTest.php)

## Prasyarat

1. Lingkungan `local` atau `testing` (command menolak berjalan di `production`).
2. Database sudah dimigrasi **tanpa** `migrate:fresh`:

   ```bash
   cd apps/api
   php artisan migrate --force
   php artisan db:seed --force      # seeder dasar (idempoten)
   php artisan storage:link         # abaikan bila tautan sudah ada
   ```

3. Ekstensi PHP `gd` aktif dengan dukungan WebP/JPEG:

   ```bash
   php -r "print_r(gd_info());"
   ```

   Bila GD tidak aktif, command berhenti dengan pesan kesalahan.

## Menjalankan

```bash
cd apps/api
php artisan jagapadi:uji-dummy --fresh --seed=20261118
```

Jalankan dua kali berturut-turut untuk memverifikasi idempotensi
(hasil harus sama, jumlah laporan tidak bertambah).

### Opsi

| Opsi | Default | Fungsi |
|---|---|---|
| `--fresh` | – | Hapus **hanya** data uji dummy lalu buat ulang. |
| `--purge` | – | Hapus data uji dummy lalu berhenti (tanpa membuat ulang). |
| `--only=pest,harvest` | semua domain | Batasi jenis laporan yang dibuat. |
| `--seed=20261118` | `20261118` | Seed acak tetap agar hasil dapat direproduksi (`mt_srand`). |
| `--http=https://jagapadi.test` | – | Kirim request lewat HTTP sungguhan ke server yang berjalan. |

### Mode pengiriman

- **Internal (default)** — request diproses langsung oleh kernel Laravel
  (`app()->handle(Request::create(...))`), jadi **tidak perlu server web**
  berjalan. Foto dikirim sebagai `UploadedFile` multipart agar `ImageProcessor`
  benar-benar diuji.
- **Eksternal** (`--http=URL`) — request HTTP sungguhan via `Http::` + `attach`.

## Penanda data dummy

Agar mudah dikenali dan dibersihkan:

| Penanda | Nilai |
|---|---|
| `client_uuid` laporan | diawali `e0000000-0000-4000-8000-` |
| `notes` laporan | diawali `[UJI-DUMMY] ` |
| Email user dummy | berpola `*.uji@jagapadi.test` |
| Usulan/OPT baru | namanya diawali `[UJI-DUMMY] ` |

> Berbeda dari `ReportDummySeeder` yang memakai prefiks `d0000000-…`.

## Akun dummy

Akun dibuat idempoten (`updateOrCreate`, `must_change_password=false`).
**Kata sandi** diambil dari variabel lingkungan `UJI_DUMMY_PASSWORD`
(default `password`); set di `.env` bila ingin berbeda.

| Email | Peran |
|---|---|
| `petugas1.uji@jagapadi.test` | `petugas` (wilayah tugas kecamatan berbeda) |
| `petugas2.uji@jagapadi.test` | `petugas` |
| `petugas3.uji@jagapadi.test` | `petugas` |
| `verifikator.uji@jagapadi.test` | `statistisi` |

Command juga memakai akun bawaan `UserSeeder`:

| Email | Peran |
|---|---|
| `operator@jagapadi.test` | `operator` |
| `admin@jagapadi.test` | `admin` |
| `statistisi@jagapadi.test` | `statistisi` |
| `viewer@jagapadi.test` | `viewer` |
| `petugas@jagapadi.test` | `petugas` |

## Data yang dibuat

- Sekitar **90+ laporan** untuk 6 domain, masing-masing mencakup matriks status:
  Draf parsial, Draf lengkap + foto, Draf offline (PWA, idempoten), Submitted,
  Diverifikasi, Ditolak, Ditolak → diperbaiki → Submitted, dan Diarsipkan.
- Sebaran di minimal 20 dari 31 kecamatan Jember, dengan rentang tanggal pada
  triwulan berjalan, triwulan sebelumnya, dan triwulan sama tahun lalu.
- **Skenario khusus BPS**: kewajaran nilai (quality flags), deduplikasi luas,
  koordinat/segmen KSA tidak cocok, kluster OPT (DBSCAN), dan usulan OPT baru.
- **Uji negatif** (harus gagal dengan benar): submit tanpa foto, magic bytes
  tidak valid, foto > 5 MB, foto ke-6, enum salah, detail wajib kosong,
  akses lintas petugas (403), viewer membuat laporan (403), dst.

## Foto bukti

Foto dibuat **lokal dengan PHP GD** (tidak mengunduh dari internet). Variasi
format JPEG 1600×1200, PNG 1024×768, dan WebP 800×600 dipakai untuk menguji
`ImageProcessor` (re-encode ke WebP, lebar maksimum 1280px, maksimum 5 foto
per laporan).

### Memakai foto asli (opsional)

Letakkan foto lapangan asli pada folder berikut di akar repositori:

```
data/foto-uji/hama/        # pest
data/foto-uji/irigasi/     # irrigation
data/foto-uji/pupuk/       # fertilizer
data/foto-uji/panen/       # harvest
data/foto-uji/cuaca/       # weather
data/foto-uji/alsintan/    # equipment
```

Format yang didukung: `.jpg`, `.jpeg`, `.png`, `.webp`. Bila folder domain
berisi berkas, command memakai **foto asli** tersebut; bila kosong/tidak ada,
command membuat foto ilustrasi dengan GD. Folder `data/foto-uji/` tidak ikut
di-commit (berisi data besar/lokal).

## Keluaran

| Berkas | Isi |
|---|---|
| `docs/uji/HASIL-UJI-DUMMY-<YYYY-MM-DD>.md` | Ringkasan jumlah data, tabel PASS/FAIL, daftar bug. |
| `storage/app/uji/rekap-fenomena.csv` | Hasil ekspor CSV rekap fenomena (bila berhasil). |
| `storage/app/uji/rekap-fenomena.xlsx` | Hasil ekspor XLSX rekap fenomena. |
| `storage/app/public/reports/<id>/…` | Foto WebP hasil unggahan. |

## Membersihkan data dummy

```bash
php artisan jagapadi:uji-dummy --purge
```

Menghapus laporan dummy (berdasarkan prefiks `client_uuid`), termasuk detail
domain, foto di disk `public`, riwayat status, notifikasi terkait, serta usulan
OPT bertanda `[UJI-DUMMY]`. **Data lain di database tidak dihapus.**

## Pengujian otomatis (PHPUnit)

```bash
cd apps/api
php artisan test --filter=UjiDummyCommandTest
```

Test menjalankan `jagapadi:uji-dummy --fresh --only=pest,harvest --seed=1` lalu
menegaskan: command selesai tanpa FAIL, laporan dummy tercipta untuk domain yang
diminta, ada laporan Draf dan laporan yang sudah diproses, setiap laporan
non-Draf punya ≥ 1 foto, semua foto WebP dengan lebar ≤ 1280px, nomor laporan
hanya untuk laporan tersubmit dan unik, serta riwayat status terbentuk. Bila
database test tidak mendukung PostGIS atau GD tidak aktif, test ditandai
`skipped` beserta alasannya.

`--fresh` dipakai karena `client_uuid` data uji bersifat deterministik
(berdasarkan urutan, bukan `--seed`); tanpa purge, run uji akan bertabrakan
dengan data uji yang sudah ada sehingga endpoint idempotensi mengembalikan
laporan lama (bukan kode 422/403 yang diuji). Seluruh perubahan database
dibungkus transaksi (`DatabaseTransactions`), sedangkan berkas foto di
`storage/app/public/reports` **dicadangkan penuh sebelum uji dan dipulihkan
setelah uji**, dan berkas `docs/uji/HASIL-UJI-DUMMY-*.md` dikembalikan, sehingga
hasil run data dummy milik Anda tidak rusak.

## Catatan penting: `composer test` dan data dummy

Beberapa test lama membaca **langsung** tabel `reports` di database dev
(`PestClusterTest`, `PhenomenonFilterTest`, `PlausibilityCheckTest`,
`PrivacyTest`). Karena test-test itu tidak mengisolasi dirinya dari data yang
sudah ada, **selama data uji dummy (±93 laporan) berada di database, 5 test
tersebut akan gagal** (mis. jumlah laporan terverifikasi tidak sama dengan
harapan). Ini bukan cacat kode — test-test itu lulus 20/20 pada database bersih.

Alur yang disarankan:

```bash
cd apps/api
php artisan jagapadi:uji-dummy --purge     # bersihkan data uji dummy
composer test                              # jalankan test (akan hijau)
php artisan jagapadi:uji-dummy --fresh --seed=20261118   # muat ulang data uji bila perlu
```

## Catatan

- Command **tidak memperbaiki** bug aplikasi yang ditemukan; bug dicatat pada
  berkas hasil uji (lihat `docs/uji/HASIL-UJI-DUMMY-*.md`).
- Jangan menulis kata sandi/token ke log.
