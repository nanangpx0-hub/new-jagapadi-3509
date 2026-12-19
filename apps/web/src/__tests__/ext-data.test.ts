import { describe, expect, it } from 'vitest';
import { mergeMonthly, toCsv, yearlySummary, type ClimateMonth, type PricePoint } from '../lib/extData';

const month = (periode: string, hujan: number | null, normal: number | null = 100, anomali: number | null = 0): ClimateMonth => ({
  periode,
  hujan_mm: hujan,
  hujan_normal_mm: normal,
  anomali_hujan_pct: anomali,
  hari_hujan: 10,
  hujan_harian_maks_mm: 20,
  suhu_maks_c: 31,
  suhu_min_c: 23,
  kelembapan_pct: 85,
  et0_mm: 100,
  jumlah_hari: 31,
});

const price = (periode: string, kode: string, harga: number): PricePoint => ({ periode, item_id: 1, kode, nama: kode, satuan: 'kg', harga });

describe('data eksternal harga & iklim', () => {
  it('menggabungkan CHIRPS, ERA5, dan harga per periode; normal ERA5 dipakai bila CHIRPS belum ada', () => {
    const rows = mergeMonthly(
      [month('2026-09', 150, 120, 25)],
      [month('2026-09', 90, 80, 12), month('2026-10', 200, 160, 25)],
      [price('2026-09', 'beras_medium', 12000), price('2026-10', 'beras_medium', 12100)],
    );
    expect(rows.map((r) => r.periode)).toEqual(['2026-09', '2026-10']);
    expect(rows[0]).toMatchObject({ chirps_mm: 150, era5_mm: 90, normal_mm: 120, anomali_pct: 25, harga_beras_medium: 12000 });
    // Oktober: CHIRPS belum tersedia -> normal & anomali dari ERA5.
    expect(rows[1]).toMatchObject({ chirps_mm: null, era5_mm: 200, normal_mm: 160, anomali_pct: 25 });
  });

  it('meringkas per tahun dan menghitung bulan yang tersedia', () => {
    const rows = mergeMonthly(
      [month('2025-01', 100), month('2025-02', 50)],
      [month('2025-01', 80), month('2025-02', 40)],
      [price('2025-01', 'cabai', 40000), price('2025-02', 'cabai', 50000)],
    );
    const [y] = yearlySummary(rows, ['cabai']);
    expect(y).toMatchObject({ tahun: '2025', chirps_mm: 150, era5_mm: 120, bulan_chirps: 2, hari_hujan: 20 });
    expect(y.harga.cabai).toBe(45000);
  });

  it('CSV memakai titik koma dan koma desimal', () => {
    const rows = mergeMonthly([month('2025-01', 12.5)], [], [price('2025-01', 'beras_medium', 12000)]);
    const csv = toCsv(rows, ['beras_medium'], { beras_medium: 'Beras Medium' });
    const [header, line] = csv.split('\r\n');
    expect(header.split(';')).toContain('harga_Beras Medium');
    expect(line.startsWith('2025-01;12,5;')).toBe(true);
    expect(line.endsWith(';12000')).toBe(true);
  });
});
