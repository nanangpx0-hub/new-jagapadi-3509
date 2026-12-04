/** Type guard & validasi skema draf laporan offline (IndexedDB). Tanpa dependency eksternal. */

import type { JsonValue } from './database';

/** Jenis laporan yang dipakai form (cermin ReportType). */
export const OFFLINE_REPORT_TYPES = [
  'pest',
  'irrigation',
  'fertilizer',
  'harvest',
  'weather',
  'equipment',
] as const;

export type OfflineReportType = (typeof OFFLINE_REPORT_TYPES)[number];

export interface OfflineReportForm {
  report_type?: unknown;
  district_id?: unknown;
  latitude?: unknown;
  longitude?: unknown;
  notes?: unknown;
  client_uuid?: unknown;
  [key: string]: unknown;
}

/** Bentuk longgar draf offline agar bisa divalidasi dari IndexedDB maupun objek datar. */
export interface OfflineReport {
  [key: string]: unknown;
  client_uuid?: string;
  report_type?: string;
  district_id?: number;
  latitude?: number | null;
  longitude?: number | null;
  notes?: string | null;
  payload?: {
    form?: Record<string, unknown>;
    photos?: unknown;
  };
  form?: Record<string, unknown>;
}

function asRecord(value: unknown): Record<string, unknown> | null {
  return typeof value === 'object' && value !== null && !Array.isArray(value)
    ? (value as Record<string, unknown>)
    : null;
}

function readForm(value: Record<string, unknown>): Record<string, unknown> | null {
  const payload = asRecord(value.payload);
  if (payload) {
    const form = asRecord(payload.form);
    if (form) return form;
  }
  const direct = asRecord(value.form);
  if (direct) return direct;
  // Objek datar: anggap dirinya form bila memuat field laporan.
  if ('report_type' in value || 'district_id' in value) return value;
  return null;
}

function readClientUuid(value: Record<string, unknown>, form: Record<string, unknown>): unknown {
  if (typeof value.client_uuid === 'string') return value.client_uuid;
  if (typeof form.client_uuid === 'string') return form.client_uuid;
  return undefined;
}

function isFiniteNumber(value: unknown): value is number {
  return typeof value === 'number' && Number.isFinite(value);
}

export function isValidOfflineReport(value: unknown): value is OfflineReport {
  const obj = asRecord(value);
  if (!obj) return false;
  const form = readForm(obj);
  if (!form) return false;

  const reportType = form.report_type;
  if (typeof reportType !== 'string' || !(OFFLINE_REPORT_TYPES as readonly string[]).includes(reportType)) {
    return false;
  }

  const districtId = form.district_id;
  if (
    typeof districtId !== 'number' ||
    !Number.isFinite(districtId) ||
    !Number.isInteger(districtId) ||
    districtId <= 0
  ) {
    return false;
  }

  const latitude = form.latitude;
  if (latitude !== undefined && latitude !== null) {
    if (!isFiniteNumber(latitude) || latitude < -90 || latitude > 90) return false;
  }

  const longitude = form.longitude;
  if (longitude !== undefined && longitude !== null) {
    if (!isFiniteNumber(longitude) || longitude < -180 || longitude > 180) return false;
  }

  const clientUuid = readClientUuid(obj, form);
  if (typeof clientUuid !== 'string') return false;

  const notes = form.notes;
  if (notes !== undefined && notes !== null) {
    if (typeof notes !== 'string' || notes.length > 5000) return false;
  }

  return true;
}

// Alias kompatibilitas untuk nama yang mungkin dipakai pengujian/lain.
export const isValidReportDraft = isValidOfflineReport;
export const isOfflineReport = isValidOfflineReport;
export const validateOfflineReport = isValidOfflineReport;

export type JsonValueAlias = JsonValue;