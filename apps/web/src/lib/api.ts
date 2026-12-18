import type { DistrictItem, OptItem, Paginated, Report, SlsGeoCollection, SlsItem, VillageItem } from './types';
import type { Institution } from './types';

export type { SlsItem, Institution };

export interface HealthCheck {
  status: 'ok' | 'error';
  driver?: string;
  version?: string;
  response?: string;
  writable?: boolean;
}
export interface HealthResponse {
  status: 'ok' | 'degraded';
  service: string;
  timezone: string;
  timestamp: string;
  checks: {
    database: HealthCheck;
    postgis: HealthCheck;
    redis: HealthCheck;
    storage: HealthCheck;
  };
}

const USER_KEY = 'jagapadi_user';

export function readXsrfToken(): string | null {
  const match = document.cookie
    .split(';')
    .map((part) => part.trim())
    .find((part) => part.startsWith('XSRF-TOKEN='));
  return match ? decodeURIComponent(match.slice('XSRF-TOKEN='.length)) : null;
}

export interface ApiErrorShape {
  message?: string;
  errors?: Record<string, string[]>;
}

/**
 * Fetch pembungkus untuk API Laravel — autentikasi berbasis sesi cookie HttpOnly
 * (sesuai BLUEPRINT §7), dengan proteksi CSRF standar Sanctum:
 * - selalu same-origin + credentials (cookie sesi + XSRF-TOKEN)
 * - header X-XSRF-TOKEN diisi otomatis untuk metode non-GET
 * - 401 -> sesi bersih & redirect ke /login
 * - error -> Error dengan pesan Bahasa Indonesia yang jelas
 */
export async function apiFetch<T>(path: string, options: RequestInit = {}): Promise<T> {
  const headers = new Headers(options.headers);
  if (!headers.has('Accept')) headers.set('Accept', 'application/json');

  const method = (options.method ?? 'GET').toUpperCase();
  if (!['GET', 'HEAD', 'OPTIONS'].includes(method)) {
    const xsrf = readXsrfToken();
    if (xsrf && !headers.has('X-XSRF-TOKEN')) headers.set('X-XSRF-TOKEN', xsrf);
  }

  const response = await fetch(path, { ...options, headers, credentials: 'same-origin' });

  if (response.status === 401) {
    localStorage.removeItem(USER_KEY);
    window.dispatchEvent(new Event('jagapadi:session-expired'));
    throw new Error('Sesi berakhir. Silakan masuk kembali.');
  }

  const text = await response.text();
  let data: unknown = null;
  if (text) {
    try {
      data = JSON.parse(text);
    } catch {
      if (!response.ok) throw new Error(`Respons server tidak valid (HTTP ${response.status}).`);
      throw new Error('Respons server tidak valid.');
    }
  }

  if (!response.ok) {
    const shape = (data ?? {}) as ApiErrorShape;
    const fromErrors = shape.errors
      ? Object.values(shape.errors).flat().join(' ')
      : undefined;
    throw new Error(fromErrors ?? shape.message ?? `Terjadi kesalahan (HTTP ${response.status}).`);
  }

  return data as T;
}

export async function getHealth(): Promise<HealthResponse> {
  const response = await fetch('/api/health', {
    headers: { Accept: 'application/json' },
    signal: AbortSignal.timeout(10000),
  });
  if (!response.ok && response.status !== 503) {
    throw new Error('API tidak terjangkau (HTTP ' + response.status + ')');
  }
  const data = (await response.json()) as HealthResponse;
  if (!data || typeof data !== 'object' || !('checks' in data) || !('status' in data)) {
    throw new Error('Respons health tidak valid');
  }
  return data;
}

/* ---------- Endpoint publik ---------- */

export async function listDistricts(): Promise<DistrictItem[]> {
  const res = await apiFetch<{ status: string; data: DistrictItem[] }>('/api/districts');
  return res.data;
}

export async function listVillages(districtId: number): Promise<VillageItem[]> {
  const res = await apiFetch<{ status: string; data: VillageItem[] }>(
    `/api/districts/${districtId}/villages`,
  );
  return res.data;
}

export interface LocateRegionResult {
  district: DistrictItem | null;
  village: VillageItem | null;
  sls: SlsItem | null;
  distance_m: number | null;
}

/** Reverse-geocoding: cari kecamatan/desa/SLS terdekat dari titik GPS. */
export async function locateRegionByGps(latitude: number, longitude: number): Promise<LocateRegionResult> {
  const query = new URLSearchParams({ latitude: String(latitude), longitude: String(longitude) });
  const res = await apiFetch<{ status: string; data: LocateRegionResult }>(
    `/api/regions/locate?${query.toString()}`,
  );
  return res.data;
}

export interface CommodityItem {
  code: string;
  name: string;
  group: string;
  bps_kbli: string | null;
}

export async function listCommodities(): Promise<CommodityItem[]> {
  const res = await apiFetch<{ status: string; data: CommodityItem[] }>('/api/v1/reference/commodities');
  return res.data;
}

export interface KsaPhaseItem {
  code: number;
  label: string;
  sort_order: number;
}

export async function listKsaPhases(commodity: string): Promise<KsaPhaseItem[]> {
  const res = await apiFetch<{ status: string; data: KsaPhaseItem[] }>(
    `/api/v1/reference/ksa-phases?commodity=${encodeURIComponent(commodity)}`,
  );
  return res.data;
}

export interface CropPhaseItem {
  code: string;
  label: string;
  sort_order: number;
}

export async function listCropPhases(commodity: string): Promise<CropPhaseItem[]> {
  const res = await apiFetch<{ status: string; data: CropPhaseItem[] }>(
    `/api/v1/reference/crop-phases?commodity=${encodeURIComponent(commodity)}`,
  );
  return res.data;
}

export async function listOpts(params?: { category?: string; search?: string }): Promise<OptItem[]> {
  const query = new URLSearchParams();
  if (params?.category) query.set('category', params.category);
  if (params?.search) query.set('search', params.search);
  const qs = query.toString();
  const res = await apiFetch<{ status: string; data: OptItem[] }>(`/api/opts${qs ? `?${qs}` : ''}`);
  return res.data;
}

/* ---------- Master OPT & Usulan ---------- */

/** Isian form OPT lengkap (tambah, edit, dan koreksi saat menyetujui usulan). */
export interface OptFormPayload {
  code?: string;
  name: string;
  scientific_name?: string | null;
  local_name?: string | null;
  category: string;
  target_crop: string;
  danger_level?: string | null;
  etl_reference?: number | null;
  etl_unit?: string | null;
  description?: string | null;
  attack_signs?: string | null;
  management?: string | null;
  is_active?: boolean;
}

export async function createOpt(payload: OptFormPayload & { code: string }): Promise<OptItem> {
  const res = await apiFetch<{ status: string; data: OptItem }>('/api/opts', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  });
  return res.data;
}

export async function updateOpt(
  id: number,
  payload: Partial<OptFormPayload>,
): Promise<OptItem> {
  const res = await apiFetch<{ status: string; data: OptItem }>(`/api/opts/${id}`, {
    method: 'PUT',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  });
  return res.data;
}

export async function deleteOpt(id: number): Promise<void> {
  await apiFetch(`/api/opts/${id}`, { method: 'DELETE' });
}

/** Unggah / ganti foto OPT. Kredit pembuat wajib; lisensi & tautan opsional. */
export async function uploadOptPhoto(
  id: number,
  photo: File,
  attribution: { photo_credit: string; photo_license?: string; photo_license_url?: string; photo_source_url?: string },
): Promise<OptItem> {
  const form = new FormData();
  form.append('photo', photo, photo.name);
  for (const [key, value] of Object.entries(attribution)) {
    if (value) form.append(key, value);
  }
  const res = await apiFetch<{ status: string; data: OptItem }>(`/api/opts/${id}/photo`, { method: 'POST', body: form });
  return res.data;
}

export interface OptProposal {
  id: number;
  user_id: number;
  name: string;
  scientific_name: string | null;
  local_name: string | null;
  category: string;
  target_crop: string;
  attack_signs: string | null;
  description: string | null;
  status: 'Menunggu' | 'Disetujui' | 'Ditolak';
  reviewed_by: number | null;
  reviewed_at: string | null;
  review_notes: string | null;
  created_opt_id: number | null;
  user?: { id: number; name: string } | null;
  reviewer?: { id: number; name: string } | null;
  created_opt?: OptItem | null;
  photo_url?: string | null;
  created_at?: string | null;
}

export async function listOptProposals(): Promise<OptProposal[]> {
  const res = await apiFetch<{ status: string; data: OptProposal[] }>('/api/opt-proposals');
  return res.data;
}

export async function createOptProposal(payload: {
  name: string;
  scientific_name?: string | null;
  local_name?: string | null;
  category?: string;
  target_crop?: string;
  attack_signs?: string | null;
  description?: string | null;
  photo: Blob;
  photoName?: string;
}): Promise<OptProposal> {
  const { photo, photoName, ...fields } = payload;
  const form = new FormData();
  for (const [key, value] of Object.entries(fields)) {
    if (value !== null && value !== undefined && String(value).length > 0) {
      form.append(key, String(value));
    }
  }
  form.append('photo', photo, photoName ?? 'foto-opt.webp');
  const res = await apiFetch<{ status: string; data: OptProposal }>('/api/opt-proposals', {
    method: 'POST',
    body: form,
  });
  return res.data;
}

/** Setujui usulan; `overrides` = koreksi peninjau (kode, bahaya, ambang kendali, PHT, ...). */
export async function approveOptProposal(id: number, overrides: Partial<OptFormPayload> = {}): Promise<OptProposal> {
  const res = await apiFetch<{ status: string; data: OptProposal }>(`/api/opt-proposals/${id}/approve`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(overrides),
  });
  return res.data;
}

export async function rejectOptProposal(id: number, review_notes: string): Promise<OptProposal> {
  const res = await apiFetch<{ status: string; data: OptProposal }>(`/api/opt-proposals/${id}/reject`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ review_notes }),
  });
  return res.data;
}

/* ---------- Auth ---------- */

export interface AuthUserPayload {
  token: string;
  user: {
    id: number;
    name: string;
    email: string;
    phone?: string | null;
    nip?: string | null;
    must_change_password: boolean;
    theme_preference?: string | null;
    assigned_district_id?: number | null;
    assigned_district?: { id: number; code: string; name: string } | null;
    roles: string[];
    permissions: string[];
    institution?: Institution;
  };
}

/* ---------- Manajemen Pengguna (Admin) ---------- */

export interface UserItem {
  id: number;
  name: string;
  email: string;
  phone: string | null;
  nip: string | null;
  is_active: boolean;
  must_change_password: boolean;
  theme_preference?: string | null;
  assigned_district_id?: number | null;
  assigned_district?: { id: number; code: string; name: string } | null;
  roles: string[];
  institution?: Institution;
  created_at: string | null;
}

export interface ListUsersParams {
  role?: string;
  search?: string;
  per_page?: number;
  page?: number;
  institution?: Institution;
}

export async function listUsers(params: ListUsersParams = {}): Promise<Paginated<UserItem>> {
  const query = new URLSearchParams();
  if (params.role) query.set('role', params.role);
  if (params.search) query.set('search', params.search);
  if (params.per_page) query.set('per_page', String(params.per_page));
  if (params.page) query.set('page', String(params.page));
  if (params.institution) query.set('institution', params.institution);
  const qs = query.toString();
  return apiFetch<Paginated<UserItem>>(`/api/users${qs ? `?${qs}` : ''}`);
}

export async function createUser(payload: {
  name: string;
  email: string;
  phone?: string | null;
  nip?: string | null;
  password: string;
  role: string;
  assigned_district_id?: number | null;
  institution?: Institution;
}): Promise<UserItem> {
  const res = await apiFetch<{ status: string; data: UserItem }>('/api/users', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  });
  return res.data;
}

export async function updateUser(
  id: number,
  payload: { name?: string; email?: string; phone?: string | null; nip?: string | null; role?: string; assigned_district_id?: number | null; institution?: Institution },
): Promise<UserItem> {
  const res = await apiFetch<{ status: string; data: UserItem }>(`/api/users/${id}`, {
    method: 'PUT',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  });
  return res.data;
}

export async function toggleUserStatus(id: number): Promise<UserItem> {
  const res = await apiFetch<{ status: string; data: UserItem }>(`/api/users/${id}/toggle-active`, {
    method: 'PATCH',
  });
  return res.data;
}

/** Reset sandi pengguna; mengembalikan sandi sementara (sekali tampil) yang wajib diganti saat login. */
export async function resetUserPassword(id: number): Promise<string> {
  const res = await apiFetch<{ status: string; temporary_password: string }>(
    `/api/users/${id}/reset-password`,
    { method: 'POST' },
  );
  return res.temporary_password;
}

export async function deleteUser(id: number): Promise<void> {
  await apiFetch(`/api/users/${id}`, { method: 'DELETE' });
}

/** Ambil cookie XSRF-TOKEN dari Sanctum sebelum mutasi pertama (wajib sebelum /auth/login). */
export async function fetchCsrfCookie(): Promise<void> {
  await fetch('/sanctum/csrf-cookie', {
    credentials: 'same-origin',
    headers: { Accept: 'application/json' },
  });
}

export async function saveThemePreference(theme: string): Promise<void> {
  await apiFetch('/api/auth/theme', {
    method: 'PUT',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ theme_preference: theme }),
  });
}

export async function login(email: string, password: string): Promise<AuthUserPayload> {
  await fetchCsrfCookie();
  return apiFetch<AuthUserPayload>('/api/auth/login', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ email, password }),
  });
}

export async function changePasswordRequest(payload: {
  current_password: string;
  password: string;
  password_confirmation: string;
}): Promise<{ status: string; message: string }> {
  return apiFetch<{ status: string; message: string }>('/api/auth/change-password', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  });
}

export async function fetchMe(): Promise<AuthUserPayload['user']> {
  const res = await apiFetch<{ status: string; user: AuthUserPayload['user'] }>('/api/auth/me');
  return res.user;
}

export async function logoutRequest(): Promise<void> {
  await apiFetch('/api/auth/logout', { method: 'POST' }).catch(() => undefined);
}

/* ---------- Laporan ---------- */

export interface ListReportsParams {
  status?: string;
  report_type?: string;
  district_id?: number;
  village_id?: number;
  page?: number;
  year?: number;
  month?: number;
  subround?: number;
  quarter?: number;
  commodity?: string;
  statistical_impact?: string;
  /** Hanya laporan yang punya titik GPS (peta sebaran). */
  has_coordinates?: boolean;
  /** Tingkat keparahan laporan hama (Ringan/Sedang/Berat/Puso). */
  intensity_level?: string;
  /** Jumlah baris per halaman (server membatasi 5–100, default 15). */
  per_page?: number;
  /** Hanya laporan yang sudah divalidasi (Diverifikasi/Diarsipkan) — untuk dashboard & peta. */
  verified_only?: boolean;
  /** Hanya laporan buatan pengguna yang sedang masuk. */
  mine?: boolean;
  /** Filter instansi pelapor. */
  institution?: Institution;
}

export async function getReportMetrics(params: { report_type?: string; district_id?: number; subround?: number; quarter?: number } = {}): Promise<{
  total: number;
  submitted: number;
  diverifikasi: number;
  ditolak: number;
  draf: number;
  affected_area_ha: number;
}> {
  const query = new URLSearchParams();
  if (params.report_type) query.set('report_type', params.report_type);
  if (params.district_id) query.set('district_id', String(params.district_id));
  if (params.subround) query.set('subround', String(params.subround));
  if (params.quarter) query.set('quarter', String(params.quarter));
  const qs = query.toString();
  const res = await apiFetch<{ status: string; data: unknown }>(`/api/reports/metrics${qs ? `?${qs}` : ''}`);
  return res.data as { total: number; submitted: number; diverifikasi: number; ditolak: number; draf: number; affected_area_ha: number; };
}

function normalizeReport(raw: unknown): Report {
  if (!raw) return raw as Report;
  const src = raw as Record<string, unknown>;
  const r = { ...src } as Record<string, unknown>;
  if (src.pest_detail !== undefined) r.pestDetail = src.pest_detail;
  if (src.irrigation_detail !== undefined) r.irrigationDetail = src.irrigation_detail;
  if (src.fertilizer_detail !== undefined) r.fertilizerDetail = src.fertilizer_detail;
  if (src.harvest_detail !== undefined) r.harvestDetail = src.harvest_detail;
  if (src.weather_detail !== undefined) r.weatherDetail = src.weather_detail;
  if (src.equipment_detail !== undefined) r.equipmentDetail = src.equipment_detail;
  if (src.status_histories !== undefined) r.statusHistories = src.status_histories;
  if (src.verified_by_user !== undefined) r.verifiedByUser = src.verified_by_user;
  return r as unknown as Report;
}

export interface PestFollowupPayload {
  action_date: string;
  control_method: string;
  controlled_area_ha?: number | null;
  chemicals_or_agents_used?: string | null;
  outcome_status: string;
  notes?: string | null;
}

export async function listFollowups(reportId: number): Promise<import('./types').PestFollowup[]> {
  const res = await apiFetch<{ status: string; data: import('./types').PestFollowup[] }>(
    `/api/reports/${reportId}/followups`,
  );
  return res.data ?? [];
}

export async function createFollowup(
  reportId: number,
  payload: PestFollowupPayload,
): Promise<import('./types').PestFollowup> {
  const res = await apiFetch<{ status: string; data: import('./types').PestFollowup }>(
    `/api/reports/${reportId}/followups`,
    { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) },
  );
  return res.data;
}

export async function listReports(params: ListReportsParams = {}): Promise<Paginated<Report>> {
  const query = new URLSearchParams();
  if (params.status) query.set('status', params.status);
  if (params.report_type) query.set('report_type', params.report_type);
  if (params.district_id) query.set('district_id', String(params.district_id));
  if (params.village_id) query.set('village_id', String(params.village_id));
  if (params.page) query.set('page', String(params.page));
  if (params.year) query.set('year', String(params.year));
  if (params.month) query.set('month', String(params.month));
  if (params.subround) query.set('subround', String(params.subround));
  if (params.quarter) query.set('quarter', String(params.quarter));
  if (params.commodity) query.set('commodity', params.commodity);
  if (params.statistical_impact) query.set('statistical_impact', params.statistical_impact);
  if (params.has_coordinates) query.set('has_coordinates', '1');
  if (params.intensity_level) query.set('intensity_level', params.intensity_level);
  if (params.per_page) query.set('per_page', String(params.per_page));
  if (params.verified_only) query.set('verified_only', '1');
  if (params.mine) query.set('mine', '1');
  if (params.institution) query.set('institution', params.institution);
  const qs = query.toString();
  const res = await apiFetch<Paginated<Record<string, unknown>>>(`/api/reports${qs ? `?${qs}` : ''}`);
  return { ...res, data: (res.data ?? []).map(normalizeReport) };
}

export async function getReport(id: number): Promise<Report> {
  const res = await apiFetch<{ status: string; data: unknown }>(`/api/reports/${id}`);
  return normalizeReport(res.data);
}

/* ---------- Kluster hama & zona waspada (GeoJSON) ---------- */

export interface PestClusterProperties {
  cluster_id: string;
  opt_id: number;
  opt_name: string;
  point_count: number;
  total_affected_ha: number;
  centroid: { latitude: number; longitude: number };
  buffer_radius_m: number;
  days: number;
}

export interface PestClusterFeature {
  type: 'Feature';
  properties: PestClusterProperties;
  geometry: GeoJSON.Geometry | null;
}

export interface PestClusterCollection {
  type: 'FeatureCollection';
  features: PestClusterFeature[];
  meta: {
    days: number;
    opt_id: number | null;
    cluster_count: number;
    total_points: number;
    buffer_radius_m: number;
    eps_degrees: number;
  };
}

export async function listPestClusters(params: { days?: number; opt_id?: number } = {}): Promise<PestClusterCollection> {
  const query = new URLSearchParams();
  if (params.days) query.set('days', String(params.days));
  if (params.opt_id) query.set('opt_id', String(params.opt_id));
  const qs = query.toString();
  return apiFetch<PestClusterCollection>(`/api/reports/pest-clusters${qs ? `?${qs}` : ''}`);
}

export interface ReportFormPayload {
  client_uuid?: string;
  report_type: string;
  action?: 'draft' | 'submit';
  report_date?: string;
  event_date?: string | null;
  district_id: number;
  village_id?: number | null;
  sls_id?: number | null;
  location_name?: string | null;
  address_detail?: string | null;
  latitude?: number | null;
  longitude?: number | null;
  notes?: string | null;
  commodity?: string | null;
  ksa_segment_code?: string | null;
  ksa_phase?: string | null;
  statistical_impacts?: string[] | null;
  pest_detail?: Record<string, unknown>;
  irrigation_detail?: Record<string, unknown>;
  fertilizer_detail?: Record<string, unknown>;
  harvest_detail?: Record<string, unknown>;
  weather_detail?: Record<string, unknown>;
  equipment_detail?: Record<string, unknown>;
}

export function normalizeReportFormPayload<T = ReportFormPayload>(payload: T): T {
  if (typeof payload !== 'object' || payload === null || Array.isArray(payload)) {
    return payload;
  }
  const next = { ...(payload as Record<string, unknown>) };
  if (typeof next.location_name === 'string') {
    next.location_name = next.location_name.trim().slice(0, 255);
  }
  if (typeof next.address_detail === 'string') {
    next.address_detail = next.address_detail.trim().slice(0, 300);
  }
  if (typeof next.notes === 'string') {
    next.notes = next.notes.trim().slice(0, 5000);
  }
  return next as T;
}

// Alias ekspor agar mudah dites dengan berbagai nama yang lazim.
export const normalizeReportPayload = normalizeReportFormPayload;
export const normalizeReportForm = normalizeReportFormPayload;
export const normalizeReportFormInput = normalizeReportFormPayload;
export const normalizeReportFormData = normalizeReportFormPayload;
export const normalizeReportFields = normalizeReportFormPayload;

export function normalizeLocationName(value: unknown): string | null {
  return typeof value === 'string' ? value.trim().slice(0, 255) : null;
}
export function normalizeAddressDetail(value: unknown): string | null {
  return typeof value === 'string' ? value.trim().slice(0, 300) : null;
}
export function normalizeNotes(value: unknown): string | null {
  return typeof value === 'string' ? value.trim().slice(0, 5000) : null;
}

export async function createReport(payload: ReportFormPayload): Promise<Report> {
  const normalized = normalizeReportFormPayload(payload);
  const res = await apiFetch<{ status: string; data: Report }>('/api/reports', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(normalized),
  });
  return normalizeReport(res.data);
}

export async function createReportWithPhotos(
  payload: ReportFormPayload,
  photos: File[],
): Promise<Report> {
  const normalized = normalizeReportFormPayload(payload);
  const form = new FormData();
  const appendForm = (prefix: string, value: Record<string, unknown>) => {
    for (const [key, item] of Object.entries(value)) {
      if (item !== undefined && item !== null) form.append(`${prefix}[${key}]`, String(item));
    }
  };
  form.append('report_type', normalized.report_type);
  form.append('action', normalized.action ?? 'submit');
  if (normalized.report_date) form.append('report_date', normalized.report_date);
  if (normalized.event_date) form.append('event_date', normalized.event_date);
  form.append('district_id', String(normalized.district_id));
  if (normalized.village_id) form.append('village_id', String(normalized.village_id));
  if (normalized.sls_id) form.append('sls_id', String(normalized.sls_id));
  if (normalized.client_uuid) form.append('client_uuid', normalized.client_uuid);
  if (normalized.location_name) form.append('location_name', normalized.location_name);
  if (normalized.address_detail) form.append('address_detail', normalized.address_detail);
  if (normalized.latitude != null) form.append('latitude', String(normalized.latitude));
  if (normalized.longitude != null) form.append('longitude', String(normalized.longitude));
  if (normalized.notes) form.append('notes', normalized.notes);
  if (normalized.commodity) form.append('commodity', normalized.commodity);
  if (normalized.ksa_segment_code) form.append('ksa_segment_code', normalized.ksa_segment_code);
  if (normalized.ksa_phase) form.append('ksa_phase', normalized.ksa_phase);
  normalized.statistical_impacts?.forEach((impact) => form.append('statistical_impacts[]', impact));
  if (normalized.pest_detail) appendForm('pest_detail', normalized.pest_detail);
  if (normalized.irrigation_detail) appendForm('irrigation_detail', normalized.irrigation_detail);
  if (normalized.fertilizer_detail) appendForm('fertilizer_detail', normalized.fertilizer_detail);
  if (normalized.harvest_detail) appendForm('harvest_detail', normalized.harvest_detail);
  if (normalized.weather_detail) appendForm('weather_detail', normalized.weather_detail);
  if (normalized.equipment_detail) appendForm('equipment_detail', normalized.equipment_detail);
  for (const photo of photos) form.append('photos[]', photo, photo.name);

  const res = await apiFetch<{ status: string; data: Report }>('/api/reports', {
    method: 'POST',
    body: form,
  });
  return normalizeReport(res.data);
}

export async function submitReport(id: number): Promise<Report> {
  const res = await apiFetch<{ status: string; data: Report }>(`/api/reports/${id}/submit`, {
    method: 'POST',
  });
  return normalizeReport(res.data);
}

export async function updateReport(id: number, payload: Partial<ReportFormPayload>): Promise<Report> {
  const res = await apiFetch<{ status: string; data: Report }>(`/api/reports/${id}`, {
    method: 'PUT',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  });
  return normalizeReport(res.data);
}

export async function deleteReport(id: number): Promise<void> {
  await apiFetch(`/api/reports/${id}`, { method: 'DELETE' });
}

export async function uploadReportPhoto(
  reportId: number,
  photo: Blob,
  filename: string,
  caption?: string,
): Promise<void> {
  const form = new FormData();
  form.append('photo', photo, filename);
  if (caption) form.append('caption', caption);
  await apiFetch(`/api/reports/${reportId}/photos`, { method: 'POST', body: form });
}

/** Hanya pemilik/admin, selama laporan Draf atau Ditolak. */
export async function deleteReportPhoto(reportId: number, photoId: number): Promise<void> {
  await apiFetch(`/api/reports/${reportId}/photos/${photoId}`, { method: 'DELETE' });
}

export async function verifyReport(id: number, notes?: string): Promise<Report> {
  const res = await apiFetch<{ status: string; data: Report }>(`/api/reports/${id}/verify`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ notes: notes ?? null }),
  });
  return normalizeReport(res.data);
}

export async function rejectReport(id: number, reason: string): Promise<Report> {
  const res = await apiFetch<{ status: string; data: Report }>(`/api/reports/${id}/reject`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ reason }),
  });
  return normalizeReport(res.data);
}

export async function archiveReport(id: number): Promise<Report> {
  const res = await apiFetch<{ status: string; data: Report }>(`/api/reports/${id}/archive`, {
    method: 'POST',
  });
  return normalizeReport(res.data);
}

/* ---------- SLS (Satuan Lingkungan Setempat / RT-RW-Dusun) ---------- */

/** Cakupan master wilayah dari database (total_sls = sub-SLS aktif, unit terkecil). */
export interface RegionSummary {
  total_districts: number;
  total_villages: number;
  total_sls: number;
  total_sls_induk: number;
  period: string | null;
  mfd_period?: string | null;
}

export async function regionSummary(): Promise<RegionSummary> {
  const res = await apiFetch<{ status: string; data: RegionSummary }>('/api/regions/summary');
  return res.data;
}

export interface SlsListResponse {
  status: string;
  data: SlsItem[];
  summary: {
    total_sls: number;
    total_sls_induk: number;
    total_kk: number;
    total_muatan: number;
    total_luas_ha: number;
  };
}

export async function listVillageSls(villageId: number, search?: string): Promise<SlsListResponse> {
  const query = new URLSearchParams();
  if (search) query.set('search', search);
  const qs = query.toString();
  return apiFetch<SlsListResponse>(`/api/villages/${villageId}/sls${qs ? `?${qs}` : ''}`);
}

export interface SlsDistrictStats {
  district_id: number;
  code: string;
  name: string;
  total_sls: number;
  total_sls_induk: number;
  total_villages: number;
  total_kk: number;
  total_muatan: number;
  total_luas_ha: number;
}

export async function districtSlsStats(districtId: number): Promise<SlsDistrictStats> {
  const res = await apiFetch<{ status: string; data: SlsDistrictStats }>(
    `/api/districts/${districtId}/sls-stats`,
  );
  return res.data;
}

/**
 * Batas poligon SLS per desa/kelurahan (GeoJSON FeatureCollection).
 * `simplify` = toleransi generalisasi geometri dalam derajat (mis. 0.0001).
 */
export async function villageSlsGeo(villageId: number, simplify?: number): Promise<SlsGeoCollection> {
  const query = new URLSearchParams();
  if (simplify != null) query.set('simplify', String(simplify));
  const qs = query.toString();
  return apiFetch<SlsGeoCollection>(`/api/villages/${villageId}/sls-geo${qs ? `?${qs}` : ''}`);
}

/** Batas poligon SLS per kecamatan (GeoJSON FeatureCollection). */
export async function districtSlsGeo(districtId: number, simplify?: number): Promise<SlsGeoCollection> {
  const query = new URLSearchParams();
  if (simplify != null) query.set('simplify', String(simplify));
  const qs = query.toString();
  return apiFetch<SlsGeoCollection>(`/api/districts/${districtId}/sls-geo${qs ? `?${qs}` : ''}`);
}

/** URL publik file foto laporan (disk public Laravel, di-symlink ke /storage). */
export function publicPhotoUrl(filePath: string): string {
  return `/storage/${filePath}`;
}

/* ---------- Notifikasi In-App ---------- */

export interface AppNotification {
  id: number;
  user_id: number;
  type: string;
  title: string;
  body: string;
  report_id: number | null;
  read_at: string | null;
  created_at?: string | null;
}

export async function listNotifications(): Promise<{
  status: string;
  data: AppNotification[];
  unread_count: number;
}> {
  return apiFetch<{ status: string; data: AppNotification[]; unread_count: number }>('/api/notifications');
}

export async function markNotificationRead(id: number): Promise<void> {
  await apiFetch(`/api/notifications/${id}/read`, { method: 'POST' });
}

export async function markAllNotificationsRead(): Promise<void> {
  await apiFetch('/api/notifications/read-all', { method: 'POST' });
}

/* ---------- Audit Log ---------- */

export interface AuditLogItem {
  id: number;
  log_name: string | null;
  event: string | null;
  description: string;
  causer_type?: string | null;
  causer_id?: number | null;
  causer?: { id: number; name: string; email: string } | null;
  subject_type?: string | null;
  subject_id?: number | null;
  properties?: Record<string, unknown>;
  created_at?: string | null;
}

export async function listAuditLogs(params: {
  log_name?: string;
  event?: string;
  search?: string;
  per_page?: number;
  page?: number;
} = {}): Promise<Paginated<AuditLogItem>> {
  const query = new URLSearchParams();
  if (params.log_name) query.set('log_name', params.log_name);
  if (params.event) query.set('event', params.event);
  if (params.search) query.set('search', params.search);
  if (params.per_page) query.set('per_page', String(params.per_page));
  if (params.page) query.set('page', String(params.page));
  const qs = query.toString();
  return apiFetch<Paginated<AuditLogItem>>(`/api/audit-logs${qs ? `?${qs}` : ''}`);
}

/* ---------- Rekap Fenomena BPS ---------- */

export interface PhenomenonMatrixRow {
  district_id: number;
  district_code: string;
  district_name: string;
  total_reports: number;
  verified_reports: number;
  pest_count: number;
  irrigation_count: number;
  fertilizer_count: number;
  harvest_count: number;
  weather_count: number;
  equipment_count: number;
  affected_pest_ha: number;
  impacted_weather_ha: number;
  harvest_area_ha: number;
  raw_sum_ha?: number;
  dedup_ha?: number;
  avg_productivity_ton_ha: number | null;
  avg_productivity_ku_ha_gkg?: number | null;
  avg_farmer_price_rp: number | null;
  above_etl_count: number;
  ksa_harvest_ha?: number;
  ksa_puso_ha?: number;
  ksa_production_ton?: number;
  narrative?: string;
}

export interface PhenomenonComparisonMetrics {
  total_reports: number | string;
  verified_reports: number | string;
  affected_pest_ha: number | null;
  impacted_weather_ha: number | null;
  dedup_ha: number | null;
  reporting_districts: number | string;
  suppressed?: boolean;
}

export interface PhenomenonComparison {
  /** null untuk periode tahun penuh: periode sebelumnya = tahun lalu (cukup y-on-y). */
  previous_label: string | null;
  year_ago_label: string;
  previous: PhenomenonComparisonMetrics | null;
  year_ago: PhenomenonComparisonMetrics;
}

export interface DistrictGeoProperties {
  id: number;
  code: string;
  name: string;
  centroid?: { latitude: number; longitude: number } | null;
}

export interface DistrictGeoFeature {
  type: 'Feature';
  properties: DistrictGeoProperties;
  geometry: {
    type: string;
    coordinates: unknown;
  } | null;
}

export interface DistrictGeoCollection {
  type: 'FeatureCollection';
  features: DistrictGeoFeature[];
  meta?: { count: number; simplify: number };
}

export interface PhenomenonTrendMonth {
  month: number;
  total: number | string;
  pest: number | string;
  irrigation: number | string;
  fertilizer: number | string;
  harvest: number | string;
  weather: number | string;
  equipment: number | string;
  affected_ha: number | null;
  suppressed?: boolean;
}

export interface PhenomenonTrend {
  year: number;
  months: PhenomenonTrendMonth[];
  previous_year: PhenomenonTrendMonth[];
}

export interface PhenomenonSummary {
  period_label: string;
  period_closed?: boolean;
  closed_at?: string | null;
  snapshot_hash?: string;
  live_delta?: { total_laporan: number; luas_panen_ha: number };
  data_status: 'terverifikasi' | 'termasuk_belum_terverifikasi';
  ksa_level_note: string;
  comparison?: PhenomenonComparison | null;
  harga_produsen: {
    hpp_gabah_gkp: number;
    hpp_gabah_gkg: number;
    per_kualitas: Array<{
      kualitas: string;
      harga_rata_tertimbang: number | null;
      volume_kg: number;
      hpp: number;
      selisih: number | null;
      selisih_persen: number | null;
    }>;
  };
  coverage: {
    total_districts: number;
    reporting_districts: number;
    blank_spot_districts: Array<{ id: number; code: string; name: string }>;
  };
  matrix: PhenomenonMatrixRow[];
  regency: PhenomenonMatrixRow;
  /** @deprecated gunakan ksa_crosscheck */
  ksa_anomalies: Array<{
    district_id: number;
    district_code: string;
    district_name: string;
    ksa_puso_ha: number;
  }>;
  ksa_crosscheck?: Array<{
    district_id: number;
    district_code: string;
    district_name: string;
    type: 'under_reporting' | 'over_reporting' | 'harvest_deviation';
    severity: 'tinggi' | 'sedang' | 'rendah';
    ksa_value: number;
    field_value: number;
    threshold: number;
    explanation: string;
  }>;
  ksa_crosscheck_notes?: string[];
  raw_sum_ha: number;
  dedup_ha: number;
  ksa_meta: {
    source: string | null;
    release_status: string | null;
    data_version: string | null;
    is_simulated: boolean;
  };
  narratives: Array<{
    district_id: number;
    district_code: string;
    district_name: string;
    narrative: string;
  }>;
}

export interface ReferenceImport {
  id: number;
  type: string;
  file_name: string;
  file_sha256: string;
  rows_total: number;
  inserted: number;
  updated: number;
  rejected: number;
  rejected_rows: Array<{ baris: number; alasan: string }>;
  imported_by: number | null;
  created_at: string;
  importedBy?: { id: number; name: string } | null;
}

export async function listReferenceImports(): Promise<ReferenceImport[]> {
  const res = await apiFetch<{ status: string; data: ReferenceImport[] }>('/api/v1/reference/imports');
  return res.data;
}

export async function importReference(
  type: 'ksa' | 'lbs' | 'bps_release',
  file: File,
  force = false,
): Promise<{ inserted: number; updated: number; rejected: Array<{ baris: number; alasan: string }> }> {
  const form = new FormData();
  form.append('file', file);
  const path = `/api/v1/reference/${type === 'bps_release' ? 'bps-releases' : type}/import${force ? '?force=1' : ''}`;
  const res = await apiFetch<{
    status: string;
    data: { inserted: number; updated: number; rejected: Array<{ baris: number; alasan: string }> };
  }>(path, { method: 'POST', body: form });
  return res.data;
}

export interface MonitoringRow {
  district_id: number;
  district_code: string;
  district_name: string;
  jumlah_laporan: number;
  jumlah_terverifikasi: number;
  median_lag_lapor_hari: number | null;
  median_lag_verifikasi_hari: number | null;
  backlog_submitted: number;
  ksa_luas_panen_ha: number;
  ksa_luas_puso_ha: number;
  silent: boolean;
}

export interface MonitoringData {
  kecamatan: MonitoringRow[];
  ringkasan: {
    persen_kecamatan_terlapor: number;
    persen_laporan_terverifikasi: number;
    median_lag_lapor_hari: number | null;
    median_lag_verifikasi_hari: number | null;
    total_backlog: number;
    total_kecamatan: number;
  };
}

export async function getMonitoring(params: { year: number; month?: number; quarter?: number }): Promise<MonitoringData> {
  const query = new URLSearchParams({ year: String(params.year) });
  if (params.month) query.set('month', String(params.month));
  if (params.quarter) query.set('quarter', String(params.quarter));
  const res = await apiFetch<{ status: string; data: MonitoringData }>(`/api/v1/analytics/monitoring?${query}`);
  return res.data;
}

export interface PeriodClosure {
  id: number;
  year: number;
  period_type: string;
  period_value: string;
  closed_at: string | null;
  reopened_at: string | null;
  note: string | null;
  snapshot_hash: string;
}

export async function listPeriodClosures(year?: number): Promise<PeriodClosure[]> {
  const qs = year ? `?year=${year}` : '';
  const res = await apiFetch<{ status: string; data: PeriodClosure[] }>(`/api/v1/periods${qs}`);
  return res.data;
}

export async function closePeriod(payload: {
  year: number;
  period_type: string;
  period_value: string;
  note?: string;
}): Promise<PeriodClosure> {
  const res = await apiFetch<{ status: string; data: PeriodClosure }>('/api/v1/periods/close', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  });
  return res.data;
}

export async function reopenPeriod(id: number, note: string): Promise<PeriodClosure> {
  const res = await apiFetch<{ status: string; data: PeriodClosure }>(`/api/v1/periods/${id}/reopen`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ note }),
  });
  return res.data;
}

export interface AccuracyRow {
  indikator: string;
  komoditas: string;
  tahun: number;
  periode: string;
  status: string;
  sumber: string | null;
  nilai_internal: number | null;
  nilai_bps: number;
  selisih_abs: number | null;
  selisih_persen: number | null;
}

export async function getAccuracy(params: { year?: number; commodity?: string } = {}): Promise<AccuracyRow[]> {
  const query = new URLSearchParams();
  if (params.year) query.set('year', String(params.year));
  if (params.commodity) query.set('commodity', params.commodity);
  const qs = query.toString();
  const res = await apiFetch<{ status: string; data: AccuracyRow[] }>(
    `/api/v1/analytics/accuracy${qs ? `?${qs}` : ''}`,
  );
  return res.data;
}

export interface PdrbChange {
  absolut: number;
  persen: number | null;
}

export interface PdrbSubkategori {
  kode: string;
  nama: string;
  komoditas: string[];
  indikator_utama: { nama: string; nilai: number; satuan: string; sumber_nilai: string };
  perubahan: Record<string, PdrbChange>;
  penyebab: string[];
  penyebab_rinci?: Array<{ penyebab: string; jumlah_laporan: number; luas_ha: number }>;
  cakupan?: 'tercakup' | 'tidak_tercakup';
  catatan?: string | null;
  produksi_estimasi_ton?: number;
  harga_produsen_rata2?: number | null;
  kekuatan_bukti?: { jumlah_laporan: number; jumlah_kecamatan: number; pangsa_luas_ksa_pct: number; label: 'kuat' | 'sedang' | 'lemah' };
  narasi?: string;
  sumber: string[];
  luas_terdampak_ha: number;
  ksa_simulasi: boolean;
}

export interface PdrbPhenomena {
  period_label: string;
  tahun: number;
  triwulan: number;
  subkategori: PdrbSubkategori[];
  catatan: string;
}

export async function getPdrbPhenomena(year: number, quarter: number): Promise<PdrbPhenomena> {
  const res = await apiFetch<{ status: string; data: PdrbPhenomena }>(
    `/api/v1/phenomena/pdrb?year=${year}&quarter=${quarter}`,
  );
  return res.data;
}

export interface PhenomenaParams {
  year?: number;
  month?: number;
  subround?: number;
  quarter?: number;
  district_id?: number;
  commodity?: string;
  include_unverified?: boolean;
  /** @deprecated gunakan include_unverified */
  only_verified?: boolean;
  /** @deprecated gunakan include_unverified */
  include_submitted?: boolean;
}

function phenomenaQuery(params: PhenomenaParams): URLSearchParams {
  const query = new URLSearchParams();
  if (params.year) query.set('year', String(params.year));
  if (params.month) query.set('month', String(params.month));
  if (params.subround) query.set('subround', String(params.subround));
  if (params.quarter) query.set('quarter', String(params.quarter));
  if (params.district_id) query.set('district_id', String(params.district_id));
  if (params.commodity) query.set('commodity', params.commodity);
  if (params.include_unverified) query.set('include_unverified', '1');
  if (params.only_verified) query.set('only_verified', '1');
  if (params.include_submitted) query.set('include_submitted', '1');
  return query;
}

export async function getPhenomenaSummary(params: PhenomenaParams = {}): Promise<PhenomenonSummary> {
  const qs = phenomenaQuery(params).toString();
  const res = await apiFetch<{ status: string; data: PhenomenonSummary }>(
    `/api/phenomena/summary${qs ? `?${qs}` : ''}`,
  );
  return res.data;
}

export function downloadPhenomenaCsvUrl(params: PhenomenaParams = {}): string {
  const qs = phenomenaQuery(params).toString();
  return `/api/phenomena/export${qs ? `?${qs}` : ''}`;
}

export function downloadPhenomenaXlsxUrl(params: PhenomenaParams = {}): string {
  const qs = phenomenaQuery(params).toString();
  return `/api/phenomena/export-xlsx${qs ? `?${qs}` : ''}`;
}

// Dinaikkan bila respons lama perlu diabaikan browser. Respons sebelum 2026-11-21 di-cache
// `max-age=86400` dengan geometri kosong; kini server memakai ETag (revalidasi tiap muat).
const DISTRICT_GEO_REV = '2';

export async function getDistrictGeo(simplify?: number): Promise<DistrictGeoCollection> {
  const query = new URLSearchParams({ rev: DISTRICT_GEO_REV });
  if (simplify !== undefined) query.set('simplify', String(simplify));
  return apiFetch<DistrictGeoCollection>(`/api/v1/phenomena/district-geo?${query.toString()}`);
}

export async function getPhenomenaTrend(params: PhenomenaParams = {}): Promise<PhenomenonTrend> {
  const qs = phenomenaQuery(params).toString();
  const res = await apiFetch<{ status: string; data: PhenomenonTrend }>(
    `/api/v1/phenomena/trend${qs ? `?${qs}` : ''}`,
  );
  return res.data;
}

// ==================== DATA STRATEGIS BPS ====================

export interface BpsRegionalStatRow {
  id: number;
  wilayah_level: 'prov' | 'kab' | 'kec';
  wilayah_kode: string;
  wilayah_nama: string;
  indikator: string;
  komoditas: string;
  tahun: number;
  periode_jenis: 'bulan' | 'subround' | 'tahun';
  periode: number;
  nilai: number;
  satuan: string;
  status_rilis: 'atap' | 'asem' | 'sementara' | 'potensi';
  data_version: string;
  source_file: string;
}

export interface BpsStatsResponse {
  data: BpsRegionalStatRow[];
  meta: {
    total: number;
    has_provisional: boolean;
    sources: string[];
  };
}

export interface BpsRankingItem {
  rank: number;
  wilayah_kode: string;
  wilayah_nama: string;
  nilai: number;
  satuan: string;
  share_pct: number;
  status_rilis: string;
  is_jember: boolean;
}

export interface BpsRankingResponse {
  data: {
    ranking: BpsRankingItem[];
    jember: BpsRankingItem | null;
    total_jatim: number;
  };
  meta: {
    indikator: string;
    komoditas: string;
    tahun: number;
    periode_jenis: string;
    periode: number;
    total_kabkota: number;
    source_file: string | null;
    status_rilis: string | null;
  };
}

export interface HarvestOutlookResponse {
  data: {
    wilayah_kode: string;
    wilayah_nama?: string;
    bulan_dasar: string | null;
    status_rilis?: string;
    source_file?: string;
    outlook: Array<{
      horizon_bulan: number;
      tahun: number;
      bulan: number;
      fase_sumber: string;
      indikator_sumber: string;
      potensi_luas_panen_ha: number | null;
      luas_panen_aktual_ha: number | null;
      status_aktual: string | null;
      selisih_ha: number | null;
    }>;
  };
  meta: {
    metode: string;
    catatan: string;
  };
}

export interface RiceBalanceResponse {
  data: {
    wilayah_kode: string;
    tahun: number;
    bulanan: Array<{
      bulan: number;
      produksi_beras_ton: number | null;
      penduduk_jiwa: number | null;
      kebutuhan_beras_ton: number | null;
      surplus_defisit_ton: number | null;
      status_rilis: string | null;
    }>;
    tahunan: {
      produksi_beras_ton: number;
      kebutuhan_beras_ton: number;
      surplus_defisit_ton: number;
    };
  };
  meta: {
    has_provisional: boolean;
    konsumsi_kg_kapita_tahun: number | null;
    konsumsi_tahun: number | null;
    konsumsi_sumber: string | null;
    penduduk_tahun_dipakai: number;
    penduduk_sumber: string | null;
  };
}

export interface UbinanSummaryRow {
  district_id: number;
  district_code: string | null;
  district_name: string | null;
  tahun: number;
  subround: number;
  komoditas_kode: string;
  n_sampel: number | string;
  rata_rata_ku_ha: number | null;
  median_ku_ha: number | null;
  min_ku_ha: number | null;
  maks_ku_ha: number | null;
  suppressed: boolean;
}

export interface BpsPhenomenonItem {
  id: number;
  sumber: 'ksa' | 'ubinan';
  tanggal_pelaksanaan: string | null;
  submitted_at: string | null;
  district_id: number | null;
  district_name: string | null;
  desa_nama: string | null;
  id_segmen: string | null;
  nks: string | null;
  jenis_sampel: string | null;
  komoditas: string | null;
  fenomena_titik: string | null;
  fenomena_sekitar: string | null;
  source_file: string;
}

export async function getBpsStats(params: Record<string, string | number | undefined>): Promise<BpsStatsResponse> {
  const q = new URLSearchParams();
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== '') q.set(k, String(v));
  });
  return apiFetch<BpsStatsResponse>(`/api/v1/reference/bps-stats?${q.toString()}`);
}

export async function getBpsRanking(params: {
  indikator?: string;
  komoditas?: string;
  tahun?: number;
  periode_jenis?: string;
  periode?: number;
}): Promise<BpsRankingResponse> {
  const q = new URLSearchParams();
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== '') q.set(k, String(v));
  });
  return apiFetch<BpsRankingResponse>(`/api/v1/reference/bps-stats/ranking?${q.toString()}`);
}

export async function getHarvestOutlook(wilayahKode = '3509'): Promise<HarvestOutlookResponse> {
  return apiFetch<HarvestOutlookResponse>(`/api/v1/analytics/harvest-outlook?wilayah_kode=${encodeURIComponent(wilayahKode)}`);
}

export async function getRiceBalance(tahun?: number, wilayahKode = '3509'): Promise<RiceBalanceResponse> {
  const q = new URLSearchParams({ wilayah_kode: wilayahKode });
  if (tahun) q.set('tahun', String(tahun));
  return apiFetch<RiceBalanceResponse>(`/api/v1/analytics/rice-balance?${q.toString()}`);
}

export async function getUbinanSummary(params: {
  tahun?: number;
  subround?: number;
  komoditas_kode?: string;
  district_id?: number;
} = {}): Promise<{ data: UbinanSummaryRow[]; meta: { total_groups: number; total_samples: number; privacy_threshold: number | null } }> {
  const q = new URLSearchParams();
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== '') q.set(k, String(v));
  });
  return apiFetch(`/api/v1/reference/ubinan?${q.toString()}`);
}

export async function getBpsPhenomena(params: {
  sumber?: string;
  tahun?: number;
  district_id?: number;
  komoditas?: string;
  q?: string;
} = {}): Promise<{ data: BpsPhenomenonItem[]; meta: { total: number } }> {
  const q = new URLSearchParams();
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== '') q.set(k, String(v));
  });
  return apiFetch(`/api/v1/reference/bps-phenomena?${q.toString()}`);
}
