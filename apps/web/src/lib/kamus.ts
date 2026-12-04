/**
 * Kamus nilai sah (kode baku) JAGAPADI v3.
 *
 * Sumber kebenaran: apps/api/config/kamus.php. Berkas JSON di bawah dihasilkan
 * oleh `php artisan kamus:export` — jangan disunting manual. Dibundel statis
 * agar formulir tetap berfungsi saat offline (PWA).
 */
import kamusData from './kamus.generated.json';

export interface KamusNilai {
  kode: string;
  label: string;
}

export interface KamusVariabel {
  label: string;
  domain: string;
  kolom: string;
  status: 'aktif' | 'usang' | 'menunggu_konfirmasi' | string;
  catatan: string | null;
  nilai: KamusNilai[];
}

const VARIABEL = kamusData.variabel as Record<string, KamusVariabel>;

export const KAMUS_VERSI: string = kamusData.versi;

export type KamusKunci = keyof typeof kamusData.variabel;

/** Daftar pilihan {kode, label} untuk satu variabel. */
export function kamusOpsi(kunci: KamusKunci): KamusNilai[] {
  return VARIABEL[kunci]?.nilai ?? [];
}

/** Label tampilan untuk satu kode; kembali ke kode bila tidak dikenal (data lama). */
export function kamusLabel(kunci: KamusKunci, kode: string | null | undefined): string {
  if (kode === null || kode === undefined || kode === '') return '—';
  return VARIABEL[kunci]?.nilai.find((n) => n.kode === kode)?.label ?? kode;
}
