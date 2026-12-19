# Analisis Kesesuaian Konsep Laporan JAGAPADI vs Kementerian Pertanian & Badan Pusat Statistik

**Tanggal:** 2026-11-18
**Cakupan:** skema basis data (`apps/api/database/migrations`), validasi server (`ReportController`), logika bisnis (`ReportService`), form klien (`ReportForm.tsx`), master OPT (`OptSeeder`), serta dokumen [PRD.md](file:///c:/laragon/www/new-jagapadi-3509/docs/PRD.md).
**Fokus:** kesesuaian **konsep laporan** (hama/OPT, irigasi, pupuk, panen, cuaca, alsintan) dengan konsep baku **Kementerian Pertanian (Kementan)** dan **Badan Pusat Statistik (BPS)**.
**Dokumen terkait:** [ANALISIS-BPS-3509-2026-11-18.md](file:///c:/laragon/www/new-jagapadi-3509/docs/ANALISIS-BPS-3509-2026-11-18.md) (analisis mendalam dari sudut pandang BPS Kabupaten Jember).

---

## 1. Ringkasan Eksekutif

| Domain Laporan | Kesesuaian Kementan | Kesesuaian BPS | Catatan singkat |
|---|---|---|---|
| Hama / OPT (`pest`) | 🟡 Sebagian | 🟠 Tidak relevan (bukan domain BPS) | Semangat PHT/ETL/Gerdal benar; kuantifikasi (luas puso, intensitas %, sisa serangan, musim tanam) belum |
| Irigasi (`irrigation`) | 🔴 Lemah | ⚪ Di luar domain | Klasifikasi kondisi & konsep luas fungsional belum selaras |
| Pupuk (`fertilizer`) | 🟠 Belum selaras | 🟠 Hanya fenomena harga | Belum ada konsep RDKK / subsidi / HET |
| Panen (`harvest`) | 🔴 Lemah | 🔴 Lemah | Tidak ada jenis hasil (GKP/GKG), satuan ton/ha bukan ku/ha |
| Cuaca (`weather`) | 🟠 Kurang lengkap | ⚪ Di luar domain resmi | Belum ada hari hujan, periode dasarian, kaitan KATAM |
| Alsintan (`equipment`) | 🟡 Cukup | ⚪ Terbatas | Kurang detail teknis (kapasitas, tahun pengadaan) |

**Kesimpulan:** Konsep laporan Jagapadi **sudah sejalan arah** dengan Kementan (paling matang pada **hama/OPT**: PHT, ambang kendali/ETL, tindak lanjut Gerdal) dan **kuat pada kerangka wilayah BPS** (kode BPS 7/10 digit + SLS). Namun **belum selaras secara baku** pada: klasifikasi kondisi irigasi, konsep RDKK pupuk bersubsidi, jenis hasil panen (GKP/GKG), terminologi OPT (luas puso/intensitas/sisa serangan), serta **ketiadaan Musim Tanam (MT)** dan **entitas petani/poktan** yang merupakan konsep inti pelaporan Kementan.

---

## 2. Konsep Laporan yang Ada di Jagapadi Saat Ini

Aplikasi memakai satu tabel induk `reports` + 6 tabel detail domain (*class table inheritance*), ditambah konteks statistik BPS dan tabel tindak lanjut Gerdal.

| Domain | Prefix | Konsep inti yang tersimpan |
|---|---|---|
| `pest` (hama/OPT) | `LH` | OPT, komoditas, umur & fase tanaman, intensitas (Ringan/Sedang/Berat/Puso), luas terserang, luas populasi, populasi terukur + ETL |
| `irrigation` (irigasi) | `LI` | nama DI, jenis saluran, kondisi fisik, status debit, luas layanan, status perbaikan |
| `fertilizer` (pupuk) | `LP` | jenis, takaran, satuan, cara aplikasi, ketersediaan |
| `harvest` (panen) | `LPA` | komoditas, varietas, luas, volume, satuan, produktivitas (otomatis), harga petani |
| `weather` (cuaca) | `LC` | kondisi, suhu, kelembapan, curah hujan, angin, luas terdampak |
| `equipment` (alsintan) | `LAS` | kategori, nama, jumlah unit, kondisi, kelompok pemilik |

**Referensi kode:**
- [Skema `reports`, `report_pest_details`, `report_irrigation_details`](file:///c:/laragon/www/new-jagapadi-3509/apps/api/database/migrations/2026_11_04_000004_create_reports_and_details_tables.php)
- [Skema detail pupuk, panen, cuaca, alsintan](file:///c:/laragon/www/new-jagapadi-3509/apps/api/database/migrations/2026_11_09_000003_create_remaining_report_detail_tables.php)
- [Validasi server `ReportController`](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Http/Controllers/Api/ReportController.php#L261-L345)
- [Logika bisnis `ReportService`](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Services/ReportService.php)
- [Form klien `ReportForm.tsx`](file:///c:/laragon/www/new-jagapadi-3509/apps/web/src/components/ReportForm.tsx)
- [Master OPT & ETL `OptSeeder`](file:///c:/laragon/www/new-jagapadi-3509/apps/api/database/seeders/OptSeeder.php#L26-L41)
- [Tindak lanjut Gerdal `report_pest_followups`](file:///c:/laragon/www/new-jagapadi-3509/apps/api/database/migrations/2026_11_08_000003_create_report_pest_followups_table.php)
- [Konteks BPS pada `reports`](file:///c:/laragon/www/new-jagapadi-3509/apps/api/database/migrations/2026_11_09_000002_add_bps_context_to_reports_and_users.php)

> **Catatan divergensi PRD vs implementasi:** konsep domain hama di [PRD §5.2](file:///c:/laragon/www/new-jagapadi-3509/docs/PRD.md#L166-L199) lebih kaya (`severity_level`, `measurement_method`, `attack_percentage`, `observed_area_ha`, `alert_area_ha`, `opt_proposal_id`) daripada implementasi saat ini (`intensity_level`, `crop_type`, `crop_age_days`, `crop_phase`, `affected_area_ha`, `threatened_area_ha`).

---

## 3. Laporan Hama / OPT (`pest`)

### 3.1 Acuan baku
**Kementan** (Ditjen Tanaman Pangan — Direktorat Perlindungan Tanaman Pangan, sistem SIMOPT/e-SIMOPT) mencatat laporan pengendalian OPT berbasis **PHT**, dengan konsep:
- *Luas serangan* (ha), *Luas puso* (ha), *Luas pengendalian* (ha), *Luas sisa serangan* = serangan − pengendalian.
- *Populasi OPT* dan *intensitas serangan (%)*, dibandingkan terhadap **Ambang Ekonomi (AE/ETL)** dan **Ambang Kendali (AK)**.
- Kategori serangan: Ringan / Sedang / Berat / Puso (berbasis persentase intensitas).
- Dilaporkan per **Musim Tanam (MT)** dan per periode (mingguan/bulanan) oleh POPT/Pengamat Hama.

**BPS:** OPT bukan domain resmi BPS. Laporan ini berfungsi sebagai **fenomena pendukung** penjelasan luas panen/puso KSA (lihat [ANALISIS-BPS §3.3](file:///c:/laragon/www/new-jagapadi-3509/docs/ANALISIS-BPS-3509-2026-11-18.md#L44-L48)).

### 3.2 Penilaian

| Aspek Kementan | Status di Jagapadi | Penilaian |
|---|---|---|
| Ambang Ekonomi (ETL / ambang kendali) | `opts.etl_reference`, `etl_unit`, flag `is_above_etl` | 🟢 Selaras konsep PHT |
| Master OPT (kode, kategori, gejala serangan, pengendalian) | kolom `category`, `attack_signs`, `management` | 🟢 Selaras |
| Tindak lanjut pengendalian (Gerdal) | `report_pest_followups` (`control_method`, `chemicals_or_agents_used`, `controlled_area_ha`, `outcome_status`) | 🟢 Selaras konsep "luas pengendalian" |
| Usulan OPT baru / eksotik | tabel `opt_proposals` + `OptProposalController` | 🟢 Selaras |
| **Luas serangan** | `affected_area_ha` ("Luas terserang") | 🟡 Semantik mirip, istilah berbeda |
| **Luas puso** | hanya nilai enum `intensity_level = "Puso"`, bukan *luas* (ha) | 🔴 Gap: Kementan mencatat luas puso secara kuantitatif |
| **Intensitas serangan (%)** | tidak dikuantifikasi (hanya kategori kualitatif) | 🔴 Gap |
| **Luas sisa serangan** (serangan − pengendalian) | tidak dihitung | 🟠 Gap |
| **Musim Tanam (MT) & periode laporan (mingguan/bulanan)** | hanya `report_date` tunggal | 🔴 Gap konsep fundamental |
| **Kelompok tani / nama petani / wilayah kerja POPT** | tidak ada (hanya wilayah admin + user petugas) | 🟠 Gap |
| Klasifikasi fase tanaman | `crop_phase` (vegetatif/generatif/panen) **bercampur** dengan `ksa_phase` (Vegetatif 1/2, …) | 🟠 Dua konsep "fase" tumpang tindih |

### 3.3 Kesimpulan domain hama
Secara **semangat** (PHT, ETL, Gerdal, usulan OPT baru) sudah sesuai Kementan. Secara **konsep kuantifikasi** (luas puso, intensitas %, luas sisa serangan, musim tanam) belum selaras. Untuk BPS, kategori `Puso` di laporan paling bernilai untuk dikonfirmasi silang dengan KSA, namun validasi dua arah belum tersedia.

---

## 4. Laporan Irigasi (`irrigation`)

### 4.1 Acuan baku
**Kementan** (Ditjen Prasarana dan Sarana Pertanian — Direktorat Irigasi Pertanian) bersama **PUPR**, dengan konsep:
- **Daerah Irigasi (DI)** dengan kewenangan pengelolaan: pusat / provinsi / kabupaten.
- Jaringan: saluran **primer / sekunder / tersier** + saluran pembuang (drainase) + bangunan (bendung, bagi, sadap, ukur).
- **Luas potensial** vs **luas fungsional** (luas terlayani nyata).
- **Kondisi jaringan** (acuan Permen PUPR): **Baik / Rusak Ringan / Rusak Sedang / Rusak Berat** (berbasis persentase kerusakan).
- Sumber air (waduk, bendung, embung, free intake, pompa) & jenis irigasi (teknis/semi teknis/sederhana/desa, pompa, air tanah).
- Debit air / ketersediaan air & peran P3A/GP3A/IP3A.

### 4.2 Penilaian

| Aspek | Status di Jagapadi | Penilaian |
|---|---|---|
| Jenis saluran Primer/Sekunder/Tersier | `channel_type` | 🟢 Selaras |
| Luas layanan | `service_area_ha` | 🟡 Mendekati "luas fungsional"; tidak dibedakan dari "luas potensial" |
| Status penanganan | `repair_status` (Normal/Belum Ditangani/Dalam Perbaikan/Selesai Diperbaiki) | 🟢 Wajar |
| **Kondisi fisik** | `Bagus / Sedang / Tidak Bagus / Rusak` | 🔴 Tidak selaras standar irigasi (Baik/Rusak Ringan/Sedang/Berat) |
| **Luas potensial vs fungsional** | tidak ada | 🔴 Gap kunci kinerja irigasi |
| **Sumber air & jenis/status irigasi** | tidak ada | 🔴 Gap |
| **Debit air terukur (m³/detik) & faktor K musim tanam** | hanya kategori `Cukup/Kurang/Kering` | 🟠 Gap |
| **Master DI (kode DI + kewenangan) & P3A/GP3A** | tidak ada — hanya teks `irrigation_area_name` | 🟠 Gap |
| Bangunan & saluran pembuang (drainase) | tidak ada | 🟡 Gap minor |

### 4.3 Kesimpulan domain irigasi
Terhadap BPS: data irigasi **bukan domain BPS**, melainkan ranah Kementan/PUPR. Terhadap Kementan: belum selaras pada **klasifikasi kondisi jaringan** dan konsep **luas potensial vs fungsional**.

---

## 5. Laporan Lainnya

### 5.1 Pupuk (`fertilizer`) — vs Kementan (Direktorat Pupuk & Pestisida)
- 🟢 Jenis, takaran, satuan, cara aplikasi, ketersediaan sudah wajar.
- 🔴 **Belum selaras konsep pupuk bersubsidi Kementan**: tidak ada **RDKK** (Rencana Definitif Kebutuhan Kelompok), alokasi vs realisasi, **HET**, maupun status subsidi.
- 🟡 Daftar jenis pupuk ([validasi](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Http/Controllers/Api/ReportController.php#L312)) belum selaras daftar pupuk bersubsidi resmi.
- BPS: harga pupuk relevan untuk NTP/NTPP, tetapi aplikasi hanya mencatat ketersediaan kualitatif, bukan harga (Rp).

### 5.2 Panen (`harvest`) — vs BPS & Kementan (Pusdatin/PSP)
- 🔴 **Tidak ada jenis hasil (GKP/GKG/pipilan kering)** dan konversi GKP→GKG — tidak selaras metodologi **Ubinan** BPS. Produktivitas dihitung `ton/ha`, bukan `ku/ha` ([ReportService](file:///c:/laragon/www/new-jagapadi-3509/apps/api/app/Services/ReportService.php#L181-L196)).
- 🟡 `commodity` berupa teks bebas (tidak ada kode komoditas/klasifikasi baku).
- 🟡 Harga petani tanpa kualitas (GKP/GKG) & tanpa pembanding HPP — padahal BPS memiliki Survei Harga Produsen Gabah (SHPP).
- 🔴 Kementan memakai KPI **luas tambah tanam (LTT)**; aplikasi hanya mencatat panen, tidak mencatat tanam.

### 5.3 Cuaca (`weather`) — vs BMKG / KATAM (Kementan)
- 🟢 Parameter dasar (suhu, kelembapan, curah hujan, angin, luas terdampak) memadai sebagai fenomena.
- 🔴 Tidak ada **hari hujan** dan **periode dasarian/bulanan** — parameter agroklimat kunci.
- 🟠 Tidak ada kaitan dengan prakiraan musim BMKG maupun **KATAM** (penting untuk peringatan dini OPT).

### 5.4 Alsintan (`equipment`) — vs Kementan (Direktorat Alsintan)
- 🟢 Kategori, nama, jumlah unit, kondisi, kelompok pemilik (Poktan/Gapoktan/UPJA) sudah selaras.
- 🟠 Tidak ada kapasitas, tahun pengadaan, status kepemilikan (bantuan/sewa), dan nomor rangka.

---

## 6. Isu Konseptual Lintas Domain

1. **Musim Tanam (MT) tidak ada.** Kementan melaporkan per musim tanam; BPS per subround/triwulan. Aplikasi hanya memiliki `report_date` tunggal, sehingga agregasi per MT tidak dapat dilakukan.
2. **Entitas petani/poktan tidak ada.** Kementan membutuhkan identitas (poktan, POPT); BPS justru menuntut anonimisasi data individu. Kedua kebutuhan ini harus dipisah, bukan diabaikan.
3. **Basis kode wilayah berbeda.** Jagapadi memakai kode BPS 7/10 digit + SLS (kuat untuk BPS), sementara Kementan memakai kode wilayah Kemendagri & wilayah kerja POPT — diperlukan tabel *crosswalk*.
4. **Indikator laporan berorientasi BPS saja.** Chip `statistical_impacts` (`luas_panen`, `produktivitas`, `jadwal_tanam`, `harga_petani`, `alih_fungsi_lahan`) tidak memetakan indikator Kementan (luas tanam, produksi, luas serangan OPT, luas pengendalian).
5. **Divergensi PRD vs implementasi** pada domain hama membuat sebagian konsep yang telah dirancang (`attack_percentage`, `observed_area`, `alert_area`) tidak tereksekusi.

---

## 7. Rekomendasi Selarasan Konsep

### P0 — Selaraskan terminologi & kuantifikasi inti
1. **Hama/OPT:** tambahkan `puso_area_ha` (luas puso kuantitatif) dan `attack_percentage` (intensitas serangan %); hitung `remaining_attack_area_ha = affected_area_ha − Σ controlled_area_ha`.
2. **Irigasi:** ubah `physical_condition` menjadi `Baik / Rusak Ringan / Rusak Sedang / Rusak Berat`; tambahkan `potential_area_ha` (luas potensial) di samping `service_area_ha` (fungsional).
3. **Panen:** tambahkan `yield_type` (GKP/GKG/pipilan kering), `plot_weight_kg`, dan konversi terkonfigurasi ke **ku/ha GKG**.

### P1 — Tambahkan dimensi waktu & entitas
4. **Musim Tanam (MT)** sebagai field pada `reports` (mis. `MT1/MT2/MT3` + tahun), dengan agregasi periode (mingguan/bulanan) untuk pelaporan Kementan.
5. **Entitas poktan/petani**: simpan referensi `kelompok_tani` dan identitas pengelola (untuk Kementan), dengan pengaturan akses/anonymisasi (untuk BPS & UU PDP).
6. **Crosswalk kode wilayah** BPS ↔ Kemendagri ↔ wilayah kerja POPT.

### P2 — Selaraskan konten domain
7. **Pupuk:** tambahkan `rdkk_reference`, `allocation_ton`, `realization_ton`, `het_price`, `is_subsidized`.
8. **Irigasi:** tambahkan master DI (kode + kewenangan), `water_source`, `irrigation_type`, `debit_m3s`.
9. **Cuaca:** tambahkan `rainy_days`, periode dasarian, dan penautan KATAM.
10. **Alsintan:** tambahkan `capacity`, `acquisition_year`, `ownership_status`.
11. **Indikator:** perluas `statistical_impacts` agar memetakan indikator Kementan maupun BPS.

### P3 — Tata kelola & interoperabilitas
12. Selaraskan definisi variabel dengan **metadata statistik (SDI / Romantik BPS)** dan pedoman pelaporan OPT Kementan.
13. Sediakan tabel pemetaan kode OPT internal ↔ kode OPT baku Kementan.

> [!NOTE]
> Beberapa ambang baku (kategori kondisi jaringan irigasi, kelas intensitas serangan OPT, faktor konversi GKP→GKG) perlu dikonfirmasi dengan **pedoman terbaru** dari Ditjen Prasarana dan Sarana Pertanian, Direktorat Perlindungan Tanaman Pangan, dan Fungsi Statistik Produksi BPS Kabupaten Jember sebelum diimplementasikan.

---

## 8. Indikator Keberhasilan (usulan)

| KPI | Target |
|---|---|
| Domain laporan dengan terminologi selaras Kementan | 6/6 |
| Laporan hama dengan luas puso & intensitas serangan terkuantifikasi | 100% |
| Laporan irigasi dengan klasifikasi kondisi baku (Baik/Rusak Ringan/Sedang/Berat) | 100% |
| Laporan panen padi dengan jenis hasil (GKP/GKG) & satuan ku/ha | ≥ 95% |
| Laporan terhubung ke Musim Tanam (MT) | ≥ 90% |
| Tersedia crosswalk kode wilayah BPS ↔ Kemendagri ↔ wilayah kerja POPT | Ada |
