import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import type { ReactElement } from 'react';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ReportForm } from '../components/ReportForm';
import { REPORT_TYPE_LABEL, type Report } from '../lib/types';

const mocks = vi.hoisted(() => ({
  createReportWithPhotos: vi.fn(),
  updateReport: vi.fn(),
  uploadReportPhoto: vi.fn(),
  submitReport: vi.fn(),
  listOpts: vi.fn(),
  listCommodities: vi.fn(),
  listCropPhases: vi.fn(),
  locateRegionByGps: vi.fn(),
  villageSlsGeo: vi.fn(),
  saveDraft: vi.fn(),
  uuid: vi.fn(),
  useFieldSync: vi.fn(),
}));

vi.mock('../components/CascadingRegionSelect', () => ({
  CascadingRegionSelect: () => <div data-testid="cascading-region-select" />,
}));

vi.mock('../components/GpsMapPicker', () => ({
  GpsMapPicker: () => <div data-testid="gps-map-picker" />,
}));

vi.mock('../offline/field-sync', () => ({
  useFieldSync: () => mocks.useFieldSync(),
}));

vi.mock('../lib/auth', () => ({
  useAuth: () => ({
    user: {
      id: 7,
      name: 'Petugas Uji',
      email: 'petugas@jagapadi.test',
      roles: ['petugas'],
      permissions: ['reports.create'],
      assigned_district_id: null,
      assigned_district: null,
    },
  }),
}));

vi.mock('../offline/database', () => ({
  saveDraft: (...args: unknown[]) => mocks.saveDraft(...args),
  uuid: () => mocks.uuid(),
}));

vi.mock('../offline/compress-image', () => ({
  compressPhoto: async () => ({ blob: new Blob(['x'], { type: 'image/webp' }) }),
}));

vi.mock('../offline/exif', () => ({
  readExifMetadata: async () => ({ latitude: null, longitude: null, takenAt: null }),
  toReportDateInput: (d: Date) => d.toISOString().slice(0, 10),
}));

vi.mock('../lib/api', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../lib/api')>();
  return {
    ...actual,
    createReportWithPhotos: (...args: unknown[]) => mocks.createReportWithPhotos(...args),
    updateReport: (...args: unknown[]) => mocks.updateReport(...args),
    uploadReportPhoto: (...args: unknown[]) => mocks.uploadReportPhoto(...args),
    submitReport: (...args: unknown[]) => mocks.submitReport(...args),
    listOpts: (...args: unknown[]) => mocks.listOpts(...args),
    listCommodities: (...args: unknown[]) => mocks.listCommodities(...args),
    listCropPhases: (...args: unknown[]) => mocks.listCropPhases(...args),
    locateRegionByGps: (...args: unknown[]) => mocks.locateRegionByGps(...args),
    villageSlsGeo: (...args: unknown[]) => mocks.villageSlsGeo(...args),
  };
});

function renderForm(ui: ReactElement) {
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={['/reports/new']}>{ui}</MemoryRouter>
    </QueryClientProvider>,
  );
}

function makeIrrigationReport(): Report {
  return {
    id: 99,
    report_number: 'RPT-99',
    report_type: 'irrigation',
    status: 'Draf',
    report_date: '2026-12-10',
    event_date: '2026-12-10',
    district_id: 35,
    village_id: null,
    sls_id: null,
    location_name: 'Saluran A',
    address_detail: null,
    latitude: null,
    longitude: null,
    is_coordinate_mismatch: false,
    notes: null,
    created_at: '2026-12-10T00:00:00Z',
    irrigationDetail: {
      irrigation_area_name: 'DI Jompo',
      channel_type: 'Primer',
      physical_condition: 'Baik',
      water_discharge_status: 'Cukup',
      service_area_ha: 10,
      repair_status: 'Normal',
      action_taken: null,
    },
  } as Report;
}

describe('ReportForm - jenis laporan wajib (kontrak)', () => {
  beforeEach(() => {
    vi.clearAllMocks();

    // restoreMocks:true mereset implementasi; pasang ulang tiap test.
    mocks.createReportWithPhotos.mockResolvedValue({ id: 1 });
    mocks.updateReport.mockResolvedValue({ id: 1 });
    mocks.uploadReportPhoto.mockResolvedValue(undefined);
    mocks.submitReport.mockResolvedValue({ id: 1 });
    mocks.listOpts.mockResolvedValue([]);
    mocks.listCommodities.mockResolvedValue([
      { code: 'padi', name: 'Padi', group: 'tanaman_pangan', bps_kbli: null },
    ]);
    mocks.listCropPhases.mockResolvedValue([]);
    mocks.locateRegionByGps.mockResolvedValue({ district: null, village: null, sls: null, distance_m: null });
    mocks.villageSlsGeo.mockResolvedValue({ type: 'FeatureCollection', features: [], meta: { count: 0, simplify: 0 } });
    mocks.saveDraft.mockResolvedValue('draft-1');
    mocks.uuid.mockReturnValue('uuid-test-1');
    mocks.useFieldSync.mockReturnValue({
      online: true,
      syncing: false,
      lastError: null,
      revision: 0,
      submitDraft: vi.fn(),
      retry: vi.fn(),
      syncNow: vi.fn(),
    });

    // Stub Radix Select untuk jsdom.
    if (!Element.prototype.scrollIntoView) {
      Element.prototype.scrollIntoView = () => {};
    } else {
      vi.spyOn(Element.prototype, 'scrollIntoView').mockImplementation(() => {});
    }
    if (!Element.prototype.hasPointerCapture) Element.prototype.hasPointerCapture = () => false;
    if (!Element.prototype.setPointerCapture) Element.prototype.setPointerCapture = () => {};
    if (!Element.prototype.releasePointerCapture) Element.prototype.releasePointerCapture = () => {};
    if (typeof ResizeObserver === 'undefined') {
      global.ResizeObserver = class {
        observe() {}
        unobserve() {}
        disconnect() {}
      };
    }
  });

  afterEach(() => {
    cleanup();
  });

  it('create: awalnya jenis laporan kosong dan isian khusus jenis tidak tampil', async () => {
    renderForm(<ReportForm mode="create" />);

    const trigger = await screen.findByLabelText('Jenis laporan *');
    // Nilai kosong ditampilkan sebagai placeholder opsi kosong.
    expect(trigger.textContent).toContain('-- Pilih jenis laporan --');

    expect(screen.queryByLabelText('Organisme Pengganggu Tumbuhan (OPT) *')).toBeNull();
    expect(screen.queryByLabelText('Jenis saluran *')).toBeNull();
    expect(screen.getByText('Pilih jenis laporan untuk menampilkan isian berikutnya.')).toBeDefined();
  });

  it('create: Kirim Laporan saat kosong menampilkan error dan tidak mengirim', async () => {
    renderForm(<ReportForm mode="create" />);

    fireEvent.click(screen.getByRole('button', { name: /kirim laporan/i }));

    expect(await screen.findByText('Pilih jenis laporan terlebih dahulu.')).toBeDefined();
    expect(mocks.createReportWithPhotos).not.toHaveBeenCalled();
    expect(mocks.saveDraft).not.toHaveBeenCalled();
  });

  it('create: Simpan Draf saat kosong menampilkan error dan tidak menyimpan', async () => {
    renderForm(<ReportForm mode="create" />);

    fireEvent.click(screen.getByRole('button', { name: /simpan draf/i }));

    expect(await screen.findByText('Pilih jenis laporan terlebih dahulu.')).toBeDefined();
    expect(mocks.createReportWithPhotos).not.toHaveBeenCalled();
    expect(mocks.updateReport).not.toHaveBeenCalled();
    expect(mocks.saveDraft).not.toHaveBeenCalled();
  });

  it('create: memilih Irigasi menampilkan isian irigasi, bukan OPT, dan opsi Panen tidak ada', async () => {
    renderForm(<ReportForm mode="create" />);

    const trigger = await screen.findByLabelText('Jenis laporan *');
    fireEvent.keyDown(trigger, { key: 'Enter' });

    const listbox = await screen.findByRole('listbox');
    // Opsi Panen tidak boleh ada.
    expect(within(listbox).queryByRole('option', { name: REPORT_TYPE_LABEL.harvest })).toBeNull();

    fireEvent.click(within(listbox).getByRole('option', { name: REPORT_TYPE_LABEL.irrigation }));

    expect(await screen.findByLabelText('Jenis saluran *')).toBeDefined();
    expect(screen.queryByLabelText('Organisme Pengganggu Tumbuhan (OPT) *')).toBeNull();
  });

  it('edit: laporan irigasi langsung menampilkan isian irigasi tanpa dropdown jenis', async () => {
    renderForm(<ReportForm mode="edit" report={makeIrrigationReport()} />);

    expect(await screen.findByLabelText('Jenis saluran *')).toBeDefined();
    expect(screen.queryByLabelText('Jenis laporan *')).toBeNull();
    expect(screen.queryByLabelText('Organisme Pengganggu Tumbuhan (OPT) *')).toBeNull();
  });
});
