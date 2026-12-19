import { describe, it, expect } from 'vitest';
import {
  isSuppressed,
  safeNum,
  calculatePercentChange,
  buildDomainComposition,
  buildKsaGapData,
  CHOROPLETH_SPECIAL,
  getChoroplethBins,
  getChoroplethColor,
} from '../lib/phenomenaCharts';
import type { PhenomenonMatrixRow } from '../lib/api';

describe('phenomenaCharts pure functions', () => {
  it('penanganan nilai tersupresi string dan normal', () => {
    expect(isSuppressed('<3')).toBe(true);
    expect(isSuppressed('<5')).toBe(true);
    expect(isSuppressed('tersupresi')).toBe(true);
    expect(isSuppressed(0)).toBe(false);
    expect(isSuppressed(15)).toBe(false);
    expect(isSuppressed('15')).toBe(false);

    expect(safeNum('<3')).toBeNull();
    expect(safeNum(12.5)).toBe(12.5);
    expect(safeNum('12.5')).toBe(12.5);
  });

  it('perhitungan persentase perubahan termasuk pembagi 0', () => {
    // Normal kenaikan
    const up = calculatePercentChange(15, 10);
    expect(up).toEqual({ diff: 5, pct: 50, direction: 'up' });

    // Normal penurunan
    const down = calculatePercentChange(8, 10);
    expect(down).toEqual({ diff: -2, pct: -20, direction: 'down' });

    // Tetap
    const same = calculatePercentChange(10, 10);
    expect(same).toEqual({ diff: 0, pct: 0, direction: 'same' });

    // Pembagi 0 (dari 0 ke 5): pct null karena tak hingga, direction up
    const divZeroUp = calculatePercentChange(5, 0);
    expect(divZeroUp).toEqual({ diff: 5, pct: null, direction: 'up' });

    // Keduanya 0
    const zeroZero = calculatePercentChange(0, 0);
    expect(zeroZero).toEqual({ diff: 0, pct: 0, direction: 'same' });

    // Nilai tersupresi menghasilkan null
    expect(calculatePercentChange('<3', 10)).toBeNull();
    expect(calculatePercentChange(10, '<3')).toBeNull();
  });

  it('komposisi domain dari baris regency', () => {
    const mockRegency = {
      district_id: 0,
      district_code: '3509',
      district_name: 'Kabupaten Jember',
      total_reports: 10,
      verified_reports: 8,
      pest_count: 4,
      irrigation_count: 2,
      fertilizer_count: 1,
      harvest_count: 2,
      weather_count: 1,
      equipment_count: 0,
      affected_pest_ha: 5,
      impacted_weather_ha: 1,
      harvest_area_ha: 10,
      avg_productivity_ton_ha: null,
      avg_farmer_price_rp: null,
      above_etl_count: 1,
    } as unknown as PhenomenonMatrixRow;

    const composition = buildDomainComposition(mockRegency);
    expect(composition).toHaveLength(6);
    expect(composition.find((d) => d.code === 'pest')?.count).toBe(4);
    expect(composition.find((d) => d.code === 'irrigation')?.count).toBe(2);
    expect(composition.find((d) => d.code === 'equipment')?.count).toBe(0);
  });

  it('data gap KSA terurut berdasarkan selisih terbesar', () => {
    const mockMatrix: PhenomenonMatrixRow[] = [
      {
        district_id: 1,
        district_code: '350901',
        district_name: 'Kencong',
        total_reports: 2,
        verified_reports: 2,
        pest_count: 1,
        irrigation_count: 0,
        fertilizer_count: 0,
        harvest_count: 0,
        weather_count: 1,
        equipment_count: 0,
        affected_pest_ha: 10,
        impacted_weather_ha: 5,
        harvest_area_ha: 0,
        avg_productivity_ton_ha: null,
        avg_farmer_price_rp: null,
        above_etl_count: 0,
        ksa_puso_ha: 20, // field_ha = 15, gap = 5
      },
      {
        district_id: 2,
        district_code: '350902',
        district_name: 'Gumukmas',
        total_reports: 1,
        verified_reports: 1,
        pest_count: 1,
        irrigation_count: 0,
        fertilizer_count: 0,
        harvest_count: 0,
        weather_count: 0,
        equipment_count: 0,
        affected_pest_ha: 2,
        impacted_weather_ha: 0,
        harvest_area_ha: 0,
        avg_productivity_ton_ha: null,
        avg_farmer_price_rp: null,
        above_etl_count: 0,
        ksa_puso_ha: 15, // field_ha = 2, gap = 13
      },
      {
        district_id: 3,
        district_code: '350903',
        district_name: 'Puger',
        total_reports: 0,
        verified_reports: 0,
        pest_count: 0,
        irrigation_count: 0,
        fertilizer_count: 0,
        harvest_count: 0,
        weather_count: 0,
        equipment_count: 0,
        affected_pest_ha: 0,
        impacted_weather_ha: 0,
        harvest_area_ha: 0,
        avg_productivity_ton_ha: null,
        avg_farmer_price_rp: null,
        above_etl_count: 0,
        ksa_puso_ha: 0, // gap = 0, harus diabaikan
      },
    ];

    const gapData = buildKsaGapData(mockMatrix);
    expect(gapData).toHaveLength(2);
    // Gumukmas gap 13 harus lebih dulu dari Kencong gap 5
    expect(gapData[0].district_name).toBe('Gumukmas');
    expect(gapData[0].gap).toBe(13);
    expect(gapData[1].district_name).toBe('Kencong');
    expect(gapData[1].gap).toBe(5);
  });

  it('getChoroplethBins menghasilkan 4 kelas kontigu tanpa celah atau tumpang tindih untuk max kecil & besar', () => {
    for (const maxCount of [5, 10, 120]) {
      for (const isDark of [false, true]) {
        const bins = getChoroplethBins(maxCount, isDark);
        expect(bins).toHaveLength(4);
        expect(bins[0].min).toBe(1);
        expect(bins[bins.length - 1].max).toBe(maxCount);

        for (let i = 0; i < bins.length; i++) {
          expect(bins[i].min).toBeLessThanOrEqual(bins[i].max);
          if (i > 0) {
            expect(bins[i].min).toBe(bins[i - 1].max + 1);
          }
        }
      }
    }

    // Max sangat kecil (<4): menggabungkan/melewati kelas kosong namun tetap kontigu mulai 1..max
    const binsSmall = getChoroplethBins(2, false);
    expect(binsSmall.length).toBeGreaterThanOrEqual(1);
    expect(binsSmall[0].min).toBe(1);
    expect(binsSmall[binsSmall.length - 1].max).toBe(2);
    for (let i = 1; i < binsSmall.length; i++) {
      expect(binsSmall[i].min).toBe(binsSmall[i - 1].max + 1);
    }
  });

  it('getChoroplethColor selalu sinkron dengan getChoroplethBins untuk setiap nilai 1..max', () => {
    for (const maxCount of [5, 120]) {
      for (const isDark of [false, true]) {
        const bins = getChoroplethBins(maxCount, isDark);
        for (let n = 1; n <= maxCount; n++) {
          const expectedBin = bins.find((b) => n >= b.min && n <= b.max);
          expect(expectedBin).toBeDefined();
          expect(getChoroplethColor(n, maxCount, false, isDark)).toBe(expectedBin!.color);
        }
      }
    }
  });

  it('skala warna choropleth membedakan blank-spot, tersupresi, dan kelas data pada tema terang & gelap', () => {
    for (const isDark of [false, true]) {
      const special = isDark ? CHOROPLETH_SPECIAL.dark : CHOROPLETH_SPECIAL.light;
      const blank = getChoroplethColor(0, 10, false, isDark);
      const suppressed = getChoroplethColor('<3', 10, false, isDark);
      const bins = getChoroplethBins(10, isDark);
      const dataColors = bins.map((b) => b.color);

      expect(blank).toBe(special.blankSpot);
      expect(suppressed).toBe(special.suppressed);
      expect(blank).not.toBe(suppressed);
      expect(dataColors).not.toContain(blank);
      expect(dataColors).not.toContain(suppressed);
      // Pastikan 4 kelas data memiliki warna unik
      expect(new Set(dataColors).size).toBe(4);
    }
  });
});
