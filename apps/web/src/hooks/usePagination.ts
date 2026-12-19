import { useEffect, useMemo, useState } from 'react';

/** Pilihan jumlah baris per halaman yang dipakai di seluruh tabel. */
export const PAGE_SIZE_OPTIONS = [5, 10, 100] as const;
export const DEFAULT_PAGE_SIZE = 10;

export interface ClientPagination<T> {
  /** Baris untuk halaman aktif (atau semua baris bila `disabled`). */
  pageRows: T[];
  page: number;
  pageSize: number;
  pageCount: number;
  total: number;
  setPage: (page: number) => void;
  setPageSize: (size: number) => void;
}

/**
 * Pagination sisi klien untuk tabel yang datanya sudah lengkap di memori.
 * - Halaman otomatis dijepit ke rentang valid saat jumlah baris berubah (mis. filter).
 * - Mengganti ukuran halaman kembali ke halaman 1.
 * - `disabled` (mis. mode cetak) mengembalikan semua baris tanpa dipotong.
 */
export function usePagination<T>(
  rows: readonly T[] | null | undefined,
  options: { initialPageSize?: number; disabled?: boolean } = {},
): ClientPagination<T> {
  const { initialPageSize = DEFAULT_PAGE_SIZE, disabled = false } = options;
  const [page, setPageState] = useState(1);
  const [pageSize, setPageSizeState] = useState(initialPageSize);

  const list = rows ?? [];
  const total = list.length;
  const pageCount = Math.max(1, Math.ceil(total / pageSize));
  const current = Math.min(page, pageCount);

  useEffect(() => {
    if (page > pageCount) setPageState(pageCount);
  }, [page, pageCount]);

  const pageRows = useMemo(() => {
    const source = rows ?? [];
    return disabled ? [...source] : source.slice((current - 1) * pageSize, current * pageSize);
  }, [rows, disabled, current, pageSize]);

  return {
    pageRows,
    page: current,
    pageSize,
    pageCount,
    total,
    setPage: (next) => setPageState(Math.min(Math.max(1, next), pageCount)),
    setPageSize: (size) => {
      setPageSizeState(size);
      setPageState(1);
    },
  };
}
