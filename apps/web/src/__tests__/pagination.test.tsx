import { afterEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, renderHook, screen } from '@testing-library/react';
import { usePagination } from '@/hooks/usePagination';
import { TablePagination } from '@/components/ui/table-pagination';

afterEach(cleanup);

const rows = Array.from({ length: 23 }, (_, i) => i + 1);

describe('usePagination', () => {
  it('memotong baris per halaman (default 10) dan berpindah halaman', () => {
    const { result } = renderHook(() => usePagination(rows));
    expect(result.current.pageRows).toEqual([1, 2, 3, 4, 5, 6, 7, 8, 9, 10]);
    expect(result.current.pageCount).toBe(3);
    act(() => result.current.setPage(3));
    expect(result.current.pageRows).toEqual([21, 22, 23]);
    act(() => result.current.setPage(99));
    expect(result.current.page).toBe(3);
  });

  it('mengganti ukuran halaman kembali ke halaman 1', () => {
    const { result } = renderHook(() => usePagination(rows));
    act(() => result.current.setPage(2));
    act(() => result.current.setPageSize(5));
    expect(result.current.page).toBe(1);
    expect(result.current.pageRows).toEqual([1, 2, 3, 4, 5]);
    act(() => result.current.setPageSize(100));
    expect(result.current.pageRows).toHaveLength(23);
  });

  it('menjepit halaman saat data menyusut dan menampilkan semua bila disabled', () => {
    const { result, rerender } = renderHook(({ data, off }) => usePagination(data, { disabled: off }), {
      initialProps: { data: rows as number[] | undefined, off: false },
    });
    act(() => result.current.setPage(3));
    rerender({ data: rows.slice(0, 12), off: false });
    expect(result.current.page).toBe(2);
    expect(result.current.pageRows).toEqual([11, 12]);
    rerender({ data: rows, off: true });
    expect(result.current.pageRows).toHaveLength(23);
    rerender({ data: undefined, off: false });
    expect(result.current.total).toBe(0);
    expect(result.current.pageRows).toEqual([]);
  });
});

describe('TablePagination', () => {
  it('menampilkan rentang dan memanggil handler navigasi', () => {
    const onPageChange = vi.fn();
    render(
      <TablePagination page={2} pageCount={3} total={23} pageSize={10} onPageChange={onPageChange} onPageSizeChange={() => {}} itemLabel="laporan" />,
    );
    expect(screen.getByText('11–20 dari 23 laporan')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Halaman berikutnya' }));
    fireEvent.click(screen.getByRole('button', { name: 'Halaman pertama' }));
    expect(onPageChange.mock.calls).toEqual([[3], [1]]);
    expect(screen.getByRole('combobox', { name: 'Baris per halaman' }).textContent).toContain('10');
  });

  it('menonaktifkan tombol di batas dan saat kosong', () => {
    render(<TablePagination page={1} pageCount={1} total={0} pageSize={10} onPageChange={() => {}} onPageSizeChange={() => {}} />);
    expect(screen.getByText('0–0 dari 0 baris')).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Halaman sebelumnya' })).toHaveProperty('disabled', true);
    expect(screen.getByRole('button', { name: 'Halaman terakhir' })).toHaveProperty('disabled', true);
  });
});
