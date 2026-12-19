# JAGAPADI Lapangan (Flutter — Android & Web)

Aplikasi **Flutter** (`Dart 3.12.2` / `Flutter 3.44.8`, Material 3) untuk **petugas lapangan BPS dan Dinas TPHP Kabupaten Jember**, termasuk pengawas KSA (`petugas` + `operator`) dan akun dobel role (`petugas` + `viewer`). Dibangun berdampingan dengan versi native Kotlin di `apps/android/` agar versi `1.1.1` tetap utuh sebagai acuan.

## Cakupan Fitur

- **13 rute navigasi (`GoRouter`) + layar login**, **5 tab bawah** (`Beranda`, `Laporan`, `Lapor`, `Antrian` dengan badge jumlah, `Akun`), serta pita status offline global.
- **Autentikasi Sanctum Bearer** dengan penyimpanan terenkripsi (`flutter_secure_storage`) untuk **token sekaligus profil pengguna** (tanpa fitur wajib ganti sandi paksa; ganti kata sandi sukarela tetap tersedia di menu **Akun**).
- **Antrian offline lintas platform** (`OutboxStore` + `OutboxSyncer` berbasis `SharedPreferences` + bytes `base64`, aman di Android & Web) dengan idempotensi `client_uuid` dan dukungan **10 jenis aksi** (`OutboxActionType`).
- **Arsitektur Offline-First (Login Online Saja):** login dan ganti kata sandi mewajibkan internet; setelah masuk, seluruh fitur pasca-login (Beranda, Daftar/Detail/Form Laporan, Validasi, Tindak Lanjut, Katalog & Usulan OPT, Peta Laporan, Notifikasi, Antrian, Tema) berjalan offline dengan cache lokal (`OfflineCache`) dan sinkronisasi otomatis saat kembali online.
- **Peta OpenStreetMap (`flutter_map` + `latlong2`)**, pemilihan koordinat titik di peta & GPS perangkat (`geolocator`, tetap aktif offline), foto (`image_picker` via `XFile.readAsBytes()`), dan cache data referensi (`assets/kamus.json`, kecamatan/desa/SLS/OPT/komoditas/fase KSA).
- **3 tema UI:** `sawah` (bawaan), `white`, dan `dark`.

## Arsitektur Offline-First (Login Online Only)

| Fitur / Aksi | Saat Offline | Perilaku |
| --- | --- | --- |
| **Login (`LoginScreen`)** | **Online wajib** | Tombol Masuk dinonaktifkan & tampil pesan jelas; sesi terenkripsi bertahan sehingga app bisa dibuka ulang saat offline langsung ke Beranda. |
| **Ganti Kata Sandi** | **Online wajib** | Tombol Simpan dinonaktifkan & tampil pesan bahwa perubahan sandi membutuhkan internet. |
| **Beranda, Laporan, Detail, Peta, Katalog & Usulan OPT, Notifikasi** | **Offline-first** | Membaca dari `OfflineCache` (`SharedPreferences`, terisolasi per `user.id`) dan `ReferenceRepository` (kecamatan, desa, SLS, OPT, komoditas, fase tanam) tanpa menunggu timeout jaringan. Ubin peta OSM & foto server yang belum di-cache menampilkan fallback yang jelas. |
| **Buat/Ubah/Kirim/Hapus Laporan, Verifikasi, Tolak, Tindak Lanjut, Usulan OPT, Tandai Notifikasi Dibaca** | **Masuk Antrian** | Otomatis diantrekan ke `OutboxStore` (`OutboxActionType`) dengan pembaruan tampilan lokal optimistis; dikirim otomatis FIFO saat koneksi kembali online atau manual dari menu **Antrian** / **Akun**. |
| **GPS & Foto Baru** | **Offline penuh** | Sensor GPS perangkat & pemilihan/kompresi foto lokal tetap berjalan tanpa internet. |

- **Sinkronisasi otomatis:** berjalan setelah login online (`AppContainer.signIn`) dan saat status konektivitas berubah dari offline ke online (`connectivity_plus`). Mengunduh referensi (termasuk SLS **kecamatan tugas**), metrik, laporan + detail laporan terbaru (maks. 15 draf/ditolak/submitted), titik peta terverifikasi, usulan OPT, dan notifikasi.
- **Kontrol manual di menu Akun (`Data Offline & Sinkronisasi`):** menampilkan status koneksi, waktu sinkron terakhir, jumlah referensi/SLS/OPT/laporan di cache, jumlah antrian pending, serta tombol **Unduh Data Offline**, **Unduh Semua SLS (31 Kecamatan)**, dan **Kirim Antrian Sekarang**.

## Perbaikan Temuan Audit P1 yang Sudah Terpasang

1. **Enkripsi profil + token** melalui `FlutterSecureStorage` (`lib/core/session_store.dart`).
2. **Filter & badge Instansi (`BPS` / `Dinas TPHP`)** pada daftar laporan, detail laporan, Beranda, dan profil Akun.
3. **Kunci status `Submitted`** pada layar **Validasi Laporan** (`ReportListScreen(verificationMode: true)`).
4. **Draf baru boleh tanpa foto** (`ReportDraft.validate`), sementara kirim (`submit`) tetap wajib minimal 1 foto (maksimal 5 foto).
5. **Foto hilang dari cache saat edit** ditolak dengan pesan galat jelas (tidak dilewati diam-diam).
6. **Dialog keluar akun** membedakan jumlah antrian `QUEUED` (otomatis terkirim saat masuk lagi) vs `FAILED` (perlu diperbaiki manual).
7. **Tombol bersihkan tanggal kejadian opsional** pada `DateField` dan **indikator batas halaman peta** (maks. 10 halaman / 1.000 laporan).
8. **Parameter `mine: true` eksplisit** untuk petugas murni pada daftar dan peta laporan (pertahanan berlapis).

## Struktur Folder

- `lib/core/` — model data (`OutboxActionType`), `ApiClient`, `SessionStore`, `OfflineCache`, `ReferenceRepository` + `Kamus`, `ReportDraft`, `OutboxStore`/`OutboxSyncer`, `AppContainer` + `AppScope`/`AppRoutes`.
- `lib/ui/` — `JagapadiTheme` (`sawah`/`white`/`dark`), komponen bersama ramah lapangan (`>= 48dp`), dan `OsmMap`.
- `lib/features/` — 11 berkas layar untuk seluruh 13 rute + `LoginScreen`.
- `lib/app.dart` & `lib/main.dart` — router `GoRouter`, `ShellRoute` 5 tab (badge Antrian terisolasi per pengguna), dan bootstrap aplikasi.
- `test/` — 6 berkas pengujian (`models_and_access_test`, `api_client_test`, `report_draft_test`, `offline_cache_test`, `outbox_test`, `widget_test`; 35/35 lulus).

## Menjalankan & Membangun

```powershell
cd C:\laragon\www\new-jagapadi-3509\apps\flutter

# 1. Unduh paket
flutter pub get

# 2. Analisis & pengujian
flutter analyze
flutter test

# 3. Pratinjau Web di Chrome
flutter run -d chrome

# 4. Build Web produksi (output: build\web\)
flutter build web --release

# 5. Build APK debug Android (output: build\app\outputs\flutter-apk\app-debug.apk)
$env:JAVA_HOME = "C:\Program Files\Java\jdk-17"
$env:ANDROID_HOME = "$env:LOCALAPPDATA\Android\Sdk"
flutter build apk --debug
```

### Alamat Server

- **Debug:** bawaan `http://127.0.0.1:5173` (bisa diubah inline pada layar Login). Untuk emulator atau HP USB gunakan `adb reverse tcp:5173 tcp:5173`.
- **Release:** `https://jagapadi.my.id` (HTTPS wajib di Android via `network_security_config.xml`).
