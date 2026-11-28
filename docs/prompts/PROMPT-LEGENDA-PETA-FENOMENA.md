# PROMPT — Perbaikan Legenda Peta "Sebaran Laporan per Kecamatan" (/fenomena)

Kamu adalah frontend engineer senior (React 18 + TypeScript + Tailwind CSS **v3.4** + react-leaflet 5) di monorepo JAGAPADI. Perbaiki keterbacaan **Legenda Peta** pada kartu "Sebaran Laporan per Kecamatan" di halaman `/fenomena` (https://jagapadi.my.id/fenomena). Kerjakan sampai selesai dan terverifikasi, tanpa bertanya.

## Berkas yang disentuh
- `apps/web/src/components/phenomena/DistrictChoropleth.tsx` (kotak legenda di baris ±299–328, chip blank-spot ±351)
- `apps/web/src/lib/phenomenaCharts.ts` (`getChoroplethColor`, ±171–199)
- `apps/web/src/__tests__/phenomena-charts.test.ts` (uji skala warna, ±153)
- Rujukan saja: `apps/web/tailwind.config.js`, `apps/web/src/index.css` (token `--panel`, `--panel-2`, `--tinta`, `--garis`, `--sawah-800`, dll.)

## Hasil analisa (akar masalah — sudah diverifikasi di kode)
1. **Latar legenda tidak pernah ter-render (inilah kenapa "polosan").** Proyek memakai Tailwind **v3.4**, sedangkan kotak legenda memakai class bergaya Tailwind v4 / tidak valid di v3:
   - `bg-panel/95` → warna `panel` didefinisikan `'var(--panel)'` (hex mentah, tanpa `<alpha-value>`), sehingga modifier opasitas `/95` **tidak menghasilkan CSS apa pun** → latar transparan, teks langsung di atas ubin peta.
   - `z-1000` → tidak ada di skala z-index v3 (hanya 0–50) → tidak ada z-index; legenda bisa tertimpa pane Leaflet (z 400+).
   - `rounded-xs`, `shadow-xs`, `backdrop-blur-xs` → tidak ada di v3 → tidak ada sudut, bayangan, maupun blur.
   - Hal sama terjadi pada chip blank-spot: `bg-chip-warn-bg/20` dan `hover:bg-chip-warn-bg/40` tidak menghasilkan CSS.
2. **Teks terlalu kecil & kontras rendah**: `text-[10px]` + `text-tinta2` (abu-abu) di atas peta yang ramai.
3. **Swatch Blank-spot nyaris tak terlihat**: `#f1f5f9` di atas latar putih/ubin OSM terang; tak bisa dibedakan dari area di luar kabupaten.
4. **Legenda tidak sinkron dengan skala peta**: `getChoroplethColor` memakai **4 kelas** (ambang rasio 0,25/0,5/0,75/1) dengan warna `#bbf7d0/#86efac/#4ade80/#16a34a`, tetapi legenda hanya menampilkan **3 kelas** (label "Rendah 1–33%" memakai 0,33, "Sedang" tanpa rentang, warna `#4ade80` hilang). Pengguna tidak bisa membaca rentang angka tiap warna.
5. **Warna swatch ≠ warna di peta**: poligon digambar dengan `fillOpacity` 0,65 (terang) / 0,75 (gelap) di atas ubin, sedangkan swatch legenda opasitas penuh.

## Yang harus dikerjakan

### A. Satu sumber kebenaran untuk kelas warna (`phenomenaCharts.ts`)
- Buat dan ekspor `getChoroplethBins(maxCount: number, isDark: boolean)` yang mengembalikan array kelas `{ key, label, min, max, color }` untuk 4 kelas data (Sangat rendah / Rendah / Sedang / Tinggi) berdasarkan ambang yang SAMA dengan `getChoroplethColor` (0,25/0,5/0,75/1 × max, dibulatkan ke integer, rentang tidak tumpang tindih dan tidak ada celah, mulai dari 1; jika rentang kosong karena max kecil, gabungkan/lewati kelas tersebut).
- Ubah `getChoroplethColor` agar memakai `getChoroplethBins` (tidak ada duplikasi ambang/warna).
- Ekspor juga konstanta `CHOROPLETH_SPECIAL` berisi warna Blank-spot dan Tersupresi (terang/gelap). Ganti Blank-spot terang menjadi warna yang tetap netral tapi terlihat, mis. `#e2e8f0` dengan pola arsir (lihat B), dan gelap `#334155`; jangan sampai sama dengan warna Tersupresi.

### B. Kotak legenda baru (`DistrictChoropleth.tsx`)
Gunakan HANYA utilitas Tailwind v3 yang valid, nilai arbitrer (`bg-[...]`, `z-[1000]`), atau `style` inline. Jangan pakai `bg-xxx/95` pada warna berbasis `var()`.
- **Latar tidak polos**: kartu solid dengan latar bertekstur halus, contoh:
  ```tsx
  style={{
    background: 'linear-gradient(180deg, color-mix(in srgb, var(--panel) 97%, transparent), color-mix(in srgb, var(--panel-2) 97%, transparent))',
  }}
  ```
  ditambah `border border-garis rounded-lg shadow-lg ring-1 ring-black/5` dan `backdrop-blur-sm`.
- **Header legenda berpita**: strip judul dengan latar warna brand (`bg-sawah800 text-white` atau `style={{ background: 'var(--sawah-800)' }}`), ikon kecil `Layers` dari lucide-react, teks "Legenda Peta" tebal, 11–12px.
- **Isi**: `text-[11px] sm:text-xs`, label `text-tinta` (bukan `tinta2`), rentang angka dalam `font-mono tabular-nums text-tinta2` rata kanan. Buat dua kelompok dengan sub-judul kecil berhuruf kapital: "Jumlah laporan" (4 kelas dari `getChoroplethBins`, urut rendah→tinggi, tampilkan rentang `1–3`, `4–6`, dst.) dan "Status khusus" (Blank-spot 0 laporan, Tersupresi <3, Anomali KSA). Pisahkan kelompok dengan `border-t border-garis`.
- **Swatch**: `h-3.5 w-5 rounded-[3px] border` dengan border sedikit lebih gelap (`rgba(0,0,0,.15)`; gelap: `rgba(255,255,255,.2)`), opasitas meniru peta (gunakan `opacity` = fillOpacity yang dipakai poligon, di atas latar putih/gelap kecil) agar warna di legenda = warna di peta.
  - Blank-spot: swatch berarsir diagonal `backgroundImage: 'repeating-linear-gradient(45deg, <warna> 0 3px, transparent 3px 6px)'` + border putus-putus. Di peta, poligon blank-spot diberi `dashArray: '4 3'` dan border sedikit lebih gelap agar konsisten dengan legenda.
  - Tersupresi: swatch abu-abu solid + label "Tersupresi (<3, privasi)".
  - Anomali KSA: pin bulat merah 14px dengan border putih (sama seperti `AnomalyMarker`).
- **Posisi & lapisan**: `absolute bottom-2 left-2 z-[1000]` (pindah ke kiri bawah agar tidak menutupi atribusi OSM di kanan bawah), `max-w-[220px]`, `pointer-events-auto`. Tambah `L.DomEvent.disableClickPropagation` atau `onMouseDown/onWheel stopPropagation` agar interaksi di legenda tidak menggeser peta.
- **Mobile (<640px)**: legenda bisa dilipat — tombol header (`aria-expanded`) menyembunyikan/menampilkan isi; default terlipat di layar kecil, terbuka di ≥640px dan selalu terbuka saat `isPrint`.
- **Print** (`isPrint`): jangan pakai `backdrop-blur`, pakai latar solid `var(--panel)` dan `print-color-adjust: exact` (`style={{ WebkitPrintColorAdjust: 'exact', printColorAdjust: 'exact' }}`) agar warna swatch ikut tercetak.
- **Aksesibilitas**: bungkus legenda dengan `role="group" aria-label="Legenda peta sebaran laporan"`, swatch `aria-hidden`, kontras teks ≥ 4.5:1 pada tema terang dan gelap.

### C. Perbaiki class tidak valid lain di berkas yang sama
- Chip blank-spot: ganti `bg-chip-warn-bg/20` → `bg-chip-warn-bg` (atau `style` dengan `color-mix(in srgb, var(--chip-warn-bg) 35%, transparent)`), dan hover yang setara.
- Ganti `shadow-xs` di `<figure>` → `shadow-sm`; cari `rounded-xs`, `backdrop-blur-xs`, `z-1000`, `shadow-xs` lain di `apps/web/src/components/phenomena/` dan ganti ke padanan Tailwind v3.

### D. Uji
- Perbarui `phenomena-charts.test.ts`: uji `getChoroplethBins` (4 kelas, rentang kontigu tanpa celah/tumpang tindih, max kecil mis. 5 dan max besar mis. 120), uji bahwa `getChoroplethColor(n)` selalu sama dengan warna kelas tempat `n` berada, dan bahwa warna Blank-spot ≠ Tersupresi ≠ kelas data (terang & gelap).
- Jalankan dari root repo: `npm run -w apps/web lint`, `npm run -w apps/web typecheck` (atau `npx tsc -p apps/web --noEmit`), `npm run -w apps/web test`, `npm run -w apps/web build`. Semua harus lolos.
- Verifikasi visual di dev server (`/fenomena`): legenda punya latar & bayangan yang jelas, terbaca di atas ubin OSM (terang) dan CARTO dark (gelap), di lebar 375px dan desktop, serta di halaman cetak (`PhenomenaPrintPage`). Pastikan warna tiap kelas di legenda cocok dengan poligon di peta.

## Batasan
- Jangan ubah API/backend, struktur data `summary`, atau perilaku klik filter kecamatan.
- Jangan menambah dependensi baru; jangan meng-upgrade Tailwind.
- Pertahankan gaya kode, penamaan Bahasa Indonesia, dan token warna yang ada.
- Tambahkan entri singkat di `docs/bps/CHANGELOG-BPS.md` (bagian terbaru): "Legenda peta sebaran kecamatan: latar solid berpita, 4 kelas sinkron dengan skala peta, arsir blank-spot, perbaikan class Tailwind v4 yang tidak valid".

## Laporan akhir yang diharapkan
Ringkas dalam Bahasa Indonesia: daftar berkas yang diubah, akar masalah yang diperbaiki, hasil lint/typecheck/test/build, dan tangkapan layar (terang, gelap, mobile, cetak) bila memungkinkan.
