# KONFIRMASI-METODOLOGI — Nilai yang Perlu Dikonfirmasi BPS 3509

> Sesuai **ATURAN WAJIB #4**, semua nilai metodologi BPS ditempatkan di
> `apps/api/config/bps.php` (dapat dioverride via `.env` dengan variabel
> `BPS_*`), diberi komentar `// KONFIRMASI BPS 3509: ...`, dan dicatat di sini.
> Semua nilai di bawah adalah **default sementara** dan **bukan angka resmi**.

## Cara override

Nilai dapat dioverride di `.env` (jangan commit `.env`). Contoh:

```dotenv
BPS_CONVERSION_GKP_TO_GKG=0.83
BPS_KSA_SEGMENT_PREFIX_MATCH=warning
```

## Daftar nilai

| Kunci config | Default sementara | Satuan/Bentuk | Alasan | Pertanyaan untuk BPS 3509 |
|---|---|---|---|---|
| `conversion.gkp_to_gkg` | `0.83` | faktor (0–1) | Angka umum konversi Gabah Kering Panen → Gabah Kering Giling; dipakai P1-1 | Berapa faktor konversi resmi yang dipakai Ubinan BPS 3509 (dan apakah seragam per varietas)? |
| `conversion.ubinan_plot_m2` | `6.25` | m² | Luas plot ubinan baku 2,5 × 2,5 m | Apakah BPS 3509 memakai ukuran plot 2,5 × 2,5 m untuk semua komoditas? |
| `ksa.segment_regex` | `/^\d{9}(-[A-C][1-3])?$/` | regex | Pola ID segmen KSA umum (9 digit + opsional subsegmen) | Apakah format ID segmen KSA edisi terbaru masih `NNNNNNNNN-[A-C][1-3]`? |
| `ksa.segment_prefix_length` | `7` (FIX-6, sebelumnya 6) | digit | Prefiks kode kecamatan mengikuti `districts.code` yang berformat 7 digit (`3509xxx`); konvensi 6 digit lama tetap diterima sebagai kecocokan | Apakah BPS 3509 memakai kode kecamatan 7 digit pada ID segmen, atau 6 digit Kemendagri? |
| `period.max_event_lag_days` | `45` | hari | Batas maksimum selisih tanggal laporan terhadap tanggal kejadian (J-2) | Berapa batas keterlambatan pencatatan tanggal kejadian yang masih diizinkan BPS 3509? |
| `quality.allow_self_verification` | `false` | boolean | Pengecualian prinsip four-eyes (J-4) | Apakah BPS 3509 mengizinkan verifikasi mandiri dalam kondisi staf terbatas? |
| `pdrb.subkategori` | A.1.a–A.3 (9 subkategori) | peta kode→nama→komoditas | Struktur Lapangan Usaha A BPS (J-6);_subkategori tanpa sumber* tetap ditampilkan sebagai `tidak_tercakup` | Apakah daftar komoditas per subkategori (khususnya `edamame`, `cabai`, `hortikultura`, kopi/kakao/karet/kelapa) sudah sesuai klasifikasi BPS 3509? |
| `pdrb.tidak_tercakup_catatan` | "Tidak dicakup oleh laporan lapangan JAGAPADI" | teks | Catatan subkategori A.1.f/A.1.g/A.2/A.3 | Apakah catatan ini layak dipakai pada publikasi PDRB? |
| `monitoring.backlog_days` | `7` | hari | Ambang laporan Submitted yang dianggap backlog (J-7) | Berapa hari SLA verifikasi laporan lapangan BPS 3509? |
| `pdrb.evidence_thresholds` | kuat: ≥10 laporan/5 kec/25% KSA; sedang: ≥3/2/5% | objek | Label kekuatan bukti lapangan PDRB (J-8) | Berapa ambang minimum laporan/kecamatan/pangsa KSA untuk label kuat/sedang? |
| `calendar.musim_tanam` | MT I Okt–Mar, MT II Apr–Jul, MT III Agu–Sep | bulan | Kalender musim tanam Jember (J-9), MT I lintas tahun | Apakah rentang bulan MT di Jember sudah sesuai kalender tanam BPS/Dinas TPHP 2026? |
| `ksa.segment_prefix_match` | `warning` | `warning`\|`reject` | Saat ragu, hasilkan peringatan (`is_segment_mismatch`), bukan penolakan (sesuai instruksi P1-2) | Apakah ketidaksesuaian prefiks harus menolak laporan atau hanya ditandai? |
| `ksa_phases` (tabel) kode numerik padi & jagung | `1..9` (Persiapan Lahan … Sawah ditanami selain padi) | kode + label | Di-seed dari daftar lama di `ReportController` + kategori baru; **default sementara** | **Wajib dicocokkan dengan pedoman KSA edisi terbaru**, terutama kode numerik dan daftar fase jagung |
| `ksa.level_note` | "Estimasi KSA tingkat kecamatan bersifat indikatif, bukan angka resmi BPS." | teks | Label wajib pada angka KSA kecamatan (P0-6) | Apakah kalimat ini sudah sesuai pedoman diseminasi BPS 3509? |
| `crosscheck.min_puso_ha` | `10.0` | ha | Ambang puso KSA memicu under-reporting (P1-3) | Berapa ambang puso yang layak ditindaklanjuti? |
| `crosscheck.under_reporting_ratio_pct` | `25.0` | % | Rasio luas laporan terhadap puso KSA (P1-3) | Berapa rasio minimum yang dianggap cukup melaporkan? |
| `crosscheck.over_reporting_lbs_pct` | `10.0` | % | Rasio luas terdampak terhadap LBS (P1-3) | Berapa persen LBS yang memicu flag over-reporting? |
| `crosscheck.harvest_deviation_pct` | `20.0` | % | Deviasi luas panen laporan vs KSA (P1-3) | Berapa toleransi deviasi luas panen? |
| `districts.lbs_ha` / `lbs_source` / `lbs_year` | kosong | ha / teks / tahun | Luas Baku Sawah ATR/BPN per kecamatan, diimpor via CSV (P1-3). Bila kosong, aturan berbasis LBS dilewati dengan catatan. | Apakah BPS 3509 menyediakan LBS terbaru & sumber resminya (ATR/BPN atau BPS)? |
| `commodities.bps_kbli` | kosong | kode KBLI | Kode klasifikasi BPS/KBLI per komoditas (P1-5), sengaja dikosongkan | Kode KBLI/klasifikasi komoditas BPS mana yang dipakai untuk tiap komoditas? |
| `dedup.strategy` | `max` | `max`\|`sum` | Strategi deduplikasi luas per SLS/desa per bulan (P1-4) | Apakah aturan `max` sudah sesuai, atau perlu *union* poligon? |
| `plausibility.productivity.*` | padi `[1,12]`, jagung `[1,11]`, kedelai `[0.4,3.5]`, tebu `[30,150]`, tembakau `[0.5,4]` | ton/ha | Batas kewajaran produktivitas (P1-6) | Berapa rentang kewajaran per komoditas menurut Ubinan BPS 3509? |
| `plausibility.price_hpp_margin_pct` | `25.0` | % | Toleransi harga terhadap HPP (P1-6) | Berapa persen deviations dari HPP yang masih wajar? |
| `plausibility.area_vs_sls_pct` | `100.0` | % | Batas luas laporan terhadap luas SLS (P1-6) | Apakah luas SLS (`sls.luas`) bisa dipakai sebagai pembanding? |
| `plausibility.sls_luas_to_ha` | `100.0` | faktor | Konversi `sls.luas` ke hektar; nilai observed ±0,06 diduga km² (×100 ≈ 6 ha) (P1-6) | **Wajib dikonfirmasi**: apa satuan `sls.luas` sebenarnya (km², ha, atau m²)? |
| `hpp.gabah_gkp` / `hpp.gabah_gkg` | `4600` / `5300` | Rp/kg | HPP gabah untuk perbandingan harga produsen (P2-4) | Berapa HPP gabah GKP/GKG resmi yang berlaku? |
| `privacy.coord_decimals` | `3` | desimal | Coarsening koordinat untuk viewer/publik (P3-2) | Berapa presisi koordinat yang diizinkan BPS? |
| `privacy.min_cell_count` | `3` | n | Ambang agregasi minimum (P3-2) | Apakah ambang minimum n ≥ 3 sudah sesuai? |
| `webapi.base_url` / `webapi.key` | URL WebAPI / kosong | string | Integrasi WebAPI BPS (P3-5); kunci dari `.env` | Apakah kunci WebAPI BPS 3509 tersedia dan endpoint mana yang dipakai? |

## Catatan umum

- **Data KSA dari seeder adalah simulasi.** Penandaan `source='seeder_simulasi'` dan
  `release_status='simulasi'` wajib tampil sebagai banner merah di UI (P0-1).
- **Angka KSA tingkat kecamatan bersifat indikatif**, bukan angka resmi BPS yang
  dipublikasikan (P0-6). Desain sampel KSA ditujukan untuk estimasi tingkat kabupaten.
- Detail teknis metodologi (format ID segmen, daftar kode fase KSA, faktor konversi,
  batas kewajaran, HPP) perlu dikonfirmasi dengan **pedoman KSA/Ubinan edisi terbaru**
  dari Fungsi Statistik Produksi BPS Kabupaten Jember.
