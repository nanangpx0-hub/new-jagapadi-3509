import { render, screen, fireEvent } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { BmkgForecastPanel } from '../components/BmkgForecastPanel';
import { kondisiIkon, type BmkgForecastResponse } from '../lib/bmkg';

const day = (tanggal: string, over: Partial<BmkgForecastResponse['kabupaten'][number]> = {}) => ({
  tanggal,
  jumlah_desa: 2,
  hujan_rata_mm: 4.2,
  hujan_maks_mm: 10,
  desa_hujan_maks: 'Kebonsari',
  suhu_min_c: 23,
  suhu_maks_c: 31,
  kelembapan_rata_pct: 88,
  kondisi_dominan: 'Hujan Ringan',
  desa_hujan_lebat: 0,
  ...over,
});

const payload: BmkgForecastResponse = {
  status: 'ok',
  kabupaten: [day('2026-11-19', { desa_hujan_lebat: 3 }), day('2026-11-20'), day('2026-11-21', { kondisi_dominan: 'Cerah' })],
  data: [
    { district_id: 1, kode: '3509010', nama: 'Kencong', hari: [day('2026-11-19', { hujan_rata_mm: 1 })] },
    { district_id: 2, kode: '3509020', nama: 'Sumbersari', hari: [day('2026-11-19', { hujan_rata_mm: 8, kondisi_dominan: 'Hujan Lebat' })] },
  ],
  meta: {
    sumber: 'BMKG',
    atribusi: 'Sumber: BMKG',
    catatan: 'Prakiraan',
    zona_waktu: 'Asia/Jakarta',
    hari: 3,
    ditarik_pada: '2026-11-19T10:00:00+00:00',
    analisis_bmkg: '2026-11-19T00:00:00+00:00',
    status_penarikan: 'selesai',
    kedaluwarsa: false,
  },
};

function renderPanel() {
  vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify(payload), { status: 200 })));
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <BmkgForecastPanel />
    </QueryClientProvider>,
  );
}

afterEach(() => vi.unstubAllGlobals());

describe('Prakiraan BMKG', () => {
  it('mengelompokkan deskripsi BMKG ke ikon', () => {
    expect(kondisiIkon('Hujan Petir')).toBe('hujan-lebat');
    expect(kondisiIkon('Hujan Sedang')).toBe('hujan');
    expect(kondisiIkon('Cerah Berawan')).toBe('cerah-berawan');
    expect(kondisiIkon('Berawan Tebal')).toBe('berawan');
    expect(kondisiIkon('Kabut')).toBe('kabut');
  });

  it('menampilkan ringkasan kabupaten, peringatan hujan lebat, dan atribusi BMKG', async () => {
    renderPanel();
    expect(await screen.findByText(/3 desa berpotensi hujan lebat/)).toBeDefined();
    expect(screen.getByText('Sumber: BMKG')).toBeDefined();
    expect(screen.getByText(/bukan hasil pengamatan lapangan/)).toBeDefined();
    // Kecamatan dengan hujan tertinggi diurutkan menurun.
    const items = screen.getAllByRole('button').map((b) => b.textContent ?? '');
    expect(items[0]).toContain('Sumbersari');
  });

  it('beralih ke kecamatan saat dipilih dari daftar', async () => {
    renderPanel();
    fireEvent.click(await screen.findByRole('button', { name: /Sumbersari/ }));
    expect(screen.getByText('Kecamatan Sumbersari')).toBeDefined();
  });
});
