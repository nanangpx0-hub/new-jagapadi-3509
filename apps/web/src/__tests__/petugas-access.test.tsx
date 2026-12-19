import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, render, screen } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { AppShell } from '../components/AppShell';
import { ThemeProvider } from '../lib/theme';

const mockUseAuth = vi.fn();

vi.mock('../lib/auth', () => ({
  useAuth: () => mockUseAuth(),
}));

vi.mock('../lib/api', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../lib/api')>();
  return {
    ...actual,
    listNotifications: vi.fn().mockResolvedValue({ data: [], unread_count: 0 }),
  };
});

function renderShell(roles: string[], permissions: string[] = ['reference-data.view', 'reports.create']) {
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

describe('Pembatasan menu khusus role petugas', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    localStorage.clear();
  });

  afterEach(() => {
    cleanup();
  });

  it('menyembunyikan Statistik Harga & Iklim, Data Strategis BPS, dan Master Wilayah & SLS untuk petugas', () => {
    renderShell(['petugas']);

    expect(screen.queryByText('Statistik Harga & Iklim')).toBeNull();
    expect(screen.queryByText('Data Strategis BPS')).toBeNull();
    expect(screen.queryByText('Master Wilayah & SLS')).toBeNull();

    // Menu lain milik petugas tetap tersedia
    expect(screen.getByText('Buat Laporan Baru')).toBeDefined();
    expect(screen.getByText('Katalog OPT Pangan')).toBeDefined();
  });

  it.each([['viewer'], ['admin']])('menyembunyikan ketiga menu data BPS untuk %s', (role) => {
    renderShell([role], ['reference-data.view']);

    expect(screen.queryByText('Statistik Harga & Iklim')).toBeNull();
    expect(screen.queryByText('Data Strategis BPS')).toBeNull();
    expect(screen.queryByText('Master Wilayah & SLS')).toBeNull();
    expect(screen.getByText('Katalog OPT Pangan')).toBeDefined();
  });

  it.each([['superadmin'], ['operator'], ['statistisi']])('tetap menampilkan ketiga menu untuk %s', (role) => {
    renderShell([role], ['reference-data.view']);

    expect(screen.getByText('Statistik Harga & Iklim')).toBeDefined();
    expect(screen.getByText('Data Strategis BPS')).toBeDefined();
    expect(screen.getByText('Master Wilayah & SLS')).toBeDefined();
  });
});
