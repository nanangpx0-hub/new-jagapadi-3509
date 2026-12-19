import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, render, screen, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { MobileHomePage } from '../mobile/MobileHomePage';
import { MobileShell } from '../mobile/MobileShell';
import type { AuthUser } from '../lib/auth';

const mockUseAuth = vi.fn();

vi.mock('../lib/auth', () => ({
  useAuth: () => mockUseAuth(),
}));

vi.mock('../lib/api', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../lib/api')>();
  return {
    ...actual,
    listReports: async () => ({
      status: 'ok',
      data: [],
      meta: { current_page: 1, last_page: 1, per_page: 5, total: 0 },
    }),
  };
});

vi.mock('../offline/database', () => ({
  // Fungsi biasa (bukan vi.fn) agar tidak ter-reset oleh mockReset antar-test.
  listOutbox: async () => [],
  listDrafts: async () => [],
}));

vi.mock('../offline/field-sync', () => ({
  FieldSyncProvider: ({ children }: { children: ReactNode }) => <>{children}</>,
  useFieldSync: () => ({
    online: true,
    syncing: false,
    lastError: null,
    revision: 0,
    submitDraft: vi.fn(),
    retry: vi.fn(),
    syncNow: vi.fn(),
  }),
}));

function makeUser(overrides: Partial<AuthUser> = {}): AuthUser {
  return {
    id: 7,
    name: 'Budi Petugas',
    email: 'budi@jagapadi.test',
    roles: ['petugas'],
    permissions: ['reports.create'],
    must_change_password: false,
    assigned_district: null,
    ...overrides,
  };
}

function renderMobile(initialPath: string, user: AuthUser | null) {
  mockUseAuth.mockReturnValue({
    isAuthenticated: !!user,
    user,
    loading: false,
    logout: vi.fn(),
    hasRole: (role: string) => user?.roles.includes(role) ?? false,
    hasPermission: (permission: string) => user?.permissions.includes(permission) ?? false,
  });

  const qc = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={qc}>
      <MemoryRouter initialEntries={[initialPath]}>
        <Routes>
          <Route path="/login" element={<div>Halaman Login</div>} />
          <Route path="/" element={<div>Beranda Desktop</div>} />
          <Route path="/m" element={<MobileShell />}>
            <Route index element={<MobileHomePage />} />
          </Route>
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

describe('MobileShell', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  afterEach(() => {
    cleanup();
  });

  it('mengalihkan pengguna tanpa reports.create ke beranda desktop', async () => {
    renderMobile('/m', makeUser({ roles: ['viewer'], permissions: ['reference-data.view'] }));

    await waitFor(() => {
      expect(screen.getByText('Beranda Desktop')).toBeDefined();
    });
    expect(screen.queryByText('JAGAPADI')).toBeNull();
  });

  it('menampilkan 5 navigasi dan CTA Buat Laporan Baru untuk petugas', async () => {
    renderMobile('/m', makeUser());

    expect(await screen.findByRole('heading', { name: 'Halo, Budi' })).toBeDefined();

    expect(screen.getByRole('link', { name: 'Beranda' })).toBeDefined();
    expect(screen.getByRole('link', { name: 'Laporan' })).toBeDefined();
    expect(screen.getByRole('link', { name: 'Buat laporan baru' })).toBeDefined();
    expect(screen.getByRole('link', { name: 'Antrian' })).toBeDefined();
    expect(screen.getByRole('link', { name: 'Akun' })).toBeDefined();

    expect(screen.getByRole('link', { name: 'Buat Laporan Baru' })).toBeDefined();
  });
});
