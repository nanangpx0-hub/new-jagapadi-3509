import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { MobileOutboxPage } from '../mobile/MobileOutboxPage';

const mocks = vi.hoisted(() => ({
  retry: vi.fn(),
  syncNow: vi.fn(),
  submitDraft: vi.fn(),
  listOutbox: vi.fn(),
  listDrafts: vi.fn(),
}));

vi.mock('../lib/auth', () => ({
  useAuth: () => ({
    isAuthenticated: true,
    hasPermission: () => true,
    logout: vi.fn(),
    user: {
      id: 7,
      name: 'Petugas Uji',
      email: 'petugas@jagapadi.test',
      roles: ['petugas'],
      permissions: ['reports.create'],
      must_change_password: false,
    },
  }),
}));

vi.mock('../offline/field-sync', () => ({
  useFieldSync: () => ({
    online: true,
    syncing: false,
    lastError: null,
    revision: 0,
    submitDraft: mocks.submitDraft,
    retry: mocks.retry,
    syncNow: mocks.syncNow,
  }),
}));

vi.mock('../offline/database', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../offline/database')>();
  return {
    ...actual,
    listOutbox: mocks.listOutbox,
    listDrafts: mocks.listDrafts,
  };
});

const failedItem = {
  id: 'out-1',
  client_uuid: 'client-1',
  idempotency_key: 'idem-1',
  owner_id: '7',
  payload: {
    form: {
      report_type: 'pest',
      location_name: 'Blok Sawah Timur',
      report_date: '2026-12-12',
    },
    photos: [],
  },
  retry_count: 1,
  sync_status: 'failed' as const,
  next_attempt_at: 0,
  last_error: 'Jaringan terputus saat mengirim.',
  created_at: Date.UTC(2026, 11, 12, 3, 0),
  updated_at: Date.UTC(2026, 11, 12, 3, 5),
};

function renderPage() {
  return render(
    <MemoryRouter initialEntries={['/m/antrian']}>
      <MobileOutboxPage />
    </MemoryRouter>,
  );
}

describe('Halaman Antrian Kirim mobile', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    mocks.listOutbox.mockResolvedValue([failedItem]);
    mocks.listDrafts.mockResolvedValue([]);
  });

  afterEach(() => {
    cleanup();
  });

  it('menampilkan item gagal dengan pesan galat dan memanggil retry saat "Coba lagi" ditekan', async () => {
    renderPage();

    expect(await screen.findByText('Jaringan terputus saat mengirim.')).toBeDefined();
    expect(screen.getByRole('heading', { name: /antrian kirim/i })).toBeDefined();

    fireEvent.click(screen.getByRole('button', { name: /coba lagi/i }));

    expect(mocks.retry).toHaveBeenCalledWith('out-1');
  });

  it('menampilkan pesan kosong saat tidak ada antrian maupun draf', async () => {
    mocks.listOutbox.mockResolvedValue([]);
    mocks.listDrafts.mockResolvedValue([]);

    renderPage();

    expect(
      await screen.findByText('Tidak ada antrian. Semua laporan sudah terkirim.'),
    ).toBeDefined();
  });
});
