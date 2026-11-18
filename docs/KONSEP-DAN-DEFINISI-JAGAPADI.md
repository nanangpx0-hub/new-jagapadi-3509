# JAGAPADI v3 — Konsep, Definisi, dan Indikator

Status: draf untuk tinjauan. Dokumen ini membedakan aturan yang tertulis di PRD, perilaku yang dicakup oleh kode tes, dan usulan yang belum disahkan. Dokumen ini tidak mengubah aturan aplikasi.

## 1. Tujuan dan cakupan

JAGAPADI adalah sistem pelaporan lapangan, verifikasi, dan analitik pertanian untuk Kabupaten Jember (kode 3509). Enam domain pelaporan adalah Hama/OPT (Organisme Pengganggu Tumbuhan), Irigasi, Pupuk, Panen dan Ubinan, Cuaca/Iklim, serta Alsintan (Alat dan Mesin Pertanian).

| Konsep | Definisi kerja | Batas interpretasi |
|---|---|---|
| Laporan lapangan | Catatan temuan yang dibuat pengguna dan dikaitkan dengan tanggal, wilayah, domain, serta detail sesuai domain. | Satu laporan tidak selalu mewakili satu kejadian unik. |
| Kejadian | Peristiwa di lapangan yang dapat dilaporkan oleh lebih dari satu petugas. | Jangan memakai label “jumlah kejadian” bila sistem hanya menghitung ID laporan dan belum memiliki aturan penggabungan kejadian. |
| Data referensi | Data acuan atau pembanding, seperti master wilayah dan OPT, serta data BPS, KSA, harga, dan iklim. | KSA (Kerangka Sampel Area) dan laporan petugas adalah sumber berbeda. Pencocokan memerlukan wilayah, periode, komoditas, dan satuan yang sepadan. |
| Indikator turunan | Ukuran yang dihitung dari isian atau kumpulan laporan, seperti produktivitas dan jumlah laporan per kecamatan. | Definisi harus menyebutkan rumus, satuan, tanggal acuan, cakupan, serta status yang disertakan. |

Satuan yang sama tidak membuat ukuran antar-domain setara: luas terdampak banjir dan luas panen sama-sama dapat dinyatakan dalam hektare, tetapi tidak semestinya dijumlahkan sebagai satu indikator tanpa definisi yang jelas. UUID klien mencegah pengiriman ulang laporan yang sama menghasilkan laporan baru; UUID bukan pengenal kejadian lintas petugas.

## 2. Status dan cakupan akses

Aturan berikut berasal dari `PRD.md` bagian 3.2 dan 4.1–4.2. Kolom agregat menunjukkan kebijakan default di PRD, bukan hasil verifikasi runtime.

| Status API | Arti operasional | Agregat default |
|---|---|---|
| `Draf` | Temuan awal. Sebagian detail boleh kosong dan dapat dilengkapi sebelum submit. | Tidak |
| `Submitted` | Ditampilkan sebagai **Dikirim**. Isian lolos validasi pengajuan; belum diverifikasi. | Ya |
| `Diverifikasi` | Laporan telah diterima pada tahap verifikasi. | Ya |
| `Ditolak` | Laporan dikembalikan dengan catatan verifikasi wajib, minimal 5 karakter. Pemilik dapat memperbaiki dan mengirim ulang dengan nomor laporan yang sama. | Tidak |
| `Diarsipkan` | Laporan yang sebelumnya diverifikasi, kemudian diarsipkan. | Tidak |

Alur utama: `Draf → Submitted → Diverifikasi → Diarsipkan`. Alternatifnya, `Submitted → Ditolak → Submitted`. Petugas hanya dapat mengedit draf atau laporan ditolak miliknya. Menurut PRD, admin, operator, dan statistisi dapat memverifikasi atau menolak, sementara arsip dilakukan oleh admin atau operator. Memiliki izin melihat suatu laporan tidak otomatis memberi izin mengubahnya.

PRD menetapkan cakupan dashboard Petugas hanya untuk laporan miliknya, sedangkan Viewer memakai cakupan global. Opsi `include_draft=true` dibatasi untuk admin (global) dan petugas (milik sendiri). Label dashboard dan ekspor sebaiknya memperlihatkan cakupan tersebut agar perbedaan angka tidak disalahartikan.

## 3. Kamus indikator

| Indikator | Definisi dan interpretasi | Status definisi |
|---|---|---|
| Jumlah laporan pada agregat default | Jumlah ID laporan dalam cakupan pengguna dan filter yang dipilih. Status yang dihitung: `Submitted` dan `Diverifikasi`. Contoh: 8 Dikirim + 12 Diverifikasi = 20 laporan, bukan 20 laporan terverifikasi. | Kebijakan status dari PRD; perilaku aktual tiap dashboard dan ekspor perlu diperiksa. |
| Jumlah laporan terverifikasi | Jumlah laporan berstatus `Diverifikasi` dalam cakupan dan periode yang ditentukan. Jika ingin menghitung laporan yang pernah diverifikasi, definisikan perlakuan terhadap arsip secara terpisah. | Usulan indikator terpisah. |
| Produktivitas satu laporan panen | Berat hasil panen dalam ton dibagi luas panen dalam hektare. Contoh: 14.000 kg = 14 ton; 14 ton / 2 ha = 7 ton/ha. | Kasus 7 ton/ha tercantum pada `RemainingDomainsTest.php`. Belum ada hasil eksekusi tes dalam tinjauan ini. |
| Produktivitas gabungan | Total berat hasil dalam ton dibagi total luas panen valid dalam hektare. Contoh: (14 + 4) ton / (2 + 1) ha = 6 ton/ha, bukan rata-rata sederhana 5,5 ton/ha. Tetapkan perlakuan untuk luas nol/kosong dan laporan atas area yang sama sebelum memakai angka gabungan. | Usulan; belum dikonfirmasi sebagai rumus dashboard. |
| Blank spot KSA | Sinyal bahwa data KSA memberikan indikasi yang relevan pada wilayah dan periode tertentu, tetapi tidak ditemukan laporan lapangan yang memenuhi kriteria pencocokan. Bukan bukti bahwa tidak ada kejadian atau bahwa kejadian pasti tidak dilaporkan. | Definisi kerja usulan. Kriteria, ambang, dan status laporan pembanding perlu diperiksa di implementasi. |

Untuk setiap indikator, catat: nama dan tujuan, objek yang dihitung, pembilang dan penyebut bila ada, satuan, tanggal acuan (misalnya tanggal laporan atau tanggal verifikasi), tingkat wilayah, cakupan pengguna, status yang dihitung, serta perlakuan untuk nol, nilai kosong, dan data sumber yang tidak tersedia.

## 4. Skenario penerimaan

| Skenario | Hasil yang diperiksa |
|---|---|
| Satu laporan dengan UUID klien yang sama dikirim ulang. | Tidak terbentuk baris laporan baru. Dua laporan dengan UUID berbeda tidak otomatis dianggap sebagai satu kejadian. |
| Draf lengkap dan draf tanpa detail wajib diuji dengan foto yang valid. | Draf lengkap bisa diajukan; draf tanpa detail ditolak dengan alasan detail belum lengkap dan tetap draf. |
| Data terdiri dari 8 Dikirim dan 12 Diverifikasi pada filter yang sama. | Agregat default PRD menampilkan 20; indikator terverifikasi, jika tersedia, menampilkan 12. |
| Satu laporan Diverifikasi diarsipkan. | Menurut default PRD, agregat berbasis status terkini turun satu. Perlakuan pada rekap resmi yang sudah diterbitkan harus mengikuti kebijakan historis yang disepakati. |
| Petugas dan Viewer memilih tanggal serta kecamatan yang sama. | Petugas hanya melihat laporan sesuai cakupan miliknya; Viewer melihat cakupan global untuk status yang diizinkan. |
| Panen berisi 14.000 kg dari 2 ha. | Nilai produktivitas yang ditampilkan setara 7 ton/ha. |
| Data KSA relevan tersedia tanpa laporan pembanding; tersedia dengan laporan pembanding; atau tidak tersedia. | Bedakan sinyal blank spot, adanya laporan pembanding, dan data pembanding yang tidak tersedia. |

`BusinessScenarioSeeder` menyiapkan pasangan draf lengkap dan parsial untuk Pupuk, Panen, Cuaca, dan Alsintan. Tambahkan foto uji pada kedua jenis draf agar pengujian detail tidak berhenti pada validasi foto. Jalankan seeder dan pengujian hanya setelah memastikan koneksi mengarah ke database pengujian yang terpisah.

## 5. Keputusan yang masih terbuka

1. Apakah ekspor untuk rekap resmi harus memakai laporan terverifikasi saja, terpisah dari ekspor operasional yang mengikuti agregat default PRD?
2. Apakah pengarsipan boleh mengubah angka historis, atau rekap yang sudah diterbitkan disimpan sebagai snapshot?
3. Tanggal acuan mana yang dipakai tiap KPI: tanggal laporan, pengajuan, atau verifikasi?
4. Apa kunci pencocokan KSA (wilayah, periode, komoditas, dan status laporan), dan bagaimana aplikasi membedakan angka nol dari data yang tidak tersedia?

## 6. Rujukan internal

- [PRD JAGAPADI v3](PRD.md), khususnya bagian 3.2 dan 4.1–4.2.
- [README proyek](../README.md), ringkasan domain dan analitik KSA.
- [ReportLifecycleTest](../apps/api/tests/Feature/ReportLifecycleTest.php), skenario status, akses, foto, dan UUID.
- [RemainingDomainsTest](../apps/api/tests/Feature/RemainingDomainsTest.php), skenario domain tambahan dan produktivitas panen.
- [BusinessScenarioSeeder](../apps/api/database/seeders/BusinessScenarioSeeder.php), draf dummy untuk uji manual.
