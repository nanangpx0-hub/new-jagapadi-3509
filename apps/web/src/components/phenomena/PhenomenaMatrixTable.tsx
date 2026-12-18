import { useState, useMemo } from 'react';
import { ChevronDown, ChevronUp, ArrowUpDown, Eye, EyeOff } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardFooter, CardHeader } from '@/components/ui/card';
import {
  Table,
  TableBody,
  TableCell,
  TableFooter,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table';
import { TablePagination } from '@/components/ui/table-pagination';
import { usePagination } from '@/hooks/usePagination';
import type { PhenomenonMatrixRow, PhenomenonSummary } from '../../lib/api';
import { isSuppressed, safeNum } from '../../lib/phenomenaCharts';

interface MatrixTableProps {
  summary: PhenomenonSummary;
  defaultOpen?: boolean;
  isPrint?: boolean;
}

type SortField =
  | 'district_name'
  | 'total_reports'
  | 'verified_reports'
  | 'pest_count'
  | 'irrigation_count'
  | 'fertilizer_count'
  | 'harvest_count'
  | 'weather_count'
  | 'equipment_count'
  | 'affected_pest_ha'
  | 'impacted_weather_ha'
  | 'ksa_harvest_ha'
  | 'ksa_puso_ha'
  | 'avg_productivity_ton_ha'
  | 'avg_farmer_price_rp';

function num(val: number | string | null | undefined, digits = 0): string {
  if (val === null || val === undefined) return '—';
  if (typeof val === 'string') return val;
  return val.toLocaleString('id-ID', { minimumFractionDigits: digits, maximumFractionDigits: digits });
}

export function PhenomenaMatrixTable({ summary, defaultOpen = true, isPrint = false }: MatrixTableProps) {
  const [isOpen, setIsOpen] = useState(defaultOpen);
  const [hideEmpty, setHideEmpty] = useState(true);
  const [sortField, setSortField] = useState<SortField>('district_name');
  const [sortAsc, setSortAsc] = useState(true);

  const handleSort = (field: SortField) => {
    if (sortField === field) {
      setSortAsc((prev) => !prev);
    } else {
      setSortField(field);
      setSortAsc(false); // default descending for numbers
    }
  };

  const rows = useMemo(() => {
    let list = summary.matrix.filter((r) => r.district_id !== 0);

    if (hideEmpty) {
      list = list.filter((r) => {
        const total = safeNum(r.total_reports) ?? 0;
        const puso = safeNum(r.ksa_puso_ha) ?? 0;
        const harvest = safeNum(r.ksa_harvest_ha) ?? 0;
        return total > 0 || puso > 0 || harvest > 0 || isSuppressed(r.total_reports);
      });
    }

    return list.sort((a, b) => {
      const valA = a[sortField];
      const valB = b[sortField];

      if (typeof valA === 'string' && typeof valB === 'string') {
        return sortAsc ? valA.localeCompare(valB) : valB.localeCompare(valA);
      }

      const numA = safeNum(valA) ?? (sortAsc ? Infinity : -Infinity);
      const numB = safeNum(valB) ?? (sortAsc ? Infinity : -Infinity);

      return sortAsc ? numA - numB : numB - numA;
    });
  }, [summary.matrix, hideEmpty, sortField, sortAsc]);

  const rowsPager = usePagination(rows, { disabled: isPrint });

  // Max per column for heatmaps
  const colMax = useMemo(() => {
    const calcMax = (f: keyof PhenomenonMatrixRow) => {
      let max = 0;
      for (const r of summary.matrix) {
        if (r.district_id === 0) continue;
        const n = safeNum(r[f]);
        if (n && n > max) max = n;
      }
      return max > 0 ? max : 1;
    };

    return {
      total: calcMax('total_reports'),
      pest: calcMax('pest_count'),
      pestHa: calcMax('affected_pest_ha'),
      weatherHa: calcMax('impacted_weather_ha'),
      puso: calcMax('ksa_puso_ha'),
    };
  }, [summary.matrix]);

  const regency = summary.regency;

  return (
    <Card className="overflow-hidden border-garis bg-panel shadow-sm">
      <CardHeader className="flex flex-row items-center justify-between gap-2 space-y-0 border-b border-garis bg-panel2/40 p-3.5 sm:p-4">
        <Button
          type="button"
          variant="ghost"
          size="sm"
          onClick={() => setIsOpen((prev) => !prev)}
          className="h-auto gap-2 rounded-md p-0 text-left text-sm font-bold text-tinta hover:text-cta [&_svg]:size-4"
        >
          {isOpen ? <ChevronUp size={16} /> : <ChevronDown size={16} />}
          <span>Matriks Rekapitulasi per Kecamatan</span>
          <Badge variant="outline" className="rounded-full border-garis bg-panel2 px-2 py-0.5 text-[10px] font-normal text-tinta3">
            {rows.length} kecamatan tampil
          </Badge>
        </Button>

        <div className="flex items-center gap-2 text-xs">
          <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={() => setHideEmpty((prev) => !prev)}
            className={`h-auto gap-1.5 rounded-lg px-2.5 py-1 text-xs font-semibold [&_svg]:size-3.5 ${
              hideEmpty
                ? 'border-cta/40 bg-cta/10 text-cta'
                : 'border-garis bg-panel2 text-tinta3 hover:text-tinta'
            }`}
          >
            {hideEmpty ? <EyeOff size={13} /> : <Eye size={13} />}
            <span className="hidden sm:inline">Sembunyikan Kecamatan Tanpa Data</span>
            <span className="sm:hidden">Filter Kosong</span>
          </Button>
        </div>
      </CardHeader>

      {isOpen && (
        <>
          <Table className="min-w-[1200px] text-left text-xs">
            <TableHeader>
              {/* Grouped Header */}
              <TableRow className="border-b border-garis bg-panel2 text-[9px] font-bold uppercase tracking-wider text-tinta3">
                <TableHead className="sticky left-0 z-10 border-r border-garis bg-panel2 px-3 py-1.5">Wilayah</TableHead>
                <TableHead colSpan={8} className="border-r border-garis px-2 py-1.5 text-center">Jumlah Laporan Lapangan</TableHead>
                <TableHead colSpan={2} className="border-r border-garis px-2 py-1.5 text-center">Luas Terdampak (Ha)</TableHead>
                <TableHead colSpan={2} className="border-r border-garis px-2 py-1.5 text-center">Estimasi KSA (Ha)</TableHead>
                <TableHead colSpan={2} className="px-2 py-1.5 text-center">Ubinan &amp; Harga</TableHead>
              </TableRow>
              {/* Column Headers */}
              <TableRow className="border-b border-garis bg-panel2/60 text-[10px] font-bold uppercase tracking-wider text-tinta3">
                <TableHead
                  className="sticky left-0 z-10 cursor-pointer border-r border-garis bg-panel2/95 px-3 py-2 hover:text-cta"
                  onClick={() => handleSort('district_name')}
                >
                  <div className="flex items-center gap-1">
                    <span>Kecamatan</span>
                    <ArrowUpDown size={11} />
                  </div>
                </TableHead>
                <TableHead className="cursor-pointer px-2 py-2 text-right hover:text-cta" onClick={() => handleSort('total_reports')}>
                  Total
                </TableHead>
                <TableHead className="cursor-pointer px-2 py-2 text-right hover:text-cta" onClick={() => handleSort('verified_reports')}>
                  Verif
                </TableHead>
                <TableHead className="cursor-pointer px-2 py-2 text-right hover:text-cta" onClick={() => handleSort('pest_count')}>
                  OPT
                </TableHead>
                <TableHead className="cursor-pointer px-2 py-2 text-right hover:text-cta" onClick={() => handleSort('irrigation_count')}>
                  Irigasi
                </TableHead>
                <TableHead className="cursor-pointer px-2 py-2 text-right hover:text-cta" onClick={() => handleSort('fertilizer_count')}>
                  Pupuk
                </TableHead>
                <TableHead className="cursor-pointer px-2 py-2 text-right hover:text-cta" onClick={() => handleSort('harvest_count')}>
                  Panen
                </TableHead>
                <TableHead className="cursor-pointer px-2 py-2 text-right hover:text-cta" onClick={() => handleSort('weather_count')}>
                  Cuaca
                </TableHead>
                <TableHead className="cursor-pointer border-r border-garis px-2 py-2 text-right hover:text-cta" onClick={() => handleSort('equipment_count')}>
                  Alsintan
                </TableHead>
                <TableHead className="cursor-pointer px-2 py-2 text-right hover:text-cta" onClick={() => handleSort('affected_pest_ha')}>
                  OPT (Ha)
                </TableHead>
                <TableHead className="cursor-pointer border-r border-garis px-2 py-2 text-right hover:text-cta" onClick={() => handleSort('impacted_weather_ha')}>
                  Cuaca (Ha)
                </TableHead>
                <TableHead className="cursor-pointer px-2 py-2 text-right hover:text-cta" onClick={() => handleSort('ksa_harvest_ha')}>
                  Panen
                </TableHead>
                <TableHead className="cursor-pointer border-r border-garis px-2 py-2 text-right hover:text-cta" onClick={() => handleSort('ksa_puso_ha')}>
                  Puso
                </TableHead>
                <TableHead className="cursor-pointer px-2 py-2 text-right hover:text-cta" onClick={() => handleSort('avg_productivity_ton_ha')}>
                  Produktivitas
                </TableHead>
                <TableHead className="cursor-pointer px-2 py-2 text-right hover:text-cta" onClick={() => handleSort('avg_farmer_price_rp')}>
                  Harga Gabah
                </TableHead>
              </TableRow>
            </TableHeader>
            <TableBody className="divide-y divide-garis">
              {rowsPager.pageRows.map((row) => {
                const totalN = safeNum(row.total_reports) ?? 0;
                const pusoN = safeNum(row.ksa_puso_ha) ?? 0;

                // Subtle heatmap alpha
                const totalAlpha = totalN > 0 ? Math.min(0.2, (totalN / colMax.total) * 0.25) : 0;
                const pusoAlpha = pusoN > 0 ? Math.min(0.25, (pusoN / colMax.puso) * 0.3) : 0;

                return (
                  <TableRow key={row.district_id} className="transition-colors hover:bg-panel2/80">
                    <TableCell className="sticky left-0 z-1 border-r border-garis bg-panel px-3 py-2 font-semibold text-tinta">
                      <span className="mr-1 font-mono text-[10px] text-tinta3">{row.district_code}</span>
                      {row.district_name}
                    </TableCell>
                    <TableCell
                      className="px-2 py-2 text-right font-mono tabular-nums font-bold"
                      style={{ backgroundColor: totalAlpha > 0 ? `rgba(16, 185, 129, ${totalAlpha})` : undefined }}
                    >
                      {row.total_reports}
                    </TableCell>
                    <TableCell className="px-2 py-2 text-right font-mono tabular-nums">{row.verified_reports}</TableCell>
                    <TableCell className="px-2 py-2 text-right font-mono tabular-nums">{row.pest_count}</TableCell>
                    <TableCell className="px-2 py-2 text-right font-mono tabular-nums">{row.irrigation_count}</TableCell>
                    <TableCell className="px-2 py-2 text-right font-mono tabular-nums">{row.fertilizer_count}</TableCell>
                    <TableCell className="px-2 py-2 text-right font-mono tabular-nums">{row.harvest_count}</TableCell>
                    <TableCell className="px-2 py-2 text-right font-mono tabular-nums">{row.weather_count}</TableCell>
                    <TableCell className="border-r border-garis px-2 py-2 text-right font-mono tabular-nums">{row.equipment_count}</TableCell>
                    <TableCell className="px-2 py-2 text-right font-mono tabular-nums">{num(row.affected_pest_ha, 2)}</TableCell>
                    <TableCell className="border-r border-garis px-2 py-2 text-right font-mono tabular-nums">{num(row.impacted_weather_ha, 2)}</TableCell>
                    <TableCell className="px-2 py-2 text-right font-mono tabular-nums">{num(row.ksa_harvest_ha, 2)}</TableCell>
                    <TableCell
                      className="border-r border-garis px-2 py-2 text-right font-mono tabular-nums"
                      style={{ backgroundColor: pusoAlpha > 0 ? `rgba(239, 68, 68, ${pusoAlpha})` : undefined }}
                    >
                      {pusoN > 0 ? <strong className="text-red-600">{num(row.ksa_puso_ha, 2)}</strong> : '0,00'}
                    </TableCell>
                    <TableCell className="px-2 py-2 text-right font-mono tabular-nums">
                      {num(row.avg_productivity_ku_ha_gkg ?? row.avg_productivity_ton_ha, 2)}
                    </TableCell>
                    <TableCell className="px-2 py-2 text-right font-mono tabular-nums">
                      {row.avg_farmer_price_rp ? `Rp${num(row.avg_farmer_price_rp, 0)}` : '—'}
                    </TableCell>
                  </TableRow>
                );
              })}
            </TableBody>
            {/* Footer Kabupaten Jember Summary */}
            <TableFooter className="border-t-2 border-garis bg-panel2 font-bold text-tinta">
              <TableRow className="border-t-2 border-garis bg-panel2 font-bold text-tinta">
                <TableCell className="sticky left-0 z-1 border-r border-garis bg-panel2 px-3 py-2.5">
                  Kabupaten Jember (Total)
                </TableCell>
                <TableCell className="px-2 py-2.5 text-right font-mono tabular-nums">{regency.total_reports}</TableCell>
                <TableCell className="px-2 py-2.5 text-right font-mono tabular-nums">{regency.verified_reports}</TableCell>
                <TableCell className="px-2 py-2.5 text-right font-mono tabular-nums">{regency.pest_count}</TableCell>
                <TableCell className="px-2 py-2.5 text-right font-mono tabular-nums">{regency.irrigation_count}</TableCell>
                <TableCell className="px-2 py-2.5 text-right font-mono tabular-nums">{regency.fertilizer_count}</TableCell>
                <TableCell className="px-2 py-2.5 text-right font-mono tabular-nums">{regency.harvest_count}</TableCell>
                <TableCell className="px-2 py-2.5 text-right font-mono tabular-nums">{regency.weather_count}</TableCell>
                <TableCell className="border-r border-garis px-2 py-2.5 text-right font-mono tabular-nums">{regency.equipment_count}</TableCell>
                <TableCell className="px-2 py-2.5 text-right font-mono tabular-nums">{num(regency.affected_pest_ha, 2)}</TableCell>
                <TableCell className="border-r border-garis px-2 py-2.5 text-right font-mono tabular-nums">{num(regency.impacted_weather_ha, 2)}</TableCell>
                <TableCell className="px-2 py-2.5 text-right font-mono tabular-nums">{num(regency.ksa_harvest_ha, 2)}</TableCell>
                <TableCell className="border-r border-garis px-2 py-2.5 text-right font-mono tabular-nums">{num(regency.ksa_puso_ha, 2)}</TableCell>
                <TableCell className="px-2 py-2.5 text-right font-mono tabular-nums">
                  {num(regency.avg_productivity_ku_ha_gkg ?? regency.avg_productivity_ton_ha, 2)}
                </TableCell>
                <TableCell className="px-2 py-2.5 text-right font-mono tabular-nums">
                  {regency.avg_farmer_price_rp ? `Rp${num(regency.avg_farmer_price_rp, 0)}` : '—'}
                </TableCell>
              </TableRow>
            </TableFooter>
          </Table>
          {!isPrint && rowsPager.total > 0 && (
            <TablePagination
              page={rowsPager.page}
              pageCount={rowsPager.pageCount}
              total={rowsPager.total}
              pageSize={rowsPager.pageSize}
              onPageChange={rowsPager.setPage}
              onPageSizeChange={rowsPager.setPageSize}
              itemLabel="kecamatan"
            />
          )}

          <CardFooter className="block space-y-1 border-t border-garis bg-panel2/20 p-3 text-[11px] text-tinta3">
            <p>
              <strong>Metodologi Area:</strong> Luas mentah: {num(summary.raw_sum_ha, 2)} Ha · Luas setelah deduplikasi: <strong>{num(summary.dedup_ha, 2)} Ha</strong>
            </p>
            {summary.ksa_level_note && (
              <p className="italic">
                <strong>Catatan KSA:</strong> {summary.ksa_level_note}
              </p>
            )}
          </CardFooter>
        </>
      )}
    </Card>
  );
}
