# CHANGELOG-BPS — Log Kronologis Implementasi Rekomendasi BPS 3509

Dokumen ini mencatat setiap tugas (P0-1 … P3-5) yang dikerjakan sesuai
`docs/ANALISIS-BPS-3509-2026-11-18.md`. Setiap entri ditulis **setelah** tugas
lulus verifikasi dan **sebelum** commit.

Format entri mengikuti instruksi perintah: Status, Masalah yang diselesaikan,
Perubahan (Backend/Database/Frontend/Konfigurasi), API, Test, Cara verifikasi
manual, Catatan/Keterbatasan.

---

## [BPS-000] Baseline dan Kerangka Dokumentasi — 2026-11-18

**Status:** DONE
**Masalah yang diselesaikan:** Menyiapkan titik awal yang terverifikasi sebelum mengubah kode, serta
kerangka dokumentasi dan pusat konfigurasi metodologi BPS (sesuai ATURAN WAJIB #4).
**Perubahan:**
- Backend: tidak ada perubahan logika; hanya penambahan `apps/api/config/bps.php`.
- Database: tidak ada.
- Frontend: tidak ada.
- Konfigurasi: `apps/api/config/bps.php` (semua nilai metodologi berlabel "default sementara" + komentar KONFIRMASI BPS).
**API:** tidak ada endpoint baru.
**Test:** baseline backend — `composer lint` lulus; `composer analyse` 0 error; `composer test` **63 lulus, 0 gagal (332 assertions)**. Frontend — `npm run sync-types` lulus; `npm run typecheck` 0 error; `npm run lint` 0 error/warning; `npm run test` **3/3 lulus**; `npm run build` lulus.
**Cara verifikasi manual:** jalankan seluruh perintah verifikasi di atas dari root monorepo.
**Catatan/Keterbatasan:** Pada pengukuran awal, `HealthCheckTest` sempat gagal (503) karena server Redis tidak berjalan di lingkungan lokal. Redis subsequently dijalankan (`C:\laragon\bin\redis\redis-x64-5.0.14.1\redis-server.exe`) sehingga baseline hijau. Ini adalah masalah lingkungan, bukan kode. Semua nilai metodologi di `config/bps.php` menunggu konfirmasi BPS 3509 (lihat `KONFIRMASI-METODOLOGI.md`).

---
