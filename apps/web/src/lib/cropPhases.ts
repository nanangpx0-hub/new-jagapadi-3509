export interface CropPhaseOption {
  code: string;
  label: string;
  sort_order?: number;
}

/** Fase KSA BPS untuk padi dan jagung (tanpa fase non-tanam). */
const KSA_PHASES: CropPhaseOption[] = [
  { code: 'persiapan_lahan', label: 'Persiapan Lahan', sort_order: 1 },
  { code: 'vegetatif_1', label: 'Vegetatif 1', sort_order: 2 },
  { code: 'vegetatif_2', label: 'Vegetatif 2', sort_order: 3 },
  { code: 'generatif', label: 'Generatif', sort_order: 4 },
  { code: 'panen', label: 'Panen', sort_order: 5 },
  { code: 'puso', label: 'Puso', sort_order: 6 },
];

/** Label kode fase lama (sebelum mengikuti KSA) agar riwayat tetap terbaca. */
const LEGACY_PHASE_LABELS: Record<string, string> = {
  persemaian: 'Persemaian',
  vegetatif_awal: 'Vegetatif Awal',
  vegetatif_akhir: 'Vegetatif Akhir',
  anakan_maksimum: 'Anakan Maksimum',
  primordia_bunting: 'Primordia / Bunting',
  berbunga: 'Berbunga',
  pemasakan: 'Pemasakan',
  pengisian_biji: 'Pengisian Biji',
};

/**
 * Fallback offline untuk pilihan fase tanaman per komoditas.
 * Isinya selaras dengan CropPhaseSeeder di backend.
 */
export const CROP_PHASE_FALLBACK: Record<string, CropPhaseOption[]> = {
  padi: KSA_PHASES,
  jagung: KSA_PHASES,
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

  if (LEGACY_PHASE_LABELS[phaseCode]) return LEGACY_PHASE_LABELS[phaseCode];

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

  if (LEGACY_PHASE_LABELS[code]) return `${LEGACY_PHASE_LABELS[code]} (data lama)`;

  const capitalized = code.charAt(0).toUpperCase() + code.slice(1);
  return `${capitalized} (data lama)`;
}
