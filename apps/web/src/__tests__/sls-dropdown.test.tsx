import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { CascadingRegionSelect } from '../components/CascadingRegionSelect';

// restoreMocks:true membuat vi.fn() kehilangan implementasi, jadi mock memakai
// fungsi async biasa dan status "memuat" dikendalikan lewat objek hoisted.
const api = vi.hoisted(() => {
  const slsItem = {
    id: 21,
    district_id: 1,
    village_id: 11,
    idsls: '35090100010001',
    idsubsls: '3509010001000102',
    kdsubsls: '02',
    code: '0047',
    name: 'Dusun Krajan',
    kk: 120,
    muatan: null,
    luas: null,
  };
  const summary = {
    total_sls: 1,
    total_sls_induk: 1,
    total_kk: 120,
    total_muatan: 0,
    total_luas_ha: 0,
  };
  return {
    mode: 'immediate' as 'immediate' | 'pending',
    resolveSls: null as null | ((value: unknown) => void),
    calls: [] as Array<{ villageId: number; search?: string }>,
    slsItem,
    summary,
  };
});

vi.mock('../lib/api', () => ({
  listDistricts: async () => [
    { id: 1, code: '3509010', name: 'Kencong', latitude: null, longitude: null, villages_count: 1 },
  ],
  listVillages: async () => [
    { id: 11, district_id: 1, code: '3509010001', name: 'Kencong', fallback_radius_m: null },
  ],
  listVillageSls: (villageId: number, search?: string) => {
    api.calls.push({ villageId, search });
    if (api.mode === 'pending') {
      return new Promise((resolve) => {
        api.resolveSls = resolve;
      });
    }
    return Promise.resolve({ status: 'success', data: [api.slsItem], summary: api.summary });
  },
}));

function renderSelect(onSlsChange: (sls: unknown) => void = () => {}) {
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={queryClient}>
      <CascadingRegionSelect
        selectedDistrictId={1}
        selectedVillageId={11}
        onSlsChange={onSlsChange}
      />
    </QueryClientProvider>,
  );
}

function slsInput(): HTMLInputElement {
  return screen.getByLabelText(/Dusun \/ RW/) as HTMLInputElement;
}

describe('CascadingRegionSelect — dropdown pencarian SLS', () => {
  beforeEach(() => {
    api.mode = 'immediate';
    api.resolveSls = null;
    api.calls = [];
  });

  afterEach(() => {
    cleanup();
  });

  it('menampilkan opsi tanpa class bg-primary dan memanggil onSlsChange saat diklik', async () => {
    const onSlsChange = vi.fn();
    renderSelect(onSlsChange);

    const input = slsInput();
    expect(input.disabled).toBe(false);
    fireEvent.focus(input);

    const option = await screen.findByRole('option');
    const optionButton = option.querySelector('button');
    expect(optionButton).toBeTruthy();
    expect(optionButton?.textContent).toContain('Dusun Krajan');
    expect((optionButton?.className ?? '').includes('bg-primary')).toBe(false);
    expect((optionButton?.className ?? '').includes('text-tinta')).toBe(true);

    if (!optionButton) throw new Error('Tombol opsi SLS tidak ditemukan');
    fireEvent.click(optionButton);
    expect(onSlsChange).toHaveBeenCalledTimes(1);
    expect(onSlsChange).toHaveBeenCalledWith(api.slsItem);
  });

  it('input tetap aktif dan menampilkan panel "Memuat SLS…" saat query berjalan', async () => {
    api.mode = 'pending';
    renderSelect(vi.fn());

    const input = slsInput();
    expect(input.disabled).toBe(false);
    fireEvent.focus(input);

    expect(await screen.findByText('Memuat SLS…')).toBeTruthy();
    expect(input.disabled).toBe(false);
    expect(api.calls.length).toBeGreaterThan(0);

    api.resolveSls?.({ status: 'success', data: [], summary: api.summary });
    await waitFor(() => {
      expect(screen.queryByText('Memuat SLS…')).toBeNull();
    });
  });
});
