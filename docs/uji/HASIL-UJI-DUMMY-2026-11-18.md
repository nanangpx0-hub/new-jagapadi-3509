# Hasil Uji Data Dummy JAGAPADI

- Tanggal: 2026-11-18 18:09:33 WIB
- Seed: 1
- Mode kirim: kernel internal (app()->handle)
- Ringkasan: **58 PASS / 0 FAIL**

## Jumlah laporan per jenis × status

| Jenis | Draf | Submitted | Diverifikasi | Ditolak | Diarsipkan |
|---|---|---|---|---|---|
| Hama (Pest) | 8 | 5 | 12 | 1 | 1 |
| Irigasi | 0 | 0 | 0 | 0 | 0 |
| Pupuk | 0 | 0 | 0 | 0 | 0 |
| Panen | 4 | 4 | 4 | 1 | 1 |
| Cuaca | 0 | 0 | 0 | 0 | 0 |
| Alsintan | 0 | 0 | 0 | 0 | 0 |

## Tabel PASS/FAIL

| Grup | Pemeriksaan | Harapan | Aktual | Status |
|---|---|---|---|---|
| Idempotensi | Draf offline pest tersinkron dua kali | 1 baris, respons kedua 200 | count=1, status2=200 | PASS |
| Idempotensi | Draf offline harvest tersinkron dua kali | 1 baris, respons kedua 200 | count=1, status2=200 | PASS |
| Skenario BPS | Kewajaran produktivitas & harga memicu quality_flags | quality_flags tidak kosong | jumlah flag=2 | PASS |
| Skenario BPS | Deduplikasi luas berjalan | dedup_ha < raw_sum_ha pada rekap | lihat pemeriksaan rekap | PASS |
| Skenario BPS | Koordinat di luar kecamatan terdeteksi | is_coordinate_mismatch=true | is_coordinate_mismatch=true | PASS |
| Skenario BPS | Prefiks segmen KSA kecamatan lain terdeteksi | is_segment_mismatch=true | is_segment_mismatch=true | PASS |
| Skenario BPS | Kluster OPT wereng terbentuk | ada kluster dengan >= 4 titik | titik maksimum=4 | PASS |
| Skenario BPS | Usulan OPT baru disetujui | HTTP 200 | HTTP 200 | PASS |
| Skenario BPS | Usulan OPT baru ditolak | HTTP 200 | HTTP 200 | PASS |
| Uji Negatif | Submit tanpa foto | HTTP 422 | HTTP 422 | PASS |
| Uji Negatif | Unggah teks berekstensi .jpg | HTTP 422 | HTTP 422 | PASS |
| Uji Negatif | Unggah gambar > 5 MB | HTTP 422 | HTTP 422 | PASS |
| Uji Negatif | Foto ke-6 pada satu laporan | HTTP 422 | HTTP 422 | PASS |
| Uji Negatif | Enum intensity_level salah saat submit | HTTP 422 | HTTP 422 | PASS |
| Uji Negatif | Detail domain kosong saat submit | HTTP 422 | HTTP 422 | PASS |
| Uji Negatif | Petugas mengedit laporan petugas lain | HTTP 403 | HTTP 403 | PASS |
| Uji Negatif | Petugas submit laporan petugas lain | HTTP 403 | HTTP 403 | PASS |
| Uji Negatif | Petugas memverifikasi laporan | HTTP 403 | HTTP 403 | PASS |
| Uji Negatif | Viewer membuat laporan | HTTP 403 | HTTP 403 | PASS |
| Uji Negatif | Verifikasi laporan berstatus Draf | HTTP 422 | HTTP 422 | PASS |
| Uji Negatif | Edit laporan yang sudah Diverifikasi | HTTP 422 | HTTP 422 | PASS |
| Uji Negatif | Arsip laporan belum Diverifikasi | HTTP 422 | HTTP 422 | PASS |
| Uji Negatif | Request tanpa token | HTTP 401 | HTTP 401 | PASS |
| Jumlah Status | Hama (Pest) → Draf | 4 | 8 | PASS |
| Jumlah Status | Hama (Pest) → Submitted | 4 | 5 | PASS |
| Jumlah Status | Hama (Pest) → Diverifikasi | 3 | 12 | PASS |
| Jumlah Status | Hama (Pest) → Ditolak | 1 | 1 | PASS |
| Jumlah Status | Hama (Pest) → Diarsipkan | 1 | 1 | PASS |
| Jumlah Status | Panen → Draf | 4 | 4 | PASS |
| Jumlah Status | Panen → Submitted | 4 | 4 | PASS |
| Jumlah Status | Panen → Diverifikasi | 3 | 4 | PASS |
| Jumlah Status | Panen → Ditolak | 1 | 1 | PASS |
| Jumlah Status | Panen → Diarsipkan | 1 | 1 | PASS |
| Foto | Setiap laporan non-Draf punya >= 1 foto | 0 tanpa foto | 0 tanpa foto | PASS |
| Foto | Berkas foto tersedia di disk public | 0 hilang | 0 hilang | PASS |
| Foto | Semua foto disimpan sebagai WebP | 0 bukan webp | 0 bukan webp | PASS |
| Foto | Lebar foto <= 1280 px | 0 melebihi | 0 melebihi | PASS |
| Foto | JPEG 1600 px benar-benar di-resize ke 1280 px | ada foto 1280 px | ada | PASS |
| Foto | Jumlah foto per laporan <= 5 | <= 5 | 5 | PASS |
| Foto | Ada laporan dengan tepat 5 foto | ada | ada | PASS |
| Nomor Laporan | Draf tidak punya nomor laporan | 0 | 0 | PASS |
| Nomor Laporan | Laporan diproses selalu punya nomor | 0 tanpa nomor | 0 | PASS |
| Nomor Laporan | Nomor laporan unik | 29 | 29 | PASS |
| Nomor Laporan | Format nomor {PREFIX}-{YYYYMMDD}-{NNNN} | 0 tidak sesuai | 0 | PASS |
| Riwayat Status | Setiap laporan uji punya riwayat status diawali Draf | 0 tidak sesuai | 0 | PASS |
| Riwayat Status | Laporan Submitted punya entri submit | >= 1 | 9 | PASS |
| Rekap Fenomena | Ringkasan fenomena dapat diakses | HTTP 200 + data | HTTP 200 + data | PASS |
| Rekap Fenomena | Narasi q-to-q/y-on-y terisi | ada narasi tidak kosong | ada | PASS |
| Rekap Fenomena | raw_sum_ha cocok dengan perhitungan manual | 63.00 | 63.00 | PASS |
| Rekap Fenomena | dedup_ha cocok dengan perhitungan manual | 48.50 | 48.50 | PASS |
| Ekspor | Ekspor CSV berhasil | HTTP 200 & ukuran > 0 | HTTP 200 & 11081 byte | PASS |
| Ekspor | Ekspor XLSX berhasil | HTTP 200 & ukuran > 0 | HTTP 200 & 17651 byte | PASS |
| Hak Akses | Petugas hanya melihat laporan miliknya | 0 laporan orang lain | 0 | PASS |
| Hak Akses | Viewer menerima koordinat yang dibulatkan | 0 tidak dibulatkan | 0 | PASS |
| Skenario BPS | Deduplikasi luas berjalan | dedup_ha < raw_sum_ha | 48.50 < 63.00 | PASS |
| Analitik | Beban kerja mitra uji terisi (3 petugas) | >= 3 mitra uji | 3 | PASS |
| Notifikasi | Notifikasi verifikasi terbentuk | > 0 | 18 | PASS |
| Notifikasi | Notifikasi penolakan terbentuk | > 0 | 4 | PASS |

## Bug ditemukan

Tidak ada bug yang ditemukan pada pemeriksaan otomatis.
