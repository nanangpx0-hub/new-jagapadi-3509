import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { isFieldOfficerOnly } from '../lib/roles';
import { MobileReportDetailPage } from '../mobile/MobileReportDetailPage';

const USER_ID = 7;
const verifyReport = vi.fn<(id: number, notes?: string) => Promise<object>>(async () => ({}));
const rejectReport = vi.fn<(id: number, reason: string) => Promise<object>>(async () => ({}));
let ownerId = 99;
let status = 'Submitted';
let permissions: string[] = [];

vi.mock('../lib/auth', () => ({
  useAuth: () => ({ user: { id: USER_ID }, hasPermission: (p: string) => permissions.includes(p) }),
}));

vi.mock('../lib/api', async (importOriginal) => ({
  ...(await importOriginal<typeof import('../lib/api')>()),
  getReport: async () => ({
    id: 5, report_type: 'pest', status, report_date: '2026-12-15', user_id: ownerId,
    user: { id: ownerId, name: 'TEST Pelapor' }, photos: [],
  }),
  verifyReport: (id: number, notes?: string) => verifyReport(id, notes),
  rejectReport: (id: number, reason: string) => rejectReport(id, reason),
}));

function renderDetail() {
  return render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter initialEntries={['/m/laporan/5']}>
        <Routes>
          <Route path="/m/laporan/:id" element={<MobileReportDetailPage />} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

describe('Akses pengawas KSA (petugas + operator)', () => {
  afterEach(() => {
    cleanup();
    vi.clearAllMocks();
  });

  it('hanya petugas murni yang dibatasi ke laporan sendiri', () => {
    expect(isFieldOfficerOnly(['petugas'])).toBe(true);
    expect(isFieldOfficerOnly(['petugas', 'operator'])).toBe(false);
    expect(isFieldOfficerOnly(['operator'])).toBe(false);
    expect(isFieldOfficerOnly(undefined)).toBe(false);
  });

  it('pengawas dapat memverifikasi laporan orang lain di tampilan mobile', async () => {
    const scrollTo = vi.spyOn(window, 'scrollTo').mockImplementation(() => undefined);
    ownerId = 99;
    status = 'Submitted';
    permissions = ['reports.create', 'reports.verify'];
    renderDetail();
    fireEvent.click(await screen.findByRole('button', { name: 'Verifikasi' }));
    await waitFor(() => expect(verifyReport).toHaveBeenCalledWith(5, undefined));
    // Pesan hasil ada di atas halaman; pengguna yang berada di bawah harus melihatnya.
    await screen.findByText('Laporan terverifikasi.');
    expect(scrollTo).toHaveBeenCalledWith(expect.objectContaining({ top: 0 }));
  });

  it('penolakan wajib disertai alasan minimal 5 karakter', async () => {
    ownerId = 99;
    status = 'Submitted';
    permissions = ['reports.create', 'reports.verify'];
    renderDetail();
    fireEvent.click(await screen.findByRole('button', { name: 'Tolak…' }));
    const reject = screen.getByRole('button', { name: 'Tolak Laporan' }) as HTMLButtonElement;
    expect(reject.disabled).toBe(true);
    fireEvent.change(screen.getByLabelText(/Alasan penolakan/), { target: { value: 'Foto buram' } });
    fireEvent.click(reject);
    await waitFor(() => expect(rejectReport).toHaveBeenCalledWith(5, 'Foto buram'));
  });

  it('laporan sendiri tidak menampilkan aksi validasi', async () => {
    ownerId = USER_ID;
    status = 'Submitted';
    permissions = ['reports.create', 'reports.verify'];
    renderDetail();
    await screen.findByText('Foto Bukti');
    expect(screen.queryByText('Validasi Laporan')).toBeNull();
  });

  it('draf orang lain tidak menampilkan aksi pemilik', async () => {
    ownerId = 99;
    status = 'Draf';
    permissions = ['reports.create', 'reports.verify'];
    renderDetail();
    await screen.findByText('Foto Bukti');
    expect(screen.queryByText('Perbaiki')).toBeNull();
    expect(screen.queryByRole('button', { name: 'Hapus' })).toBeNull();
  });
});
