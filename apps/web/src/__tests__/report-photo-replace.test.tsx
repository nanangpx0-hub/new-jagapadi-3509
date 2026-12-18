import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ReportForm } from '../components/ReportForm';
import type { Report } from '../lib/types';

const calls: string[] = [];
const saveDraft = vi.fn();

vi.mock('../components/CascadingRegionSelect', () => ({ CascadingRegionSelect: () => null }));
vi.mock('../components/GpsMapPicker', () => ({ GpsMapPicker: () => null }));
vi.mock('../offline/field-sync', () => ({ useFieldSync: () => ({}) }));
vi.mock('../lib/auth', () => ({ useAuth: () => ({ user: { id: 7, roles: ['petugas'] } }) }));
vi.mock('../offline/database', () => ({ saveDraft: () => saveDraft(), uuid: () => 'uuid-uji' }));
vi.mock('../offline/compress-image', () => ({
  compressPhoto: async () => ({ blob: new Blob(['x'], { type: 'image/webp' }) }),
}));
vi.mock('../offline/exif', () => ({
  readExifMetadata: async () => ({ latitude: null, longitude: null, takenAt: null }),
  toReportDateInput: () => '2026-12-15',
}));
vi.mock('../lib/api', async (importOriginal) => ({
  ...(await importOriginal<typeof import('../lib/api')>()),
  listOpts: async () => [],
  listCommodities: async () => [],
  listCropPhases: async () => [],
  updateReport: async () => { calls.push('update'); return { id: 5 }; },
  deleteReportPhoto: async (_: number, id: number) => { calls.push(`hapus ${id}`); },
  uploadReportPhoto: async () => { calls.push('unggah'); },
  submitReport: async () => { calls.push('kirim'); return { id: 5 }; },
}));

const report = {
  id: 5, report_type: 'weather', status: 'Ditolak', report_date: '2026-12-15', district_id: 1, user_id: 7,
  weatherDetail: { weather_condition: 'Hujan Lebat' },
  photos: [{ id: 11, report_id: 5, file_path: 'reports/5/lama.webp', caption: null }],
} as unknown as Report;

function renderEdit() {
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter><ReportForm mode="edit" report={report} /></MemoryRouter>
    </QueryClientProvider>,
  );
}

describe('Mengganti foto laporan yang ditolak', () => {
  beforeEach(() => {
    calls.length = 0;
    URL.createObjectURL = vi.fn(() => 'blob:uji');
    URL.revokeObjectURL = vi.fn();
  });
  afterEach(() => {
    cleanup();
    vi.restoreAllMocks();
  });

  it('foto baru diunggah dulu, foto lama dihapus sesudahnya, lalu laporan dikirim', async () => {
    renderEdit();
    expect(screen.getByAltText('Foto tersimpan').getAttribute('src')).toBe('/storage/reports/5/lama.webp');

    fireEvent.click(screen.getByRole('button', { name: 'Hapus foto tersimpan' }));
    expect(screen.queryByAltText('Foto tersimpan')).toBeNull();
    expect(calls).toEqual([]); // belum ada yang dihapus di server

    fireEvent.change(document.querySelector('#photos')!, {
      target: { files: [new File(['x'], 'baru.jpg', { type: 'image/jpeg' })] },
    });
    await screen.findByAltText('Pratinjau baru.jpg');
    fireEvent.click(screen.getByRole('button', { name: /^Kirim/ }));
    // Unggah sebelum hapus: bila unggahan gagal, laporan tidak tertinggal tanpa foto bukti.
    await waitFor(() => expect(calls).toEqual(['update', 'unggah', 'hapus 11', 'kirim']));
  });

  it('menghapus satu-satunya foto tanpa pengganti menahan pengiriman, dan bisa diurungkan', async () => {
    renderEdit();
    fireEvent.click(screen.getByRole('button', { name: 'Hapus foto tersimpan' }));
    fireEvent.click(screen.getByRole('button', { name: /^Kirim/ }));
    await screen.findByText(/Minimal 1 foto bukti lapangan wajib/);
    expect(calls).toEqual([]);

    fireEvent.click(screen.getByRole('button', { name: 'Urungkan' }));
    expect(screen.getByAltText('Foto tersimpan')).toBeDefined();
  });

  it('perbaikan saat luring tidak membuat laporan baru', async () => {
    vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(false);
    renderEdit();
    fireEvent.click(screen.getByRole('button', { name: /^Kirim/ }));
    await screen.findByText(/membutuhkan koneksi internet/);
    expect(calls).toEqual([]);
    expect(saveDraft).not.toHaveBeenCalled();
  });
});
