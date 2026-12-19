/** Komoditas sasaran katalog OPT pangan — harus sama dengan OptController::TARGET_CROPS di API. */
export const OPT_TARGET_CROPS = [
  { value: 'padi', label: 'Padi' },
  { value: 'jagung', label: 'Jagung' },
  { value: 'kedelai', label: 'Kedelai' },
  { value: 'ubi_kayu', label: 'Ubi Kayu' },
  { value: 'ubi_jalar', label: 'Ubi Jalar' },
] as const;

export const OPT_CROP_LABEL: Record<string, string> = Object.fromEntries(
  OPT_TARGET_CROPS.map(({ value, label }) => [value, label]),
);

export const OPT_CATEGORIES = [
  { value: 'hama', label: 'Hama' },
  { value: 'penyakit', label: 'Penyakit' },
  { value: 'gulma', label: 'Gulma' },
] as const;

export const OPT_DANGER_LEVELS = ['Rendah', 'Sedang', 'Tinggi'] as const;
