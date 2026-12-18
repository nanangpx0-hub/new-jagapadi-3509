/*
 * Generator Buku Panduan Petugas JAGAPADI (DOCX), lengkap dengan tangkapan layar web dan Android.
 *
 * Pemakaian (dari folder yang punya node_modules/docx@9):
 *   node build-panduan-petugas.js <folder ss-petugas> <keluaran.docx>
 * Contoh:
 *   node docs/pedoman/sumber/build-panduan-petugas.js docs/pedoman/sumber/ss-petugas docs/pedoman/BUKU-PANDUAN-PETUGAS-JAGAPADI.docx
 *
 * Tangkapan layar dan manifest.json diambil dengan ambil-ss-web.js (web) dan adb (Android).
 */
const fs = require('fs');
const path = require('path');
const {
  Document, Packer, Paragraph, TextRun, HeadingLevel, AlignmentType, Table, TableRow, TableCell,
  WidthType, ShadingType, BorderStyle, LevelFormat, TableOfContents, Footer, Header, PageNumber,
  ImageRun, VerticalAlign,
} = require('docx');

const [, , ssDir, outPath] = process.argv;
if (!ssDir || !outPath) {
  console.error('Pemakaian: node build-panduan-petugas.js <folder ss-petugas> <keluaran.docx>');
  process.exit(1);
}

// ---------- gaya (selaras dengan Buku Pedoman) ----------
const FONT = 'Calibri';
const GREEN = '1F5130';
const GREEN_LIGHT = 'E6F0E8';
const GREY = 'F3F5F3';
const CONTENT_W = 9026; // A4 margin 1" dalam DXA
const PX_PER_DXA = 96 / 1440;

// ---------- helper teks ----------
const runs = (text, opts = {}) => String(text)
  .split(/(\*\*[^*]+\*\*)/g)
  .filter(Boolean)
  .map((p) => (p.startsWith('**')
    ? new TextRun({ text: p.slice(2, -2), bold: true, ...opts })
    : new TextRun({ text: p, ...opts })));
const P = (text, opts = {}) => new Paragraph({ children: runs(text), spacing: { after: 120, line: 288 }, ...opts });
const H1 = (t) => new Paragraph({ heading: HeadingLevel.HEADING_1, children: [new TextRun(t)], pageBreakBefore: true });
const H2 = (t, pageBreakBefore = false) => new Paragraph({ heading: HeadingLevel.HEADING_2, children: [new TextRun(t)], pageBreakBefore, keepNext: true });
const B = (t) => new Paragraph({ numbering: { reference: 'bullet', level: 0 }, children: runs(t), spacing: { after: 60, line: 276 } });
const numberingConfigs = [{
  reference: 'bullet',
  levels: [{ level: 0, format: LevelFormat.BULLET, text: '•', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 540, hanging: 300 } } } }],
}];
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

const line = { style: BorderStyle.SINGLE, size: 4, color: 'BFC9C1' };
const none = { style: BorderStyle.NONE, size: 0, color: 'FFFFFF' };
const table = (headers, rows, ratios) => {
  const total = ratios.reduce((a, b) => a + b, 0);
  const widths = ratios.map((r) => Math.floor((r / total) * CONTENT_W));
  widths[widths.length - 1] += CONTENT_W - widths.reduce((a, b) => a + b, 0);
  const cell = (text, i, head, zebra) => new TableCell({
    borders: { top: line, bottom: line, left: line, right: line },
    width: { size: widths[i], type: WidthType.DXA },
    shading: head ? { type: ShadingType.CLEAR, color: 'auto', fill: GREEN } : zebra ? { type: ShadingType.CLEAR, color: 'auto', fill: GREY } : undefined,
    margins: { top: 60, bottom: 60, left: 100, right: 100 },
    children: [new Paragraph({ children: runs(text, head ? { bold: true, color: 'FFFFFF', size: 19 } : { size: 19 }), spacing: { after: 0, line: 252 } })],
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

// ---------- gambar ----------
const pngSize = (buf) => ({ w: buf.readUInt32BE(16), h: buf.readUInt32BE(20) });
const image = (file, maxWpx, maxHpx) => {
  const data = fs.readFileSync(file);
  const { w, h } = pngSize(data);
  const scale = Math.min(maxWpx / w, maxHpx / h, 1);
  return new ImageRun({
    type: 'png',
    data,
    transformation: { width: Math.round(w * scale), height: Math.round(h * scale) },
    altText: { title: path.basename(file), description: path.basename(file), name: path.basename(file) },
  });
};

/** Langkah bergambar ponsel: gambar di kiri, nomor + judul + keterangan di kanan. */
const IMG_COL = 3400;
const stepPhone = (no, s, dir) => new Table({
  width: { size: CONTENT_W, type: WidthType.DXA },
  columnWidths: [IMG_COL, CONTENT_W - IMG_COL],
  borders: { top: none, bottom: none, left: none, right: none, insideHorizontal: none, insideVertical: none },
  rows: [new TableRow({
    cantSplit: true,
    children: [
      new TableCell({
        width: { size: IMG_COL, type: WidthType.DXA },
        borders: { top: none, bottom: none, left: none, right: none },
        margins: { top: 80, bottom: 80, left: 0, right: 160 },
        children: [new Paragraph({ alignment: AlignmentType.CENTER, children: [image(path.join(dir, s.file), (IMG_COL - 200) * PX_PER_DXA, 420)] })],
      }),
      new TableCell({
        width: { size: CONTENT_W - IMG_COL, type: WidthType.DXA },
        verticalAlign: VerticalAlign.CENTER,
        borders: { top: none, bottom: none, left: none, right: none },
        margins: { top: 80, bottom: 80, left: 200, right: 0 },
        children: [
          new Paragraph({
            spacing: { after: 100 },
            children: [
              new TextRun({ text: `Langkah ${no}`, bold: true, color: 'FFFFFF', size: 18, shading: { type: ShadingType.CLEAR, color: 'auto', fill: GREEN } }),
              new TextRun({ text: `  ${s.judul_langkah}`, bold: true, size: 24, color: GREEN }),
            ],
          }),
          new Paragraph({ children: runs(s.keterangan), spacing: { after: 0, line: 300 } }),
        ],
      }),
    ],
  })],
});

/** Langkah bergambar desktop: judul, gambar selebar halaman, keterangan. */
const stepDesktop = (no, s, dir) => [
  new Paragraph({
    keepNext: true,
    spacing: { before: 160, after: 80 },
    children: [
      new TextRun({ text: `Langkah ${no}`, bold: true, color: 'FFFFFF', size: 18, shading: { type: ShadingType.CLEAR, color: 'auto', fill: GREEN } }),
      new TextRun({ text: `  ${s.judul_langkah}`, bold: true, size: 24, color: GREEN }),
    ],
  }),
  new Paragraph({ keepNext: true, alignment: AlignmentType.CENTER, children: [image(path.join(dir, s.file), CONTENT_W * PX_PER_DXA, 380)] }),
  new Paragraph({ children: runs(s.keterangan), spacing: { before: 80, after: 200, line: 288 } }),
];

/** Kelompokkan langkah per bagian (urutan kemunculan dipertahankan). */
const group = (steps) => {
  const out = [];
  for (const s of steps) {
    const last = out[out.length - 1];
    if (last && last.bagian === s.bagian) last.steps.push(s);
    else out.push({ bagian: s.bagian, steps: [s] });
  }
  return out;
};
const readManifest = (dir) => {
  const raw = JSON.parse(fs.readFileSync(path.join(dir, 'manifest.json'), 'utf8'));
  const steps = Array.isArray(raw) ? raw : raw.gambar ?? raw.langkah ?? raw.steps ?? [];
  return steps.filter((s) => s.file && fs.existsSync(path.join(dir, s.file)));
};

const chapter = (judul, pengantar, steps, dir, nomorBab) => {
  const out = [H1(judul), ...pengantar];
  group(steps).forEach((g, gi) => {
    out.push(H2(`${nomorBab}.${gi + 1} ${g.bagian}`));
    g.steps.forEach((s, i) => {
      const desktop = path.basename(s.file).startsWith('d');
      if (desktop) out.push(...stepDesktop(i + 1, s, dir));
      else out.push(stepPhone(i + 1, s, dir), new Paragraph({ children: [], spacing: { after: 120 } }));
    });
  });
  return out;
};

// ---------- isi ----------
const webDir = path.join(ssDir, 'web');
const androidDir = path.join(ssDir, 'android');
const webSteps = readManifest(webDir);
const webMobile = webSteps.filter((s) => !path.basename(s.file).startsWith('d'));
const webDesktop = webSteps.filter((s) => path.basename(s.file).startsWith('d'));
const androidSteps = readManifest(androidDir);

const cover = [
  new Paragraph({ spacing: { before: 2400 }, children: [] }),
  new Paragraph({ alignment: AlignmentType.CENTER, children: [new TextRun({ text: 'JAGAPADI', bold: true, size: 72, color: GREEN })] }),
  new Paragraph({ alignment: AlignmentType.CENTER, spacing: { after: 480 }, children: [new TextRun({ text: 'Jaringan Pemantauan Pertanian Digital Kabupaten Jember', size: 24, color: '555555' })] }),
  new Paragraph({ alignment: AlignmentType.CENTER, children: [new TextRun({ text: 'BUKU PANDUAN PETUGAS LAPANGAN', bold: true, size: 44 })] }),
  new Paragraph({ alignment: AlignmentType.CENTER, spacing: { after: 1600 }, children: [new TextRun({ text: 'Melapor lewat web dan aplikasi Android, langkah demi langkah', italics: true, size: 26 })] }),
  new Paragraph({ alignment: AlignmentType.CENTER, children: [new TextRun({ text: 'Badan Pusat Statistik Kabupaten Jember (3509)', bold: true, size: 24 })] }),
  new Paragraph({ alignment: AlignmentType.CENTER, children: [new TextRun({ text: 'Desember 2026', size: 22 })] }),
];

const pendahuluan = [
  H1('Cara Memakai Buku Ini'),
  P('Buku ini menuntun petugas lapangan memakai JAGAPADI untuk melaporkan kondisi pertanian: serangan hama dan penyakit, kerusakan irigasi, cuaca, panen, pupuk, dan alat pertanian. Setiap langkah dilengkapi tangkapan layar agar mudah diikuti.'),
  P('JAGAPADI bisa dipakai dengan dua cara. Pilih salah satu, atau pakai keduanya dengan akun yang sama:'),
  table(['Cara', 'Cocok untuk', 'Baca bab'], [
    ['**Web** di peramban HP atau komputer (`jagapadi.my.id`)', 'Petugas yang tidak memasang aplikasi, atau bekerja dari komputer kantor', 'Bab 2'],
    ['**Aplikasi Android** JAGAPADI Lapangan', 'Petugas yang sering berada di lokasi dengan sinyal lemah', 'Bab 3'],
  ], [3, 4, 1.4]),
  new Paragraph({ children: [], spacing: { after: 120 } }),
  P('Akun web dan Android sama. Anda boleh masuk di web dan di satu HP Android bersamaan. Masuk di HP lain akan mengeluarkan sesi di HP sebelumnya.'),
  note('Tangkapan layar diambil dari akun contoh. Nama, angka, dan tampilan di perangkat Anda bisa sedikit berbeda.'),
  new TableOfContents('Daftar Isi', { hyperlink: true, headingStyleRange: '1-2' }),
];

const bab1 = [
  H1('1. Mengenal Alur Laporan'),
  P('Setiap laporan melewati alur yang sama, baik dibuat lewat web maupun Android:'),
  ...numbered([
    '**Buat laporan** di lokasi: pilih jenis laporan, isi lokasi, ambil titik GPS, tambahkan foto, dan isi rinciannya.',
    '**Kirim**. Bila belum lengkap, simpan dulu sebagai **draf**.',
    '**Validasi** oleh pengawas, operator, atau admin. Laporan Anda tidak bisa divalidasi oleh Anda sendiri.',
    'Bila **ditolak**, baca alasannya, perbaiki, lalu kirim ulang.',
    'Laporan yang **diverifikasi** masuk ke dashboard, peta, dan rekap kabupaten.',
  ]),
  H2('1.1 Arti status laporan'),
  table(['Status', 'Arti', 'Masih bisa diubah?'], [
    ['Draf', 'Belum dikirim', 'Ya'],
    ['Dikirim', 'Menunggu validasi', 'Tidak'],
    ['Ditolak', 'Perlu diperbaiki, lihat alasannya', 'Ya'],
    ['Diverifikasi', 'Sudah sah dan masuk rekap', 'Tidak'],
  ], [1.4, 3.5, 1.6]),
  H2('1.2 Kebiasaan baik di lapangan'),
  B('Ambil **titik GPS di lokasi kejadian**, bukan dari rumah atau kantor. Titik yang jauh dari desa yang dipilih akan ditandai.'),
  B('Ambil **1 sampai 5 foto** yang jelas: gejala dari dekat dan kondisi petak dari jauh. Foto dikompres otomatis.'),
  B('Isi angka sesuai pengamatan (luas terdampak dalam hektare, intensitas, dan sebagainya). Jangan menebak.'),
  B('Saat sinyal lemah, laporan baru tetap bisa dikirim; laporan masuk **Antrian** dan terkirim otomatis saat internet kembali.'),
  B('Jangan hapus aplikasi atau data peramban selama Antrian belum kosong.'),
];

const pengantarWeb = [
  P('Buka **https://jagapadi.my.id** di peramban HP (Chrome disarankan). Di HP, JAGAPADI tampil dalam **mode lapangan** dengan menu di bagian bawah: **Beranda**, **Laporan**, **Lapor**, **Antrian**, dan **Akun**.'),
  note('Agar lebih praktis, pilih menu peramban lalu **Tambahkan ke layar utama**. JAGAPADI akan terbuka seperti aplikasi.'),
];
const pengantarAndroid = [
  P('Aplikasi **JAGAPADI Lapangan** dipasang dari berkas APK yang dibagikan admin (versi 1.1.1 atau lebih baru).'),
  ...numbered([
    'Terima berkas APK dari admin, lalu buka di HP.',
    'Izinkan pemasangan dari sumber ini bila diminta.',
    'Bila versi lama sudah terpasang, pasang langsung di atasnya. **Jangan hapus aplikasi lama**, karena laporan yang belum terkirim ikut terhapus.',
    'Saat pertama dibuka, izinkan akses **lokasi** dan **kamera** agar GPS dan foto bisa dipakai.',
  ]),
];

const kendala = [
  H1('4. Bila Ada Kendala'),
  table(['Kendala', 'Yang dilakukan'], [
    ['Tidak bisa masuk', 'Periksa email dan huruf besar/kecil sandi. Bila tetap gagal, minta admin memeriksa akun atau mereset sandi.'],
    ['Lupa sandi', 'Hubungi admin. Sandi lama tidak bisa dilihat siapa pun, hanya bisa direset.'],
    ['Antrian: "Koneksi terputus … Akan dicoba lagi otomatis"', 'Tidak perlu berbuat apa-apa. Laporan terkirim sendiri saat internet kembali. Jangan hapus aplikasi atau data peramban.'],
    ['Antrian: "Sesi berakhir. Masuk lagi …"', 'Masuk lagi dengan akun yang sama. Laporan di Antrian tidak hilang dan akan dikirim setelah Anda masuk.'],
    ['Antrian: "Ditolak server (HTTP 422): …"', 'Baca alasannya. Pilih **Buang** bila laporan itu tidak diperlukan lagi, lalu buat ulang dengan data yang benar.'],
    ['Draf di perangkat belum terkirim (web)', 'Buka **Antrian**, lalu pilih **Unggah ke server**. Draf pindah ke daftar laporan untuk dilengkapi dan dikirim.'],
    ['Tombol GPS tidak mendapat titik', 'Nyalakan lokasi HP, izinkan akses lokasi untuk JAGAPADI, lalu tunggu beberapa detik di tempat terbuka.'],
    ['Tombol hapus foto lama tidak ada', 'Hanya pemilik laporan yang bisa mengubah foto, dan hanya saat status Draf atau Ditolak. Di Android, pastikan versi aplikasi terbaru.'],
    ['"Perbaikan laporan membutuhkan koneksi internet"', 'Cari sinyal, lalu kirim lagi. Jangan tutup halaman agar isian tidak hilang.'],
  ], [3, 5]),
  note('Bila kendala berlanjut, hubungi admin JAGAPADI di BPS Kabupaten Jember dengan menyebutkan nama akun, waktu kejadian, dan tangkapan layar pesan yang muncul.'),
];

const doc = new Document({
  creator: 'BPS Kabupaten Jember',
  title: 'Buku Panduan Petugas Lapangan JAGAPADI',
  description: 'Panduan bergambar memakai JAGAPADI lewat web dan Android',
  features: { updateFields: true },
  styles: {
    default: { document: { run: { font: FONT, size: 22 } } },
    paragraphStyles: [
      { id: 'Heading1', name: 'Heading 1', basedOn: 'Normal', next: 'Normal', quickFormat: true, run: { size: 36, bold: true, color: GREEN, font: FONT }, paragraph: { spacing: { before: 120, after: 240 }, outlineLevel: 0 } },
      { id: 'Heading2', name: 'Heading 2', basedOn: 'Normal', next: 'Normal', quickFormat: true, run: { size: 28, bold: true, color: GREEN, font: FONT }, paragraph: { spacing: { before: 240, after: 140 }, outlineLevel: 1 } },
    ],
  },
  numbering: { config: numberingConfigs },
  sections: [
    {
      properties: { page: { size: { width: 11906, height: 16838 }, margin: { top: 1440, bottom: 1440, left: 1440, right: 1440 } } },
      children: cover,
    },
    {
      properties: { page: { size: { width: 11906, height: 16838 }, margin: { top: 1440, bottom: 1300, left: 1440, right: 1440 }, pageNumbers: { start: 1 } } },
      headers: { default: new Header({ children: [new Paragraph({ alignment: AlignmentType.RIGHT, children: [new TextRun({ text: 'Buku Panduan Petugas JAGAPADI', size: 16, color: '777777' })] })] }) },
      footers: { default: new Footer({ children: [new Paragraph({ alignment: AlignmentType.CENTER, children: [new TextRun({ children: [PageNumber.CURRENT], size: 18, color: '777777' })] })] }) },
      children: [
        ...pendahuluan,
        ...bab1,
        ...chapter('2. Melapor Lewat Web', pengantarWeb, [...webMobile, ...webDesktop], webDir, 2),
        ...chapter('3. Melapor Lewat Aplikasi Android', pengantarAndroid, androidSteps, androidDir, 3),
        ...kendala,
      ],
    },
  ],
});

Packer.toBuffer(doc).then((buf) => {
  fs.writeFileSync(outPath, buf);
  console.log(`Tersimpan ${outPath}: web ${webSteps.length} langkah, Android ${androidSteps.length} langkah`);
});
