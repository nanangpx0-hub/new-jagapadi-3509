import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { HomePage } from '../pages/HomePage';
import { MapPage } from '../pages/MapPage';
import type { Report } from '../lib/types';

const { mockUseAuth, mockMapView, mockListReports, mockListDistricts, sampleReports } = vi.hoisted(() => ({
  mockUseAuth: vi.fn(),
  mockMapView: vi.fn(),
  mockListReports: vi.fn(),
  mockListDistricts: vi.fn(),
  sampleReports: [
    {
      id: 101,
      report_number: 'LH-001',
      report_type: 'pest',
      status: 'Submitted',
      report_date: '2026-12-01',
      district_id: 1,
      village_id: null,
      sls_id: null,
      location_name: 'Kencong',
      address_detail: null,
      latitude: -8.17,
      longitude: 113.7,
      is_coordinate_mismatch: false,
      notes: null,
      created_at: '2026-12-01T08:00:00Z',
      user_id: 10,
      user: { id: 10, name: 'Petugas A', email: 'petugas-a@jagapadi.test' },
    },
    {
      id: 102,
      report_number: 'LH-002',
      report_type: 'pest',
      status: 'Diverifikasi',
      report_date: '2026-12-01',
      district_id: 1,
      village_id: null,
      sls_id: null,
      location_name: 'Puger',
      address_detail: null,
      latitude: -8.25,
      longitude: 113.45,
      is_coordinate_mismatch: false,
      notes: null,
      created_at: '2026-12-01T09:00:00Z',
      user_id: 99,
      user: { id: 99, name: 'Petugas B', email: 'petugas-b@jagapadi.test' },
    },
  ] as Report[],
}));

vi.mock('../lib/auth', () => ({
  useAuth: () => mockUseAuth(),
}));

vi.mock('../components/MapView', () => ({
  MapView: ({ reports }: { reports: Report[] }) => {
    mockMapView(reports);
    return <div data-testid="mock-map-view" data-count={reports.length} />;
  },
  MapLegend: () => <div data-testid="mock-map-legend" />,
}));

vi.mock('../components/BmkgForecastPanel', () => ({
  BmkgForecastPanel: () => <div data-testid="mock-bmkg" />,
}));

vi.mock('../lib/api', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../lib/api')>();
  return {
    ...actual,
    listDistricts: (...args: unknown[]) => mockListDistricts(...args),
    listPestClusters: vi.fn().mockResolvedValue({ data: { type: 'FeatureCollection', features: [] }, meta: { count: 0 } }),
    districtSlsGeo: vi.fn().mockResolvedValue({ type: 'FeatureCollection', features: [] }),
    listReports: (...args: unknown[]) => mockListReports(...args),
  };
});

function setupAuth(roles: string[], userId = 10) {
  mockUseAuth.mockReturnValue({
    isAuthenticated: true,
    user: {
      id: userId,
      name: 'Petugas A',
      email: 'petugas-a@jagapadi.test',
      roles,
      permissions: ['reports.view', 'reports.create', 'reference-data.view'],
      must_change_password: false,
      assigned_district: null,
    },
    loading: false,
    logout: vi.fn(),
    hasPermission: (p: string) => ['reports.view', 'reports.create', 'reference-data.view'].includes(p),
  });
}

function renderWithProviders(ui: React.ReactNode) {
  const qc = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={qc}>
      <MemoryRouter>{ui}</MemoryRouter>
    </QueryClientProvider>,
  );
}

describe('Filter titik peta khusus role petugas (MapPage & HomePage)', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    mockListDistricts.mockResolvedValue([]);
    mockListReports.mockResolvedValue({
      status: 'ok',
      data: sampleReports,
      meta: { current_page: 1, last_page: 1, per_page: 15, total: sampleReports.length },
    });
  });

  afterEach(() => {
    cleanup();
  });

  it('MapPage hanya menampilkan titik milik akun petugas yang login', async () => {
    setupAuth(['petugas'], 10);
    renderWithProviders(<MapPage />);

    await waitFor(() => {
      expect(screen.getByTestId('mock-map-view').getAttribute('data-count')).toBe('1');
    });
    const lastCall = mockMapView.mock.calls.at(-1)?.[0] as Report[];
    expect(lastCall.map((r) => r.id)).toEqual([101]);
    expect(screen.getByText(/Hanya titik laporan milik akun Anda/i)).toBeDefined();
  });

  it('MapPage tetap menampilkan semua titik untuk role non-petugas (statistisi)', async () => {
    setupAuth(['statistisi'], 10);
    renderWithProviders(<MapPage />);

    await waitFor(() => {
      expect(screen.getByTestId('mock-map-view').getAttribute('data-count')).toBe('2');
    });
    const lastCall = mockMapView.mock.calls.at(-1)?.[0] as Report[];
    expect(lastCall.map((r) => r.id)).toEqual([101, 102]);
  });

  it('HomePage peta dashboard hanya meneruskan titik milik akun petugas', async () => {
    setupAuth(['petugas'], 10);
    renderWithProviders(<HomePage />);

    await waitFor(() => {
      expect(screen.getByTestId('mock-map-view').getAttribute('data-count')).toBe('1');
    });
    const lastCall = mockMapView.mock.calls.at(-1)?.[0] as Report[];
    expect(lastCall.map((r) => r.id)).toEqual([101]);
    expect(screen.getByText(/Titik laporan ber-GPS milik akun Anda yang sudah divalidasi/i)).toBeDefined();
  });

  it('HomePage peta dashboard tetap meneruskan semua titik untuk role non-petugas', async () => {
    setupAuth(['statistisi'], 10);
    renderWithProviders(<HomePage />);

    await waitFor(() => {
      expect(screen.getByTestId('mock-map-view').getAttribute('data-count')).toBe('2');
    });
    const lastCall = mockMapView.mock.calls.at(-1)?.[0] as Report[];
    expect(lastCall.map((r) => r.id)).toEqual([101, 102]);
  });

  it('peta dashboard & halaman Peta hanya meminta laporan yang sudah divalidasi', async () => {
    setupAuth(['statistisi'], 10);
    renderWithProviders(<HomePage />);
    await waitFor(() => {
      expect(screen.getByTestId('mock-map-view')).toBeDefined();
    });
    expect(mockListReports).toHaveBeenCalledWith(expect.objectContaining({ verified_only: true }));

    mockListReports.mockClear();
    renderWithProviders(<MapPage />);
    await waitFor(() => {
      expect(mockListReports).toHaveBeenCalled();
    });
    for (const call of mockListReports.mock.calls) {
      expect(call[0]).toEqual(expect.objectContaining({ verified_only: true }));
    }
  });
});
