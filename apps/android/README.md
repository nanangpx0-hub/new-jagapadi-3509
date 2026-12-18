# JAGAPADI Lapangan (Android)

Aplikasi Android native (Kotlin + Jetpack Compose) untuk role **petugas**, baik petugas BPS maupun petugas Dinas TPHP, termasuk pengawas KSA (petugas + operator) yang juga bisa memvalidasi laporan. Akun dobel role (petugas + viewer) dapat melihat laporan sendiri sekaligus laporan terverifikasi kabupaten tanpa hak validasi. Memakai API Laravel yang sama dengan versi web.

## Membangun

Butuh JDK 17 dan Android SDK 36. Buat `local.properties` berisi `sdk.dir=...` (tidak ikut git).

```powershell
$env:JAVA_HOME = 'C:\jdk-17.0.0.1'
.\gradlew assembleDebug testDebugUnitTest
```

APK: `app/build/outputs/apk/debug/app-debug.apk`.

### APK rilis

```powershell
.\gradlew assembleRelease
```

APK: `app/build/outputs/apk/release/app-release.apk`. Penandatanganan memakai `keystore.properties` di folder ini (tidak ikut git) dengan isi `storeFile`, `storePassword`, `keyAlias`, dan `keyPassword`. Tanpa berkas itu, APK yang dihasilkan belum bertanda tangan dan tidak bisa dipasang.

**Cadangkan kunci rilis dan `keystore.properties` di tempat aman, terpisah dari komputer ini.** Bila hilang, versi berikutnya tidak bisa dipasang sebagai pembaruan; aplikasi harus dihapus dulu, dan antrian laporan yang belum terkirim ikut hilang. Naikkan `versionCode` setiap rilis.

Sidik jari SHA-256 sertifikat rilis: `5c80bc42edcf1c2bf2687c4b9466dc334786ada05d7cd398f496d14b72191df6`

## Alamat server

| Build | Alamat |
|---|---|
| debug | Bawaan `http://127.0.0.1:5173` lewat `adb reverse`. Bisa diganti di layar login. |
| release | `https://jagapadi.my.id` (tetap, hanya HTTPS) |

Emulator maupun HP lewat kabel USB: jalankan `adb reverse tcp:5173 tcp:5173` setiap kali perangkat disambungkan.
Jangan pakai `10.0.2.2` di emulator: jaringan virtualnya pernah merusak respons besar (daftar SLS, foto).
Port Vite (5173) dipakai, bukan 8000, karena foto katalog OPT (`/opt/foto`) disajikan oleh aplikasi web.

## Struktur

- `core/` — model, klien API, sesi terenkripsi, antrian offline, GPS, foto
- `ui/` — tema, komponen bersama, peta, navigasi
- `feature/` — satu berkas per layar

## Perilaku penting

- Laporan baru selalu masuk antrian (`filesDir/outbox`) lalu dikirim. `client_uuid` mencegah laporan ganda saat dikirim ulang.
- Server hanya menyimpan satu token per akun: masuk di perangkat lain membuat sesi di HP berakhir. Antrian tetap aman sampai masuk lagi.
- `assets/kamus.json` adalah salinan `apps/web/src/lib/kamus.generated.json`; salin ulang bila kamus berubah.
