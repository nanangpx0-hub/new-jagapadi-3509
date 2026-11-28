/**
 * Prakiraan cuaca BMKG (data terbuka) — ringkasan per kecamatan per hari WIB.
 * Data adalah PRAKIRAAN, bukan pengamatan. Atribusi "Sumber: BMKG" wajib tampil.
 */
import { apiFetch } from './api';

export interface BmkgDaySummary {
  tanggal: string; // YYYY-MM-DD (WIB)
  jumlah_desa: number;
  hujan_rata_mm: number | null;
  hujan_maks_mm: number | null;
  desa_hujan_maks: string | null;
  suhu_min_c: number | null;
  suhu_maks_c: number | null;
  kelembapan_rata_pct: number | null;
  kondisi_dominan: string | null;
  desa_hujan_lebat: number;
}

export interface BmkgDistrictForecast {
  district_id: number;
  kode: string;
  nama: string;
  hari: BmkgDaySummary[];
}

export interface BmkgForecastResponse {
  status: string;
  data: BmkgDistrictForecast[];
  kabupaten: BmkgDaySummary[];
  meta: {
    sumber: string;
    atribusi: string;
    catatan: string;
    zona_waktu: string;
    hari: number;
    ditarik_pada: string | null;
    analisis_bmkg: string | null;
    status_penarikan: string | null;
    kedaluwarsa: boolean;
  };
}

export async function getBmkgForecast(params: { district_id?: number; days?: number } = {}): Promise<BmkgForecastResponse> {
  const query = new URLSearchParams();
  if (params.district_id) query.set('district_id', String(params.district_id));
  if (params.days) query.set('days', String(params.days));
  const qs = query.toString();
  return apiFetch<BmkgForecastResponse>(`/api/v1/reference/bmkg/forecast${qs ? `?${qs}` : ''}`);
}

export type KondisiIkon = 'cerah' | 'cerah-berawan' | 'berawan' | 'hujan' | 'hujan-lebat' | 'kabut';

/** Kelompok ikon dari deskripsi cuaca BMKG (deskripsi asli tetap ditampilkan). */
export function kondisiIkon(desc: string | null | undefined): KondisiIkon {
  const d = (desc ?? '').toLowerCase();
  if (d.includes('petir') || d.includes('lebat')) return 'hujan-lebat';
  if (d.includes('hujan')) return 'hujan';
  if (d.includes('kabut') || d.includes('asap') || d.includes('kabur')) return 'kabut';
  if (d.includes('cerah berawan')) return 'cerah-berawan';
  if (d.includes('cerah')) return 'cerah';
  return 'berawan';
}

/** Format tanggal WIB (YYYY-MM-DD) menjadi label pendek, mis. "Kam, 19 Nov". */
export function formatTanggalPendek(tanggal: string): string {
  const [y, m, d] = tanggal.split('-').map(Number);
  return new Intl.DateTimeFormat('id-ID', { weekday: 'short', day: 'numeric', month: 'short' }).format(new Date(y, m - 1, d));
}

export interface BmkgAlertItem {
  id: number;
  kode: string;
  kejadian: string;
  judul: string | null;
  deskripsi: string | null;
  tingkat: string | null;
  urgensi: string | null;
  kepastian: string | null;
  mulai: string | null;
  berakhir: string | null;
  aktif: boolean;
  infografis: string | null;
  kecamatan: { id: number; nama: string }[];
}

/** Peringatan dini cuaca BMKG yang mengenai kecamatan di Jember (default: yang masih berlaku). */
export async function getBmkgAlerts(): Promise<{ data: BmkgAlertItem[]; meta: { atribusi: string; catatan: string } }> {
  return apiFetch('/api/v1/reference/bmkg/alerts');
}
