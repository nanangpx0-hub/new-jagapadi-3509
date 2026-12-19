# Prompt: Hapus "Konteks Statistik BPS (Opsional)" dari Form Laporan Hama & Penyakit

> **Diperluas 2026-11-18:** blok ini sekarang dihapus untuk **semua** jenis laporan, bukan hanya
> Hama & Penyakit. Bagian "tetap tampil untuk jenis lain" di bawah tidak berlaku lagi.
> Lihat entri `[UI-1]` di `docs/bps/CHANGELOG-BPS.md`.

> Untuk dijalankan oleh AI agent coding. Repo: `C:\laragon\www\new-jagapadi-3509` (monorepo: `apps/api` Laravel, `apps/web` React + Vite + TanStack Query). Halaman: `http://jagapadi.test/reports/new`.

## Tujuan

Di formulir laporan baru/edit, saat **Jenis laporan = "Hama & Penyakit"** (`reportType === 'pest'`), blok **"Konteks Statistik BPS (Opsional)"** tidak boleh tampil lagi. Untuk jenis laporan lain (Irigasi, Pupuk, Panen, Cuaca, Alsintan), blok itu **tetap tampil seperti sekarang**.

Ini perubahan UI saja. **Jangan** ubah skema database, migrasi, validasi `ReportController`, atau `ReportService`: field `commodity`, `ksa_segment_code`, `ksa_phase`, `statistical_impacts` tetap nullable di backend dan tetap dipakai jenis laporan lain.

## Lokasi kode (sudah dicek)

File utama: `apps/web/src/components/ReportForm.tsx`

| Baris (perkiraan) | Isi |
|---|---|
| 133–137 | State `commodity`, `ksaSegment`, `ksaPhase`, `impacts` |
| 210–223 | `commoditiesQuery` dan `ksaPhasesQuery` (`ksaCommodity = commodity \|\| harvestCommodity \|\| 'padi'`) |
| 343–361 | `buildPayload()` mengirim `commodity`, `ksa_segment_code`, `ksa_phase`, `statistical_impacts` |
| 1036–1106 | Blok JSX `{/* Konteks Statistik BPS */}`, yaitu `<div className="mt-5 rounded-md border ...">` yang berisi judul "Konteks Statistik BPS (Opsional)", select Komoditas (`id="commodity"`), Kode Segmen KSA, Fase Amatan KSA, dan tombol Dampak Indikator BPS |
| 1108 | `{reportType === 'pest' ? ( ...` (field khusus hama dimulai di sini) |
| 1229–1238 | Select **Komoditas** khusus hama (`id="crop_type"`, state `cropType`: padi/jagung/kedelai/cabai/lainnya) |

Label jenis laporan: `apps/web/src/lib/types.ts`, baris 260–261 (`REPORT_TYPE_LABEL.pest = 'Hama & Penyakit'`).

Halaman detail `apps/web/src/pages/ReportDetailPage.tsx` (baris 324–339) sudah menyembunyikan panel "Konteks Statistik BPS" bila semua field kosong. **Tidak perlu diubah.**

## Langkah implementasi

1. **Sembunyikan blok untuk pest.** Bungkus blok JSX baris ±1036–1106 dengan kondisi `reportType !== 'pest'`:
   ```tsx
   {reportType !== 'pest' && (
     <div className="mt-5 rounded-md border border-garis bg-panel2/60 p-4">
       ...isi lama tidak diubah...
     </div>
   )}
   ```
   Periksa juga jarak atas: blok pest di baris 1108 memakai `mt-4`. Pastikan tampilannya tetap rapi saat blok BPS hilang (tidak menempel ke fieldset "Jenis laporan"). Ubah ke `mt-5` hanya bila perlu.

2. **Jangan kirim nilai BPS basi untuk pest.** User bisa mengisi blok BPS di jenis lain lalu pindah ke "Hama & Penyakit", atau mengedit laporan pest lama yang sudah punya nilai KSA. Di `buildPayload()`, khusus `reportType === 'pest'`:
   - `ksa_segment_code: null`, `ksa_phase: null`, `statistical_impacts: null`.
   - `commodity`: isi dari `cropType` agar laporan hama tetap terhubung ke perhitungan fenomena PDRB (`PdrbPhenomenonService` memfilter `reports.commodity`). Isi **hanya bila** kode itu ada di `commoditiesQuery.data` (`item.code`); selain itu (mis. `'lainnya'`) kirim `null`. Alasannya: backend memvalidasi `commodity` lewat `commodityRules()` terhadap tabel referensi, jadi kode yang tidak dikenal akan ditolak dengan 422.
   - Contoh:
     ```ts
     const isPest = reportType === 'pest';
     const knownCommodity = (code: string) =>
       (commoditiesQuery.data ?? []).some((c) => c.code === code) ? code : null;
     ...
     commodity: isPest ? knownCommodity(cropType) : (commodity || null),
     ksa_segment_code: isPest ? null : (ksaSegment || null),
     ksa_phase: isPest ? null : (ksaPhase || null),
     statistical_impacts: isPest ? null : (impacts.length ? impacts : null),
     ```
   - Cek `ReportService::update` (±baris 774): field ini di-update bila key-nya ada di payload. Mengirim `null` untuk laporan pest saat edit akan mengosongkan nilai lama. Itu perilaku yang diinginkan.

3. **Draf offline / IndexedDB.** Cari pemakaian `buildPayload` / penyimpanan draf lokal (`localDraftId`, `apps/web/src/lib/api.ts`, modul offline-queue bila ada). Pastikan draf pest yang dipulihkan tidak menampilkan atau mengirim lagi nilai KSA lama. Karena payload sudah dinormalisasi di langkah 2, cukup verifikasi; jangan tambah logika baru bila tidak perlu.

4. **Jangan hapus** state, query, atau import yang masih dipakai jenis laporan lain (`listKsaPhases`, `commoditiesQuery`, `ksaPhasesQuery`, dsb.). `ksaPhasesQuery` boleh diberi `enabled: reportType !== 'pest'` untuk menghemat request, tetapi opsional.

## Catatan worktree

Saat prompt ini ditulis, ada perubahan belum di-commit di `apps/web/src/lib/api.ts` dan beberapa file backend (fitur PDRB subkategori). **Jangan revert, jangan stash, jangan commit file-file itu.** Sentuh hanya file yang diperlukan tugas ini (utamanya `ReportForm.tsx`). Jangan commit kecuali diminta.

## Verifikasi (wajib, jalankan sendiri)

1. Type-check dan lint web:
   ```bash
   cd apps/web && npx tsc --noEmit && npm run lint
   ```
   (Sesuaikan dengan script di `apps/web/package.json` bila namanya berbeda.)
2. Tes backend tetap hijau (tidak ada perubahan backend, ini hanya guard regresi):
   ```bash
   cd apps/api && php artisan test --filter="BpsContextTest|KsaPhaseTest|PdrbPhenomenonTest"
   ```
3. Uji manual di browser `http://jagapadi.test/reports/new` (login sebagai petugas pelapor):
   - Pilih **Hama & Penyakit**: blok "Konteks Statistik BPS (Opsional)" **tidak tampil**. Field OPT, Komoditas (crop_type), dan lainnya tetap normal.
   - Pilih **Panen / Irigasi / Pupuk / Cuaca / Alsintan**: blok itu **tetap tampil**.
   - Isi Segmen KSA di jenis "Panen", lalu pindah ke "Hama & Penyakit" dan simpan sebagai draf. Lewat tab Network, pastikan payload berisi `ksa_segment_code: null`, `ksa_phase: null`, `statistical_impacts: null`, dan `commodity` = kode crop_type (mis. `"padi"`).
   - Buka detail laporan pest tersebut: panel "Konteks Statistik BPS" hanya muncul bila `commodity` terisi, dan isinya hanya Komoditas (tanpa segmen atau fase).
   - Cek tampilan lebar ponsel (375 px): jarak antar-bagian rapi.

## Definisi selesai

- Blok "Konteks Statistik BPS (Opsional)" hilang khusus untuk jenis laporan Hama & Penyakit, baik saat membuat maupun mengedit laporan.
- Jenis laporan lain tidak berubah.
- Payload pest tidak membawa nilai KSA/dampak yang basi; `commodity` diturunkan dari `crop_type` bila kodenya valid.
- `tsc`, lint, dan tes backend terkait lulus. Laporkan hasil verifikasi apa adanya, termasuk bila ada yang gagal.
