import React, { useState } from 'react';
import { Table as TableIcon, BarChart2, Loader2, CheckCircle, AlertCircle, Target } from 'lucide-react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { TablePagination } from '@/components/ui/table-pagination';
import { usePagination } from '@/hooks/usePagination';
import { Panel } from '../Panel';
import { EmptyState } from '../EmptyState';
import { safeNum, formatMetric } from '../../lib/phenomenaCharts';
import type { AccuracyRow } from '../../lib/api';

interface AccuracyTabProps {
  data?: AccuracyRow[];
  isLoading: boolean;
  isError: boolean;
}

export const AccuracyTab: React.FC<AccuracyTabProps> = ({
  data,
  isLoading,
  isError,
}) => {
  const [showTable, setShowTable] = useState(false);
  const accuracyPager = usePagination(data);

  if (isLoading) {
    return (
      <div className="flex h-64 items-center justify-center">
        <Loader2 size={32} className="animate-spin text-tinta3" />
      </div>
    );
  }

  if (isError) {
    return (
      <Panel title="Evaluasi Akurasi — Estimasi Internal vs Rilis BPS" bodyClassName="p-5">
        <Alert variant="destructive" className="rounded-md border-0 bg-transparent p-0 text-sm font-semibold text-chip-ditolak-fg">
          <AlertDescription className="text-sm font-semibold text-chip-ditolak-fg">
            Gagal memuat data evaluasi akurasi rilis BPS.
          </AlertDescription>
        </Alert>
      </Panel>
    );
  }

  if (!data || data.length === 0) {
    return (
      <Panel title="Evaluasi Akurasi — Estimasi Internal vs Rilis BPS" bodyClassName="p-5">
        <EmptyState
          icon={Target}
          title="Belum Ada Rilis BPS"
          description="Belum ada data rilis resmi BPS (ARAM/ATAP) yang diimpor untuk filter tahun atau komoditas yang dipilih."
        />
      </Panel>
    );
  }

  return (
    <Panel
      title="Evaluasi Akurasi — Estimasi Internal vs Rilis Resmi BPS"
      actions={
        <Button
          type="button"
          variant="outline"
          size="sm"
          onClick={() => setShowTable(!showTable)}
          className="h-auto gap-1.5 rounded-md border-garis bg-panel px-2.5 py-1 text-xs font-semibold text-tinta2 shadow-none hover:bg-panel2 md:text-xs [&_svg]:size-[13px]"
          aria-label={showTable ? 'Tampilkan grafik dumbbell' : 'Tampilkan tabel akurasi'}
        >
          {showTable ? <BarChart2 size={13} /> : <TableIcon size={13} />}
          <span>{showTable ? 'Lihat Dumbbell' : 'Lihat Tabel'}</span>
        </Button>
      }
      bodyClassName="p-5"
    >
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3 text-xs text-tinta3">
        <p>
          Selisih absolut dan persentase deviasi antara model estimasi KSA internal terhadap angka rilis resmi BPS (Angka Ramalan / Angka Tetap).
        </p>
        <div className="flex items-center gap-4">
          <span className="flex items-center gap-1.5">
            <span className="inline-block h-3 w-3 rounded-full bg-blue-500" />
            <span className="font-medium text-tinta">Estimasi Internal</span>
          </span>
          <span className="flex items-center gap-1.5">
            <span className="inline-block h-3 w-3 rounded-full bg-emerald-500" />
            <span className="font-medium text-tinta">Rilis Resmi BPS</span>
          </span>
        </div>
      </div>

      {showTable ? (
        <div className="overflow-x-auto">
          <Table className="text-left text-xs">
            <TableHeader className="bg-panel2 text-[10px] font-bold uppercase tracking-wider text-tinta3">
              <TableRow>
                <TableHead className="px-3 py-2.5">Indikator</TableHead>
                <TableHead className="px-2 py-2.5">Periode / Tahun</TableHead>
                <TableHead className="px-2 py-2.5">Status Rilis</TableHead>
                <TableHead className="px-2 py-2.5 text-right">Nilai Internal</TableHead>
                <TableHead className="px-2 py-2.5 text-right">Rilis BPS</TableHead>
                <TableHead className="px-2 py-2.5 text-right">Selisih Absolut</TableHead>
                <TableHead className="px-2 py-2.5 text-right">Deviasi (%)</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody className="divide-y divide-garis">
              {accuracyPager.pageRows.map((row, idx) => {
                const diffAbs = (safeNum(row.nilai_internal) ?? 0) - (safeNum(row.nilai_bps) ?? 0);
                const diffPct = safeNum(row.selisih_persen);
                return (
                  <TableRow key={`${row.indikator}-${row.periode}-${idx}`}>
                    <TableCell className="px-3 py-2 font-semibold text-tinta">{row.indikator}</TableCell>
                    <TableCell className="px-2 py-2 text-tinta2">{row.periode} {row.tahun}</TableCell>
                    <TableCell className="px-2 py-2">
                      <Badge
                        variant="outline"
                        className={`rounded px-1.5 py-0.5 text-[10px] font-bold ${
                          row.status === 'ATAP'
                            ? 'bg-chip-verifikasi-bg text-chip-verifikasi-fg'
                            : 'bg-chip-warn-bg/40 text-chip-warn-fg'
                        }`}
                      >
                        {row.status}
                      </Badge>
                    </TableCell>
                    <TableCell className="px-2 py-2 text-right tabular-nums font-mono text-blue-600 dark:text-blue-400">
                      {formatMetric(row.nilai_internal, 2)}
                    </TableCell>
                    <TableCell className="px-2 py-2 text-right tabular-nums font-mono text-emerald-600 dark:text-emerald-400">
                      {formatMetric(row.nilai_bps, 2)}
                    </TableCell>
                    <TableCell className="px-2 py-2 text-right tabular-nums">
                      {diffAbs > 0 ? `+${diffAbs.toFixed(2)}` : diffAbs.toFixed(2)}
                    </TableCell>
                    <TableCell className="px-2 py-2 text-right tabular-nums font-bold">
                      {diffPct === null ? '—' : `${diffPct > 0 ? '+' : ''}${diffPct.toFixed(1)}%`}
                    </TableCell>
                  </TableRow>
                );
              })}
            </TableBody>
          </Table>
          {accuracyPager.total > 0 && (
            <TablePagination
              page={accuracyPager.page}
              pageCount={accuracyPager.pageCount}
              total={accuracyPager.total}
              pageSize={accuracyPager.pageSize}
              onPageChange={accuracyPager.setPage}
              onPageSizeChange={accuracyPager.setPageSize}
              itemLabel="indikator"
            />
          )}
        </div>
      ) : (
        <figure
          role="img"
          aria-label="Diagram dumbbell perbandingan estimasi internal vs rilis resmi BPS per indikator"
          className="space-y-4"
        >
          <figcaption className="sr-only">
            Visualisasi dumbbell membandingkan titik estimasi internal (biru) dengan titik rilis BPS (hijau) beserta selisih persentasenya.
          </figcaption>

          {data.map((row, index) => {
            const valInt = safeNum(row.nilai_internal) ?? 0;
            const valBps = safeNum(row.nilai_bps) ?? 0;
            const maxVal = Math.max(valInt, valBps, 1);
            const minVal = Math.min(valInt, valBps, 0);
            const range = Math.max(maxVal - minVal, 1);

            // Scale to 15% - 85% range within the SVG bar for pleasant margins
            const padRatio = 0.7;
            const posInt = 15 + ((valInt - minVal) / range) * 70 * padRatio;
            const posBps = 15 + ((valBps - minVal) / range) * 70 * padRatio;

            const diffPct = safeNum(row.selisih_persen);
            const isHighDeviation = diffPct !== null && Math.abs(diffPct) > 5;

            return (
              <Card
                key={`${row.indikator}-${row.periode}-${index}`}
                className="space-y-3 rounded-xl border border-garis bg-panel2/40 p-4 shadow-sm transition hover:bg-panel2/60"
              >
                {/* Header info */}
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <div className="flex items-center gap-2">
                    <span className="font-bold text-sm text-tinta">{row.indikator}</span>
                    <span className="text-xs text-tinta3 font-medium">
                      ({row.periode} {row.tahun})
                    </span>
                  </div>
                  <div className="flex items-center gap-2">
                    <Badge
                      variant="outline"
                      className={`rounded-full px-2 py-0.5 text-[10px] font-bold ${
                        row.status === 'ATAP'
                          ? 'bg-chip-verifikasi-bg text-chip-verifikasi-fg'
                          : 'bg-chip-warn-bg/40 text-chip-warn-fg'
                      }`}
                    >
                      {row.status}
                    </Badge>
                    <Badge
                      variant="outline"
                      className={`inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-bold tabular-nums ${
                        isHighDeviation
                          ? 'bg-amber-100 text-amber-800 dark:bg-amber-950/70 dark:text-amber-300'
                          : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-300'
                      }`}
                    >
                      {isHighDeviation ? <AlertCircle size={12} /> : <CheckCircle size={12} />}
                      Selisih: {diffPct === null ? '—' : `${diffPct > 0 ? '+' : ''}${diffPct.toFixed(1)}%`}
                    </Badge>
                  </div>
                </div>

                {/* Dumbbell Chart SVG */}
                <div className="mt-3 relative py-2">
                  <svg
                    className="w-full h-12 overflow-visible"
                    viewBox="0 0 100 24"
                    preserveAspectRatio="none"
                  >
                    {/* Background track line */}
                    <line
                      x1="5"
                      y1="12"
                      x2="95"
                      y2="12"
                      stroke="currentColor"
                      className="text-garis stroke-[1.5]"
                    />

                    {/* Dumbbell connecting bar */}
                    <line
                      x1={`${Math.min(posInt, posBps)}%`}
                      y1="12"
                      x2={`${Math.max(posInt, posBps)}%`}
                      y2="12"
                      stroke={isHighDeviation ? '#f59e0b' : '#10b981'}
                      strokeWidth="3.5"
                      strokeLinecap="round"
                    />

                    {/* Internal dot */}
                    <circle
                      cx={`${posInt}%`}
                      cy="12"
                      r="4.5"
                      className="fill-blue-500 stroke-white dark:stroke-zinc-900 stroke-2"
                    />

                    {/* BPS dot */}
                    <circle
                      cx={`${posBps}%`}
                      cy="12"
                      r="4.5"
                      className="fill-emerald-500 stroke-white dark:stroke-zinc-900 stroke-2"
                    />
                  </svg>

                  {/* Value callouts under chart */}
                  <div className="flex justify-between items-center text-xs mt-1 px-1">
                    <div className="flex items-center gap-1.5 text-blue-600 dark:text-blue-400 font-semibold">
                      <span className="h-2 w-2 rounded-full bg-blue-500" />
                      <span>Internal: {formatMetric(row.nilai_internal, 2)}</span>
                    </div>
                    <div className="flex items-center gap-1.5 text-emerald-600 dark:text-emerald-400 font-semibold">
                      <span className="h-2 w-2 rounded-full bg-emerald-500" />
                      <span>BPS: {formatMetric(row.nilai_bps, 2)}</span>
                    </div>
                  </div>
                </div>
              </Card>
            );
          })}
        </figure>
      )}
    </Panel>
  );
};
