import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, render, screen } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { AppShell } from '../components/AppShell';
import { ThemeProvider } from '../lib/theme';
import { ReportsPage } from '../pages/ReportsPage';

const mockUseAuth = vi.fn();

vi.mock('../lib/auth', () => ({
  useAuth: () => mockUseAuth(),
}));

vi.mock('../lib/api', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../lib/api')>();
  return {
    ...actual,
    listNotifications: vi.fn().mockResolvedValue({ data: [], unread_count: 0 }),
    listReports: vi.fn().mockResolvedValue({ data: [], meta: { total: 0, current_page: 1, last_page: 1 } }),
    getReportMetrics: vi.fn().mockResolvedValue({
      total: 0,
      diverifikasi: 0,
      submitted: 0,
      affected_area_ha: 0,
    }),
    listDistricts: vi.fn().mockResolvedValue([]),
  };
});

function mockAuth(roles: string[], permissions: string[]) {
  mockUseAuth.mockReturnValue({
    isAuthenticated: true,
    user: {
      id: 1,
      name: 'Pengguna Uji',
      email: 'uji@jagapadi.test',
      roles,
      permissions,
      must_change_password: false,
      assigned_district: null,
    },
    loading: false,
    logout: vi.fn(),
    hasPermission: (p: string) => permissions.includes(p),
  });
}

function renderShell(roles: string[], permissions: string[]) {
  mockAuth(roles, permissions);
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

function renderReportsPage(roles: string[], permissions: string[]) {
  mockAuth(roles, permissions);
  const qc = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={qc}>
      <ThemeProvider>
        <MemoryRouter initialEntries={['/reports']}>
          <Routes>
            <Route path="/reports" element={<ReportsPage />} />
          </Routes>
        </MemoryRouter>
      </ThemeProvider>
    </QueryClientProvider>,
  );
}

describe('RBAC Buat Laporan (reports.create)', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    localStorage.clear();
  });

  afterEach(() => {
    cleanup();
  });

  it('admin (tanpa reports.create): tidak melihat menu Buat Laporan di AppShell dan tombol Buat Laporan di ReportsPage', async () => {
    renderShell(['admin'], ['reports.view', 'reports.verify', 'reports.archive']);
    expect(screen.queryByText('Buat Laporan Baru')).toBeNull();

    cleanup();
    renderReportsPage(['admin'], ['reports.view', 'reports.verify', 'reports.archive']);
    // tunggu render halaman
    expect(await screen.findByText('Laporan')).toBeDefined();
    expect(screen.queryByRole('link', { name: /Buat Laporan/i })).toBeNull();
  });

  it('superadmin (tanpa reports.create): tidak melihat menu Buat Laporan di AppShell', () => {
    renderShell(['superadmin'], ['reports.view', 'reports.verify', 'reports.archive', 'users.manage']);
    expect(screen.queryByText('Buat Laporan Baru')).toBeNull();
  });

  it('operator (dengan reports.create): melihat menu Buat Laporan di AppShell dan tombol Buat Laporan di ReportsPage', async () => {
    renderShell(['operator'], ['reports.view', 'reports.create', 'reports.verify']);
    expect(screen.getByText('Buat Laporan Baru')).toBeDefined();

    cleanup();
    renderReportsPage(['operator'], ['reports.view', 'reports.create', 'reports.verify']);
    expect(await screen.findByRole('link', { name: /Buat Laporan/i })).toBeDefined();
  });

  it('petugas (dengan reports.create): melihat menu Buat Laporan di AppShell dan tombol Buat Laporan di ReportsPage', async () => {
    renderShell(['petugas'], ['reports.view', 'reports.create']);
    expect(screen.getByText('Buat Laporan Baru')).toBeDefined();

    cleanup();
    renderReportsPage(['petugas'], ['reports.view', 'reports.create']);
    expect(await screen.findByRole('link', { name: /Buat Laporan/i })).toBeDefined();
  });
});
