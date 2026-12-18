import { useMemo } from 'react';
import { useTheme } from './theme';
import type { PhenomenonMatrixRow } from './api';

/**
 * Memeriksa apakah suatu nilai merupakan nilai tersupresi (UU Kerahasiaan Statistik BPS).
 */
export function isSuppressed(val: unknown): boolean {
  if (val === null || val === undefined) return false;
  if (typeof val === 'string') {
    const s = val.trim();
    return s.startsWith('<') || s.toLowerCase() === 'tersupresi';
  }
  return false;
}

/**
 * Konversi aman nilai numerik atau tersupresi ke angka (untuk rendering grafik bila valid).
 * Bila tersupresi, mengembalikan null agar tidak memecah grafik atau memalsukan angka.
 */
export function safeNum(val: unknown): number | null {
  if (isSuppressed(val)) return null;
  if (typeof val === 'number') return isNaN(val) ? 0 : val;
  if (typeof val === 'string') {
    const parsed = parseFloat(val);
    return isNaN(parsed) ? null : parsed;
  }
  return null;
}

/**
 * Format nilai untuk tampilan teks / badge, mempertahankan label tersupresi (mis. "<3").
 */
export function formatMetric(val: unknown, decimals = 0, suffix = ''): string {
  if (isSuppressed(val)) return String(val);
  const n = safeNum(val);
  if (n === null) return '—';
  const formatted = decimals > 0 ? n.toFixed(decimals) : Math.round(n).toLocaleString('id-ID');
  return suffix ? `${formatted} ${suffix}` : formatted;
}

/**
 * Perhitungan perubahan (delta) dan persentase perubahan vs periode pembanding.
 * Mengembalikan null bila pembagi 0 (atau pembagi tidak ada), atau bila data tersupresi.
 */
export interface PercentChangeResult {
  diff: number;
  pct: number | null;
  direction: 'up' | 'down' | 'same';
}

export function calculatePercentChange(
  current: number | string | null | undefined,
  previous: number | string | null | undefined,
): PercentChangeResult | null {
  if (isSuppressed(current) || isSuppressed(previous)) return null;
  const curr = safeNum(current);
  const prev = safeNum(previous);
  if (curr === null || prev === null) return null;

  const diff = Math.round((curr - prev) * 100) / 100;
  if (prev === 0) {
    if (curr === 0) {
      return { diff: 0, pct: 0, direction: 'same' };
    }
    // Pembagi 0: arah ada, persentase tidak terdefinisi (null)
    return {
      diff,
      pct: null,
      direction: curr > 0 ? 'up' : 'down',
    };
  }

  const pct = Math.round(((curr - prev) / Math.abs(prev)) * 1000) / 10;
  const direction: 'up' | 'down' | 'same' = diff > 0 ? 'up' : diff < 0 ? 'down' : 'same';
  return { diff, pct, direction };
}

/**
 * Komposisi 6 domain laporan tingkat kabupaten.
 */
export interface DomainSlice {
  code: string;
  name: string;
  count: number;
  isSuppressed: boolean;
  color: string;
}

export const DOMAIN_METADATA = [
  { code: 'pest', name: 'OPT', field: 'pest_count', defaultColor: '#e06d10' },
  { code: 'irrigation', name: 'Irigasi', field: 'irrigation_count', defaultColor: '#0284c7' },
  { code: 'fertilizer', name: 'Pupuk', field: 'fertilizer_count', defaultColor: '#7c3aed' },
  { code: 'harvest', name: 'Panen', field: 'harvest_count', defaultColor: '#16a34a' },
  { code: 'weather', name: 'Cuaca', field: 'weather_count', defaultColor: '#475569' },
  { code: 'equipment', name: 'Alsintan', field: 'equipment_count', defaultColor: '#ca8a04' },
] as const;

export function buildDomainComposition(
  regency: PhenomenonMatrixRow | undefined,
  domainColors?: Record<string, string>,
): DomainSlice[] {
  if (!regency) return [];

  return DOMAIN_METADATA.map((meta) => {
    const rawVal = regency[meta.field as keyof PhenomenonMatrixRow];
    const suppressed = isSuppressed(rawVal);
    const count = suppressed ? 0 : (safeNum(rawVal) ?? 0);
    return {
      code: meta.code,
      name: meta.name,
      count,
      isSuppressed: suppressed,
      color: domainColors?.[meta.code] ?? meta.defaultColor,
    };
  });
}

/**
 * Data perbandingan KSA vs Lapangan (Puso KSA vs Luas Terdampak Lapangan Terverifikasi).
 * Hanya mengambil kecamatan dengan salah satu nilai > 0, diurutkan selisih terbesar.
 */
export interface KsaGapItem {
  district_id: number;
  district_code: string;
  district_name: string;
  ksa_puso_ha: number;
  field_ha: number;
  gap: number;
  isSuppressed: boolean;
}

export function buildKsaGapData(matrix: PhenomenonMatrixRow[]): KsaGapItem[] {
  if (!Array.isArray(matrix)) return [];

  const items: KsaGapItem[] = [];

  for (const row of matrix) {
    if (row.district_id === 0) continue; // Lewati baris kabupaten

    const suppressed = isSuppressed(row.total_reports) || isSuppressed(row.affected_pest_ha);
    const puso = safeNum(row.ksa_puso_ha) ?? 0;
    const pestHa = safeNum(row.affected_pest_ha) ?? 0;
    const weatherHa = safeNum(row.impacted_weather_ha) ?? 0;
    const fieldHa = Math.round((pestHa + weatherHa) * 100) / 100;

    if (puso > 0 || fieldHa > 0 || suppressed) {
      items.push({
        district_id: row.district_id,
        district_code: row.district_code,
        district_name: row.district_name,
        ksa_puso_ha: puso,
        field_ha: fieldHa,
        gap: Math.round(Math.abs(puso - fieldHa) * 100) / 100,
        isSuppressed: suppressed,
      });
    }
  }

  // Urutkan selisih terbesar
  return items.sort((a, b) => b.gap - a.gap);
}

/**
 * Warna khusus untuk status wilayah pada peta choropleth (terang & gelap).
 * Blank-spot dan Tersupresi dibedakan tegas dari kelas data dan satu sama lain.
 */
export const CHOROPLETH_SPECIAL = {
  light: {
    blankSpot: '#e2e8f0',
    blankSpotBorder: '#94a3b8',
    suppressed: '#94a3b8',
  },
  dark: {
    blankSpot: '#334155',
    blankSpotBorder: '#64748b',
    suppressed: '#64748b',
  },
} as const;

export interface ChoroplethBin {
  key: 'very_low' | 'low' | 'medium' | 'high';
  label: string;
  min: number;
  max: number;
  color: string;
}

const CHOROPLETH_BIN_DEFS = [
  { key: 'very_low', label: 'Sangat rendah', threshold: 0.25, light: '#bbf7d0', dark: '#064e3b' },
  { key: 'low', label: 'Rendah', threshold: 0.5, light: '#86efac', dark: '#047857' },
  { key: 'medium', label: 'Sedang', threshold: 0.75, light: '#4ade80', dark: '#059669' },
  { key: 'high', label: 'Tinggi', threshold: 1, light: '#16a34a', dark: '#10b981' },
] as const;

/**
 * Menghasilkan kelas-kelas (bins) warna choropleth yang kontigu (tanpa celah/tumpang tindih)
 * mulai dari 1 hingga maxCount berdasarkan ambang 25% / 50% / 75% / 100%.
 * Satu sumber kebenaran untuk peta poligon dan kotak legenda.
 */
export function getChoroplethBins(maxCount: number, isDark = false): ChoroplethBin[] {
  const effectiveMax = Math.max(1, Math.round(maxCount));
  const bins: ChoroplethBin[] = [];
  let nextMin = 1;

  for (let i = 0; i < CHOROPLETH_BIN_DEFS.length; i++) {
    const def = CHOROPLETH_BIN_DEFS[i];
    const isLast = i === CHOROPLETH_BIN_DEFS.length - 1;
    const rawUpper = isLast
      ? effectiveMax
      : Math.min(Math.round(effectiveMax * def.threshold), effectiveMax - 1);

    if (rawUpper < nextMin) {
      continue;
    }

    bins.push({
      key: def.key,
      label: def.label,
      min: nextMin,
      max: rawUpper,
      color: isDark ? def.dark : def.light,
    });
    nextMin = rawUpper + 1;
  }

  return bins;
}

/**
 * Skala warna choropleth Leaflet berdasarkan jumlah laporan.
 * Memakai getChoroplethBins & CHOROPLETH_SPECIAL sebagai satu sumber kebenaran.
 */
export function getChoroplethColor(
  count: number | string,
  maxCount: number,
  isSuppressedDistrict = false,
  isDark = false,
): string {
  const special = isDark ? CHOROPLETH_SPECIAL.dark : CHOROPLETH_SPECIAL.light;

  if (isSuppressedDistrict || isSuppressed(count)) {
    return special.suppressed;
  }
  const n = safeNum(count);
  if (n === null || n <= 0) {
    return special.blankSpot;
  }

  const bins = getChoroplethBins(maxCount, isDark);
  const rounded = Math.round(n);
  const matched = bins.find((b) => rounded >= b.min && rounded <= b.max);
  if (matched) return matched.color;
  return bins[bins.length - 1]?.color ?? special.blankSpot;
}

/**
 * Hook untuk membaca warna grafik yang sinkron dengan CSS variable dan tema gelap JAGAPADI.
 */
export function useChartColors() {
  const { preference } = useTheme();

  return useMemo(() => {
    const isDark = preference === 'dark';

    return {
      isDark,
      text: isDark ? '#f1f5f9' : '#1e293b',
      muted: isDark ? '#94a3b8' : '#64748b',
      axis: isDark ? '#94a3b8' : '#64748b',
      grid: isDark ? 'rgba(255, 255, 255, 0.1)' : 'rgba(0, 0, 0, 0.08)',
      panel: isDark ? '#0f172a' : '#ffffff',
      border: isDark ? '#334155' : '#e2e8f0',
      tooltipBg: isDark ? '#0f172a' : '#ffffff',
      tooltipBorder: isDark ? '#334155' : '#e2e8f0',
      primary: isDark ? '#34d399' : '#059669',
      secondary: isDark ? '#38bdf8' : '#0284c7',
      amber: isDark ? '#fbbf24' : '#d97706',
      red: isDark ? '#f87171' : '#dc2626',
      domains: {
        pest: isDark ? '#f97316' : '#ea580c',
        irrigation: isDark ? '#38bdf8' : '#0284c7',
        fertilizer: isDark ? '#a78bfa' : '#7c3aed',
        harvest: isDark ? '#34d399' : '#16a34a',
        weather: isDark ? '#94a3b8' : '#475569',
        equipment: isDark ? '#facc15' : '#ca8a04',
      },
    };
  }, [preference]);
}
