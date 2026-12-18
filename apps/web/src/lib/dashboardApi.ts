import { apiFetch } from './api';

export type DashboardGranularity = 'daily' | 'weekly' | 'monthly' | 'yearly';

export type DashboardCategoryKey =
  | 'hama'
  | 'alsintan'
  | 'pupuk'
  | 'bibit'
  | 'irigasi'
  | 'lainnya';

export interface DashboardSummaryParams {
  granularity?: DashboardGranularity;
  district_id?: number;
  village_id?: number;
  report_type?: string;
  date_from?: string;
  date_to?: string;
  year?: number;
  verified_only?: boolean;
}

export interface DashboardStatusCounts {
  total: number;
  verified: number;
  submitted: number;
  draft: number;
  rejected: number;
}

export interface DashboardCategoryHama extends DashboardStatusCounts {
  affected_area_ha: number;
  threatened_area_ha: number;
  by_intensity: Record<string, number>;
}

export interface DashboardCategoryAlsintan extends DashboardStatusCounts {
  total_units: number;
  by_condition: Record<string, number>;
}

export interface DashboardCategoryPupuk extends DashboardStatusCounts {
  by_availability: Record<string, number>;
}

export interface DashboardCategoryBibitVariety {
  name: string;
  count: number;
}

export interface DashboardCategoryBibit extends DashboardStatusCounts {
  top_varieties: DashboardCategoryBibitVariety[];
  note: string;
}

export interface DashboardCategoryIrigasi extends DashboardStatusCounts {
  service_area_ha: number;
  by_condition: Record<string, number>;
}

export interface DashboardCategoryLainnyaBreakdown {
  harvest: number;
  weather: number;
  other: number;
}

export interface DashboardCategoryLainnya extends DashboardStatusCounts {
  breakdown: DashboardCategoryLainnyaBreakdown;
}

export interface DashboardCategories {
  hama: DashboardCategoryHama;
  alsintan: DashboardCategoryAlsintan;
  pupuk: DashboardCategoryPupuk;
  bibit: DashboardCategoryBibit;
  irigasi: DashboardCategoryIrigasi;
  lainnya: DashboardCategoryLainnya;
}

export interface DashboardReporterSummary {
  total_petugas_aktif: number;
  petugas_melapor: number;
  total_laporan: number;
  rata_rata_laporan: number;
}

export interface DashboardReporterRow {
  user_id: number;
  name: string;
  mitra_code: string | null;
  district_name: string | null;
  total_laporan: number;
  diverifikasi: number;
  dikirim: number;
  ditolak: number;
  last_report_date: string | null;
}

export interface DashboardReporters {
  summary: DashboardReporterSummary;
  top_reporters: DashboardReporterRow[];
}

export interface DashboardMapPoint {
  id: number;
  report_number: string | null;
  report_type: string;
  status: string;
  report_date: string;
  latitude: number;
  longitude: number;
  district_id: number;
  district_name: string | null;
  village_id: number | null;
  village_name: string | null;
  location_name: string | null;
  notes: string | null;
  user_name: string | null;
}

export interface DashboardTrendPoint {
  key: string;
  label: string;
  total: number;
  hama: number;
  alsintan: number;
  pupuk: number;
  bibit: number;
  irigasi: number;
  lainnya: number;
}

export interface DashboardDistrictTrend {
  district_id: number;
  district_code: string;
  district_name: string;
  total: number;
  hama: number;
  alsintan: number;
  pupuk: number;
  bibit: number;
  irigasi: number;
  lainnya: number;
  verified: number;
  submitted: number;
}

export interface DashboardVillageTrend {
  village_id: number;
  village_name: string;
  district_id: number;
  district_name: string;
  total: number;
  hama: number;
  alsintan: number;
  pupuk: number;
  bibit: number;
  irigasi: number;
  lainnya: number;
  verified: number;
}

export interface DashboardTrends {
  granularity: DashboardGranularity;
  series: DashboardTrendPoint[];
  by_district: DashboardDistrictTrend[];
  by_village: DashboardVillageTrend[];
}

export interface DashboardSummaryTop {
  total: number;
  verified: number;
  submitted: number;
  draft: number;
  rejected: number;
  with_coordinates: number;
  districts_covered: number;
  villages_covered: number;
}

export interface DashboardSummaryData {
  scope: 'all' | 'official' | 'own' | string;
  summary: DashboardSummaryTop;
  categories: DashboardCategories;
  reporters: DashboardReporters;
  map_points: DashboardMapPoint[];
  trends: DashboardTrends;
}

export interface DashboardSummaryResponse {
  status: string;
  data: DashboardSummaryData;
}

export async function getDashboardSummary(
  params: DashboardSummaryParams = {},
): Promise<DashboardSummaryResponse> {
  const query = new URLSearchParams();

  if (params.granularity) query.set('granularity', params.granularity);
  if (params.district_id !== undefined) query.set('district_id', String(params.district_id));
  if (params.village_id !== undefined) query.set('village_id', String(params.village_id));
  if (params.report_type) query.set('report_type', params.report_type);
  if (params.date_from) query.set('date_from', params.date_from);
  if (params.date_to) query.set('date_to', params.date_to);
  if (params.year !== undefined) query.set('year', String(params.year));
  if (params.verified_only !== undefined) query.set('verified_only', params.verified_only ? '1' : '0');

  const qs = query.toString();
  return apiFetch<DashboardSummaryResponse>(
    `/api/v1/analytics/dashboard-summary${qs ? `?${qs}` : ''}`,
  );
}
