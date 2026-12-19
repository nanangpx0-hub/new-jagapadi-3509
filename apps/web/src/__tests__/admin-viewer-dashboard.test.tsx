import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { HomePage } from '../pages/HomePage';

const mockUseAuth = vi.fn();
const mockGetDashboardSummary = vi.fn();
const mockListDistricts = vi.fn();
const mockListVillages = vi.fn();
const mockListReports = vi.fn();

vi.mock('../lib/auth', () => ({
  useAuth: () => mockUseAuth(),
}));

vi.mock('../lib/dashboardApi', () => ({
  getDashboardSummary: (...args: unknown[]) => mockGetDashboardSummary(...args),
}));

vi.mock('../lib/api', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../lib/api')>();
  return {
    ...actual,
    listDistricts: (...args: unknown[]) => mockListDistricts(...args),
    listVillages: (...args: unknown[]) => mockListVillages(...args),
    listReports: (...args: unknown[]) => mockListReports(...args),
  };
});

vi.mock('../components/BmkgForecastPanel', () => ({
  BmkgForecastPanel: () => <div data-testid="bmkg-panel">BMKG Mock</div>,
}));

vi.mock('../components/MapView', () => ({
  MapView: ({ reports }: { reports: Array<{ id: number }> }) => (
    <div data-testid="map-view">Peta Mock ({reports.length})</div>
  ),
  MapLegend: () => <div data-testid="map-legend">Legenda Mock</div>,
}));

vi.mock('recharts', () => {
  const Mock = ({ children }: { children?: React.ReactNode }) => <div>{children}</div>;
  return {
    ResponsiveContainer: ({ children }: { children?: React.ReactNode }) => <div>{children}</div>,
    BarChart: Mock,
    Bar: Mock,
    XAxis: Mock,
    YAxis: Mock,
    CartesianGrid: Mock,
    Tooltip: Mock,
    Legend: Mock,
    AreaChart: Mock,
    Area: Mock,
    Cell: Mock,
  };
});

function makeSummary(overrides: Record<string, unknown> = {}) {
  return {
    status: 'ok',
    data: {
      scope: 'all',
      summary: {
        total: 12,
        verified: 7,
        submitted: 3,
        draft: 1,
        rejected: 1,
        with_coordinates: 5,
        districts_covered: 4,
        villages_covered: 9,
      },
      categories: {
        hama: { total: 2, verified: 1, submitted: 1, draft: 0, rejected: 0, affected_area_ha: 1.5, threatened_area_ha: 2.5, by_intensity: { Ringan: 2 } },
        alsintan: { total: 2, verified: 2, submitted: 0, draft: 0, rejected: 0, total_units: 8, by_condition: { Baik: 2 } },
        pupuk: { total: 2, verified: 1, submitted: 1, draft: 0, rejected: 0, by_availability: { Tersedia: 2 } },
        bibit: { total: 2, verified: 1, submitted: 0, draft: 1, rejected: 0, top_varieties: [{ name: 'Inpari 32', count: 2 }], note: 'Laporan terkait bibit/benih dan varietas tanaman' },
        irigasi: { total: 2, verified: 1, submitted: 1, draft: 0, rejected: 0, service_area_ha: 10.25, by_condition: { Baik: 1, Rusak: 1 } },
        lainnya: { total: 2, verified: 1, submitted: 0, draft: 0, rejected: 1, breakdown: { harvest: 1, weather: 1, other: 0 } },
      },
      reporters: {
        summary: { total_petugas_aktif: 10, petugas_melapor: 3, total_laporan: 12, rata_rata_laporan: 4 },
        top_reporters: [
          {
            user_id: 11,
            name: 'Siti Petugas',
            mitra_code: 'MTR-01',
            district_name: 'Sumbersari',
            total_laporan: 5,
            diverifikasi: 3,
            dikirim: 1,
            ditolak: 1,
            last_report_date: '2026-12-10',
          },
        ],
      },
      map_points: [
        {
          id: 101,
          report_number: 'RPT-101',
          report_type: 'pest',
          status: 'Diverifikasi',
          report_date: '2026-12-10',
          latitude: -8.17,
          longitude: 113.7,
          district_id: 1,
          district_name: 'Sumbersari',
          village_id: 10,
          village_name: 'Kebonsari',
          location_name: 'Sawah A',
          notes: 'Hama wereng',
          user_name: 'Siti Petugas',
        },
      ],
      trends: {
        granularity: 'monthly',
        series: [
          { key: '2026-11', label: 'Nov 2026', total: 5, hama: 1, alsintan: 1, pupuk: 1, bibit: 1, irigasi: 1, lainnya: 0 },
          { key: '2026-12', label: 'Des 2026', total: 7, hama: 1, alsintan: 1, pupuk: 1, bibit: 1, irigasi: 1, lainnya: 2 },
        ],
        by_district: [
          { district_id: 1, district_code: '3509010', district_name: 'Sumbersari', total: 7, hama: 1, alsintan: 1, pupuk: 1, bibit: 1, irigasi: 1, lainnya: 2, verified: 4, submitted: 2 },
        ],
        by_village: [
          { village_id: 10, village_name: 'Kebonsari', district_id: 1, district_name: 'Sumbersari', total: 7, hama: 1, alsintan: 1, pupuk: 1, bibit: 1, irigasi: 1, lainnya: 2, verified: 4 },
        ],
      },
      ...overrides,
    },
  };
}

function renderHome(roles: string[], permissions: string[] = ['dashboard.view']) {
  mockUseAuth.mockReturnValue({
    isAuthenticated: true,
    user: {
      id: 99,
      name: 'Admin Uji',
      email: 'admin@jagapadi.test',
      roles,
      permissions,
      must_change_password: false,
      assigned_district: { id: 1, name: 'Sumbersari' },
    },
    loading: false,
    logout: vi.fn(),
    hasPermission: (p: string) => permissions.includes(p),
  });

  const qc = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={qc}>
      <MemoryRouter initialEntries={['/']}>
        <Routes>
          <Route path="/" element={<HomePage />} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

describe('Dashboard admin & viewer', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    localStorage.clear();
    mockListDistricts.mockResolvedValue([{ id: 1, code: '3509010', name: 'Sumbersari', latitude: null, longitude: null }]);
    mockListVillages.mockResolvedValue([{ id: 10, district_id: 1, code: '3509010001', name: 'Kebonsari', fallback_radius_m: null }]);
    mockListReports.mockResolvedValue({ data: [], meta: { total: 0 } });
    mockGetDashboardSummary.mockResolvedValue(makeSummary());
  });

  afterEach(() => {
    cleanup();
  });

  it('admin melihat 6 kartu kategori, panel petugas, peta, dan tab tren', async () => {
    renderHome(['admin'], ['dashboard.view', 'reports.verify']);

    expect(await screen.findByText('Laporan Hama / OPT')).toBeTruthy();
    expect(screen.getByText('Laporan Alsintan')).toBeTruthy();
    expect(screen.getByText('Laporan Pupuk')).toBeTruthy();
    expect(screen.getByText('Laporan Bibit / Benih')).toBeTruthy();
    expect(screen.getByText('Laporan Irigasi')).toBeTruthy();
    expect(screen.getByText('Laporan Lainnya')).toBeTruthy();

    expect(screen.getByText(/Statistik Petugas Pelapor/i)).toBeTruthy();
    expect(screen.getByText('Siti Petugas')).toBeTruthy();

    expect(screen.getByText(/Peta Sebaran Laporan/i)).toBeTruthy();
    expect(screen.getByTestId('map-view')).toBeTruthy();

    expect(screen.getByRole('button', { name: /Per Hari/i })).toBeTruthy();
    expect(screen.getByRole('button', { name: /Per Minggu/i })).toBeTruthy();
    expect(screen.getByRole('button', { name: /Per Bulan/i })).toBeTruthy();
    expect(screen.getByRole('button', { name: /Per Tahun/i })).toBeTruthy();
    expect(screen.getByRole('button', { name: /Per Kecamatan/i })).toBeTruthy();
    expect(screen.getByRole('button', { name: /Per Desa/i })).toBeTruthy();
  });

  it('klik tab granularitas memicu query dengan granularity sesuai', async () => {
    renderHome(['admin'], ['dashboard.view', 'reports.verify']);

    await screen.findByText('Laporan Hama / OPT');
    await waitFor(() => expect(mockGetDashboardSummary).toHaveBeenCalled());

    fireEvent.click(screen.getByRole('button', { name: /Per Hari/i }));
    await waitFor(() =>
      expect(mockGetDashboardSummary).toHaveBeenCalledWith(expect.objectContaining({ granularity: 'daily' })),
    );

    fireEvent.click(screen.getByRole('button', { name: /Per Minggu/i }));
    await waitFor(() =>
      expect(mockGetDashboardSummary).toHaveBeenCalledWith(expect.objectContaining({ granularity: 'weekly' })),
    );

    fireEvent.click(screen.getByRole('button', { name: /Per Tahun/i }));
    await waitFor(() =>
      expect(mockGetDashboardSummary).toHaveBeenCalledWith(expect.objectContaining({ granularity: 'yearly' })),
    );
  });

  it('viewer melihat label data tervalidasi dan tidak melihat antrean verifikasi', async () => {
    renderHome(['viewer'], ['dashboard.view']);

    expect(await screen.findByText(/Dashboard Viewer/i)).toBeTruthy();
    expect(screen.getByText(/Data Tervalidasi/i)).toBeTruthy();

    expect(screen.queryByText(/Antrean Verifikasi/i)).toBeNull();
    expect(screen.queryByText(/Perlu Verifikasi/i)).toBeNull();
  });
});
