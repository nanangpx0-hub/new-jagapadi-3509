import { afterEach, describe, expect, it, vi } from 'vitest';
import { createReportWithPhotos } from '../lib/api';

describe('createReportWithPhotos', () => {
  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('menyertakan event_date pada FormData yang dikirim ke /api/reports', async () => {
    const fetchMock = vi.fn().mockResolvedValue(
      new Response(
        JSON.stringify({
          status: 'ok',
          data: {
            id: 101,
            report_number: 'LAP-2026-0101',
            report_type: 'pest',
            status: 'Submitted',
            report_date: '2026-09-16',
            event_date: '2026-09-15',
            district_id: 1,
          },
        }),
        { status: 201, headers: { 'Content-Type': 'application/json' } },
      ),
    );

    vi.stubGlobal('fetch', fetchMock);

    const photo = new File(['dummy-image'], 'bukti.jpg', { type: 'image/jpeg' });
    await createReportWithPhotos(
      {
        report_type: 'pest',
        action: 'submit',
        report_date: '2026-09-16',
        event_date: '2026-09-15',
        district_id: 1,
        commodity: 'padi',
      },
      [photo],
    );

    expect(fetchMock).toHaveBeenCalledTimes(1);
    const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit];
    expect(url).toBe('/api/reports');
    expect(init.method).toBe('POST');
    expect(init.body).toBeInstanceOf(FormData);

    const form = init.body as FormData;
    expect(form.get('event_date')).toBe('2026-09-15');
    expect(form.get('report_date')).toBe('2026-09-16');
    expect(form.get('district_id')).toBe('1');
    expect(form.getAll('photos[]')).toHaveLength(1);
  });
});
