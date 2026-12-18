/* Generator Buku Pedoman JAGAPADI v3 (DOCX). Jalankan: node build.js <kamus.json> <out.docx> */
const fs = require('fs');
const {
  Document, Packer, Paragraph, TextRun, HeadingLevel, AlignmentType, Table, TableRow, TableCell,
  WidthType, ShadingType, BorderStyle, LevelFormat, PageBreak, TableOfContents, Footer, Header,
  PageNumber, TabStopType,
} = require('docx');

// Pemakaian: npm install docx@9 && node build-buku.js apps/web/src/lib/kamus.generated.json docs/pedoman/BUKU-PEDOMAN-JAGAPADI-v1.0.docx
const [, , kamusPath, outPath] = process.argv;
const kamus = JSON.parse(fs.readFileSync(kamusPath, 'utf8'));

// ---------- gaya ----------
const FONT = 'Calibri';
const GREEN = '1F5130';
const GREEN_LIGHT = 'E6F0E8';
const GREY = 'F3F5F3';
const CONTENT_W = 9026; // A4 dengan margin 1" (11906 - 2*1440)

// ---------- helper ----------
const runs = (text, opts = {}) => {
  // dukung **tebal** sederhana
  const parts = String(text).split(/(\*\*[^*]+\*\*|`[^`]+`)/g).filter(Boolean);
  return parts.map((p) => {
    if (p.startsWith('**')) return new TextRun({ text: p.slice(2, -2), bold: true, ...opts });
    if (p.startsWith('`')) return new TextRun({ text: p.slice(1, -1), font: 'Consolas', size: 19, ...opts });
    return new TextRun({ text: p, ...opts });
  });
};
const P = (text, opts = {}) => new Paragraph({ children: runs(text), spacing: { after: 120, line: 288 }, alignment: AlignmentType.JUSTIFIED, ...opts });
const H1 = (t) => new Paragraph({ heading: HeadingLevel.HEADING_1, children: [new TextRun(t)], pageBreakBefore: true });
const H1np = (t) => new Paragraph({ heading: HeadingLevel.HEADING_1, children: [new TextRun(t)] });
const H2 = (t) => new Paragraph({ heading: HeadingLevel.HEADING_2, children: [new TextRun(t)] });
const H3 = (t) => new Paragraph({ heading: HeadingLevel.HEADING_3, children: [new TextRun(t)] });
const B = (t, level = 0) => new Paragraph({ numbering: { reference: 'bullet', level }, children: runs(t), spacing: { after: 60, line: 276 } });
let numRef = 0;
const numbered = (items) => {
  const ref = `num${numRef++}`;
  numberingConfigs.push({
    reference: ref,
    levels: [{ level: 0, format: LevelFormat.DECIMAL, text: '%1.', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 540, hanging: 360 } } } }],
  });
  return items.map((t) => new Paragraph({ numbering: { reference: ref, level: 0 }, children: runs(t), spacing: { after: 60, line: 276 } }));
};
const note = (t) => new Paragraph({
  children: runs(t, { size: 20 }),
  shading: { type: ShadingType.CLEAR, color: 'auto', fill: GREEN_LIGHT },
  border: { left: { style: BorderStyle.SINGLE, size: 18, color: GREEN, space: 6 } },
  spacing: { before: 120, after: 160, line: 276 },
  indent: { left: 120, right: 120 },
});

const border = { style: BorderStyle.SINGLE, size: 4, color: 'BFC9C1' };
const borders = { top: border, bottom: border, left: border, right: border };
/** table(headers, rows, ratios) — ratios dijumlah lalu diskalakan ke lebar konten */
const table = (headers, rows, ratios) => {
  const total = ratios.reduce((a, b) => a + b, 0);
  const widths = ratios.map((r) => Math.floor((r / total) * CONTENT_W));
  widths[widths.length - 1] += CONTENT_W - widths.reduce((a, b) => a + b, 0);
  const cell = (text, i, head, zebra) => new TableCell({
    borders,
    width: { size: widths[i], type: WidthType.DXA },
    shading: head ? { type: ShadingType.CLEAR, color: 'auto', fill: GREEN } : zebra ? { type: ShadingType.CLEAR, color: 'auto', fill: GREY } : undefined,
    margins: { top: 60, bottom: 60, left: 100, right: 100 },
    children: String(text).split('\n').map((line) => new Paragraph({
      children: runs(line, head ? { bold: true, color: 'FFFFFF', size: 19 } : { size: 19 }),
      spacing: { after: 0, line: 252 },
    })),
  });
  return new Table({
    width: { size: CONTENT_W, type: WidthType.DXA },
    columnWidths: widths,
    rows: [
      new TableRow({ tableHeader: true, children: headers.map((h, i) => cell(h, i, true)) }),
      ...rows.map((r, ri) => new TableRow({ cantSplit: true, children: r.map((c, i) => cell(c, i, false, ri % 2 === 1)) })),
    ],
  });
};
const gap = () => new Paragraph({ children: [], spacing: { after: 120 } });
const caption = (t) => new Paragraph({ children: [new TextRun({ text: t, italics: true, size: 18, color: '555555' })], spacing: { before: 60, after: 200 } });

const numberingConfigs = [
  {
    reference: 'bullet',
    levels: [
      { level: 0, format: LevelFormat.BULLET, text: '•', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 540, hanging: 300 } } } },
      { level: 1, format: LevelFormat.BULLET, text: '–', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 1000, hanging: 300 } } } },
    ],
  },
];

const ref = (key) => `lihat Lampiran A (\`${key}\`)`;
const pilihan = (key) => (kamus.variabel[key] ? kamus.variabel[key].nilai.map((n) => n.label).join(', ') : '');

// ======================================================================
// ISI
// ======================================================================
const body = [];

// ---------- Sampul ----------
body.push(
  new Paragraph({ children: [], spacing: { before: 2400 } }),
  new Paragraph({ alignment: AlignmentType.CENTER, children: [new TextRun({ text: 'BUKU PEDOMAN', bold: true, size: 56, color: GREEN, font: FONT })], spacing: { after: 120 } }),
  new Paragraph({ alignment: AlignmentType.CENTER, children: [new TextRun({ text: 'JAGAPADI v3', bold: true, size: 72, color: GREEN, font: FONT })], spacing: { after: 240 } }),
  new Paragraph({ alignment: AlignmentType.CENTER, children: [new TextRun({ text: 'Jember Agrikultur Gapai Prestasi Digital', italics: true, size: 28, color: '444444' })], spacing: { after: 600 } }),
  new Paragraph({ alignment: AlignmentType.CENTER, border: { top: { style: BorderStyle.SINGLE, size: 12, color: GREEN, space: 12 }, bottom: { style: BorderStyle.SINGLE, size: 12, color: GREEN, space: 12 } }, children: [new TextRun({ text: 'Konsep, Definisi, Kamus Variabel, dan Petunjuk Penggunaan', bold: true, size: 30 })], spacing: { after: 1600 } }),
  new Paragraph({ alignment: AlignmentType.CENTER, children: [new TextRun({ text: 'Sistem Pelaporan Lapangan, Verifikasi, dan Analitik Pertanian', size: 24 })], spacing: { after: 80 } }),
  new Paragraph({ alignment: AlignmentType.CENTER, children: [new TextRun({ text: 'Kabupaten Jember (3509)', bold: true, size: 24 })], spacing: { after: 1400 } }),
  new Paragraph({ alignment: AlignmentType.CENTER, children: [new TextRun({ text: `Versi 1.1 — November 2026`, size: 22 })], spacing: { after: 80 } }),
  new Paragraph({ alignment: AlignmentType.CENTER, children: [new TextRun({ text: 'Status: draf untuk telaah BPS Kabupaten Jember dan Dinas Pertanian', size: 20, color: '7A1F1F', italics: true })] }),
);

// ---------- Kata pengantar ----------
body.push(
  H1('Kata Pengantar'),
  P('Buku pedoman ini disusun sebagai acuan bersama bagi seluruh pengguna JAGAPADI v3 — petugas lapangan, verifikator, statistisi, operator, administrator, dan pembaca data — agar setiap laporan dikumpulkan, diperiksa, dan dibaca dengan pengertian yang sama.'),
  P('Buku ini memuat tiga hal. Pertama, **konsep dan definisi** yang menjadi dasar pelaporan. Kedua, **kamus variabel dan indikator** yang menjelaskan arti, satuan, pilihan sah, dan aturan pengisian setiap isian. Ketiga, **petunjuk penggunaan** aplikasi menurut peran pengguna.'),
  P('Daftar kode baku pada Lampiran A dihasilkan langsung dari kamus aplikasi (`config/kamus.php`, versi ' + kamus.versi + '), sehingga selalu sama dengan pilihan yang tampil di formulir. Parameter metodologi yang masih menunggu konfirmasi BPS Kabupaten Jember ditandai secara jelas dan dirangkum pada Lampiran C.'),
  P('Masukan dan koreksi atas buku ini dapat disampaikan kepada administrator aplikasi untuk dimuat dalam revisi berikutnya.'),
  new Paragraph({ children: [new TextRun({ text: 'Jember, November 2026', italics: true })], alignment: AlignmentType.RIGHT, spacing: { before: 360 } }),
  new Paragraph({ children: [new TextRun({ text: 'Tim Pengelola JAGAPADI', bold: true })], alignment: AlignmentType.RIGHT }),
);

// ---------- Daftar isi ----------
body.push(
  new Paragraph({ pageBreakBefore: true, children: [new TextRun({ text: 'Daftar Isi', bold: true, size: 32, color: GREEN, font: FONT })], border: { bottom: { style: BorderStyle.SINGLE, size: 8, color: GREEN, space: 4 } }, spacing: { after: 200 } }),
  new TableOfContents('Daftar Isi', { hyperlink: true, headingStyleRange: '1-2' }),
);

// ---------- BAB I ----------
body.push(
  H1('BAB I  Pendahuluan'),
  H2('1.1 Latar Belakang'),
  P('Informasi kondisi pertanian di lapangan — serangan organisme pengganggu tumbuhan (OPT), kondisi irigasi, ketersediaan pupuk, hasil panen, cuaca, dan alat mesin pertanian — dibutuhkan cepat dan dapat dipertanggungjawabkan. Informasi ini menjadi bahan konfirmasi fenomena untuk statistik pertanian seperti Kerangka Sampel Area (KSA), Survei Ubinan, dan Produk Domestik Regional Bruto (PDRB) Lapangan Usaha A.'),
  P('JAGAPADI v3 dibangun untuk menjembatani kebutuhan operasional Dinas Pertanian dan Badan Pusat Statistik (BPS) Kabupaten Jember: laporan dikumpulkan dari lapangan, diverifikasi berjenjang, lalu diolah menjadi rekap fenomena per kecamatan.'),
  H2('1.2 Tujuan'),
  ...['Menyeragamkan pengertian konsep dan definisi yang dipakai dalam pelaporan.', 'Menjadi kamus resmi variabel, satuan, dan kode baku aplikasi.', 'Menjelaskan rumus indikator turunan dan aturan mutu data.', 'Memberi petunjuk langkah demi langkah penggunaan aplikasi sesuai peran.'].map((t) => B(t)),
  H2('1.3 Dasar Hukum dan Rujukan'),
  ...['Undang-Undang Nomor 16 Tahun 1997 tentang Statistik.', 'Undang-Undang Nomor 27 Tahun 2022 tentang Pelindungan Data Pribadi.', 'Peraturan Presiden Nomor 39 Tahun 2019 tentang Satu Data Indonesia.', 'Dokumen kebutuhan produk (PRD) dan metadata Satu Data Indonesia JAGAPADI v3.'].map((t) => B(t)),
  H2('1.4 Ruang Lingkup'),
  table(['Aspek', 'Cakupan'], [
    ['Wilayah', 'Kabupaten Jember (kode BPS 3509): 31 kecamatan, 248 desa/kelurahan, 16.543 Satuan Lingkungan Setempat (SLS)'],
    ['Domain laporan', 'Hama/OPT, Irigasi, Pupuk, Panen & Ubinan, Cuaca/Iklim, Alsintan'],
    ['Periodisitas', 'Harian (laporan lapangan), bulanan (KSA dan rekap), triwulanan (PDRB)'],
    ['Unit observasi', 'SLS atau segmen KSA tempat fenomena diamati'],
    ['Pengguna', 'Superadmin, admin, operator, statistisi, petugas, viewer'],
  ], [1, 3]),
  gap(),
  H2('1.5 Sistematika Buku'),
  P('Bab II menjelaskan konsep umum. Bab III mengatur siklus laporan dan hak akses. Bab IV adalah kamus variabel per domain. Bab V menjelaskan indikator dan aturan mutu data. Bab VI mengatur kerahasiaan. Bab VII berisi petunjuk penggunaan menurut peran. Bab VIII menjelaskan data eksternal (cuaca BMKG, curah hujan historis, harga bahan pokok, dan inflasi), dan Bab IX memuat pemecahan masalah. Lampiran memuat kode baku, parameter metodologi, hal yang menunggu konfirmasi, dan riwayat revisi.'),
);

// ---------- BAB II ----------
body.push(
  H1('BAB II  Konsep dan Definisi Umum'),
  H2('2.1 Laporan Lapangan dan Kejadian'),
  table(['Konsep', 'Definisi', 'Batas penafsiran'], [
    ['Laporan lapangan', 'Catatan temuan yang dibuat pengguna, dikaitkan dengan tanggal, wilayah, domain, dan detail sesuai domain.', 'Satu laporan tidak selalu mewakili satu kejadian unik.'],
    ['Kejadian', 'Peristiwa di lapangan yang dapat dilaporkan oleh lebih dari satu petugas.', 'Jangan menyebut "jumlah kejadian" bila yang dihitung adalah jumlah laporan.'],
    ['Data referensi', 'Data acuan atau pembanding: master wilayah, katalog OPT, KSA, rilis BPS, harga, dan iklim.', 'KSA dan laporan petugas adalah sumber berbeda; pencocokan memerlukan wilayah, periode, komoditas, dan satuan yang sepadan.'],
    ['Indikator turunan', 'Ukuran yang dihitung dari isian atau kumpulan laporan, misalnya produktivitas dan luas terdampak.', 'Harus menyebut rumus, satuan, tanggal acuan, cakupan, dan status laporan yang dihitung.'],
    ['UUID klien', 'Pengenal unik yang dibuat perangkat untuk setiap laporan.', 'Mencegah pengiriman ganda laporan yang sama; bukan pengenal kejadian lintas petugas.'],
  ], [1.2, 2.2, 2.2]),
  gap(),
  note('Satuan yang sama tidak membuat ukuran antar-domain setara. Luas terdampak banjir dan luas panen sama-sama dalam hektare, tetapi tidak boleh dijumlahkan menjadi satu indikator.'),
  H2('2.2 Domain Laporan'),
  table(['Kode', 'Domain', 'Fenomena yang dilaporkan', 'Prefiks nomor'], [
    ['pest', 'Hama/OPT', 'Serangan organisme pengganggu tumbuhan beserta luas dan intensitasnya', 'LH'],
    ['irrigation', 'Irigasi', 'Kondisi saluran irigasi, debit air, dan penanganan kerusakan', 'LI'],
    ['fertilizer', 'Pupuk', 'Jenis dan ketersediaan pupuk di tingkat petani', 'LP'],
    ['harvest', 'Panen & Ubinan', 'Luas, volume, produktivitas, dan harga hasil panen', 'LPA'],
    ['weather', 'Cuaca/Iklim', 'Kondisi cuaca, curah hujan, dan dampak cuaca ekstrem', 'LC'],
    ['equipment', 'Alsintan', 'Jumlah dan kondisi alat dan mesin pertanian', 'LAS'],
  ], [1, 1.2, 3, 1]),
  gap(),
  H2('2.3 Wilayah dan Unit Observasi'),
  table(['Istilah', 'Definisi'], [
    ['Kecamatan', 'Wilayah administrasi tingkat kecamatan dengan kode BPS 7 digit (contoh 3509xxx). Wajib diisi pada setiap laporan.'],
    ['Desa/kelurahan', 'Wilayah administrasi di bawah kecamatan; dipilih atau dideteksi dari koordinat.'],
    ['SLS', 'Satuan Lingkungan Setempat — unit wilayah kerja statistik terkecil BPS. Dipakai sebagai unit observasi dan dasar deduplikasi luas.'],
    ['Segmen KSA', 'Segmen amatan Kerangka Sampel Area. Format kode: 9 digit dengan subsegmen opsional, misalnya 350901001-A1 (menunggu konfirmasi BPS).'],
    ['Koordinat', 'Lintang dan bujur titik pengamatan dari GPS perangkat, peta, isian manual, atau metadata foto (EXIF).'],
    ['Ketidaksesuaian koordinat', 'Tanda bahwa titik berada di luar poligon atau radius wilayah yang dipilih. Laporan tetap diterima namun ditandai untuk diperiksa verifikator.'],
  ], [1.2, 4]),
  gap(),
  H2('2.4 Tanggal Acuan'),
  table(['Tanggal', 'Arti'], [
    ['Tanggal observasi (`report_date`)', 'Tanggal petugas mengamati di lapangan, zona waktu Asia/Jakarta.'],
    ['Tanggal kejadian (`event_date`)', 'Tanggal fenomena terjadi. Selisih maksimum terhadap tanggal observasi adalah 45 hari (parameter sementara).'],
    ['Tanggal kirim', 'Saat laporan pertama kali dikirim; nomor laporan dibentuk pada saat ini.'],
    ['Tanggal verifikasi (`verified_at`)', 'Saat laporan diverifikasi atau ditolak.'],
  ], [1.6, 3.4]),
  gap(),
  H2('2.5 Komoditas dan Subkategori PDRB'),
  P('Setiap laporan dapat dikaitkan dengan komoditas. Komoditas dikelompokkan ke dalam subkategori PDRB Lapangan Usaha A sebagai berikut (menunggu konfirmasi BPS):'),
  table(['Subkategori', 'Nama', 'Komoditas'], [
    ['A.1.a', 'Tanaman Pangan', 'padi, jagung, kedelai, edamame'],
    ['A.1.b', 'Tanaman Hortikultura Semusim', 'cabai, cabai rawit, cabai besar, bawang merah'],
    ['A.1.c', 'Perkebunan Semusim', 'tembakau, tebu'],
    ['A.1.d', 'Hortikultura Tahunan', 'jeruk, buah naga, pisang, hortikultura lain'],
    ['A.1.e', 'Perkebunan Tahunan', 'kopi, kakao, karet, kelapa'],
    ['A.1.f, A.1.g, A.2, A.3', 'Peternakan, Jasa Pertanian, Kehutanan, Perikanan', 'Tidak dicakup oleh laporan lapangan JAGAPADI'],
  ], [1.2, 2, 2.6]),
  gap(),
  H2('2.6 Musim Tanam'),
  table(['Musim', 'Rentang bulan'], [
    ['MT I', 'Oktober – Maret (lintas tahun)'],
    ['MT II', 'April – Juli'],
    ['MT III', 'Agustus – September'],
  ], [1, 3]),
);

// ---------- BAB III ----------
body.push(
  H1('BAB III  Siklus Laporan dan Hak Akses'),
  H2('3.1 Status Laporan'),
  table(['Status', 'Tampilan', 'Arti operasional', 'Masuk agregat'], [
    ['Draf', 'Draf', 'Temuan awal; detail boleh belum lengkap dan dapat dilengkapi.', 'Tidak'],
    ['Submitted', 'Dikirim', 'Lolos validasi pengiriman; menunggu verifikasi.', 'Ya'],
    ['Diverifikasi', 'Diverifikasi', 'Diterima pada tahap verifikasi.', 'Ya'],
    ['Ditolak', 'Ditolak', 'Dikembalikan dengan catatan wajib minimal 5 karakter; dapat diperbaiki dan dikirim ulang dengan nomor yang sama.', 'Tidak'],
    ['Diarsipkan', 'Diarsipkan', 'Laporan terverifikasi yang telah diarsipkan.', 'Tidak'],
  ], [1.1, 1.1, 3.4, 1]),
  gap(),
  H2('3.2 Alur Status'),
  ...numbered([
    'Petugas membuat laporan dan menyimpannya sebagai **Draf**, atau langsung mengirimnya.',
    'Saat dikirim, laporan harus lengkap sesuai domain dan memiliki 1–5 foto; statusnya menjadi **Dikirim**.',
    'Verifikator memeriksa lalu **memverifikasi** atau **menolak** dengan catatan.',
    'Laporan yang ditolak diperbaiki pemiliknya lalu dikirim ulang (kembali ke Dikirim).',
    'Laporan terverifikasi dapat **diarsipkan** oleh admin atau operator.',
  ]),
  note('Petugas hanya dapat mengubah laporan miliknya yang berstatus Draf atau Ditolak. Secara bawaan, verifikator tidak boleh memverifikasi laporannya sendiri (prinsip empat mata).'),
  H2('3.3 Nomor Laporan'),
  P('Nomor laporan dibentuk sekali saat laporan pertama kali dikirim, dengan format `PREFIKS-YYYYMMDD-NNNN`, misalnya `LH-20261118-0001`. Prefiks mengikuti domain (Tabel 2.2). Pengiriman ulang laporan yang ditolak mempertahankan nomor lama.'),
  H2('3.4 Peran Pengguna'),
  table(['Peran', 'Fungsi utama'], [
    ['Superadmin', 'Seluruh hak, termasuk konfigurasi sistem global.'],
    ['Admin', 'Pengguna, master wilayah dan OPT, verifikasi, arsip, data referensi, audit, penutupan periode.'],
    ['Operator', 'Verifikasi, arsip, katalog OPT dan telaah usulan OPT, data referensi, ekspor.'],
    ['Statistisi', 'Analitik fenomena, verifikasi statistik, data referensi, ekspor, penutupan periode.'],
    ['Petugas', 'Membuat, melengkapi, dan mengirim laporan; foto dan GPS; kerja offline; usulan OPT.'],
    ['Viewer', 'Membaca dashboard, peta, dan laporan resmi; ekspor agregat.'],
  ], [1.2, 4]),
  gap(),
  H2('3.5 Matriks Hak Akses'),
  P('Tanda ✓ berarti peran memiliki izin tersebut. Superadmin memiliki semua izin; admin memiliki semua izin kecuali `system.manage`.'),
  (() => {
    const perms = [
      ['users.manage', 'Kelola pengguna'], ['audit.view', 'Lihat log audit'], ['regions.view', 'Lihat wilayah'], ['regions.manage', 'Kelola wilayah'],
      ['opts.view', 'Lihat katalog OPT'], ['opts.manage', 'Kelola katalog OPT'], ['opt-proposals.create', 'Ajukan usulan OPT'], ['opt-proposals.review', 'Telaah usulan OPT'],
      ['reports.create', 'Buat laporan'], ['reports.view', 'Lihat laporan'], ['reports.update', 'Ubah laporan'], ['reports.submit', 'Kirim laporan'],
      ['reports.verify', 'Verifikasi/tolak'], ['reports.archive', 'Arsipkan'], ['reports.delete', 'Hapus laporan'], ['dashboard.view', 'Lihat dashboard'],
      ['reference-data.view', 'Lihat data referensi'], ['reference-data.manage', 'Kelola/impor referensi'], ['exports.generate', 'Ekspor agregat'],
      ['exports.microdata', 'Ekspor data mikro'], ['periods.close', 'Tutup periode'],
    ];
    const role = {
      operator: ['regions.view', 'opts.view', 'opts.manage', 'opt-proposals.create', 'opt-proposals.review', 'reports.create', 'reports.view', 'reports.submit', 'reports.verify', 'reports.archive', 'dashboard.view', 'reference-data.view', 'reference-data.manage', 'exports.generate', 'exports.microdata'],
      statistisi: ['regions.view', 'opts.view', 'reports.view', 'reports.verify', 'dashboard.view', 'reference-data.view', 'reference-data.manage', 'exports.generate', 'exports.microdata', 'periods.close'],
      petugas: ['regions.view', 'opts.view', 'opt-proposals.create', 'reports.create', 'reports.view', 'reports.update', 'reports.submit', 'reports.delete', 'dashboard.view', 'reference-data.view', 'exports.generate'],
      viewer: ['regions.view', 'opts.view', 'reports.view', 'dashboard.view', 'reference-data.view', 'exports.generate'],
    };
    const ck = (r, p) => (role[r].includes(p) ? '✓' : '');
    return table(['Izin', 'Arti', 'Admin', 'Operator', 'Statistisi', 'Petugas', 'Viewer'],
      perms.map(([p, a]) => [`\`${p}\``, a, '✓', ck('operator', p), ck('statistisi', p), ck('petugas', p), ck('viewer', p)]),
      [2.2, 2, 0.8, 0.9, 0.9, 0.8, 0.8]);
  })(),
  gap(),
  H2('3.6 Pembatasan Data'),
  ...['Petugas hanya melihat dan mengubah laporan miliknya.', 'Viewer hanya melihat laporan berstatus resmi, tanpa identitas dan dengan koordinat dibulatkan.', 'Verifikator dapat melihat laporan dari seluruh wilayah.', 'Ekspor data mikro hanya untuk peran dengan izin `exports.microdata`.'].map((t) => B(t)),
);

// ---------- BAB IV ----------
const varTable = (rows) => table(['Variabel', 'Label', 'Definisi', 'Tipe / satuan', 'Wajib saat kirim'], rows, [1.7, 1.3, 2.8, 1.2, 1.1]);
body.push(
  H1('BAB IV  Kamus Variabel'),
  H2('4.1 Cara Membaca Kamus'),
  P('Setiap variabel dijelaskan dengan nama teknis (nama kolom), label yang tampil di aplikasi, definisi, tipe data dan satuan, serta keterangan wajib isi. Untuk variabel berpilihan, daftar kode dan label lengkap ada di Lampiran A. **Kode** adalah nilai yang tersimpan di basis data; **label** adalah teks yang tampil di layar.'),
  P('Keterangan "Wajib saat kirim" berlaku ketika laporan dikirim. Laporan berstatus Draf boleh disimpan dengan isian yang belum lengkap.'),
  H2('4.2 Variabel Identitas, Waktu, dan Lokasi'),
  varTable([
    ['`report_number`', 'Nomor laporan', 'Identitas unik laporan, dibentuk saat pertama dikirim.', 'Teks', 'Otomatis'],
    ['`client_uuid`', 'UUID klien', 'Pengenal unik buatan perangkat untuk mencegah laporan ganda.', 'UUID', 'Otomatis'],
    ['`report_type`', 'Domain laporan', 'Domain fenomena yang dilaporkan; ' + ref('report_type') + '.', 'Kategori', 'Ya'],
    ['`status`', 'Status', 'Posisi laporan dalam siklus (Bab III).', 'Kategori', 'Otomatis'],
    ['`report_date`', 'Tanggal observasi', 'Tanggal pengamatan di lapangan.', 'Tanggal', 'Ya'],
    ['`event_date`', 'Tanggal kejadian', 'Tanggal fenomena terjadi; maksimum 45 hari sebelum tanggal observasi.', 'Tanggal', 'Tidak'],
    ['`district_id`', 'Kecamatan', 'Kecamatan lokasi fenomena.', 'Kode wilayah', 'Ya (juga untuk draf)'],
    ['`village_id`', 'Desa/kelurahan', 'Desa lokasi fenomena.', 'Kode wilayah', 'Tidak'],
    ['`sls_id`', 'SLS', 'Satuan Lingkungan Setempat lokasi pengamatan.', 'ID SLS', 'Tidak'],
    ['`location_name`', 'Nama lokasi', 'Nama hamparan, blok, atau patokan lokasi.', 'Teks ≤255', 'Tidak'],
    ['`address_detail`', 'Detail alamat', 'Keterangan alamat tambahan.', 'Teks ≤300', 'Tidak'],
    ['`latitude`, `longitude`', 'Koordinat', 'Lintang (−90 s.d. 90) dan bujur (−180 s.d. 180) titik pengamatan.', 'Derajat desimal', 'Tidak'],
    ['`notes`', 'Catatan', 'Keterangan bebas dari petugas.', 'Teks ≤5.000', 'Tidak'],
    ['`photos`', 'Foto bukti', 'Foto kondisi lapangan, JPEG/PNG/WebP, maksimum 5 MB per foto.', '1–5 berkas', 'Ya, minimal 1'],
  ]),
  gap(),
  H2('4.3 Variabel Konteks Statistik BPS'),
  varTable([
    ['`commodity`', 'Komoditas', 'Komoditas terkait fenomena, dari daftar komoditas aktif (Bab 2.5).', 'Kode komoditas', 'Tidak'],
    ['`ksa_segment_code`', 'Kode segmen KSA', 'Segmen amatan KSA tempat fenomena diamati. Prefiks yang tidak cocok dengan kecamatan hanya ditandai, tidak ditolak.', 'Kode ≤20', 'Tidak'],
    ['`ksa_phase`', 'Fase amatan KSA', 'Fase tanaman pada segmen saat diamati, dari tabel fase KSA per komoditas.', 'Kode fase', 'Tidak'],
    ['`statistical_impacts`', 'Dampak statistik', 'Indikator BPS yang berpotensi terdampak; boleh lebih dari satu (maks. 5). ' + ref('statistical_impacts') + '.', 'Daftar kategori', 'Tidak'],
    ['`quality_flags`', 'Flag kewajaran', 'Penanda otomatis bila nilai di luar batas wajar (Bab 5.4).', 'Daftar kode', 'Otomatis'],
  ]),
  gap(),
  H2('4.4 Domain Hama/OPT'),
  varTable([
    ['`opt_id`', 'Jenis OPT', 'Organisme pengganggu tumbuhan yang ditemukan, dari Katalog OPT.', 'Referensi katalog', 'Ya'],
    ['`crop_type`', 'Jenis tanaman', 'Tanaman yang diserang.', 'Teks ≤100', 'Tidak'],
    ['`crop_age_days`', 'Umur tanaman', 'Umur tanaman saat pengamatan.', 'Hari (≥1)', 'Tidak'],
    ['`crop_phase`', 'Fase tanaman', 'Fase pertumbuhan tanaman sesuai komoditas.', 'Kode fase', 'Tidak'],
    ['`intensity_level`', 'Intensitas serangan', 'Tingkat keparahan serangan: ' + pilihan('pest_detail.intensity_level') + '.', 'Kategori', 'Ya'],
    ['`affected_area_ha`', 'Luas terserang', 'Luas tanaman yang terkena serangan OPT.', 'Hektare (≥0)', 'Ya'],
    ['`threatened_area_ha`', 'Luas populasi', 'Seluruh tanaman di hamparan, baik yang terkena maupun yang tidak terkena OPT.', 'Hektare (≥0)', 'Tidak'],
    ['`population_intensity`', 'Populasi/intensitas', 'Hasil hitung populasi atau intensitas OPT.', 'Angka (satuan ETL)', 'Tidak'],
    ['`etl_unit`', 'Satuan ETL', 'Satuan ambang ekonomi (Economic Threshold Level) dari katalog OPT.', 'Teks', 'Tidak'],
    ['`is_above_etl`', 'Di atas ETL', 'Penanda bahwa populasi melampaui ambang ekonomi.', 'Ya/Tidak', 'Otomatis'],
    ['`control_recommendation`', 'Rekomendasi pengendalian', 'Saran tindakan pengendalian.', 'Teks', 'Tidak'],
  ]),
  gap(),
  H3('Tindak Lanjut Pengendalian OPT'),
  P('Setelah laporan hama, petugas atau verifikator dapat mencatat tindak lanjut pengendalian (Gerdal).'),
  varTable([
    ['`action_date`', 'Tanggal aksi', 'Tanggal pengendalian dilakukan.', 'Tanggal', 'Ya'],
    ['`control_method`', 'Metode pengendalian', pilihan('followup.control_method') + '.', 'Kategori', 'Ya'],
    ['`controlled_area_ha`', 'Luas terkendali', 'Luas yang telah dikendalikan.', 'Hektare (0–9.999,99)', 'Tidak'],
    ['`chemicals_or_agents_used`', 'Bahan aktif', 'Agens hayati atau pestisida yang dipakai.', 'Teks ≤255', 'Tidak'],
    ['`outcome_status`', 'Status hasil', pilihan('followup.outcome_status') + '.', 'Kategori', 'Ya'],
  ]),
  gap(),
  H2('4.5 Domain Irigasi'),
  varTable([
    ['`irrigation_area_name`', 'Nama daerah irigasi', 'Nama daerah irigasi atau saluran yang diamati.', 'Teks ≤200', 'Tidak'],
    ['`channel_type`', 'Jenis saluran', pilihan('irrigation_detail.channel_type') + '.', 'Kategori', 'Ya'],
    ['`physical_condition`', 'Kondisi fisik', pilihan('irrigation_detail.physical_condition') + '.', 'Kategori', 'Ya'],
    ['`water_discharge_status`', 'Status debit air', pilihan('irrigation_detail.water_discharge_status') + '.', 'Kategori', 'Ya'],
    ['`service_area_ha`', 'Luas layanan', 'Luas sawah yang dilayani saluran.', 'Hektare (≥0)', 'Tidak'],
    ['`repair_status`', 'Status penanganan', pilihan('irrigation_detail.repair_status') + '.', 'Kategori', 'Tidak'],
    ['`action_taken`', 'Tindakan', 'Tindakan yang sudah dilakukan.', 'Teks', 'Tidak'],
  ]),
  gap(),
  H2('4.6 Domain Pupuk'),
  varTable([
    ['`fertilizer_type`', 'Jenis pupuk', pilihan('fertilizer_detail.fertilizer_type') + '.', 'Kategori', 'Ya'],
    ['`availability_status`', 'Ketersediaan', pilihan('fertilizer_detail.availability_status') + '.', 'Kategori', 'Tidak'],
    ['`related_opt_id`', 'OPT terkait', 'OPT yang terkait dengan kebutuhan pupuk/pestisida, bila ada.', 'Referensi katalog', 'Tidak'],
    ['`dosage_amount`, `dosage_unit`', 'Takaran (usang)', 'Tidak lagi diisi melalui formulir; dipertahankan untuk laporan lama.', 'Angka / kategori', 'Tidak'],
    ['`application_method`', 'Cara aplikasi (usang)', 'Tidak lagi diisi melalui formulir; dipertahankan untuk laporan lama.', 'Kategori', 'Tidak'],
  ]),
  gap(),
  H2('4.7 Domain Panen dan Ubinan'),
  varTable([
    ['`commodity`', 'Komoditas panen', 'Komoditas yang dipanen; harus sama dengan komoditas laporan bila diisi.', 'Kode komoditas', 'Ya'],
    ['`variety`', 'Varietas', 'Nama varietas, misalnya Inpari 32.', 'Teks ≤100', 'Tidak'],
    ['`harvest_area_ha`', 'Luas panen', 'Luas lahan yang dipanen.', 'Hektare (0–9.999,99)', 'Ya'],
    ['`harvest_volume`', 'Volume panen', 'Jumlah hasil panen.', 'Angka (≥0)', 'Ya'],
    ['`volume_unit`', 'Satuan volume', pilihan('harvest_detail.volume_unit') + '.', 'Kategori', 'Ya'],
    ['`farmer_price_per_kg`', 'Harga petani', 'Harga jual hasil per kilogram di tingkat petani.', 'Rp/kg', 'Tidak'],
    ['`yield_type`', 'Jenis hasil', pilihan('harvest_detail.yield_type') + '.', 'Kategori', 'Ya untuk padi'],
    ['`price_quality`', 'Kualitas harga', 'Kualitas gabah yang menjadi dasar harga: ' + pilihan('harvest_detail.price_quality') + '.', 'Kategori', 'Tidak'],
    ['`buyer_type`', 'Jenis pembeli', pilihan('harvest_detail.buyer_type') + '.', 'Kategori', 'Tidak'],
    ['`measurement_method`', 'Metode ukur', pilihan('harvest_detail.measurement_method') + '.', 'Kategori', 'Ya untuk padi'],
    ['`plot_weight_kg`', 'Berat plot ubinan', 'Berat hasil dari plot ubinan.', 'Kilogram', 'Ya bila metode ubinan'],
    ['`plot_size_m2`', 'Luas plot', 'Luas plot ubinan; bawaan 6,25 m² (2,5 × 2,5 m).', 'm² (0,01–100.000)', 'Tidak'],
    ['`productivity_ton_ha`', 'Produktivitas (ton/ha)', 'Dihitung otomatis dari volume ÷ luas panen.', 'ton/ha', 'Otomatis'],
    ['`productivity_ku_ha_gkg`', 'Produktivitas (ku/ha GKG)', 'Dihitung otomatis menurut Bab 5.2.', 'ku/ha GKG', 'Otomatis'],
    ['`conversion_factor_used`', 'Faktor konversi', 'Faktor GKP→GKG yang dipakai saat menghitung.', 'Angka', 'Otomatis'],
  ]),
  gap(),
  H2('4.8 Domain Cuaca/Iklim'),
  varTable([
    ['`weather_condition`', 'Kondisi cuaca', pilihan('weather_detail.weather_condition') + '.', 'Kategori', 'Ya'],
    ['`temperature_c`', 'Suhu', 'Suhu udara saat pengamatan.', '°C (10–45)', 'Tidak'],
    ['`humidity_pct`', 'Kelembapan', 'Kelembapan udara relatif.', '% (0–100)', 'Tidak'],
    ['`rainfall_mm`', 'Curah hujan', 'Curah hujan terukur.', 'mm (≥0)', 'Tidak'],
    ['`wind_speed_kmh`', 'Kecepatan angin', 'Kecepatan angin.', 'km/jam (≥0)', 'Tidak'],
    ['`wind_direction`', 'Arah angin', 'Arah datangnya angin, misalnya Barat Daya.', 'Teks ≤50', 'Tidak'],
    ['`impacted_area_ha`', 'Luas terdampak', 'Luas tanaman terdampak cuaca ekstrem.', 'Hektare (≥0)', 'Tidak'],
  ]),
  gap(),
  H2('4.9 Domain Alsintan'),
  varTable([
    ['`equipment_category`', 'Kategori alsintan', pilihan('equipment_detail.equipment_category') + '.', 'Kategori', 'Ya'],
    ['`equipment_name`', 'Nama alat/sarana', 'Nama atau merek alat.', 'Teks ≤200', 'Ya'],
    ['`unit_count`', 'Jumlah unit', 'Banyaknya unit alat.', 'Unit (≥1)', 'Ya'],
    ['`condition_status`', 'Kondisi', pilihan('equipment_detail.condition_status') + '.', 'Kategori', 'Ya'],
    ['`ownership_group`', 'Kelompok pemilik', 'Pemilik atau pengelola: Poktan, Gapoktan, UPJA, dan sebagainya.', 'Teks ≤150', 'Tidak'],
  ]),
  gap(),
  H2('4.10 Data Referensi'),
  table(['Data', 'Isi', 'Pengelola'], [
    ['Master wilayah & SLS', 'Kecamatan, desa, SLS beserta koordinat, poligon batas, dan luas baku sawah (LBS).', 'Admin'],
    ['Komoditas', 'Kode, nama, grup, subkategori PDRB, dan kode KBLI.', 'Admin'],
    ['Fase tanaman & fase KSA', 'Daftar fase per komoditas dengan urutan baku.', 'Admin'],
    ['Katalog OPT', 'Kode, nama umum/ilmiah/lokal, kategori, tingkat bahaya, tanaman sasaran, ETL, gejala, pengendalian, foto.', 'Admin, operator'],
    ['KSA bulanan', 'Per kecamatan, bulan, dan komoditas: luas panen, puso, bera, tanam, perkiraan produksi; status rilis dan versi data.', 'Admin, operator, statistisi'],
    ['Rilis BPS', 'Angka resmi (ARAM/ATAP) per indikator, komoditas, dan periode untuk evaluasi akurasi.', 'Admin, operator, statistisi'],
  ], [1.4, 3.6, 1.2]),
);

// ---------- BAB V ----------
body.push(
  H1('BAB V  Indikator dan Mutu Data'),
  H2('5.1 Kamus Indikator'),
  table(['Indikator', 'Definisi / rumus', 'Satuan', 'Level'], [
    ['Jumlah laporan', 'Jumlah laporan berstatus Dikirim dan Diverifikasi dalam cakupan dan filter yang dipilih.', 'laporan', 'kecamatan, kabupaten'],
    ['Jumlah laporan terverifikasi', 'Jumlah laporan berstatus Diverifikasi.', 'laporan', 'kecamatan, kabupaten'],
    ['Luas terdampak OPT', 'Jumlah luas terserang dari laporan hama setelah deduplikasi (Bab 5.3).', 'ha', 'kecamatan'],
    ['Luas terdampak cuaca', 'Jumlah luas terdampak dari laporan cuaca setelah deduplikasi.', 'ha', 'kecamatan'],
    ['Luas panen', 'Jumlah luas panen dari laporan panen atau KSA.', 'ha', 'kecamatan, kabupaten'],
    ['Produktivitas padi', 'Produktivitas tertimbang luas: Σ(produktivitas × luas) ÷ Σ luas.', 'ku/ha GKG', 'kecamatan, kabupaten'],
    ['Harga petani rata-rata', 'Rata-rata harga tertimbang volume.', 'Rp/kg', 'kecamatan, kabupaten'],
    ['Anomali KSA', 'Jumlah temuan under-reporting, over-reporting, dan deviasi panen (Bab 5.5).', 'kejadian', 'kecamatan'],
    ['Selisih akurasi', 'Selisih angka internal terhadap rilis ARAM/ATAP.', '%', 'kabupaten'],
  ], [1.5, 3.2, 0.9, 1.3]),
  gap(),
  note('Produktivitas gabungan dihitung dari total hasil dibagi total luas, bukan rata-rata sederhana. Contoh: (14 + 4) ton ÷ (2 + 1) ha = 6 ton/ha, bukan 5,5 ton/ha.'),
  H2('5.2 Produktivitas Ubinan'),
  ...[
    '**Metode ubinan 2,5 × 2,5 m:** produktivitas (ku/ha) = berat plot (kg) ÷ luas plot (m²) × 100.',
    '**Metode timbang atau taksiran petani:** produktivitas (ku/ha) = volume dalam kuintal ÷ luas panen (ha). Konversi volume: 1 ton = 10 kuintal; 1 kg = 0,01 kuintal.',
    '**Jenis hasil GKP:** hasil dikalikan faktor konversi GKP→GKG sebesar 0,83 (parameter sementara).',
  ].map((t) => B(t)),
  P('Contoh: berat plot 4,5 kg GKP pada plot 6,25 m² → 4,5 ÷ 6,25 × 100 = 72 ku/ha GKP → 72 × 0,83 = 59,76 ku/ha GKG.'),
  H2('5.3 Deduplikasi Luas'),
  P('Beberapa petugas dapat melaporkan hamparan yang sama. Agar luas tidak terhitung ganda, luas dideduplikasi dengan mengambil **nilai maksimum per SLS (atau desa bila SLS kosong), per domain, per komoditas, per bulan**, lalu dijumlahkan ke tingkat kecamatan.'),
  H2('5.4 Flag Kewajaran'),
  P('Saat dikirim, laporan diperiksa otomatis. Nilai di luar batas tidak ditolak, tetapi diberi flag agar diperiksa verifikator.'),
  table(['Kode flag', 'Kondisi', 'Batas bawaan'], [
    ['`produktivitas_di_luar_kewajaran`', 'Produktivitas di luar rentang wajar komoditas.', 'Padi 1–12; jagung 1–11; kedelai 0,4–3,5; tebu 30–150; tembakau 0,5–4 (ton/ha)'],
    ['`harga_di_luar_hpp`', 'Harga petani menyimpang dari Harga Pembelian Pemerintah.', '±25% dari HPP (GKP Rp4.600/kg; GKG Rp5.300/kg)'],
    ['`luas_melebihi_sls`', 'Luas yang dilaporkan melebihi luas SLS.', '100% luas SLS'],
    ['`cuaca_berbeda_estimasi`', 'Laporan cuaca bertentangan dengan SEMUA sumber cuaca eksternal yang tersedia (prakiraan BMKG, CHIRPS, ERA5) pada kecamatan dan tanggal kejadian.', 'Hujan Lebat/Banjir: hujan < 1 mm hari itu & kemarin; Cerah: hujan ≥ 20 mm; Kekeringan: hujan ≥ 150 mm/30 hari'],
    ['`late_for_closed_period`', 'Laporan masuk untuk periode yang sudah ditutup; snapshot tidak berubah.', '—'],
  ], [2.2, 2.4, 2.4]),
  gap(),
  H2('5.5 Validasi Silang dengan KSA'),
  table(['Jenis anomali', 'Kondisi pemicu (bawaan)'], [
    ['Under-reporting', 'Puso KSA ≥ 10 ha, tetapi luas terdampak dari laporan < 25% puso KSA.'],
    ['Over-reporting', 'Luas terdampak dari laporan > 10% luas baku sawah (LBS) kecamatan.'],
    ['Deviasi panen', 'Luas panen laporan menyimpang lebih dari 20% dari luas panen KSA.'],
  ], [1.6, 4.4]),
  gap(),
  H2('5.6 Blank Spot'),
  P('**Blank spot** adalah kecamatan tanpa laporan lapangan (0 laporan) pada periode dan filter yang dipilih. Di peta sebaran, blank spot diberi warna khusus dengan garis batas putus-putus, dan daftarnya ditampilkan di bawah peta. Blank spot adalah sinyal kekosongan pelaporan, **bukan** bukti bahwa tidak ada kejadian.'),
  H2('5.7 Kekuatan Bukti untuk PDRB'),
  table(['Label', 'Laporan minimal', 'Kecamatan minimal', 'Pangsa luas KSA minimal'], [
    ['Kuat', '10', '5', '25%'],
    ['Sedang', '3', '2', '5%'],
    ['Lemah', 'Di bawah ambang sedang', '', ''],
  ], [1, 1.5, 1.5, 2]),
  gap(),
  H2('5.8 Penutupan Periode'),
  P('Statistisi atau admin dapat menutup periode (bulan/triwulan) setelah validasi selesai. Saat ditutup, rekap disimpan sebagai **snapshot** bertanda hash sehingga angka yang sudah diterbitkan tidak berubah oleh perubahan laporan sesudahnya. Periode dapat dibuka kembali oleh admin dengan alasan yang dicatat.'),
);

// ---------- BAB VI ----------
body.push(
  H1('BAB VI  Kerahasiaan Data'),
  P('Pengelolaan data mengikuti UU Statistik, UU Pelindungan Data Pribadi, dan prinsip Satu Data Indonesia.'),
  table(['Data', 'Perlakuan untuk viewer dan kanal publik'], [
    ['Nama dan email petugas, identitas verifikator', 'Disembunyikan; di ekspor diganti kode mitra.'],
    ['Nama lokasi, detail alamat, catatan', 'Disembunyikan.'],
    ['Koordinat', 'Dibulatkan menjadi 3 desimal (± 110 m). Data presisi tetap tersimpan untuk verifikasi internal.'],
    ['Foto', 'Disembunyikan.'],
    ['IP pengirim, UUID klien', 'Disembunyikan.'],
  ], [2.2, 3.8]),
  gap(),
  H2('6.1 Supresi Sel Kecil'),
  P('Sel matriks kecamatan dengan **kurang dari 3 laporan** disajikan sebagai "<3" untuk hitungan dan dikosongkan untuk luas atau nilai, serta diberi tanda tersupresi. Di peta, kecamatan tersupresi diwarnai abu-abu.'),
  H2('6.2 Ekspor'),
  ...['Ekspor XLSX/CSV untuk viewer hanya berisi data agregat.', 'Ekspor data mikro dibatasi bagi pemegang izin `exports.microdata`.', 'Log audit mencatat siapa mengakses dan mengubah data tanpa memuat nilai data pribadi.'].map((t) => B(t)),
);

// ---------- BAB VII ----------
body.push(
  H1('BAB VII  Petunjuk Penggunaan'),
  H2('7.1 Memulai'),
  ...numbered([
    'Buka alamat aplikasi **https://jagapadi.my.id** melalui peramban (Chrome, Edge, atau Safari).',
    'Masukkan email dan kata sandi yang diberikan admin, lalu tekan **Masuk**.',
    'Pada login pertama, aplikasi meminta Anda **mengganti kata sandi**. Gunakan kata sandi yang kuat dan jangan dibagikan.',
    'Atur tema terang/gelap dan profil di menu **Pengaturan Akun**.',
  ]),
  H3('Memasang aplikasi di ponsel (PWA)'),
  ...numbered([
    'Buka aplikasi di Chrome (Android) atau Safari (iPhone).',
    'Pilih menu peramban lalu **Tambahkan ke layar utama / Instal aplikasi**.',
    'Aplikasi akan terbuka seperti aplikasi biasa dan tetap bisa dipakai saat sinyal lemah.',
  ]),
  H2('7.2 Menu Aplikasi'),
  table(['Menu', 'Fungsi', 'Tersedia untuk'], [
    ['Beranda / Dashboard', 'Ringkasan jumlah laporan, status, dan grafik.', 'Semua peran'],
    ['Peta Sebaran GIS', 'Titik laporan ber-GPS, kluster hama, batas wilayah.', 'Semua peran'],
    ['Daftar Laporan', 'Pencarian dan penyaringan laporan.', 'Semua peran (sesuai cakupan)'],
    ['Buat Laporan Baru', 'Formulir laporan enam domain.', 'Petugas, operator, admin'],
    ['Verifikasi Laporan', 'Antrean laporan berstatus Dikirim.', 'Operator, statistisi, admin'],
    ['Rekap Fenomena BPS', 'Matriks per kecamatan, peta sebaran, KSA, akurasi, PDRB, cetak, ekspor.', 'Admin, operator, statistisi, viewer'],
    ['Statistik Harga & Iklim', 'Harga konsumen bahan pokok, curah hujan historis per kecamatan, ringkasan tahunan, ekspor CSV.', 'Semua peran'],
    ['Data Referensi BPS', 'Impor dan riwayat data KSA dan rilis BPS.', 'Pemegang izin kelola referensi'],
    ['Master Wilayah & SLS', 'Data kecamatan, desa, dan SLS.', 'Semua peran (kelola: admin)'],
    ['Katalog OPT Pangan', 'Katalog OPT berfoto dan usulan OPT baru.', 'Semua peran (kelola: admin, operator)'],
    ['Manajemen Pengguna', 'Tambah, ubah, nonaktifkan pengguna dan peran.', 'Admin'],
    ['Audit Log Sistem', 'Riwayat aktivitas pengguna.', 'Admin'],
    ['Status Sistem', 'Kesehatan layanan aplikasi.', 'Admin, operator'],
    ['Pengaturan Akun', 'Profil, kata sandi, tema.', 'Semua peran'],
  ], [1.6, 3, 1.8]),
  gap(),
  H2('7.3 Petugas Lapangan'),
  H3('Membuat laporan'),
  ...numbered([
    'Pilih menu **Buat Laporan Baru**.',
    'Pilih **jenis laporan** (domain): Hama/OPT, Irigasi, Pupuk, Panen, Cuaca, atau Alsintan.',
    'Isi **tanggal observasi** dan, bila berbeda, **tanggal kejadian**.',
    'Tentukan **lokasi**: tekan tombol GPS, pilih titik di peta, atau ketik koordinat. Kecamatan, desa, dan SLS akan terisi otomatis dari titik; periksa kembali kebenarannya.',
    'Isi **konteks statistik** bila diketahui: komoditas, kode segmen KSA, fase KSA, dan dampak statistik.',
    'Lengkapi **detail domain**. Isian bertanda * wajib diisi sebelum dikirim (Bab IV).',
    'Tambahkan **1–5 foto** bukti. Foto dikompres otomatis; koordinat dari foto (EXIF) dapat dipakai bila GPS tidak tersedia.',
    'Tekan **Simpan Draf** bila belum lengkap, atau **Kirim** bila sudah lengkap.',
  ]),
  H3('Tips pengisian per domain'),
  ...[
    '**Hama/OPT:** pilih OPT dari katalog (lihat foto pembanding). Bedakan luas terserang (yang terkena) dari luas populasi (seluruh hamparan).',
    '**Irigasi:** isi jenis saluran, kondisi fisik, dan debit air; perbarui status penanganan bila ada perbaikan.',
    '**Pupuk:** cukup isi jenis pupuk dan ketersediaannya di tingkat petani.',
    '**Panen:** untuk padi, jenis hasil dan metode ukur wajib diisi. Bila memakai ubinan, isi berat plot; produktivitas dihitung otomatis.',
    '**Cuaca:** isi kondisi cuaca; ukuran suhu, kelembapan, dan curah hujan bila ada alat ukur.',
    '**Alsintan:** isi kategori, nama alat, jumlah unit, dan kondisinya.',
  ].map((t) => B(t)),
  H3('Bekerja tanpa sinyal (offline)'),
  ...[
    'Laporan yang disimpan atau dikirim saat offline masuk ke antrean di perangkat.',
    'Saat koneksi kembali, antrean dikirim otomatis dan dicoba ulang bila gagal.',
    'Laporan tidak akan tercatat ganda karena setiap laporan memiliki UUID klien.',
    'Jangan keluar akun (logout) sebelum antrean terkirim.',
  ].map((t) => B(t)),
  H3('Memperbaiki laporan yang ditolak'),
  ...numbered([
    'Buka **Daftar Laporan** dan saring status **Ditolak**.',
    'Baca catatan verifikator pada detail laporan.',
    'Tekan **Ubah**, perbaiki isian atau foto, lalu **Kirim** kembali. Nomor laporan tetap sama.',
  ]),
  H3('Mencatat tindak lanjut OPT dan mengusulkan OPT baru'),
  ...[
    'Pada detail laporan hama, isi formulir **Tindak Lanjut**: tanggal aksi, metode pengendalian, luas terkendali, bahan aktif, dan status hasil.',
    'Bila OPT tidak ada di katalog, buka **Katalog OPT Pangan** lalu ajukan **Usulan OPT** beserta gejala serangannya. Usulan akan ditelaah operator/admin.',
  ].map((t) => B(t)),
  H2('7.4 Verifikator (Operator/Statistisi)'),
  ...numbered([
    'Buka **Verifikasi Laporan**; angka di menu menunjukkan jumlah laporan yang menunggu.',
    'Saring berdasarkan kecamatan, domain, atau tanggal, lalu buka detail laporan.',
    'Periksa foto, titik di peta, kelengkapan isian, dan **flag kewajaran** atau tanda ketidaksesuaian koordinat/segmen.',
    'Tekan **Verifikasi** bila laporan layak, atau **Tolak** dengan catatan yang jelas (minimal 5 karakter) tentang apa yang harus diperbaiki.',
  ]),
  note('Kriteria tolak yang disarankan: foto tidak menunjukkan fenomena, lokasi tidak sesuai, nilai tidak wajar tanpa penjelasan, atau laporan ganda untuk hamparan dan tanggal yang sama.'),
  P('Laporan yang menunggu lebih dari 7 hari dihitung sebagai **backlog** pada pemantauan.'),
  H2('7.5 Statistisi: Rekap Fenomena BPS'),
  ...numbered([
    'Buka **Rekap Fenomena BPS** dan pilih periode, komoditas, dan kecamatan.',
    'Baca **matriks per kecamatan** dan **peta sebaran laporan**; klik poligon kecamatan untuk menyaring halaman.',
    'Periksa **blank spot**, kecamatan tersupresi, dan penanda **anomali KSA** di peta.',
    'Tinjau narasi otomatis, tab evaluasi akurasi, dan tab PDRB beserta label kekuatan bukti.',
    'Gunakan **Cetak** untuk laporan cetak, atau **Ekspor** XLSX/CSV.',
    'Setelah validasi selesai, **tutup periode** agar angka terkunci sebagai snapshot.',
  ]),
  H2('7.6 Operator dan Admin'),
  ...[
    '**Pengguna:** tambah pengguna, tetapkan peran dan kecamatan tugas, atur ulang kata sandi, atau nonaktifkan akun.',
    '**Data master:** perbarui wilayah dan SLS, komoditas, fase tanaman, serta katalog OPT; telaah usulan OPT dari petugas.',
    '**Data referensi:** impor KSA bulanan dan rilis BPS melalui **Data Referensi BPS** menggunakan templat CSV yang disediakan; periksa riwayat impor.',
    '**Arsip dan periode:** arsipkan laporan terverifikasi dan buka kembali periode bila diperlukan, dengan alasan tercatat.',
    '**Pemantauan:** tinjau **Audit Log Sistem** dan **Status Sistem** secara berkala.',
  ].map((t) => B(t)),
  H2('7.7 Viewer'),
  P('Viewer dapat membuka dashboard, peta, rekap fenomena, dan daftar laporan resmi. Identitas dan detail lokasi disembunyikan, koordinat dibulatkan, dan sel dengan kurang dari 3 laporan ditampilkan sebagai "<3".'),
  H2('7.8 Prakiraan, Peringatan Dini, dan Statistik Harga & Iklim'),
  ...numbered([
    'Panel **Prakiraan Cuaca 3 Hari** di Beranda dan Peta menampilkan ringkasan BMKG per hari (hujan rata-rata dan tertinggi, suhu, kondisi dominan). Petugas langsung melihat kecamatan tugasnya; pilih kecamatan lain dari daftar di kanan atas.',
    'Bila ada **Peringatan Dini BMKG** untuk kecamatan di Jember, banner merah tampil di panel tersebut dan petugas di kecamatan terdampak menerima notifikasi di ikon lonceng. Pantau lapangan dan laporkan dampaknya melalui laporan domain Cuaca.',
    'Pada detail laporan cuaca, panel **Pembanding Cuaca Eksternal** memperlihatkan hujan menurut BMKG/CHIRPS/ERA5 pada tanggal kejadian. Verifikator menggunakannya sebagai bahan pertimbangan, bukan dasar penolakan otomatis.',
    'Buka menu **Statistik Harga & Iklim** untuk melihat harga konsumen bulanan (opsi indeks = 100), curah hujan bulanan beserta normal bulanan, dan ringkasan tahunan. Pilih tahun, wilayah cuaca, dan hingga 6 komoditas; tekan **Ekspor CSV** untuk mengunduh tabel gabungan.',
  ]),
);

// ---------- BAB VIII (data eksternal) ----------
body.push(
  H1('BAB VIII  Data Eksternal dan Referensi'),
  P('Selain laporan petugas, JAGAPADI memakai data eksternal sebagai pembanding dan bahan analisis. Data eksternal **bukan** isian petugas dan **bukan** angka resmi BPS; setiap tampilan wajib menyebut sumbernya.'),
  H2('8.1 Ringkasan Sumber'),
  table(['Data', 'Sumber', 'Cakupan', 'Pembaruan', 'Sifat'], [
    ['Prakiraan cuaca 3 hari', 'BMKG — API data terbuka (adm4 = kode Kemendagri desa)', '248 desa, slot 3 jam', '07.30 & 19.30 WIB', 'Prakiraan'],
    ['Peringatan dini cuaca', 'BMKG — nowcasting CAP 1.2', 'Kecamatan Jember terdampak (irisan poligon)', 'Tiap 15 menit', 'Peringatan'],
    ['Curah hujan harian historis', 'CHIRPS v2 (UCSB CHC) via ClimateSERV (NASA/USAID SERVIR)', '31 kecamatan (rata-rata poligon), 2018–sekarang', 'Bulanan (tertunda ±7 minggu)', 'Estimasi satelit + pos hujan'],
    ['Cuaca harian historis', 'Open-Meteo Historical Weather API (reanalisis ECMWF ERA5)', '31 kecamatan (titik pusat), 2018–sekarang', 'Mingguan', 'Estimasi reanalisis'],
    ['Harga konsumen bahan pokok', 'SISKAPERBAPO — Disperindag Provinsi Jawa Timur', 'Rata-rata pasar Kabupaten Jember, harian, 2018–sekarang', 'Harian 19.00 WIB', 'Pemantauan harga'],
    ['Inflasi & IHK', 'BPS — tabel dinamis WebAPI (domain 3509)', 'Kabupaten Jember, bulanan, 2018–sekarang', 'Tanggal 3 & 10', 'Statistik resmi BPS'],
  ], [1.4, 2.1, 1.7, 1.1, 1.1]),
  gap(),
  H2('8.2 Variabel Data Eksternal'),
  varTable([
    ['`tp_mm`', 'Curah hujan prakiraan', 'Prakiraan curah hujan pada slot 3 jam (BMKG).', 'mm', 'Otomatis'],
    ['`weather_desc`', 'Kondisi prakiraan', 'Deskripsi cuaca BMKG (mis. Cerah Berawan, Hujan Petir), disimpan apa adanya.', 'Teks', 'Otomatis'],
    ['`rain_mm`', 'Curah hujan harian', 'Total hujan harian kecamatan menurut sumber `chirps` atau `era5`.', 'mm', 'Otomatis'],
    ['`t_max_c`, `t_min_c`, `rh_mean_pct`', 'Suhu & kelembapan harian', 'Suhu maksimum/minimum dan kelembapan rata-rata harian (ERA5).', '°C, %', 'Otomatis'],
    ['`et0_mm`', 'Evapotranspirasi acuan', 'Evapotranspirasi FAO-56 harian (ERA5), berguna untuk neraca air.', 'mm', 'Otomatis'],
    ['`price`', 'Harga konsumen', 'Rata-rata harga harian bahan pokok di pasar yang dipantau di Jember.', 'Rp per satuan item', 'Otomatis'],
    ['`markets`', 'Pasar tercakup', 'Daftar pasar yang membentuk rata-rata pada tanggal itu (berubah antartahun).', 'Daftar', 'Otomatis'],
    ['`value`, `base_year`', 'Nilai inflasi/IHK', 'Nilai tabel dinamis BPS dan tahun dasar IHK yang berlaku.', '% atau indeks', 'Otomatis'],
  ]),
  gap(),
  H2('8.3 Indikator Turunan'),
  table(['Indikator', 'Rumus / definisi', 'Satuan'], [
    ['Hujan bulanan', 'Jumlah hujan harian dalam satu bulan; tingkat kabupaten = rata-rata kecamatan.', 'mm'],
    ['Normal bulanan', 'Rata-rata hujan bulan kalender yang sama dari seluruh tahun lengkap yang tersedia (2018–sekarang).', 'mm'],
    ['Anomali hujan', '(hujan bulan ini − normal bulanan) ÷ normal bulanan × 100.', '%'],
    ['Hari hujan', 'Jumlah hari dengan hujan ≥ 1 mm.', 'hari'],
    ['Harga bulanan', 'Rata-rata harga harian dalam satu bulan; juga minimum dan maksimum.', 'Rp'],
    ['Indeks harga (tampilan)', 'Harga bulan ÷ harga bulan pertama dalam rentang × 100.', 'indeks'],
  ], [1.4, 4, 0.8]),
  gap(),
  H2('8.4 Keterbatasan dan Aturan Pemakaian'),
  ...[
    '**Prakiraan dan estimasi bukan pengamatan.** Jangan menjumlahkan data eksternal dengan luas terdampak dari laporan, dan jangan menyajikannya sebagai angka resmi.',
    '**Antarsumber bisa berbeda jauh.** Contoh: total hujan 2025 di Kaliwates menurut CHIRPS ±3.580 mm, menurut ERA5 ±2.000 mm. Gunakan untuk melihat tren, musim, dan anomali.',
    '**Susunan pasar SISKAPERBAPO berubah** (3 pasar pada 2018, 5 pasar pada 2026); rata-rata kabupaten tidak sepenuhnya sebanding antartahun. Tanggal tanpa data (mis. libur Idulfitri 24–29 Mei 2020) dibiarkan kosong.',
    '**Harga gabah petani tidak tersedia** di SISKAPERBAPO; gunakan isian harga petani pada laporan panen sebagai pembanding.',
    '**Tahun dasar IHK berganti** (2012=100 s.d. 2019; 2018=100 untuk 2020–2023; 2022=100 sejak 2024). Angka IHK tidak boleh disambung antartahun dasar; gunakan laju inflasi (mtm, ytd, yoy).',
    '**Lisensi:** BMKG wajib atribusi "Sumber: BMKG"; Open-Meteo CC BY 4.0 untuk penggunaan non-komersial; CHIRPS domain publik; SISKAPERBAPO milik Disperindag Jatim (disarankan permohonan data resmi).',
  ].map((t) => B(t)),
);

// ---------- BAB VIII ----------
body.push(
  H1('BAB IX  Pemecahan Masalah dan Tanya Jawab'),
  table(['Masalah / pertanyaan', 'Penyebab dan solusi'], [
    ['Tombol GPS tidak mendapatkan lokasi', 'Izinkan akses lokasi untuk peramban, nyalakan GPS, dan coba di tempat terbuka. Alternatif: pilih titik di peta atau gunakan koordinat dari foto.'],
    ['Muncul tanda "koordinat di luar wilayah"', 'Titik berada di luar kecamatan/desa yang dipilih. Periksa kembali pilihan wilayah atau titik peta. Laporan tetap bisa dikirim namun akan diperiksa verifikator.'],
    ['Foto gagal diunggah', 'Gunakan format JPEG/PNG/WebP dengan ukuran maksimum 5 MB; maksimal 5 foto per laporan.'],
    ['Laporan tidak bisa dikirim karena isian belum lengkap', 'Lengkapi isian bertanda * pada domain tersebut dan minimal 1 foto. Simpan sebagai Draf bila belum lengkap.'],
    ['Antrean offline tidak terkirim', 'Pastikan koneksi aktif dan Anda masih masuk dengan akun yang sama. Buka aplikasi; sinkronisasi berjalan otomatis dan akan dicoba ulang.'],
    ['Pilihan yang saya butuhkan tidak ada di daftar', 'Pilih "Lainnya" bila tersedia dan jelaskan di catatan. Usulkan penambahan pilihan kepada admin; daftar pilihan resmi ada di Lampiran A.'],
    ['Angka dashboard saya berbeda dengan rekan', 'Cakupan berbeda menurut peran: petugas hanya melihat laporannya sendiri, viewer melihat laporan resmi. Periksa juga filter periode dan status.'],
    ['Angka kecamatan tampil "<3"', 'Sel disupresi demi kerahasiaan karena jumlah laporan kurang dari 3.'],
    ['Lupa kata sandi', 'Hubungi admin untuk mengatur ulang kata sandi.'],
    ['Laporan cuaca saya ditandai "cuaca_berbeda_estimasi"', 'Semua sumber eksternal mencatat cuaca yang bertentangan dengan laporan. Tanda ini hanya untuk diperiksa verifikator; pastikan tanggal kejadian dan foto bukti sudah tepat, dan jelaskan kondisi lokal di catatan bila perlu.'],
    ['Angka hujan CHIRPS dan ERA5 berbeda', 'Keduanya estimasi dengan metode berbeda (satelit+pos hujan vs reanalisis model). Lihat polanya, bukan angka tunggal.'],
    ['Prakiraan BMKG menampilkan "belum diperbarui >18 jam"', 'Penarikan otomatis gagal atau server tidak terhubung internet. Laporkan ke admin; data terakhir tetap ditampilkan.'],
  ], [2.2, 4]),
);

// ---------- LAMPIRAN A ----------
const domainJudul = { umum: 'Umum', pest: 'Hama/OPT', irrigation: 'Irigasi', fertilizer: 'Pupuk', harvest: 'Panen & Ubinan', weather: 'Cuaca/Iklim', equipment: 'Alsintan' };
body.push(
  H1('Lampiran A  Kode Baku Variabel Berpilihan'),
  P(`Lampiran ini dihasilkan dari kamus aplikasi versi ${kamus.versi}. Kode adalah nilai yang tersimpan di basis data; label adalah teks yang tampil di aplikasi. Status "usang" berarti variabel tidak lagi tampil di formulir dan hanya dipertahankan untuk data lama.`),
);
for (const [dom, judul] of Object.entries(domainJudul)) {
  const entries = Object.entries(kamus.variabel).filter(([, v]) => v.domain === dom);
  if (!entries.length) continue;
  body.push(H2(`A. ${judul}`));
  for (const [key, v] of entries) {
    body.push(
      new Paragraph({ children: [new TextRun({ text: v.label, bold: true }), new TextRun({ text: `  (${key})`, font: 'Consolas', size: 18, color: '555555' }), ...(v.status !== 'aktif' ? [new TextRun({ text: `  — ${v.status}`, italics: true, color: '7A1F1F', size: 19 })] : [])], spacing: { before: 160, after: 80 }, keepNext: true }),
      table(['Kode', 'Label'], v.nilai.map((n) => [`\`${n.kode}\``, n.label]), [2, 3]),
    );
    if (v.catatan) body.push(caption(v.catatan));
  }
}

// ---------- LAMPIRAN B ----------
body.push(
  H1('Lampiran B  Parameter Metodologi'),
  P('Parameter berikut dipakai aplikasi dalam perhitungan dan validasi. Semua bernilai sementara sampai dikonfirmasi BPS Kabupaten Jember.'),
  table(['Parameter', 'Nilai bawaan', 'Kegunaan'], [
    ['Faktor konversi GKP → GKG', '0,83', 'Produktivitas ubinan (Bab 5.2)'],
    ['Luas plot ubinan', '6,25 m²', 'Produktivitas ubinan'],
    ['Format kode segmen KSA', '9 digit + subsegmen opsional (A–C, 1–3)', 'Validasi `ksa_segment_code`'],
    ['Panjang prefiks kecamatan pada segmen', '7 digit', 'Pencocokan segmen dengan kecamatan (ketidakcocokan hanya ditandai)'],
    ['Selisih maksimum tanggal kejadian', '45 hari', 'Validasi `event_date`'],
    ['Verifikasi mandiri', 'Tidak diizinkan', 'Prinsip empat mata'],
    ['Ambang backlog verifikasi', '7 hari', 'Pemantauan'],
    ['Ambang under-reporting', 'Puso ≥ 10 ha; rasio laporan < 25%', 'Validasi silang KSA'],
    ['Ambang over-reporting', '> 10% LBS', 'Validasi silang KSA'],
    ['Toleransi deviasi panen', '20%', 'Validasi silang KSA'],
    ['Strategi deduplikasi', 'Maksimum per SLS/desa, domain, komoditas, dan bulan', 'Luas terdampak'],
    ['HPP gabah', 'GKP Rp4.600/kg; GKG Rp5.300/kg; toleransi ±25%', 'Flag harga'],
    ['Pembulatan koordinat publik', '3 desimal', 'Kerahasiaan'],
    ['Ambang sel minimum', '3 laporan', 'Supresi'],
    ['Pembanding cuaca — kondisi basah', 'Hujan Lebat/Banjir vs hujan < 1 mm hari itu & kemarin di semua sumber', 'Flag `cuaca_berbeda_estimasi`'],
    ['Pembanding cuaca — hari cerah', 'Cerah vs hujan ≥ 20 mm di semua sumber', 'Flag `cuaca_berbeda_estimasi`'],
    ['Pembanding cuaca — kekeringan', 'Kekeringan vs hujan ≥ 150 mm/30 hari di semua sumber', 'Flag `cuaca_berbeda_estimasi`'],
    ['Retensi slot prakiraan BMKG', '30 hari', 'Penyimpanan'],
    ['Jeda permintaan data eksternal', 'BMKG 1,1 detik; SISKAPERBAPO 2 detik; ERA5 20 detik; WebAPI BPS 1,5 detik', 'Etika penarikan data'],
  ], [2.2, 2.2, 2.2]),
);

// ---------- LAMPIRAN C ----------
body.push(
  H1('Lampiran C  Hal yang Menunggu Konfirmasi'),
  ...numbered([
    'Faktor konversi GKP→GKG resmi dan apakah seragam untuk semua varietas.',
    'Ukuran plot ubinan untuk setiap komoditas.',
    'Format kode segmen KSA edisi terbaru dan panjang kode kecamatan pada segmen (6 atau 7 digit).',
    'Daftar dan kode fase KSA untuk padi dan jagung sesuai pedoman KSA terbaru.',
    'Batas keterlambatan pencatatan tanggal kejadian.',
    'Kebijakan verifikasi mandiri saat staf terbatas.',
    'Daftar komoditas per subkategori PDRB, termasuk edamame dan hortikultura.',
    'Ambang validasi silang KSA dan label kekuatan bukti PDRB.',
    'Rentang bulan musim tanam Jember.',
    'Kriteria baku kelas intensitas serangan OPT dan kondisi fisik saluran irigasi.',
    'Status laporan yang dipakai untuk rekap resmi dan tanggal acuan setiap indikator.',
    'Kalimat penanda angka KSA tingkat kecamatan sebagai angka indikatif.',
    'Ambang pembanding laporan cuaca terhadap data eksternal (Lampiran B).',
    'Izin/permohonan data riwayat harga SISKAPERBAPO kepada Disperindag Jawa Timur.',
    'Kesesuaian penggunaan Open-Meteo (non-komersial) untuk layanan instansi pemerintah.',
    'ID variabel inflasi & IHK Kabupaten Jember pada WebAPI BPS (domain 3509).',
  ]),
);

// ---------- LAMPIRAN D ----------
body.push(
  H1('Lampiran D  Riwayat Revisi'),
  table(['Versi', 'Tanggal', 'Perubahan'], [
    ['1.0', 'November 2026', 'Penyusunan awal: konsep, kamus variabel, indikator, kerahasiaan, petunjuk penggunaan, dan kode baku dari kamus aplikasi versi ' + kamus.versi + '.'],
    ['1.1', 'November 2026', 'Tambahan Bab VIII Data Eksternal (prakiraan & peringatan dini BMKG, CHIRPS, ERA5, SISKAPERBAPO, inflasi BPS); flag cuaca_berbeda_estimasi; menu Analisis Harga & Iklim; parameter dan hal yang menunggu konfirmasi; FAQ menjadi Bab IX.'],
  ], [0.8, 1.4, 4]),
);

// ======================================================================
const doc = new Document({
  creator: 'Tim Pengelola JAGAPADI',
  title: 'Buku Pedoman JAGAPADI v3',
  description: 'Konsep, definisi, kamus variabel, dan petunjuk penggunaan JAGAPADI v3',
  features: { updateFields: true },
  styles: {
    default: { document: { run: { font: FONT, size: 22 } } },
    paragraphStyles: [
      { id: 'Heading1', name: 'Heading 1', basedOn: 'Normal', next: 'Normal', quickFormat: true, run: { font: FONT, size: 32, bold: true, color: GREEN }, paragraph: { spacing: { before: 240, after: 200 }, keepNext: true, outlineLevel: 0, border: { bottom: { style: BorderStyle.SINGLE, size: 8, color: GREEN, space: 4 } } } },
      { id: 'Heading2', name: 'Heading 2', basedOn: 'Normal', next: 'Normal', quickFormat: true, run: { font: FONT, size: 26, bold: true, color: GREEN }, paragraph: { spacing: { before: 280, after: 120 }, keepNext: true, outlineLevel: 1 } },
      { id: 'Heading3', name: 'Heading 3', basedOn: 'Normal', next: 'Normal', quickFormat: true, run: { font: FONT, size: 23, bold: true, color: '333333' }, paragraph: { spacing: { before: 200, after: 100 }, keepNext: true, outlineLevel: 2 } },
    ],
  },
  numbering: { config: numberingConfigs },
  sections: [{
    properties: { page: { size: { width: 11906, height: 16838 }, margin: { top: 1440, bottom: 1440, left: 1440, right: 1440 } }, titlePage: true },
    headers: {
      default: new Header({ children: [new Paragraph({ alignment: AlignmentType.RIGHT, children: [new TextRun({ text: 'Buku Pedoman JAGAPADI v3 — Kabupaten Jember', size: 16, color: '777777' })] })] }),
      first: new Header({ children: [] }),
    },
    footers: {
      default: new Footer({ children: [new Paragraph({ alignment: AlignmentType.CENTER, children: [new TextRun({ children: ['Halaman ', PageNumber.CURRENT, ' dari ', PageNumber.TOTAL_PAGES], size: 16, color: '777777' })] })] }),
      first: new Footer({ children: [] }),
    },
    children: body,
  }],
});

Packer.toBuffer(doc).then((buf) => { fs.writeFileSync(outPath, buf); console.log('ok', outPath, buf.length); });
