import { render, screen } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('../lib/auth', () => ({
  useAuth: () => ({ user: { id: 1 }, hasPermission: () => true }),
}));

import { ReferenceImportPage } from '../pages/ReferenceImportPage';

function renderPage() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <ReferenceImportPage />
    </QueryClientProvider>,
  );
}

describe('Halaman Impor Data Referensi BPS', () => {
  beforeEach(() => localStorage.clear());

  it('menampilkan pilihan jenis, unduh template, dan riwayat', () => {
    renderPage();
    expect(screen.getByRole('heading', { name: /impor data referensi bps/i })).toBeDefined();
    expect(screen.getByRole('link', { name: /unduh template csv/i })).toBeDefined();
    expect(screen.getByText('Riwayat Impor')).toBeDefined();
  });
});
