// Pengambil tangkapan layar web JAGAPADI untuk buku panduan petugas.
// Jalankan: node ambil-ss-web.js  (butuh playwright-core; server dev di BASE_URL).
// Variabel lingkungan: PW_DIR (folder berisi node_modules/playwright-core), CHROME (path chrome.exe),
// BASE_URL, FOTO (jpg contoh), OUT (folder keluaran), SS_EMAIL, SS_PASSWORD (akun demo lokal).
const path = require('path');
const fs = require('fs');
const PW_DIR = process.env.PW_DIR || 'C:/Users/Acer/AppData/Local/Temp/claude/f63615312b4ae268/668b9bbf-9344-4037-a473-fdf0748215fa/scratchpad/buku';
const { chromium } = require(path.join(PW_DIR, 'node_modules/playwright-core'));
const BASE = process.env.BASE_URL || 'http://localhost:5173';
const CHROME = process.env.CHROME || 'C:/Users/Acer/AppData/Local/ms-playwright/chromium-1208/chrome-win64/chrome.exe';
const FOTO = process.env.FOTO || path.join(PW_DIR, 'foto-sawah.jpg');
const OUT = process.env.OUT || path.join(__dirname, 'ss-petugas/web');
const EMAIL = process.env.SS_EMAIL || 'petugas@jagapadi.test';
const PASS = process.env.SS_PASSWORD || 'password';
const REJECT_ID = process.env.REJECT_ID || '16472';
fs.mkdirSync(OUT, { recursive: true });

const manifest = [];
const gagal = [];
let laporanDibuat = [];
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

async function shot(page, file, bagian, judul, ket, opts = {}) {
  await sleep(opts.wait ?? 700);
  await page.screenshot({ path: path.join(OUT, file + '.png'), fullPage: !!opts.full });
  manifest.push({ file: file + '.png', bagian, judul_langkah: judul, keterangan: ket });
  console.log('ok', file);
}
const ONLY = (process.env.ONLY || '').split(',').filter(Boolean);
async function step(name, fn) {
  if (ONLY.length && !ONLY.includes(name) && !name.startsWith('01')) return;
  try { await fn(); } catch (e) { gagal.push(name + ': ' + String(e.message).split('\n')[0]); console.log('GAGAL', name, String(e.message).split('\n')[0]); }
}


async function pick(page, id, which) {
  await page.locator('#' + id).scrollIntoViewIfNeeded();
  await page.locator('#' + id).click();
  const opts = page.locator('[role=option]');
  await opts.first().waitFor({ timeout: 10000 });
  if (typeof which === 'number') await opts.nth(which).click();
  else await page.locator('[role=option]', { hasText: which }).first().click();
  await sleep(400);
}

async function nav(page, label) {
  await page.getByRole('link', { name: new RegExp(label) }).last().click();
  await sleep(1500);
}

async function login(page) {
  await page.goto(BASE + '/login');
  await page.fill('#email', EMAIL);
  await page.fill('#password', PASS);
  await page.getByRole('button', { name: 'Masuk', exact: true }).click();
  await page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 20000 });
}

async function isiLaporan(page, { lokasi, kirim }) {
  await pick(page, 'crs-district', 1);
  await page.waitForFunction(() => !document.querySelector('#crs-village')?.disabled);
  await sleep(800);
  await pick(page, 'crs-village', 1);
  await sleep(600);
  await page.fill('#location_name', lokasi);
  await page.fill('#address_detail', 'Contoh - dekat balai desa');
}

(async () => {
  const browser = await chromium.launch({ executablePath: CHROME, headless: true });
  const geo = { latitude: -8.2735, longitude: 113.347 };

  // ===== MOBILE =====
  const ctx = await browser.newContext({
    viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true,
    geolocation: geo, permissions: ['geolocation'], locale: 'id-ID', timezoneId: 'Asia/Jakarta',
  });
  const page = await ctx.newPage();
  page.on('pageerror', (e) => console.log('pageerror', e.message));

  await step('01 login', async () => {
    await page.goto(BASE + '/login');
    await page.waitForSelector('#email');
    await shot(page, '01-login-kosong', 'Masuk', 'Halaman masuk', 'Buka alamat JAGAPADI di peramban HP. Isi kolom Email dan Kata sandi, lalu ketuk tombol Masuk.');
    await page.fill('#email', EMAIL);
    await page.fill('#password', PASS);
    await shot(page, '02-login-terisi', 'Masuk', 'Isi email dan kata sandi', 'Kata sandi tampil sebagai titik-titik. Ketuk ikon mata bila ingin melihatnya, lalu ketuk Masuk.');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 20000 });
    console.log('after login', page.url());
  });

  await step('beranda', async () => {
    await page.goto(BASE + '/m');
    await page.waitForLoadState('networkidle').catch(() => {});
    await shot(page, '03-beranda', 'Beranda', 'Beranda petugas', 'Beranda menampilkan ringkasan laporan dan pintasan. Menu bawah berisi Beranda, Laporan, tombol bulat Lapor, Antrian, dan Akun.', { wait: 1500 });
  });

  // ---- laporan baru ----
  const namaLokasi = 'Contoh - Sawah Blok Barat ' + Date.now().toString().slice(-4);
  await step('laporan baru', async () => {
    await page.goto(BASE + '/m/laporan/baru');
    await page.waitForSelector('#report_type');
    await page.waitForLoadState('networkidle').catch(() => {});
    await shot(page, '04-laporan-baru-kosong', 'Buat laporan', 'Formulir laporan baru', 'Ketuk tombol bulat Lapor di menu bawah (atau Buat Laporan Baru di Beranda) untuk membuka formulir Laporan Baru. Foto dan titik GPS wajib saat mengirim.');
    await isiLaporan(page, { lokasi: namaLokasi });
    await page.locator('#crs-district').scrollIntoViewIfNeeded();
    await shot(page, '05-lokasi-wilayah', 'Buat laporan', 'Pilih kecamatan dan desa', 'Pada Lokasi & Wilayah pilih Kecamatan lalu Desa / Kelurahan, kemudian isi Nama lokasi / blok dan Alamat / patokan.');
    // SLS
    await page.locator('#crs-sls').scrollIntoViewIfNeeded();
    await page.locator('#crs-sls').click();
    await sleep(1500);
    await shot(page, '06-pilih-sls', 'Buat laporan', 'Pilih SLS / Dusun (opsional)', 'Ketuk kolom SLS / Dusun / RW (opsional) dan pilih dari daftar yang muncul. Bagian ini boleh dilewati.');
    const opt = page.locator('#crs-sls-listbox [role=option] button, #crs-sls-listbox li button').first();
    if (await opt.count()) await opt.click();
    await sleep(500);
  });

  await step('gps', async () => {
    await page.getByRole('button', { name: 'Ambil Titik Saat Ini' }).scrollIntoViewIfNeeded();
    await page.getByRole('button', { name: 'Ambil Titik Saat Ini' }).click();
    await page.waitForFunction(() => { const i = document.querySelector('input[aria-label="Garis lintang"]'); return i && i.value; }, null, { timeout: 15000 });
    await page.getByRole('button', { name: 'Ambil Titik Saat Ini' }).scrollIntoViewIfNeeded();
    await shot(page, '07-ambil-gps', 'Buat laporan', 'Ambil titik GPS', 'Pilih Ambil Otomatis lalu ketuk Ambil Titik Saat Ini. Izinkan akses lokasi; kolom Garis lintang dan Garis bujur terisi sendiri.', { wait: 3500 });
  });

  await step('gps ulang', async () => {
    if (!ONLY.length) return;
    await page.goto(BASE + '/m/laporan/baru');
    await page.waitForSelector('#report_type');
    await page.waitForLoadState('networkidle').catch(() => {});
    await isiLaporan(page, { lokasi: 'Contoh - GPS' });
    await page.getByRole('button', { name: 'Ambil Titik Saat Ini' }).click();
    await page.waitForFunction(() => { const i = document.querySelector('input[aria-label="Garis lintang"]'); return i && i.value; }, null, { timeout: 15000 });
    await page.getByRole('button', { name: 'Ambil Titik Saat Ini' }).scrollIntoViewIfNeeded();
    await shot(page, '07-ambil-gps', 'Buat laporan', 'Ambil titik GPS', 'Pilih Ambil Otomatis lalu ketuk Ambil Titik Saat Ini. Izinkan akses lokasi; kolom Garis lintang dan Garis bujur terisi sendiri.', { wait: 3500 });
  });
  if (ONLY.length && !ONLY.includes('gps ulang')) {} 
  await step('jenis & rincian', async () => {
    await page.locator('#report_type').scrollIntoViewIfNeeded();
    await page.locator('#report_type').click();
    await sleep(600);
    await shot(page, '08-jenis-laporan', 'Buat laporan', 'Pilih jenis laporan', 'Pada Detail Laporan ketuk Jenis laporan lalu pilih salah satu, misalnya Hama & Penyakit. Isian rincian muncul sesuai jenis yang dipilih.');
    await page.locator('[role=option]', { hasText: 'Hama' }).first().click();
    await sleep(600);
    await page.fill('#opt', 'wereng');
    await page.waitForSelector('#opt-listbox [role=option]', { timeout: 10000 });
    await shot(page, '09-pilih-opt', 'Buat laporan', 'Cari dan pilih OPT', 'Ketik nama hama atau penyakit pada kolom OPT, lalu ketuk salah satu hasil pencarian.');
    await page.locator('#opt-listbox [role=option] button').first().click();
    await sleep(500);
    await pick(page, 'intensity', 1);
    await page.fill('#affected', '1.5');
    const t = page.locator('#threatened'); if (await t.count()) await t.fill('3');
    await page.locator('#intensity').scrollIntoViewIfNeeded();
    await shot(page, '10-rincian-hama', 'Buat laporan', 'Isi rincian hama', 'Isi Intensitas serangan dan Luas terserang (ha). Kolom bertanda * wajib diisi.');
  });

  await step('foto', async () => {
    await page.setInputFiles('#photos', FOTO);
    await page.waitForSelector('img[alt^="Pratinjau"]', { timeout: 15000 });
    await page.locator('img[alt^="Pratinjau"]').first().scrollIntoViewIfNeeded();
    await shot(page, '11-foto-terunggah', 'Buat laporan', 'Tambah foto bukti', 'Ketuk kotak Ketuk untuk mengambil / memilih foto untuk memotret atau memilih foto. Foto tampil sebagai pratinjau; ketuk ikon tempat sampah untuk membuangnya.');
    await page.fill('#notes', 'Contoh - catatan: serangan mulai terlihat di petak pinggir.');
  });

  await step('simpan draf', async () => {
    const btn = page.getByRole('button', { name: 'Simpan Draf' });
    await btn.scrollIntoViewIfNeeded();
    await shot(page, '12-tombol-simpan-kirim', 'Buat laporan', 'Simpan Draf atau Kirim Laporan', 'Di bagian paling bawah tersedia Simpan Draf (simpan dulu) dan Kirim Laporan (langsung kirim). Pastikan foto dan titik GPS sudah ada.');
  });

  await step('kirim', async () => {
    await page.getByRole('button', { name: 'Kirim Laporan' }).click();
    await page.waitForURL(/\/m\/laporan\/\d+/, { timeout: 30000 });
    laporanDibuat.push({ id: page.url().split('/').pop(), nama: namaLokasi });
    await page.waitForLoadState('networkidle').catch(() => {});
    await shot(page, '13-laporan-terkirim', 'Buat laporan', 'Laporan berhasil dikirim', 'Setelah Kirim Laporan, halaman rincian terbuka dan laporan berstatus Dikirim. Nomor laporan terbit otomatis.', { wait: 1500 });
  });

  // ---- daftar & detail ----
  await step('daftar', async () => {
    await page.goto(BASE + '/m/laporan');
    await page.waitForLoadState('networkidle').catch(() => {});
    await shot(page, '14-daftar-laporan', 'Laporan saya', 'Daftar Laporan Saya', 'Menu Laporan menampilkan semua laporan yang Anda kirim beserta statusnya.', { wait: 1200 });
    await page.getByRole('tab', { name: 'Ditolak' }).click();
    await page.waitForLoadState('networkidle').catch(() => {});
    await shot(page, '15-filter-ditolak', 'Laporan saya', 'Saring berdasarkan status', 'Ketuk tab status (Semua, Draf, Dikirim, Ditolak, Diverifikasi) untuk menyaring. Tab Ditolak menampilkan laporan yang perlu diperbaiki.', { wait: 1200 });
  });

  await step('detail dikirim', async () => {
    if (!laporanDibuat[0] && fs.existsSync(path.join(OUT, 'manifest.json'))) laporanDibuat = JSON.parse(fs.readFileSync(path.join(OUT, 'manifest.json'), 'utf8')).laporan_dibuat.slice(0, 1);
    if (!laporanDibuat[0]) throw new Error('tidak ada laporan baru');
    await page.goto(BASE + '/m/laporan/' + laporanDibuat[0].id);
    await page.waitForLoadState('networkidle').catch(() => {});
    await shot(page, '16-detail-laporan', 'Laporan saya', 'Rincian laporan', 'Ketuk satu laporan di daftar untuk membukanya. Bagian atas memuat status, Foto Bukti, dan data Lokasi.', { wait: 1200 });
    await page.evaluate(() => window.scrollTo(0, 1250));
    await shot(page, '16b-detail-laporan-bawah', 'Laporan saya', 'Rincian laporan bagian bawah', 'Geser ke bawah untuk melihat Waktu, rincian Hama & Penyakit, Catatan, dan hasil Validasi Laporan.', { wait: 800 });
  });

  // ---- ditolak ----
  await step('ditolak detail', async () => {
    await page.goto(BASE + '/m/laporan/' + REJECT_ID);
    await page.waitForLoadState('networkidle').catch(() => {});
    await page.waitForSelector('text=Alasan penolakan', { timeout: 15000 });
    await shot(page, '17-ditolak-alasan', 'Perbaiki laporan ditolak', 'Baca alasan penolakan', 'Laporan berstatus Ditolak menampilkan kotak Alasan penolakan dari verifikator. Baca dahulu apa yang harus diperbaiki.', { wait: 1200 });
    const perb = page.getByRole('link', { name: 'Perbaiki' });
    await perb.scrollIntoViewIfNeeded();
    await shot(page, '18-tombol-perbaiki', 'Perbaiki laporan ditolak', 'Ketuk Perbaiki', 'Geser ke bawah lalu ketuk tombol Perbaiki untuk membuka formulir perbaikan.');
    await perb.click();
    await page.waitForURL(/\/edit/);
    await page.waitForSelector('#report_date, #notes');
    await page.waitForLoadState('networkidle').catch(() => {});
    await shot(page, '19-form-perbaikan', 'Perbaiki laporan ditolak', 'Formulir perbaikan', 'Isian laporan lama sudah terisi. Ubah bagian yang salah sesuai alasan penolakan.', { wait: 1500 });
  });

  await step('ditolak foto', async () => {
    const li = page.locator('ul[aria-label="Foto tersimpan"]');
    await li.scrollIntoViewIfNeeded();
    await shot(page, '20-foto-lama', 'Perbaiki laporan ditolak', 'Foto lama laporan', 'Foto yang sudah tersimpan tampil di Foto Bukti Lapangan. Ketuk ikon tempat sampah di pojok foto untuk menghapusnya.');
    await page.getByRole('button', { name: 'Hapus foto tersimpan' }).first().click();
    await shot(page, '21-foto-dihapus-urungkan', 'Perbaiki laporan ditolak', 'Foto lama ditandai hapus', 'Muncul keterangan "foto lama akan dihapus". Ketuk Urungkan bila salah hapus.');
    await page.setInputFiles('#photos', FOTO);
    await page.waitForSelector('img[alt^="Pratinjau"]', { timeout: 15000 });
    await page.locator('img[alt^="Pratinjau"]').first().scrollIntoViewIfNeeded();
    await shot(page, '22-foto-baru-perbaikan', 'Perbaiki laporan ditolak', 'Tambah foto pengganti', 'Ketuk kotak foto untuk menambah foto baru sebagai pengganti. Pratinjau foto baru tampil di bawah foto lama.');
    await page.getByRole('button', { name: 'Kirim Ulang untuk Verifikasi' }).scrollIntoViewIfNeeded();
    await shot(page, '23-kirim-ulang', 'Perbaiki laporan ditolak', 'Kirim ulang untuk verifikasi', 'Setelah selesai, ketuk Kirim Ulang untuk Verifikasi agar laporan diperiksa kembali. (Pada contoh ini tidak dikirim.)');
    // tidak dikirim; tidak disimpan
  });

  // ---- offline ----
  await step('offline', async () => {
    await page.goto(BASE + '/m/laporan/baru');
    await page.waitForSelector('#report_type');
    await page.waitForLoadState('networkidle').catch(() => {});
    // preload kamus/lokasi sebelum offline
    await isiLaporan(page, { lokasi: 'Contoh - Antrian Offline' });
    await page.getByRole('button', { name: 'Ambil Titik Saat Ini' }).click();
    await page.waitForFunction(() => { const i = document.querySelector('input[aria-label="Garis lintang"]'); return i && i.value; }, null, { timeout: 15000 });
    await pick(page, 'report_type', 'Hama');
    await page.fill('#opt', 'wereng');
    await page.waitForSelector('#opt-listbox [role=option]', { timeout: 10000 });
    await page.locator('#opt-listbox [role=option] button').first().click();
    await pick(page, 'intensity', 1);
    await page.fill('#affected', '0.8');
    await page.setInputFiles('#photos', FOTO);
    await page.waitForSelector('img[alt^="Pratinjau"]', { timeout: 15000 });
    await ctx.setOffline(true);
    await page.evaluate(() => window.dispatchEvent(new Event('offline')));
    await sleep(1200);
    await page.locator('h1').first().scrollIntoViewIfNeeded();
    await page.evaluate(() => window.scrollTo(0, 0));
    await shot(page, '24-indikator-offline', 'Tanpa sinyal', 'Indikator Offline', 'Bila sinyal hilang, lencana di bagian atas berubah menjadi Offline. Laporan tetap bisa diisi dan akan disimpan di perangkat.');
    await page.getByRole('button', { name: 'Kirim Laporan' }).scrollIntoViewIfNeeded();
    await page.getByRole('button', { name: 'Kirim Laporan' }).click();
    await sleep(2500);
    await shot(page, '25-masuk-antrian', 'Tanpa sinyal', 'Laporan masuk antrian', 'Saat offline, ketuk Kirim Laporan: muncul pesan bahwa laporan masuk antrian sinkron dan akan terkirim otomatis saat online.', { wait: 500 });
    await page.getByRole('button', { name: 'Simpan Draf' }).count();
  });

  await step('antrian offline', async () => {
    await nav(page, 'Antrian');
    await page.waitForSelector('text=Antrian Kirim', { timeout: 15000 });
    await sleep(1000);
    await shot(page, '26-antrian-menunggu', 'Tanpa sinyal', 'Halaman Antrian', 'Ketuk Antrian di menu bawah. Laporan yang dikirim saat offline berstatus Menunggu; tombol Sinkronkan sekarang baru aktif setelah sinyal kembali.', { wait: 800 });
  });

  await step('draf perangkat', async () => {
    // buat draf di perangkat
    await ctx.setOffline(true);
    await page.evaluate(() => window.dispatchEvent(new Event('offline')));
    await sleep(800);
    await nav(page, 'Buat laporan baru');
    await page.waitForSelector('#report_type', { timeout: 15000 });
    await pick(page, 'report_type', 'Hama');
    await page.fill('#location_name', 'Contoh - Draf Perangkat');
    await page.getByRole('button', { name: 'Simpan Draf' }).click();
    await sleep(2000);
    await page.getByRole('button', { name: 'Simpan Draf' }).scrollIntoViewIfNeeded();
    await shot(page, '27-draf-pesan', 'Tanpa sinyal', 'Simpan Draf saat offline', 'Saat offline, ketuk Simpan Draf: muncul pesan Draf tersimpan di perangkat ini. Draf belum dikirim ke server.');
    await nav(page, 'Antrian');
    await page.waitForSelector('text=Antrian Kirim');
    await sleep(800);
    const draf = page.locator('text=Draf di perangkat');
    if (await draf.count()) await draf.first().scrollIntoViewIfNeeded();
    await shot(page, '27b-draf-di-perangkat', 'Tanpa sinyal', 'Draf di perangkat', 'Draf yang disimpan di HP muncul di bagian Draf di perangkat, dengan tombol Unggah ke server dan Hapus.');
  });

  await step('online sinkron', async () => {
    await ctx.setOffline(false);
    await page.evaluate(() => window.dispatchEvent(new Event('online')));
    await sleep(1000);
    const sync = page.getByRole('button', { name: 'Sinkronkan sekarang' });
    if (await sync.isEnabled().catch(() => false)) await sync.click();
    await sleep(6000);
    await page.evaluate(() => window.scrollTo(0, 0));
    await shot(page, '28-setelah-sinkron', 'Tanpa sinyal', 'Setelah sinyal kembali', 'Begitu online, laporan di antrian terkirim otomatis (atau ketuk Sinkronkan sekarang). Antrian menjadi kosong atau berstatus Terkirim.');
    // hapus draf contoh agar bersih
  });

  // ---- akun ----
  await step('akun', async () => {
    await page.goto(BASE + '/m/akun');
    await page.waitForSelector('text=Tampilan');
    await shot(page, '29-akun', 'Akun', 'Halaman Akun', 'Menu Akun memuat profil, pilihan Tampilan (Sawah, Putih, Gelap), Ganti kata sandi, Buka versi desktop, dan Keluar.', { wait: 2500 });
    await page.getByRole('radio', { name: /Gelap/ }).click();
    await sleep(1200);
    await shot(page, '30-tema-gelap', 'Akun', 'Mode tampilan gelap', 'Pada Tampilan ketuk Sawah, Putih, atau Gelap untuk mengganti tema, misalnya Gelap agar nyaman dipakai malam hari.', { wait: 1200 });
    await page.getByRole('radio', { name: /Sawah/ }).click();
    await sleep(600);
    await page.getByRole('link', { name: /Ganti kata sandi/ }).click();
    await page.waitForLoadState('networkidle').catch(() => {});
    await shot(page, '31-ganti-sandi', 'Akun', 'Formulir ganti kata sandi', 'Ketuk Ganti kata sandi untuk membuka formulirnya: isi kata sandi lama dan kata sandi baru lalu simpan.', { wait: 1800 });
    await page.goto(BASE + '/m/akun');
    await page.getByRole('button', { name: 'Keluar' }).scrollIntoViewIfNeeded();
    await shot(page, '32-tombol-keluar', 'Akun', 'Keluar dari aplikasi', 'Ketuk Keluar bila selesai bertugas atau memakai HP bersama, supaya akun tidak terbuka orang lain.');
  });
  await ctx.close();
  if (ONLY.length) { await browser.close(); mergeManifest(); return; }

  // ===== DESKTOP =====
  const dctx = await browser.newContext({ viewport: { width: 1366, height: 768 }, deviceScaleFactor: 1, geolocation: geo, permissions: ['geolocation'], locale: 'id-ID', timezoneId: 'Asia/Jakarta' });
  const d = await dctx.newPage();
  await step('desktop', async () => {
    await d.goto(BASE + '/login');
    await d.waitForSelector('#email');
    await shot(d, 'd01-login', 'Versi desktop', 'Halaman masuk (desktop)', 'Di komputer, buka alamat JAGAPADI lalu isi Email dan Kata sandi, kemudian klik Masuk.');
    await login(d);
    await d.goto(BASE + '/');
    await d.waitForLoadState('networkidle').catch(() => {});
    await shot(d, 'd02-beranda', 'Versi desktop', 'Beranda desktop', 'Beranda desktop menampilkan ringkasan dan menu samping.', { wait: 2500 });
    await d.goto(BASE + '/reports');
    await d.waitForLoadState('networkidle').catch(() => {});
    await shot(d, 'd03-daftar-laporan', 'Versi desktop', 'Daftar laporan (desktop)', 'Menu Laporan memuat tabel laporan beserta status dan penyaringnya.', { wait: 1500 });
    await d.goto(BASE + '/reports/new');
    await d.waitForSelector('#report_type');
    await pick(d, 'report_type', 'Hama');
    await sleep(800);
    await shot(d, 'd04-form-laporan', 'Versi desktop', 'Formulir laporan (desktop)', 'Isian sama dengan versi HP; panel Kirim Laporan dengan tombol Simpan Draf dan Kirim Laporan ada di sisi kanan.', { wait: 1000 });
  });
  await dctx.close();
  await browser.close();
  mergeManifest();
})();
function mergeManifest() {
  const f = path.join(OUT, 'manifest.json');
  let old = { laporan_dibuat: [], langkah_gagal: [], gambar: [] };
  if (ONLY.length && fs.existsSync(f)) old = JSON.parse(fs.readFileSync(f, 'utf8'));
  const map = new Map(old.gambar.map((g) => [g.file, g]));
  manifest.forEach((g) => map.set(g.file, g));
  const gambar = [...map.values()].sort((a, b) => a.file.localeCompare(b.file, undefined, { numeric: true }));
  const dibuat = ONLY.length ? old.laporan_dibuat.concat(laporanDibuat) : laporanDibuat;
  fs.writeFileSync(f, JSON.stringify({ laporan_dibuat: dibuat, langkah_gagal: ONLY.length ? gagal : gagal, gambar }, null, 2));
  console.log('selesai', gambar.length, 'gagal:', gagal);
}
/*
  fs.writeFileSync(path.join(OUT, 'manifest.json'), JSON.stringify({ laporan_dibuat: laporanDibuat, langkah_gagal: gagal, gambar: manifest }, null, 2));
  console.log('selesai', manifest.length, 'gagal:', gagal);
*/
