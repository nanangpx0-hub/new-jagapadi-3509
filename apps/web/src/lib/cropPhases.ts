export interface CropPhaseOption {
  code: string;
  label: string;
  sort_order?: number;
}

/**
 * Fallback offline untuk pilihan fase tanaman per komoditas.
 * Isinya selaras dengan CropPhaseSeeder di backend.
 */
export const CROP_PHASE_FALLBACK: Record<string, CropPhaseOption[]> = {
  padi: [
    { code: 'persemaian', label: 'Persemaian', sort_order: 1 },
    { code: 'vegetatif_awal', label: 'Vegetatif Awal (Anakan Aktif)', sort_order: 2 },
    { code: 'anakan_maksimum', label: 'Anakan Maksimum', sort_order: 3 },
    { code: 'primordia_bunting', label: 'Primordia / Bunting', sort_order: 4 },
    { code: 'berbunga', label: 'Berbunga', sort_order: 5 },
    { code: 'pemasakan', label: 'Pemasakan (Masak Susu – Kuning)', sort_order: 6 },
    { code: 'panen', label: 'Masak Penuh / Panen', sort_order: 7 },
  ],
  jagung: [
    { code: 'vegetatif_awal', label: 'Vegetatif Awal (VE–V6)', sort_order: 1 },
    { code: 'vegetatif_akhir', label: 'Vegetatif Akhir (V7–VT)', sort_order: 2 },
    { code: 'berbunga', label: 'Berbunga / Keluar Rambut (R1)', sort_order: 3 },
    { code: 'pengisian_biji', label: 'Pengisian Biji (R2–R4)', sort_order: 4 },
    { code: 'panen', label: 'Masak Fisiologis / Panen (R5–R6)', sort_order: 5 },
  ],
  kedelai: [
    { code: 'vegetatif', label: 'Vegetatif (VE–Vn)', sort_order: 1 },
    { code: 'berbunga', label: 'Berbunga (R1–R2)', sort_order: 2 },
    { code: 'pembentukan_polong', label: 'Pembentukan Polong (R3–R4)', sort_order: 3 },
    { code: 'pengisian_biji', label: 'Pengisian Biji (R5–R6)', sort_order: 4 },
    { code: 'panen', label: 'Pemasakan / Panen (R7–R8)', sort_order: 5 },
  ],
  cabai: [
    { code: 'persemaian', label: 'Persemaian', sort_order: 1 },
    { code: 'vegetatif', label: 'Vegetatif', sort_order: 2 },
    { code: 'berbunga', label: 'Berbunga', sort_order: 3 },
    { code: 'pembentukan_buah', label: 'Pembentukan Buah', sort_order: 4 },
    { code: 'panen', label: 'Panen', sort_order: 5 },
  ],
  lainnya: [
    { code: 'vegetatif', label: 'Vegetatif', sort_order: 1 },
    { code: 'generatif', label: 'Generatif', sort_order: 2 },
    { code: 'panen', label: 'Panen', sort_order: 3 },
  ],
};

/**
 * Format label fase tanaman untuk tampilan detail laporan.
 */
export function formatCropPhaseLabel(
  cropType: string | null | undefined,
  phaseCode: string | null | undefined,
): string {
  if (!phaseCode) {
    return '—';
  }

  const commodity = (cropType ?? 'padi').toLowerCase();
  const phases = CROP_PHASE_FALLBACK[commodity] ?? CROP_PHASE_FALLBACK.lainnya;
  const match = phases.find((p) => p.code === phaseCode);
  if (match) {
    return match.label;
  }

  // Kode lama vegetatif/generatif/panen dikapitalisasi
  if (phaseCode === 'vegetatif') return 'Vegetatif';
  if (phaseCode === 'generatif') return 'Generatif';
  if (phaseCode === 'panen') return 'Panen';

  return phaseCode;
}

/**
 * Format label untuk opsi nilai lama pada form edit laporan.
 */
export function formatLegacyPhaseLabel(code: string): string {
  if (code === 'vegetatif') return 'Vegetatif (data lama)';
  if (code === 'generatif') return 'Generatif (data lama)';
  if (code === 'panen') return 'Panen (data lama)';

  const capitalized = code.charAt(0).toUpperCase() + code.slice(1);
  return `${capitalized} (data lama)`;
}
