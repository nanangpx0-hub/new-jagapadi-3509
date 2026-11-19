# Prompt: Hapus "Takaran", "Satuan takaran", dan "Cara aplikasi" dari Form Laporan Pupuk

> Untuk dijalankan oleh AI agent coding. Repo: `C:\laragon\www\new-jagapadi-3509` (monorepo: `apps/api` Laravel 11 +
> PostgreSQL, `apps/web` React + Vite + TanStack Query, PWA offline). Halaman: `http://jagapadi.test/reports/new`,
> Jenis laporan = **Pupuk** (`reportType === 'fertilizer'`).

## Tujuan

Di form laporan baru/edit jenis **Pupuk**, tiga isian berikut **dihapus** dan tidak lagi wajib:

| Label di form | Field API | Kolom DB (`report_fertilizer_details`) |
|---|---|---|
| Takaran * | `fertilizer_detail.dosage_amount` | `dosage_amount` decimal(10,2) **NOT NULL default 0** |
| Satuan takaran * | `fertilizer_detail.dosage_unit` | `dosage_unit` varchar(50) **NOT NULL** (tanpa default) |
| Cara aplikasi | `fertilizer_detail.application_method` | `application_method` varchar(100) nullable |

Yang **tetap** ada di form Pupuk: **Jenis pupuk \*** (`fertilizer_type`) dan **Ketersediaan** (`availability_status`).

**Jangan hapus kolom database.** Laporan lama sudah berisi takaran/cara aplikasi dan harus tetap tampil di detail
laporan serta ekspor. Kolom dibuat nullable saja.

## Lokasi kode (sudah dicek)

### Frontend — `apps/web/src/components/ReportForm.tsx`

| Baris (perkiraan) | Isi |
|---|---|
| 143–147 | State `fertDosage`, `fertUnit` (default `'kg/ha'`), `fertMethod` |
| 309–318 | `domainPayload()` case `'fertilizer'` mengirim `dosage_amount`, `dosage_unit`, `application_method` |
| 535–538 | Validasi kirim: `'Isi takaran pupuk.'` dan `'Pilih satuan takaran.'` |
| 672–693 | JSX: input `fert_dosage` (Takaran \*), select `fert_unit` (Satuan takaran \*), select `fert_method` (Cara aplikasi) |

Lainnya:
- `apps/web/src/lib/types.ts` ±baris 128–130 — `dosage_amount: number | string; dosage_unit: string;` (wajib)
  `application_method?: string | null;`
- `apps/web/src/pages/ReportDetailPage.tsx` ±baris 428–429 — `<Detail label="Takaran" ...>` dan
  `<Detail label="Cara aplikasi" ...>`.

### Backend — `apps/api`

| File | Baris (perkiraan) | Isi |
|---|---|---|
| `app/Http/Controllers/Api/ReportController.php` (store) | 337–339 | `dosage_amount` & `dosage_unit` `Rule::requiredIf($fertilizerReq)`; `dosage_unit in:kg/ha,liter/ha,kuintal/ha,kg`; `application_method in:Tebar,Kocor,Semprot,Benam` |
| `app/Http/Controllers/Api/ReportController.php` (update) | 477–479 | ketiganya `sometimes nullable` |
| `app/Services/ReportService.php` | 302–313 | `createDomainDetails()` — fallback `dosage_amount ?? 0`, `dosage_unit ?? 'kg/ha'` |
| `app/Services/ReportService.php` | ±423–429 | `deleteDomainDetails()` — **update menghapus detail pupuk lalu membuat ulang dari payload** |
| `app/Http/Controllers/Api/PhenomenonController.php` | ±937 | `detailSummary()` pupuk = `fertilizer_type.' '.dosage_amount.' '.dosage_unit` |
| `app/Console/Commands/UjiDummyCommand.php` | 591–593 | data uji mengisi ketiga field |
| `database/seeders/BusinessScenarioSeeder.php` | 31–33 | skenario mengisi ketiga field |
| `tests/Feature/RemainingDomainsTest.php` | 40–42, 133, 164–167 | payload memakai `dosage_amount`; assert `dosage_unit === 'kg/ha'` |
| `database/migrations/2026_11_09_000003_create_remaining_report_detail_tables.php` | 17–19 | definisi kolom |

## ⚠️ Jebakan utama: edit laporan lama menimpa takaran

`ReportService` saat **update** memanggil `deleteDomainDetails()` lalu membuat ulang `ReportFertilizerDetail` dari
payload. Bila form tidak lagi mengirim `dosage_amount`/`dosage_unit`/`application_method`, maka **mengedit laporan
Pupuk lama akan menghapus takaran aslinya** (jadi 0 / `kg/ha` / null). Ini harus dicegah — lihat langkah 3.

## Langkah implementasi

1. **Database — migrasi baru** (mis. `2026_11_19_000001_make_fertilizer_dosage_nullable.php`):
   - `dosage_amount` → nullable, hapus default 0; `dosage_unit` → nullable. `application_method` sudah nullable.
   - Jangan ubah data lama. `down()` mengembalikan NOT NULL dengan mengisi null → `0` / `'kg/ha'` dulu.
   - PostgreSQL: pakai `$table->decimal('dosage_amount', 10, 2)->nullable()->default(null)->change();` dan
     `$table->string('dosage_unit', 50)->nullable()->change();` (Laravel 11 mendukung `change()` tanpa dbal).

2. **Validasi `ReportController::store()`** (±337–339): ubah ketiganya menjadi opsional
   (`['sometimes', 'nullable', 'numeric', 'min:0']`, `['sometimes', 'nullable', 'string', 'max:50', 'in:...']`,
   `['sometimes', 'nullable', 'string', 'max:100', 'in:...']`). Pertahankan daftar `in:` agar klien lama / draf
   offline yang masih mengirim nilai tetap tervalidasi. `fertilizer_type` tetap `requiredIf`.

3. **`ReportService`** — lindungi nilai lama saat update:
   - `createDomainDetails()`: hapus fallback palsu → `'dosage_amount' => $d['dosage_amount'] ?? null`,
     `'dosage_unit' => $d['dosage_unit'] ?? null`.
   - Di jalur update (sebelum `deleteDomainDetails()`), bila laporan bertipe pupuk dan payload
     `fertilizer_detail` **tidak memuat key** `dosage_amount` / `dosage_unit` / `application_method`, salin nilai
     dari detail lama ke `$data['fertilizer_detail']` (pakai `array_key_exists`, bukan `isset`, supaya `null`
     eksplisit tetap bisa mengosongkan). Alternatif yang setara: ubah update detail pupuk menjadi
     `updateOrCreate` + merge, bukan delete-recreate. Pilih salah satu dan jelaskan di changelog.

4. **`PhenomenonController::detailSummary()`** (±937): susun ringkasan pupuk tanpa spasi/angka kosong, mis.
   `trim($type.' '.($amount !== null ? $amount.' '.$unit : ''))` — laporan baru cukup menampilkan jenis pupuk.
   Cek juga ekspor CSV/XLSX yang memakai `detailSummary()` agar tidak muncul "Urea  " atau "Urea 0 kg/ha".

5. **Frontend `ReportForm.tsx`**:
   - Hapus state `fertDosage`, `fertUnit`, `fertMethod` (±143–147), JSX ketiga isian (±672–693), dan dua pesan
     validasi (±537–538). Rapikan grid: tersisa Jenis pupuk + Ketersediaan dalam `sm:grid-cols-2`.
   - `domainPayload()` case `'fertilizer'`: kirim hanya `fertilizer_type`, `availability_status`, dan
     `related_opt_id` bila ada. **Jangan** kirim key takaran sama sekali (supaya langkah 3 mempertahankan nilai lama
     saat edit).
   - Draf offline (IndexedDB) yang sudah berisi takaran akan tetap dikirim apa adanya → backend tetap menerima
     karena validasi masih nullable. Tidak perlu migrasi IndexedDB; cukup verifikasi.

6. **`types.ts`**: `dosage_amount?: number | string | null; dosage_unit?: string | null;`.

7. **`ReportDetailPage.tsx`** (±428–429): tampilkan **Takaran** hanya bila `dosage_amount` bukan null/0-dari-fallback
   lama *dan* `dosage_unit` ada; tampilkan **Cara aplikasi** hanya bila terisi. Laporan lama tetap menampilkan
   datanya; laporan baru tidak menampilkan baris kosong.

8. **Data uji & seeder**: `UjiDummyCommand` (591–593) dan `BusinessScenarioSeeder` (31–33) boleh tetap mengisi
   takaran (mewakili data lama) **atau** dihapus — pilih yang membuat skenario uji paling realistis dan catat
   alasannya. `HASIL-UJI-DUMMY-*.md` tidak perlu diregenerasi kecuali uji dijalankan ulang.

9. **Tipe bersama**: jalankan `npm run sync-types` bila skrip tersedia dan berhasil, agar
   `packages/shared/src/api-types.d.ts` (±2950–2954, 3171–3173) ikut nullable. Bila gagal (mis. butuh server),
   catat sebagai keterbatasan, jangan edit file hasil generate secara manual.

## Test yang wajib ditambah / disesuaikan

`tests/Feature/RemainingDomainsTest.php` (atau file baru `FertilizerReportTest.php`):
1. **Kirim laporan pupuk tanpa takaran** (`fertilizer_type` + `availability_status` saja, `action=submit` dengan
   foto & GPS sesuai aturan submit) → 201, `dosage_amount` & `dosage_unit` **null** (bukan 0 / `kg/ha`).
2. **Edit laporan pupuk lama tidak menghapus takaran**: buat laporan dengan `dosage_amount=250, dosage_unit=kg/ha,
   application_method=Tebar`; `PUT` dengan `fertilizer_detail` tanpa ketiga key (mis. ganti `availability_status`)
   → ketiga nilai lama tetap.
3. **Null eksplisit tetap bisa mengosongkan** (bila memilih pendekatan `array_key_exists`).
4. Sesuaikan assert lama `assertSame('kg/ha', ...dosage_unit)` (±167) → kini `null`.
5. Klien lama yang masih mengirim `dosage_unit` di luar daftar `in:` tetap ditolak 422.

## Catatan worktree

Saat prompt ini ditulis ada perubahan belum di-commit (katalog OPT: `OptController`, `OptProposalController`,
`OptsPage.tsx`, `OptFormModal.tsx`, migrasi foto OPT, dll.). **Jangan revert, stash, atau commit file-file itu.**
Sentuh hanya file yang diperlukan tugas ini. Jangan commit kecuali diminta.

## Verifikasi (wajib, jalankan sendiri)

1. Backend:
   ```bash
   cd apps/api && php artisan migrate --force
   php artisan test --filter="RemainingDomainsTest|FertilizerReportTest|ReportLifecycleTest|PhenomenonTest"
   vendor/bin/pint --test && vendor/bin/phpstan analyse --no-progress
   ```
2. Web:
   ```bash
   cd apps/web && npx tsc --noEmit && npm run lint && npx vitest run && npm run build
   ```
   (`jagapadi.test` melayani `apps/web/dist`, jadi **build wajib** sebelum uji manual.)
3. Uji manual di `http://jagapadi.test/reports/new` (login petugas, Ctrl+F5 bila service worker menyimpan versi lama):
   - Pilih **Pupuk**: hanya tampil *Jenis pupuk \** dan *Ketersediaan*; tidak ada Takaran, Satuan takaran, Cara aplikasi.
   - Simpan draf & kirim laporan pupuk tanpa takaran → berhasil; tab Network: payload `fertilizer_detail` tanpa
     `dosage_*` / `application_method`.
   - Buka detail laporan baru: tidak ada baris "Takaran" / "Cara aplikasi" kosong.
   - Buka & edit laporan pupuk **lama** yang punya takaran → simpan → detail masih menampilkan takaran & cara aplikasi lama.
   - Rekap Fenomena / ekspor CSV: ringkasan pupuk baru tidak berisi "0 kg/ha" atau spasi ganda.
   - Cek lebar ponsel (375 px): grid dua isian rapi.

## Dokumentasi

Tambahkan entri `[UI-7]` di `docs/bps/CHANGELOG-BPS.md` (format sama dengan entri lain: Status, Masalah,
Perubahan Backend/Database/Frontend/Konfigurasi, API, Test, Cara verifikasi manual, Catatan/Keterbatasan), termasuk
perubahan kontrak API: `fertilizer_detail.dosage_amount` & `dosage_unit` tidak lagi wajib saat kirim.
