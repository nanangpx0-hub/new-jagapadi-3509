# Analisis Aplikasi Android JAGAPADI Lapangan

**Tanggal:** 19 Desember 2026
**Lingkup:** `apps/android/` (`id.my.jagapadi.lapangan`, versi `1.1.1` / `versionCode 3`)

---

## 1. Apakah Menggunakan Flutter?

**Tidak.** Aplikasi Android JAGAPADI **bukan** aplikasi Flutter/Dart (tidak ada `pubspec.yaml`, berkas `.dart`, maupun direktori `lib/`).

Aplikasi ini dibangun sebagai **Native Android** menggunakan **Kotlin + Jetpack Compose + Material 3**.

| Komponen | Teknologi / Versi | Sumber |
|---|---|---|
| Build & Bahasa | AGP `8.13.1`, Kotlin `2.2.21`, Java 17 | `apps/android/gradle/libs.versions.toml` |
| UI Framework | Jetpack Compose BOM `2025.12.00`, Material 3 | `apps/android/app/build.gradle.kts` |
| Target SDK | `minSdk 26`, `compileSdk 36`, `targetSdk 36` | `apps/android/app/build.gradle.kts` |
| Navigasi & Lifecycle | `navigation-compose 2.9.6`, `lifecycle 2.10.0`, `activity-compose 1.12.0` | `apps/android/gradle/libs.versions.toml` |
| Jaringan & Serialisasi | `OkHttp 4.12.0`, `kotlinx-serialization-json 1.9.0`, `coroutines 1.10.2` | `apps/android/gradle/libs.versions.toml` |
| Offline Sync | `WorkManager 2.11.0` + antrian berkas atomik (`OutboxStore`) | `core/Outbox.kt` |
| Media & Peta | `Coil 2.7.0`, `ExifInterface 1.4.1`, `osmdroid 6.1.20` | `core/Device.kt`, `ui/OsmMap.kt` |
| Tema UI | `sawah` (bawaan), `white`, `dark` (kustom Compose, tanpa dynamic color) | `ui/Theme.kt` |

---

## 2. Arsitektur Tampilan & Navigasi

Aplikasi memiliki **13 rute navigasi** (di luar layar `LoginScreen` saat belum masuk), **5 tab bawah** (`Beranda`, `Laporan`, `Lapor`, `Antrian` dengan badge jumlah, `Akun`), dan **12 dialog/bottom sheet/picker**.

```mermaid
flowchart TD
    Auth{"Sesi Aktif?"}
    Login["LoginScreen (email, sandi, URL debug)"]
    Auth -- Tidak --> Login
    Auth -- Ya --> Tabs["MainScaffold (5 Tab Bawah + Pita Offline)"]

    Tabs --> Home["Beranda (home)"]
    Tabs --> Reports["Daftar Laporan (reports)"]
    Tabs --> Form["Form Laporan (form: baru/edit/perbaikan)"]
    Tabs --> Outbox["Antrian Unggah (outbox)"]
    Tabs --> Account["Akun (account)"]

    Home --> Verification["Validasi Laporan (verification)"]
    Home --> Map["Peta Laporan (map - osmdroid)"]
    Home --> Opts["Katalog OPT (opts) -> Detail OPT (opt/{id})"]
    Home --> Proposals["Usulan OPT (proposals)"]
    Home --> Notif["Notifikasi (notifications)"]
    Reports --> Detail["Detail Laporan (report/{id})"]
    Verification --> Detail
    Map --> Detail
    Account --> ChangePwd["Ganti Kata Sandi (change-password)"]
```

### Matriks Tampilan Berdasarkan Peran

- **Petugas murni (`petugas`):** hanya melihat laporan sendiri; tanpa kartu Validasi; peta berlabel **Peta Laporan Saya**.
- **Pengawas KSA (`petugas` + `operator` / `reports.verify`):** menampilkan kartu **Validasi Laporan** di Beranda, filter *Semua laporan / Laporan saya*, serta aksi Verifikasi/Tolak untuk laporan `Submitted` milik orang lain.
- **Dobel role Dinas TPHP (`petugas` + `viewer`):** menampilkan filter *Semua laporan / Laporan saya* dan label **Peta Laporan**, tanpa hak/kartu validasi; kolom **Instansi** tampil pada profil di layar Akun.
- **Peran non-petugas (`viewer`/`admin`/`operator`/`statistisi` tanpa `petugas`):** ditolak login di Android dan diarahkan memakai versi web.

---

## 3. Rekap Hasil Analisis Orkestra (Audit P0 / P1 / P2)

Audit dilakukan oleh dua worker paralel (`android-core-arch-auditor` dan `android-ui-ux-auditor`) pada salinan kode bersih (`git archive HEAD`), diikuti spot-check langsung oleh Leader.

### P0 — Kritis / Bloker
- **Tidak ada temuan P0 yang terkonfirmasi.** Token disimpan terenkripsi AES/GCM via Android Keystore (`SessionStore.kt`), rilis memaksa HTTPS (`network_security_config.xml`), ID berkas antrian divalidasi regex (cegah *path traversal*), dan idempotensi kirim ulang memakai `client_uuid`.
- Catatan spot-check: klaim `F01` (peta tanpa `mine=1`) diturunkan ke **P2** karena server Laravel (`ReportController::reportScope`) sudah memfilter petugas murni ke laporannya sendiri. Klaim `F07` (`mustChangePassword` tidak dikunci) bukan bug karena fitur wajib ganti sandi paksa resmi dihapus pada 18 Desember 2026 (`ba08772`).

### P1 — Penting
1. **Foto hilang dari cache saat edit diabaikan diam-diam** (`feature/ReportForm.kt:511-516`) — risiko laporan tersimpan tanpa foto yang diharapkan.
2. **Profil pengguna disimpan plaintext** di `SharedPreferences` (`core/SessionStore.kt:38, 65`) — hanya token yang dienkripsi Keystore.
3. **Layar Validasi tidak mengunci chip status ke `Submitted`** (`feature/ReportList.kt:66, 153-173`, `ui/AppRoot.kt:224`).
4. **Filter dan badge instansi (`BPS`/`Dinas TPHP`) belum ada** pada daftar/kartu laporan Android (`feature/ReportList.kt`, baru tampil di `Account.kt`).
5. **Laporan baru wajib foto saat disimpan sebagai draf** (`feature/ReportForm.kt:185-186`, `core/ReportDraft.kt:78-80`), tidak selaras dengan panduan pengguna.
6. **SLS belum di-prefetch** untuk kebutuhan offline (`core/Reference.kt:30-38`).
7. **Peta memotong hasil diam-diam** setelah 10 halaman / 1.000 laporan (`feature/MapReports.kt:39-50`).
8. **Dialog keluar akun belum membedakan antrian `QUEUED` vs `FAILED`** (`feature/Account.kt:126-146`).
9. **Aksesibilitas TalkBack** belum lengkap untuk penanda peta Osmdroid dan semantik state terpilih pada `PickerField`/`PickerRow`.
10. **Cakupan uji & build rilis**: belum ada unit test `SessionStore`, `PhotoProcessor`, dan `SyncWorker`; `isReturnDefaultValues = true` (`app/build.gradle.kts:61`); `proguard-rules.pro` minimal (hanya `-dontwarn okhttp3.internal.platform.**`).

### P2 — Opsional / Peningkatan UX
- Kirim `mine=1` eksplisit dari klien untuk petugas murni pada `ReportList.kt` dan `MapReports.kt` (pertahanan berlapis).
- Tambah clustering penanda, legenda status, dan tombol *locate me* pada peta.
- Perbaiki parsing zona waktu `formatDate` (`ui/Components.kt:473-485`), tambahkan tombol bersihkan tanggal kejadian opsional, konfirmasi buang pada form usulan OPT & lembar tindak lanjut, serta lengkapi fallback komoditas offline (`ubi_kayu`, `ubi_jalar`).
- Catatan orkestra: `AppRoot.kt:132` sudah memanggil `app.scheduleSync()` saat aplikasi dibuka/kembali online (tidak hanya saat sign-in), namun belum memakai `PeriodicWorkRequest`.

---

## 4. Cara Menampilkan / Menjalankan Aplikasi Android

Karena bukan Flutter, tampilan dijalankan melalui **Android Emulator** atau **HP Android fisik** (USB debugging):

- AVD tersedia di laptop ini: `Pixel_3a_API_34_extension_level_7_x86_64`
- APK debug hasil build: `apps/android/app/build/outputs/apk/debug/app-debug.apk`

```powershell
# 1. Jalankan emulator (opsional jika tidak pakai HP USB)
& "$env:LOCALAPPDATA\Android\Sdk\emulator\emulator.exe" -avd Pixel_3a_API_34_extension_level_7_x86_64

# 2. Teruskan port frontend Vite lokal (5173) ke emulator/HP
& "$env:LOCALAPPDATA\Android\Sdk\platform-tools\adb.exe" reverse tcp:5173 tcp:5173

# 3. Pasang APK debug dan jalankan
& "$env:LOCALAPPDATA\Android\Sdk\platform-tools\adb.exe" install -r "C:\laragon\www\new-jagapadi-3509\apps\android\app\build\outputs\apk\debug\app-debug.apk"
& "$env:LOCALAPPDATA\Android\Sdk\platform-tools\adb.exe" shell am start -n id.my.jagapadi.lapangan.debug/id.my.jagapadi.lapangan.MainActivity
```

Atau langsung buka folder `C:\laragon\www\new-jagapadi-3509\apps\android` di **Android Studio** untuk melihat pratinjau/layout Compose.

---

## 5. Rujukan Laporan Orkestra

- Laporan sintesis Conductor (audit Kotlin): `%TEMP%\orchestra\out-android-audit\FINAL-REPORT.md`
- Audit arsitektur & keamanan: `%TEMP%\orchestra\out-android-audit\android-core-arch-auditor.md`
- Audit UI/UX & inventarisasi layar: `%TEMP%\orchestra\out-android-audit\android-ui-ux-auditor.md`
- Laporan pembangunan Flutter (`apps/flutter`): `%TEMP%\orchestra\out-flutter-build\FINAL-REPORT.md`

---

## 6. Implementasi Aplikasi Flutter Baru (`apps/flutter`, Android + Web)

Atas permintaan pemilik sistem pada 19 Desember 2026, dibangun aplikasi **Flutter 3.44.8 / Dart 3.12.2** baru di `apps/flutter/` (berdampingan dengan `apps/android/` Kotlin `1.1.1` yang tetap utuh sebagai acuan):

- **Target platform:** Android (`id.my.jagapadi.lapangan.flutter`, `minSdk 26`) dan Web (`build/web/`).
- **Paritas fitur penuh:** 13 rute `GoRouter` + layar Login, 5 tab bawah (`Beranda`, `Laporan`, `Lapor`, `Antrian`, `Akun`), offline outbox `client_uuid`, peta OSM (`flutter_map`), GPS (`geolocator`), foto (`image_picker` berbasis bytes agar lintas-platform), 3 tema (`sawah`/`white`/`dark`), dukungan `petugas`, pengawas KSA (`petugas`+`operator`), dan dobel role Dinas TPHP (`petugas`+`viewer`) tanpa wajib ganti sandi paksa.
- **Perbaikan P1 terpasang di versi Flutter:** enkripsi token **dan** profil user via `FlutterSecureStorage`, filter & badge **Instansi (`BPS`/`Dinas TPHP`)**, kunci status `Submitted` pada layar Validasi, draf baru boleh tanpa foto, foto hilang saat edit memicu galat jelas, dialog keluar membedakan antrian `QUEUED` vs `FAILED`, tombol hapus tanggal kejadian opsional, indikator batas halaman peta (10 halaman / 1.000 laporan), dan parameter `mine: true` eksplisit bagi petugas murni.
- **Mode Offline-First (Login Online Saja):** login dan ganti kata sandi mewajibkan koneksi internet (`AppContainer.signIn`, `LoginScreen`, `ChangePasswordScreen`). Setelah masuk, sesi terenkripsi bertahan sehingga aplikasi dapat dibuka ulang offline langsung ke Beranda. Seluruh pembacaan pasca-login (referensi wilayah + SLS kecamatan tugas / opsi semua 31 kecamatan, katalog OPT, komoditas, fase tanam, metrik, daftar & detail laporan, peta, usulan OPT, notifikasi) memakai `OfflineCache` (`SharedPreferences`, terisolasi per `user.id`), dan 10 jenis aksi mutasi (`OutboxActionType`) otomatis masuk `OutboxStore` saat offline lalu disinkronkan FIFO otomatis ketika kembali online atau manual lewat kartu **Data Offline & Sinkronisasi** di menu **Akun**.
- **Verifikasi:** `flutter analyze` (`No issues found!`), `flutter test` (`35/35 passed`), `flutter build web --release` (`√ Built build\web`), dan `flutter build apk --debug` (`√ Built build\app\outputs\flutter-apk\app-debug.apk`).
- Lihat panduan lengkap di [`apps/flutter/README.md`](../apps/flutter/README.md).
