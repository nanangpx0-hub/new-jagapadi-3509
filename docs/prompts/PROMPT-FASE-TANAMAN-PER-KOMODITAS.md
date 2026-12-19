# Prompt: Fase Tanaman Mengikuti Komoditas pada Laporan Hama & Penyakit

> Untuk dijalankan oleh AI agent coding. Repo: `C:\laragon\www\new-jagapadi-3509` (monorepo: `apps/api` Laravel 11 + Spatie Permission, `apps/web` React + Vite + TanStack Query). Halaman: `http://jagapadi.test/reports/new`, jenis laporan **Hama & Penyakit** (`reportType === 'pest'`).

## Tujuan

Pilihan dropdown **Fase tanaman** (`id="crop_phase"`) harus mengikuti **Komoditas** (`id="crop_type"`):

- Komoditas = Padi → pilihan fase tanaman padi.
- Komoditas = Jagung → pilihan fase tanaman jagung.
- Begitu juga untuk Kedelai dan Cabai. "Lainnya" memakai fase umum.

Saat ini pilihan fase sama untuk semua komoditas: `vegetatif / generatif / panen`, ditulis keras di JSX.

## Kondisi kode saat ini (sudah dicek)

| Lokasi | Isi |
|---|---|
| `apps/web/src/components/ReportForm.tsx` ±107 | `const [cropType, setCropType] = useState(report?.pestDetail?.crop_type ?? 'padi')` |
| `ReportForm.tsx` ±111 | `const [cropPhase, setCropPhase] = useState(report?.pestDetail?.crop_phase ?? '')` |
| `ReportForm.tsx` ±274 | payload pest: `...(cropPhase ? { crop_phase: cropPhase } : {})` |
| `ReportForm.tsx` ±1238–1246 | `<select id="crop_type">`: padi, jagung, kedelai, cabai, lainnya |
| `ReportForm.tsx` ±1252–1259 | `<select id="crop_phase">`: opsi hard-coded vegetatif / generatif / panen |
| `apps/api/app/Http/Controllers/Api/ReportController.php` 307 (store) & 449 (update) | `'pest_detail.crop_phase' => ['sometimes','nullable','string','max:50']` (belum ada validasi isi) |
| `apps/api/app/Services/ReportService.php` 512 & 833 | menyimpan `crop_phase` apa adanya ke `report_pest_details.crop_phase` (`string(50)`) |
| `apps/web/src/pages/ReportDetailPage.tsx` ±370 | menampilkan `report.pestDetail.crop_phase` mentah |
| `UjiDummyCommand.php` 558/911/1000, `ReportDummySeeder.php` 101 | data dummy memakai `vegetatif`, `generatif`, `panen` |

**Jangan pakai tabel `ksa_phases`.** Tabel itu berisi *fase amatan segmen KSA* (Persiapan Lahan, Bera, Bukan Sawah, Puso, dst.), bukan fase pertumbuhan tanaman untuk pengamatan OPT. Fase tanaman dibuat sebagai referensi terpisah, tetapi **pola** `ksa_phases` boleh ditiru, yaitu migrasi, model `KsaPhase`, `KsaPhaseSeeder`, endpoint `ReferenceController::ksaPhases`, route `v1/reference/ksa-phases`, fungsi `listKsaPhases` di `apps/web/src/lib/api.ts`, dan tes `tests/Feature/KsaPhaseTest.php`.

## Desain yang harus diterapkan

### 1. Tabel referensi `crop_phases` (backend)

Migrasi baru `create_crop_phases_table`:

| Kolom | Tipe |
|---|---|
| `id` | id |
| `commodity` | string(50), cocok dengan `commodities.code` |
| `code` | string(50), slug yang disimpan di `report_pest_details.crop_phase` |
| `label` | string(80) |
| `sort_order` | unsignedSmallInteger |
| `is_active` | boolean, default `true` |
| timestamps | |

Unique `['commodity','code']`, index `['commodity','is_active','sort_order']`. Buat model `App\Models\CropPhase` (`declare(strict_types=1)`, `$fillable`, cast `is_active`).

### 2. Seeder `CropPhaseSeeder` (daftarkan di `DatabaseSeeder` setelah `KsaPhaseSeeder`)

Gunakan `updateOrCreate` berdasarkan `['commodity','code']`. Tulis docblock bahwa daftar ini **default sementara** dan perlu dikonfirmasi ke POPT/Dinas Pertanian Jember, sama seperti catatan di `KsaPhaseSeeder`.

| commodity | code → label (urutan = sort_order) |
|---|---|
| `padi` | `persemaian` → Persemaian · `vegetatif_awal` → Vegetatif Awal (Anakan Aktif) · `anakan_maksimum` → Anakan Maksimum · `primordia_bunting` → Primordia / Bunting · `berbunga` → Berbunga · `pemasakan` → Pemasakan (Masak Susu – Kuning) · `panen` → Masak Penuh / Panen |
| `jagung` | `vegetatif_awal` → Vegetatif Awal (VE–V6) · `vegetatif_akhir` → Vegetatif Akhir (V7–VT) · `berbunga` → Berbunga / Keluar Rambut (R1) · `pengisian_biji` → Pengisian Biji (R2–R4) · `panen` → Masak Fisiologis / Panen (R5–R6) |
| `kedelai` | `vegetatif` → Vegetatif (VE–Vn) · `berbunga` → Berbunga (R1–R2) · `pembentukan_polong` → Pembentukan Polong (R3–R4) · `pengisian_biji` → Pengisian Biji (R5–R6) · `panen` → Pemasakan / Panen (R7–R8) |
| `cabai` | `persemaian` → Persemaian · `vegetatif` → Vegetatif · `berbunga` → Berbunga · `pembentukan_buah` → Pembentukan Buah · `panen` → Panen |
| `lainnya` | `vegetatif` → Vegetatif · `generatif` → Generatif · `panen` → Panen |

### 3. Endpoint `GET /api/v1/reference/crop-phases?commodity=padi`

- Tambahkan method `cropPhases(Request $request)` di `ReferenceController`, meniru `ksaPhases`. Respons: `{status:'ok', data:[{code,label,sort_order}], meta:{commodity,total}}`, hanya baris `is_active`, urut `sort_order`.
- Bila komoditas tidak punya baris (mis. `tembakau`), kembalikan daftar `lainnya` dan isi `meta.fallback = true`.
- Route di grup `v1/reference` dengan middleware `permission:reference-data.view` dan nama `reference.crop-phases`. Pastikan role pelapor (petugas lapangan) memiliki permission ini di `RolePermissionSeeder`. Bila ternyata tidak, pakai middleware yang sama dengan endpoint pembuatan laporan agar pelapor tidak terkena 403.
- Perbarui `packages/shared/openapi.json` dan `packages/shared/src/api-types.d.ts` bila repo punya script generatornya. Kalau tidak ada, tambahkan manual mengikuti entri `ksa-phases`.

### 4. Validasi `pest_detail.crop_phase` (backend)

Di `ReportController` store (307) dan update (449), ganti rule menjadi `[...,'string','max:50', closure]`, meniru `ksaPhaseRules`:

- Kosong/null → lolos.
- **Nilai lama** `vegetatif`, `generatif`, `panen` → selalu lolos (backward compatible untuk data lama dan data dummy).
- Selain itu nilai harus ada di `crop_phases` (`code`, `is_active`) untuk `pest_detail.crop_type`. Bila komoditas tersebut tidak punya baris, cek terhadap `lainnya`. Komoditas default `padi` bila `crop_type` kosong, sesuai default di `ReportService` (`$p['crop_type'] ?? 'padi'`).
- Untuk update tanpa `crop_type` di request, ambil `crop_type` dari `pestDetail` laporan yang sedang diubah.
- Pesan galat (Bahasa Indonesia): `Fase tanaman {value} tidak dikenal untuk komoditas {commodity}.`

### 5. Frontend `ReportForm.tsx`

- Tambahkan di `apps/web/src/lib/api.ts`: `export interface CropPhaseItem { code: string; label: string; sort_order: number }` dan `listCropPhases(commodity)` yang memanggil endpoint baru (tiru `listKsaPhases`).
- Query:
  ```ts
  const cropPhasesQuery = useQuery({
    queryKey: ['crop-phases', cropType],
    queryFn: () => listCropPhases(cropType),
    enabled: reportType === 'pest',
    staleTime: 5 * 60_000,
  });
  ```
- **Fallback offline.** App ini mendukung draf offline (`saveDraft` di `../offline/database`) dan cache TanStack Query **tidak** dipersist. Buat konstanta `CROP_PHASE_FALLBACK: Record<string, {code:string;label:string}[]>` yang isinya sama dengan seeder, misalnya di `apps/web/src/lib/cropPhases.ts`. Pakai konstanta ini bila `cropPhasesQuery.data` belum tersedia atau gagal dimuat, sehingga dropdown tidak pernah kosong. Komoditas tak dikenal memakai `CROP_PHASE_FALLBACK.lainnya`.
- Render `<select id="crop_phase">` dari `phaseOptions` (data query atau fallback), bukan opsi hard-coded.
- **Reset saat komoditas berganti.** Di handler `onChange` `crop_type` (jangan pakai `useEffect` yang ikut berjalan saat mount mode edit), panggil `setCropPhase('')` bila fase terpilih tidak ada di daftar komoditas baru.
- **Mode edit / nilai lama.** Bila laporan lama punya `crop_phase` yang tidak ada di daftar (mis. `generatif` pada padi), tampilkan tetap sebagai opsi tambahan berlabel `"{Label} (data lama)"`. Jangan diam-diam menghapus nilainya.

### 6. Tampilan detail

Di `ReportDetailPage.tsx` ±370, tampilkan **label** fase, bukan kode. Ambil dari `CROP_PHASE_FALLBACK[crop_type]`, atau dari query `listCropPhases` bila diinginkan. Bila tidak ditemukan, tampilkan kode apa adanya. Kode lama `vegetatif`/`generatif`/`panen` dikapitalisasi.

### 7. Hal yang tidak boleh diubah

- Kolom `report_pest_details.crop_phase` tetap `string(50)`, tanpa migrasi ubah kolom dan tanpa migrasi data lama.
- `ksa_phases`, `ksaPhaseRules`, dan blok Konteks Statistik BPS tidak disentuh.
- `UjiDummyCommand` / `ReportDummySeeder` tidak wajib diubah karena nilai lamanya tetap valid. Boleh diperbarui ke kode baru bila sederhana.

## Tes

Buat `apps/api/tests/Feature/CropPhaseTest.php` (tiru gaya `KsaPhaseTest.php`):

1. Endpoint mengembalikan daftar padi ≠ daftar jagung, urut `sort_order`.
2. Komoditas tanpa baris → daftar `lainnya` dengan `meta.fallback = true`.
3. Submit laporan pest `crop_type=padi`, `crop_phase=anakan_maksimum` → 201/200.
4. Submit `crop_type=jagung`, `crop_phase=anakan_maksimum` → 422 pada `pest_detail.crop_phase`.
5. Nilai lama `crop_phase=generatif` untuk padi → diterima.
6. Update laporan pest tanpa `crop_type` di request → validasi memakai `crop_type` tersimpan.

## Catatan worktree

Saat prompt ini ditulis, ada perubahan belum di-commit milik pekerjaan lain (`AnalyticsController.php`, `routes/api.php`, `config/bps.php`, `apps/web/src/lib/api.ts`, `PhenomenaPage.tsx`, `ReportForm.tsx`, dokumen uji). **Jangan revert, stash, atau commit perubahan itu.** `routes/api.php`, `api.ts`, dan `ReportForm.tsx` juga akan kamu ubah: tambahkan perubahanmu tanpa menimpa isi yang sudah ada. Jangan commit kecuali diminta.

## Verifikasi (wajib, jalankan sendiri dan laporkan apa adanya)

```bash
cd apps/api && php artisan migrate && php artisan db:seed --class=CropPhaseSeeder
```
```bash
cd apps/api && php artisan test --filter="CropPhaseTest|KsaPhaseTest|BpsContextTest"
```
```bash
cd apps/api && vendor/bin/phpstan analyse --memory-limit=1G
```
```bash
cd apps/web && npm run typecheck && npm run lint
```

Uji manual di `http://jagapadi.test/reports/new`, jenis **Hama & Penyakit**:
- Padi → dropdown Fase tanaman menampilkan 7 fase padi. Ganti ke Jagung → daftar berganti ke 5 fase jagung, dan fase padi yang tadi terpilih ter-reset.
- Kedelai, Cabai, dan Lainnya masing-masing menampilkan daftarnya sendiri.
- Matikan jaringan (DevTools → Offline) lalu muat ulang form: dropdown tetap terisi dari fallback, dan draf offline tersimpan dengan `crop_phase` baru.
- Edit laporan pest lama ber-`crop_phase=generatif`: nilai tampil sebagai "Generatif (data lama)" dan tidak hilang saat disimpan.
- Detail laporan menampilkan label fase, bukan slug.
- Tampilan lebar 375 px rapi.

## Definisi selesai

- Pilihan Fase tanaman berubah sesuai Komoditas (padi, jagung, kedelai, cabai, lainnya), dengan sumber data tabel `crop_phases` dan fallback offline.
- Backend menolak fase yang tidak cocok dengan komoditas, tetapi menerima nilai lama.
- Semua tes, PHPStan, typecheck, dan lint lulus. Kegagalan dilaporkan jujur beserta output-nya.
