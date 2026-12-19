import { ChevronLeft, ChevronRight, ChevronsLeft, ChevronsRight } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { SelectField } from '@/components/ui/select-field';
import { cn } from '@/lib/utils';
import { PAGE_SIZE_OPTIONS } from '@/hooks/usePagination';

export interface TablePaginationProps {
  page: number;
  pageCount: number;
  total: number;
  pageSize: number;
  onPageChange: (page: number) => void;
  onPageSizeChange: (size: number) => void;
  /** Kata benda untuk jumlah total, mis. "laporan", "akun". Default "baris". */
  itemLabel?: string;
  pageSizeOptions?: readonly number[];
  /** Nonaktifkan tombol saat data sedang dimuat. */
  disabled?: boolean;
  className?: string;
}

/**
 * Kontrol pagination tabel bergaya shadcn: pilihan baris per halaman (5/10/100),
 * rentang "1–10 dari 57", dan tombol halaman pertama/sebelumnya/berikutnya/terakhir.
 * Dipakai baik untuk pagination sisi klien (usePagination) maupun sisi server (meta Laravel).
 * Selalu memakai kelas `no-print` agar tidak ikut tercetak.
 */
export function TablePagination({
  page,
  pageCount,
  total,
  pageSize,
  onPageChange,
  onPageSizeChange,
  itemLabel = 'baris',
  pageSizeOptions = PAGE_SIZE_OPTIONS,
  disabled = false,
  className,
}: TablePaginationProps) {
  const safeCount = Math.max(1, pageCount);
  const from = total === 0 ? 0 : (page - 1) * pageSize + 1;
  const to = Math.min(total, page * pageSize);
  const atStart = page <= 1 || disabled;
  const atEnd = page >= safeCount || disabled;

  return (
    <nav
      aria-label="Navigasi halaman tabel"
      className={cn(
        'no-print flex flex-col gap-3 border-t border-border px-3 py-3 text-sm text-muted-foreground sm:flex-row sm:items-center sm:justify-between',
        className,
      )}
    >
      <div className="flex items-center gap-2">
        <span className="whitespace-nowrap">Baris per halaman</span>
        <div className="w-20">
          <SelectField
            aria-label="Baris per halaman"
            className="h-9"
            value={pageSize}
            disabled={disabled}
            onChange={(e) => onPageSizeChange(Number(e.target.value))}
          >
            {pageSizeOptions.map((n) => (
              <option key={n} value={n}>
                {n}
              </option>
            ))}
          </SelectField>
        </div>
      </div>

      <div className="flex items-center justify-between gap-3 sm:justify-end">
        <span className="whitespace-nowrap" aria-live="polite">
          {from}–{to} dari {total} {itemLabel}
        </span>
        <div className="flex items-center gap-1">
          <Button type="button" variant="outline" size="icon-sm" aria-label="Halaman pertama" disabled={atStart} onClick={() => onPageChange(1)}>
            <ChevronsLeft />
          </Button>
          <Button type="button" variant="outline" size="icon-sm" aria-label="Halaman sebelumnya" disabled={atStart} onClick={() => onPageChange(page - 1)}>
            <ChevronLeft />
          </Button>
          <span className="min-w-[4.5rem] text-center text-foreground tabular-nums">
            {page} / {safeCount}
          </span>
          <Button type="button" variant="outline" size="icon-sm" aria-label="Halaman berikutnya" disabled={atEnd} onClick={() => onPageChange(page + 1)}>
            <ChevronRight />
          </Button>
          <Button type="button" variant="outline" size="icon-sm" aria-label="Halaman terakhir" disabled={atEnd} onClick={() => onPageChange(safeCount)}>
            <ChevronsRight />
          </Button>
        </div>
      </div>
    </nav>
  );
}
