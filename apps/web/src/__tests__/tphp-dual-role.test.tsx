import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { AppShell } from '../components/AppShell';
import { AkunPage } from '../pages/AkunPage';
import { MobileReportsPage } from '../mobile/MobileReportsPage';
import { isFieldOfficerOnly, isOfficerAndViewer } from '../lib/roles';
import { ThemeProvider } from '../lib/theme';
import type { Paginated, Report } from '../lib/types';

const mockUseAuth = vi.fn();
const mockListReports = vi.fn();

vi.mock('../lib/auth', () => ({
  useAuth: () => mockUseAuth(),
}));

vi.mock('../lib/api', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../lib/api')>();
  return {
    ...actual,
    listNotifications: vi.fn().mockResolvedValue({ data: [], unread_count: 0 }),
    listReports: (...args: unknown[]) => mockListReports(...args),
  };
});

function authUser(roles: string[], permissions: string[], institution?: 'bps' | 'dinas_tphp', mustChangePassword = false) {
  return {
    isAuthenticated: true,
    user: {
      id: 21,
      name: 'Pengguna Uji TPHP',
      email: 'uji.tphp@jagapadi.test',
      roles,
      permissions,
      institution,
      must_change_password: mustChangePassword,
      assigned_district: null,
    },
    loading: false,
    login: vi.fn(),
    logout: vi.fn(),
    hasPermission: (p: string) => permissions.includes(p),
  };
}

function renderShell(roles: string[], permissions: string[]) {
  mockUseAuth.mockReturnValue(authUser(roles, permissions, 'dinas_tphp'));
  const qc = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={qc}>
      <ThemeProvider>
        <MemoryRouter initialEntries={['/']}>
          <Routes>
            <Route element={<AppShell />}>
              <Route path="/" element={<div>Beranda Konten</div>} />
            </Route>
          </Routes>
        </MemoryRouter>
      </ThemeProvider>
    </QueryClientProvider>,
  );
}

function LocationProbe() {
  const location = useLocation();
  return <div data-testid="location">{location.pathname}{location.search}</div>;
}

describe('Aturan peran petugas, viewer, dan dobel role', () => {
  it('isFieldOfficerOnly membatasi petugas murni dan mengecualikan viewer', () => {
    expect(isFieldOfficerOnly(['petugas'])).toBe(true);
    expect(isFieldOfficerOnly(['petugas', 'viewer'])).toBe(false);
    expect(isFieldOfficerOnly(['petugas', 'operator'])).toBe(false);
    expect(isFieldOfficerOnly(['viewer'])).toBe(false);
    expect(isFieldOfficerOnly([])).toBe(false);
    expect(isFieldOfficerOnly(undefined)).toBe(false);
  });

  it('isOfficerAndViewer hanya benar untuk kombinasi petugas + viewer', () => {
    expect(isOfficerAndViewer(['petugas', 'viewer'])).toBe(true);
    expect(isOfficerAndViewer(['viewer', 'petugas'])).toBe(true);
    expect(isOfficerAndViewer(['petugas'])).toBe(false);
    expect(isOfficerAndViewer(['viewer'])).toBe(false);
    expect(isOfficerAndViewer(['petugas', 'operator'])).toBe(false);
    expect(isOfficerAndViewer(undefined)).toBe(false);
  });
});

describe('Menu AppShell untuk akun dobel role petugas + viewer', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    localStorage.clear();
  });

  afterEach(() => {
    cleanup();
  });

  it('menampilkan menu pelaporan lapangan di samping menu analitik viewer', () => {
    // Sengaja tanpa permission reports.create: jalur dualRole tetap membuka menu pelaporan.
    renderShell(['petugas', 'viewer'], ['reference-data.view']);

    expect(screen.getByText('Buat Laporan Baru')).toBeDefined();
    expect(screen.getByText('Lapor Lapangan (Mobile)')).toBeDefined();

    expect(screen.getByText('Rekap Fenomena BPS')).toBeDefined();
    expect(screen.queryByText('Statistik Harga & Iklim')).toBeNull();
    expect(screen.queryByText('Data Strategis BPS')).toBeNull();
    expect(screen.queryByText('Master Wilayah & SLS')).toBeNull();
  });

  it('petugas murni tetap tidak melihat menu analitik viewer', () => {
    renderShell(['petugas'], ['reference-data.view', 'reports.create']);

    expect(screen.getByText('Buat Laporan Baru')).toBeDefined();
    expect(screen.getByText('Lapor Lapangan (Mobile)')).toBeDefined();
    expect(screen.queryByText('Rekap Fenomena BPS')).toBeNull();
    expect(screen.queryByText('Statistik Harga & Iklim')).toBeNull();
    expect(screen.queryByText('Data Strategis BPS')).toBeNull();
    expect(screen.queryByText('Master Wilayah & SLS')).toBeNull();
  });
});

describe('MobileReportsPage untuk akun dobel role petugas + viewer', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    const emptyPage: Paginated<Report> = {
      status: 'ok',
      data: [],
      meta: { current_page: 1, last_page: 1, per_page: 10, total: 0 },
    };
    mockListReports.mockResolvedValue(emptyPage);
  });

  afterEach(() => {
    cleanup();
  });

  it('dapat berpindah antara Semua laporan dan Laporan saya (mine=1)', async () => {
    mockUseAuth.mockReturnValue(authUser(['petugas', 'viewer'], ['reports.create']));
    const qc = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    render(
      <QueryClientProvider client={qc}>
        <MemoryRouter initialEntries={['/m/laporan']}>
          <Routes>
            <Route path="/m/laporan" element={<><MobileReportsPage /><LocationProbe /></>} />
          </Routes>
        </MemoryRouter>
      </QueryClientProvider>,
    );

    expect(await screen.findByRole('button', { name: 'Semua laporan' })).toBeDefined();
    expect(screen.getByRole('button', { name: 'Laporan saya' })).toBeDefined();
    expect(screen.getByText('Semua Laporan')).toBeDefined();

    fireEvent.click(screen.getByRole('button', { name: 'Laporan saya' }));

    await waitFor(() => {
      expect(screen.getByTestId('location').textContent).toContain('mine=1');
    });
    expect(screen.getByText('Laporan Saya')).toBeDefined();
    await waitFor(() => {
      expect(mockListReports).toHaveBeenCalledWith(
        expect.objectContaining({ mine: true, page: 1, per_page: 10 }),
      );
    });
  });

  it('tidak menampilkan banner wajib ganti kata sandi maupun memaksa redirect ke /akun', () => {
    mockUseAuth.mockReturnValue(authUser(['petugas'], ['reports.create'], 'dinas_tphp', true));
    const qc = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    render(
      <QueryClientProvider client={qc}>
        <ThemeProvider>
          <MemoryRouter initialEntries={['/']}>
            <Routes>
              <Route element={<AppShell />}>
                <Route path="/" element={<><div data-testid="home-allowed">Beranda Aktif</div><LocationProbe /></>} />
                <Route path="/akun" element={<AkunPage />} />
              </Route>
            </Routes>
          </MemoryRouter>
        </ThemeProvider>
      </QueryClientProvider>,
    );

    expect(screen.getByTestId('home-allowed')).toBeDefined();
    expect(screen.getByTestId('location').textContent).toBe('/');
    expect(screen.queryByText(/Anda wajib mengganti kata sandi sebelum dapat memakai fitur lain/i)).toBeNull();

    cleanup();
    const qc2 = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    render(
      <QueryClientProvider client={qc2}>
        <ThemeProvider>
          <AkunPage />
        </ThemeProvider>
      </QueryClientProvider>,
    );

    expect(screen.getByRole('heading', { name: 'Akun Saya' })).toBeDefined();
    expect(screen.queryByText(/Anda wajib mengganti kata sandi sebelum dapat memakai fitur lain/i)).toBeNull();
  });
});
