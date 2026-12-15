import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { MobileReportsPage } from '../mobile/MobileReportsPage';
import { MobileReportDetailPage } from '../mobile/MobileReportDetailPage';
import type { Paginated, Report } from '../lib/types';

const mockListReports = vi.fn();
const mockGetReport = vi.fn();
const mockSubmitReport = vi.fn();
const mockDeleteReport = vi.fn();

vi.mock('../lib/api', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../lib/api')>();
  return {
    ...actual,
    listReports: (...args: unknown[]) => mockListReports(...args),
    getReport: (...args: unknown[]) => mockGetReport(...args),
    submitReport: (...args: unknown[]) => mockSubmitReport(...args),
    deleteReport: (...args: unknown[]) => mockDeleteReport(...args),
    publicPhotoUrl: (path: string) => `/storage/${path}`,
  };
});

// Petugas murni, pemilik laporan (id 7).
vi.mock('../lib/auth', () => ({
  useAuth: () => ({ user: { id: 7, roles: ['petugas'] }, hasPermission: (p: string) => p !== 'reports.verify' }),
}));

function makeReport(overrides: Partial<Report> = {}): Report {
  return {
    id: 10,
    user_id: 7,
    report_number: 'RPT-001',
    report_type: 'pest',
    status: 'Draf',
    report_date: '2026-05-01',
    district_id: 1,
    village_id: 2,
    sls_id: null,
    location_name: 'Sawah Blok A',
    address_detail: null,
    latitude: -8.17,
    longitude: 113.7,
    is_coordinate_mismatch: false,
    notes: 'Catatan uji',
    created_at: '2026-05-01T00:00:00Z',
    district: { id: 1, code: '3509010', name: 'Sumbersari', latitude: null, longitude: null },
    village: { id: 2, district_id: 1, code: '3509010001', name: 'Tegalgede', fallback_radius_m: null },
    photos: [{ id: 5, report_id: 10, file_path: 'reports/foto1.webp', caption: null, file_size_bytes: 100, mime_type: 'image/webp', width: 100, height: 100 }],
    ...overrides,
  };
}

function renderWithRouter(initialEntry: string, ui: React.ReactNode) {
  const qc = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={qc}>
      <MemoryRouter initialEntries={[initialEntry]}>
        {ui}
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

function LocationProbe() {
  const location = useLocation();
  return <div data-testid="location">{location.pathname}{location.search}</div>;
}

describe('MobileReportsPage', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  afterEach(() => {
    cleanup();
  });

  it('menampilkan kartu laporan dan chip filter mengubah parameter status', async () => {
    const page: Paginated<Report> = {
      status: 'ok',
      data: [makeReport({ report_type: 'harvest', status: 'Submitted', location_name: 'Lahan Utara' })],
      meta: { current_page: 1, last_page: 1, per_page: 10, total: 1 },
    };
    mockListReports.mockResolvedValue(page);

    renderWithRouter('/m/laporan', (
      <Routes>
        <Route path="/m/laporan" element={<><MobileReportsPage /><LocationProbe /></>} />
      </Routes>
    ));

    expect(await screen.findByText('Panen')).toBeDefined();
    expect(screen.getByText('Lahan Utara, Tegalgede, Kec. Sumbersari')).toBeDefined();

    fireEvent.click(screen.getByRole('tab', { name: 'Ditolak' }));

    await waitFor(() => {
      expect(mockListReports).toHaveBeenCalledWith(
        expect.objectContaining({ status: 'Ditolak', page: 1, per_page: 10 }),
      );
    });
    expect(screen.getByTestId('location').textContent).toContain('status=Ditolak');
  });
});

describe('MobileReportDetailPage', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  afterEach(() => {
    cleanup();
  });

  it('menampilkan tombol Perbaiki untuk status Ditolak', async () => {
    mockGetReport.mockResolvedValue(makeReport({ id: 22, status: 'Ditolak', verification_notes: 'Foto kurang jelas' }));

    renderWithRouter('/m/laporan/22', (
      <Routes>
        <Route path="/m/laporan/:id" element={<MobileReportDetailPage />} />
      </Routes>
    ));

    expect(await screen.findByRole('link', { name: 'Perbaiki' })).toBeDefined();
    expect(screen.getByText('Foto kurang jelas')).toBeDefined();
  });

  it('tidak menampilkan tombol Perbaiki untuk status Diverifikasi', async () => {
    mockGetReport.mockResolvedValue(makeReport({ id: 33, status: 'Diverifikasi' }));

    renderWithRouter('/m/laporan/33', (
      <Routes>
        <Route path="/m/laporan/:id" element={<MobileReportDetailPage />} />
      </Routes>
    ));

    await screen.findByText('Hama & Penyakit');
    expect(screen.queryByRole('link', { name: 'Perbaiki' })).toBeNull();
  });
});
