import { describe, expect, it } from 'vitest';
import { isValidOfflineReport } from '../offline/validate-report';
import { normalizeReportFormPayload, type ReportFormPayload } from '../lib/api';

describe('isValidOfflineReport', () => {
  it('menerima draf offline yang valid', () => {
    const draft = {
      client_uuid: '11111111-2222-3333-4444-555555555555',
      payload: {
        form: {
          report_type: 'pest',
          district_id: 1,
          latitude: -8.17,
          longitude: 113.71,
          notes: 'Laporan valid',
        },
        photos: [],
      },
    };
    expect(isValidOfflineReport(draft)).toBe(true);
  });

  it('menolak draf tanpa district_id', () => {
    const draft = {
      client_uuid: 'uuid',
      payload: {
        form: {
          report_type: 'pest',
          latitude: -8.17,
          longitude: 113.71,
          notes: 'tanpa kecamatan',
        },
      },
    };
    expect(isValidOfflineReport(draft)).toBe(false);
  });

  it('menolak latitude di luar rentang (200)', () => {
    const draft = {
      client_uuid: 'uuid',
      payload: {
        form: {
          report_type: 'pest',
          district_id: 1,
          latitude: 200,
          longitude: 113.71,
          notes: 'lat 200',
        },
      },
    };
    expect(isValidOfflineReport(draft)).toBe(false);
  });

  it('menolak notes lebih dari 5000 karakter', () => {
    const draft = {
      client_uuid: 'uuid',
      payload: {
        form: {
          report_type: 'pest',
          district_id: 1,
          latitude: null,
          longitude: null,
          notes: 'a'.repeat(6000),
        },
      },
    };
    expect(isValidOfflineReport(draft)).toBe(false);
  });
});

describe('normalizeReportFormPayload', () => {
  it('melakukan trim dan potong panjang', () => {
    const normalized = normalizeReportFormPayload({
      location_name: '  lokasi panjang  ',
      address_detail: '  ' + 'b'.repeat(400) + '  ',
      notes: '  catatan  ',
    } as Partial<ReportFormPayload>);
    expect(normalized.location_name).toBe('lokasi panjang');
    expect((normalized.address_detail as string).length).toBe(300);
    expect(normalized.notes).toBe('catatan');
  });
});