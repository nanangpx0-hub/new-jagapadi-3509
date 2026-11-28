import { describe, expect, it } from 'vitest';
import {
  CROP_PHASE_FALLBACK,
  formatCropPhaseLabel,
  formatLegacyPhaseLabel,
} from '../lib/cropPhases';

describe('cropPhases helpers', () => {
  it('menyediakan fallback lengkap untuk 5 kategori komoditas', () => {
    expect(CROP_PHASE_FALLBACK.padi).toHaveLength(7);
    expect(CROP_PHASE_FALLBACK.jagung).toHaveLength(5);
    expect(CROP_PHASE_FALLBACK.kedelai).toHaveLength(5);
    expect(CROP_PHASE_FALLBACK.cabai).toHaveLength(5);
    expect(CROP_PHASE_FALLBACK.lainnya).toHaveLength(3);
  });

  it('formatCropPhaseLabel mengembalikan label resmi sesuai komoditas', () => {
    expect(formatCropPhaseLabel('padi', 'anakan_maksimum')).toBe('Anakan Maksimum');
    expect(formatCropPhaseLabel('jagung', 'berbunga')).toBe('Berbunga / Keluar Rambut (R1)');
    expect(formatCropPhaseLabel('kedelai', 'pembentukan_polong')).toBe('Pembentukan Polong (R3–R4)');
  });

  it('formatCropPhaseLabel menangani nilai lama dengan kapitalisasi', () => {
    expect(formatCropPhaseLabel('padi', 'generatif')).toBe('Generatif');
    expect(formatCropPhaseLabel('jagung', 'vegetatif')).toBe('Vegetatif');
    expect(formatCropPhaseLabel('cabai', 'panen')).toBe('Panen');
  });

  it('formatCropPhaseLabel mengembalikan tanda strip jika kosong', () => {
    expect(formatCropPhaseLabel('padi', null)).toBe('—');
    expect(formatCropPhaseLabel('padi', '')).toBe('—');
  });

  it('formatLegacyPhaseLabel memberi akhiran (data lama)', () => {
    expect(formatLegacyPhaseLabel('generatif')).toBe('Generatif (data lama)');
    expect(formatLegacyPhaseLabel('vegetatif')).toBe('Vegetatif (data lama)');
    expect(formatLegacyPhaseLabel('panen')).toBe('Panen (data lama)');
  });
});
