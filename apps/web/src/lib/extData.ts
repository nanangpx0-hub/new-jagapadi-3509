/**
 * Data eksternal untuk analisis: harga konsumen SISKAPERBAPO (Disperindag Jatim)
 * dan cuaca historis (ERA5 via Open-Meteo, CHIRPS via ClimateSERV).
 * Semua data adalah data referensi/estimasi, bukan isian petugas.
 */
import { apiFetch } from './api';

export interface PriceItem {
  source_item_id: number;
  item_name: string;
  item_group: string | null;
  unit: string | null;
  kode: string | null;
  commodity: string | null;
  dari: string;
  sampai: string;
  jumlah_hari: number;
}

export interface PriceMeta {
  sumber: string;
  atribusi: string;
  catatan: string;
  tanggal_awal: string | null;
  tanggal_akhir: string | null;
  jumlah_tanggal: number;
  penarikan_terakhir: string | null;
}

export interface PricePoint {
  periode: string; // YYYY-MM
  item_id: number;
  kode: string | null;
  nama: string;
  satuan: string | null;
  harga: number;
  harga_min?: number;
  harga_maks?: number;
  jumlah_hari?: number;
}

export interface ClimateMonth {
  periode: string; // YYYY-MM
  hujan_mm: number | null;
  hujan_normal_mm: number | null;
  anomali_hujan_pct: number | null;
  hari_hujan: number;
  hujan_harian_maks_mm: number | null;
  suhu_maks_c: number | null;
  suhu_min_c: number | null;
  kelembapan_pct: number | null;
  et0_mm: number | null;
  jumlah_hari: number;
}

export interface ClimateMeta {
  sumber: string;
  atribusi: string;
  catatan: string;
  cakupan: 'kabupaten' | 'kecamatan';
  tanggal_awal: string | null;
  tanggal_akhir: string | null;
  penarikan_terakhir: string | null;
}

export type ClimateSource = 'era5' | 'chirps';

export async function getPriceItems(): Promise<{ data: PriceItem[]; meta: PriceMeta }> {
  return apiFetch('/api/v1/reference/prices/items');
}

export async function getPriceSeries(params: { kode: string[]; from?: string; to?: string }): Promise<{ data: PricePoint[]; meta: PriceMeta }> {
  const q = new URLSearchParams({ kode: params.kode.join(','), interval: 'bulanan' });
  if (params.from) q.set('from', params.from);
  if (params.to) q.set('to', params.to);
  return apiFetch(`/api/v1/reference/prices/series?${q.toString()}`);
}

export async function getClimateSeries(params: {
  source: ClimateSource;
  district_id?: number;
  from?: string;
  to?: string;
}): Promise<{ data: ClimateMonth[]; meta: ClimateMeta }> {
  const q = new URLSearchParams({ source: params.source, interval: 'bulanan' });
  if (params.district_id) q.set('district_id', String(params.district_id));
  if (params.from) q.set('from', params.from);
  if (params.to) q.set('to', params.to);
  return apiFetch(`/api/v1/reference/climate/series?${q.toString()}`);
}

/** Komoditas yang diusulkan untuk analisis (kode dari config/siskaperbapo.php). */
export const PRIORITY_PRICE_CODES = [
  'beras_medium',
  'beras_premium',
  'jagung_pipilan_kering',
  'kedelai_lokal',
  'cabai_rawit_merah',
  'cabai_merah_keriting',
  'bawang_merah',
  'pupuk_urea_nonsubsidi',
  'pupuk_npk_nonsubsidi',
] as const;

export const DEFAULT_PRICE_CODES = ['beras_medium', 'jagung_pipilan_kering', 'cabai_rawit_merah', 'bawang_merah'];

export interface MonthlyRow {
  periode: string;
  chirps_mm: number | null;
  era5_mm: number | null;
  normal_mm: number | null;
  anomali_pct: number | null;
  hari_hujan: number | null;
  suhu_maks_c: number | null;
  [hargaKode: string]: number | string | null;
}

/** Gabungkan deret bulanan cuaca (dua sumber) dan harga per kode menjadi satu tabel per periode. */
export function mergeMonthly(chirps: ClimateMonth[], era5: ClimateMonth[], prices: PricePoint[]): MonthlyRow[] {
  const rows = new Map<string, MonthlyRow>();
  const get = (periode: string): MonthlyRow => {
    let row = rows.get(periode);
    if (!row) {
      row = { periode, chirps_mm: null, era5_mm: null, normal_mm: null, anomali_pct: null, hari_hujan: null, suhu_maks_c: null };
      rows.set(periode, row);
    }
    return row;
  };
  for (const m of chirps) {
    const r = get(m.periode);
    r.chirps_mm = m.hujan_mm;
    r.normal_mm = m.hujan_normal_mm;
    r.anomali_pct = m.anomali_hujan_pct;
  }
  for (const m of era5) {
    const r = get(m.periode);
    r.era5_mm = m.hujan_mm;
    r.hari_hujan = m.hari_hujan;
    r.suhu_maks_c = m.suhu_maks_c;
    // Bila CHIRPS belum tersedia (tertunda ±7 minggu), pakai normal & anomali ERA5.
    if (r.normal_mm === null) r.normal_mm = m.hujan_normal_mm;
    if (r.anomali_pct === null && r.chirps_mm === null) r.anomali_pct = m.anomali_hujan_pct;
  }
  for (const p of prices) {
    if (p.kode) get(p.periode)[`harga_${p.kode}`] = p.harga;
  }
  return [...rows.values()].sort((a, b) => a.periode.localeCompare(b.periode));
}

/** Ringkasan tahunan: total hujan per sumber, rata-rata harga per kode. */
export function yearlySummary(rows: MonthlyRow[], codes: string[]) {
  const years = new Map<string, MonthlyRow[]>();
  for (const r of rows) {
    const y = r.periode.slice(0, 4);
    years.set(y, [...(years.get(y) ?? []), r]);
  }
  const sum = (xs: (number | null)[]) => {
    const v = xs.filter((x): x is number => x !== null);
    return v.length ? v.reduce((a, b) => a + b, 0) : null;
  };
  const avg = (xs: (number | null)[]) => {
    const v = xs.filter((x): x is number => x !== null);
    return v.length ? v.reduce((a, b) => a + b, 0) / v.length : null;
  };
  return [...years.entries()].map(([tahun, list]) => ({
    tahun,
    bulan_chirps: list.filter((r) => r.chirps_mm !== null).length,
    bulan_era5: list.filter((r) => r.era5_mm !== null).length,
    chirps_mm: sum(list.map((r) => r.chirps_mm)),
    era5_mm: sum(list.map((r) => r.era5_mm)),
    hari_hujan: sum(list.map((r) => r.hari_hujan)),
    harga: Object.fromEntries(codes.map((k) => [k, avg(list.map((r) => (typeof r[`harga_${k}`] === 'number' ? (r[`harga_${k}`] as number) : null)))])),
  }));
}

/** CSV sederhana (pemisah titik koma, cocok untuk Excel Indonesia). */
export function toCsv(rows: MonthlyRow[], codes: string[], labels: Record<string, string>): string {
  const header = ['periode', 'hujan_chirps_mm', 'hujan_era5_mm', 'hujan_normal_mm', 'anomali_hujan_pct', 'hari_hujan_era5', 'suhu_maks_era5_c', ...codes.map((k) => `harga_${labels[k] ?? k}`)];
  const fmt = (v: unknown) => (v === null || v === undefined ? '' : String(v).replace('.', ','));
  const lines = rows.map((r) =>
    [r.periode, r.chirps_mm, r.era5_mm, r.normal_mm, r.anomali_pct, r.hari_hujan, r.suhu_maks_c, ...codes.map((k) => r[`harga_${k}`])].map(fmt).join(';'),
  );
  return [header.join(';'), ...lines].join('\r\n');
}
