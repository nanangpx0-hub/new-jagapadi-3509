import { useState, useMemo } from 'react';
import {
  ResponsiveContainer,
  BarChart,
  Bar,
  XAxis,
  YAxis,
  CartesianGrid,
  Tooltip,
  Legend,
} from 'recharts';
import { Table as TableIcon, BarChart2, Info, TriangleAlert } from 'lucide-react';
import type { PhenomenonSummary } from '../../lib/api';
import { buildKsaGapData, useChartColors } from '../../lib/phenomenaCharts';
import { usePagination } from '@/hooks/usePagination';
import { cn } from '@/lib/utils';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
  Card,
  CardHeader,
  CardTitle,
  CardDescription,
  CardContent,
} from '@/components/ui/card';
import {
  Table,
  TableHeader,
  TableBody,
  TableRow,
  TableHead,
  TableCell,
} from '@/components/ui/table';
import { TablePagination } from '@/components/ui/table-pagination';

interface KsaGapChartProps {
  summary: PhenomenonSummary;
  isPrint?: boolean;
}

function num(val: number | string | null | undefined, digits = 2): string {
  if (val === null || val === undefined) return '—';
  if (typeof val === 'string') return val;
  return val.toLocaleString('id-ID', { minimumFractionDigits: digits, maximumFractionDigits: digits });
}

export function KsaGapChart({ summary, isPrint = false }: KsaGapChartProps) {
  const colors = useChartColors();
  const [showTable, setShowTable] = useState(false);

  const data = useMemo(() => {
    return buildKsaGapData(summary.matrix);
  }, [summary.matrix]);

  const pager = usePagination(data, { disabled: isPrint });
  const crosscheckPager = usePagination(summary.ksa_crosscheck, { disabled: isPrint });

  const isEmpty = data.length === 0;

  // Dynamic height based on number of items, min 220px, max 450px
  const chartHeight = Math.min(480, Math.max(220, data.length * 32 + 60));

  return (
    <Card
      role="img"
      aria-label="Grafik Batang Perbandingan Puso KSA vs Luas Terdampak Lapangan"
      className="flex flex-col rounded-xl border-garis bg-panel text-foreground shadow-sm"
    >
      <CardHeader className="flex flex-col space-y-0 border-b border-garis p-3.5">
        <div className="flex items-center justify-between gap-2">
          <div>
            <CardTitle className="text-sm font-bold leading-normal text-foreground">
              Puso KSA vs Terdampak Lapangan (Ha)
            </CardTitle>
            <CardDescription className="text-[11px] text-muted-foreground">
              Perbandingan estimasi puso KSA vs luas terdampak lapangan terverifikasi (diurutkan selisih terbesar).
            </CardDescription>
          </div>
          <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={() => setShowTable((prev) => !prev)}
            title="Alihkan tampilan grafik / tabel data"
            className="h-auto gap-1.5 rounded-lg border-garis bg-panel2 px-2.5 py-1 text-xs font-semibold text-tinta3 hover:bg-panel2 hover:text-tinta"
          >
            {showTable ? <BarChart2 size={13} aria-hidden="true" /> : <TableIcon size={13} aria-hidden="true" />}
            <span>{showTable ? 'Grafik' : 'Tabel'}</span>
          </Button>
        </div>
      </CardHeader>

      <CardContent className="p-4">
        {isEmpty ? (
          <div className="flex h-56 flex-col items-center justify-center rounded-lg border border-dashed border-border bg-muted/40 p-4 text-center">
            <Info size={28} className="mb-2 text-muted-foreground" aria-hidden="true" />
            <p className="text-xs font-semibold text-foreground">Tidak Ada Selisih Signifikan KSA &amp; Lapangan</p>
            <p className="mt-1 max-w-xs text-[11px] text-muted-foreground">
              Tidak ada kecamatan dengan angka puso KSA &gt; 0 atau luas terdampak lapangan &gt; 0 pada periode ini.
            </p>
          </div>
        ) : showTable ? (
          <>
            <Table className="w-full text-left text-xs">
              <TableHeader className="bg-panel2 text-[10px] font-bold uppercase tracking-wider text-tinta3 [&_tr]:border-0">
                <TableRow className="border-0 hover:bg-transparent">
                  <TableHead className="h-auto px-3 py-2">Kecamatan</TableHead>
                  <TableHead className="h-auto px-3 py-2 text-right">Puso KSA (Ha)</TableHead>
                  <TableHead className="h-auto px-3 py-2 text-right">Lapangan (Ha)</TableHead>
                  <TableHead className="h-auto px-3 py-2 text-right">Selisih Gap</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody className="divide-y divide-garis [&_tr]:border-0">
                {pager.pageRows.map((item) => (
                  <TableRow key={item.district_id} className="border-0 hover:bg-muted/50">
                    <TableCell className="px-3 py-2 font-medium">
                      <span className="mr-1 font-mono text-[10px] text-muted-foreground">{item.district_code}</span>
                      {item.district_name}
                    </TableCell>
                    <TableCell className="px-3 py-2 text-right font-mono tabular-nums text-red-600 dark:text-red-400">
                      {num(item.ksa_puso_ha, 2)}
                    </TableCell>
                    <TableCell className="px-3 py-2 text-right font-mono tabular-nums text-emerald-600 dark:text-emerald-400">
                      {item.isSuppressed ? '<3' : num(item.field_ha, 2)}
                    </TableCell>
                    <TableCell className="px-3 py-2 text-right font-mono font-bold tabular-nums">
                      {num(item.gap, 2)} Ha
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
            {!isPrint && pager.total > 0 && (
              <TablePagination
                page={pager.page}
                pageCount={pager.pageCount}
                total={pager.total}
                pageSize={pager.pageSize}
                onPageChange={pager.setPage}
                onPageSizeChange={pager.setPageSize}
                itemLabel="baris"
              />
            )}
          </>
        ) : (
          <div style={{ height: `${chartHeight}px` }} className="w-full">
            <ResponsiveContainer width="100%" height="100%">
              <BarChart
                layout="vertical"
                data={data}
                margin={{ top: 10, right: 20, left: 20, bottom: 0 }}
              >
                <CartesianGrid strokeDasharray="3 3" stroke={colors.grid} />
                <XAxis
                  type="number"
                  stroke={colors.muted}
                  tick={{ fontSize: 11, fill: colors.muted }}
                  unit=" Ha"
                />
                <YAxis
                  type="category"
                  dataKey="district_name"
                  stroke={colors.muted}
                  tick={{ fontSize: 11, fill: colors.muted }}
                  width={90}
                />
                <Tooltip
                  content={({ active, payload, label }) => {
                    if (!active || !payload?.length) return null;
                    return (
                      <div
                        className="rounded-lg border px-3 py-2 shadow-md text-xs font-medium"
                        style={{
                          backgroundColor: colors.panel,
                          borderColor: colors.border,
                          color: colors.text,
                        }}
                      >
                        <p className="font-bold border-b pb-1 mb-1" style={{ borderColor: colors.border }}>
                          Kecamatan {label}
                        </p>
                        {payload.map((entry) => (
                          <div key={entry.name} className="flex items-center justify-between gap-3 text-[11px]">
                            <span style={{ color: entry.color }}>{entry.name}:</span>
                            <span className="font-mono font-bold">{entry.value} Ha</span>
                          </div>
                        ))}
                      </div>
                    );
                  }}
                />
                <Legend wrapperStyle={{ fontSize: '11px', paddingTop: '6px' }} />
                <Bar
                  dataKey="ksa_puso_ha"
                  name="Puso KSA (Ha)"
                  fill={colors.red}
                  radius={[0, 4, 4, 0]}
                  isAnimationActive={!isPrint}
                />
                <Bar
                  dataKey="field_ha"
                  name="Terdampak Lapangan (Ha)"
                  fill={colors.primary}
                  radius={[0, 4, 4, 0]}
                  isAnimationActive={!isPrint}
                />
              </BarChart>
            </ResponsiveContainer>
          </div>
        )}

        {/* Tabel Validasi Silang KSA yang sudah ada */}
        {(summary.ksa_crosscheck?.length ?? 0) > 0 && (
          <div className="mt-5 border-t border-garis pt-4">
            <h3 className="text-xs font-bold uppercase tracking-wider text-muted-foreground mb-2 flex items-center gap-1.5">
              <TriangleAlert size={14} className="text-red-500" aria-hidden="true" />
              <span>Detail Validasi Silang KSA vs Lapangan (Dua Arah &amp; Besaran)</span>
            </h3>
            <div className="overflow-x-auto rounded-lg border border-garis">
              <Table className="w-full min-w-[700px] text-left text-xs">
                <TableHeader className="bg-panel2 text-[10px] font-bold uppercase tracking-wider text-tinta3 [&_tr]:border-0">
                  <TableRow className="border-0 hover:bg-transparent">
                    <TableHead className="h-auto px-3 py-2">Kecamatan</TableHead>
                    <TableHead className="h-auto px-2 py-2">Tipe Anomali</TableHead>
                    <TableHead className="h-auto px-2 py-2">Keparahan</TableHead>
                    <TableHead className="h-auto px-2 py-2 text-right">Nilai KSA</TableHead>
                    <TableHead className="h-auto px-2 py-2 text-right">Nilai Lapangan</TableHead>
                    <TableHead className="h-auto px-2 py-2">Penjelasan</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody className="divide-y divide-garis [&_tr]:border-0">
                  {crosscheckPager.pageRows.map((item, index) => (
                    <TableRow key={`${item.district_id}-${item.type}-${index}`} className="border-0 hover:bg-muted/50">
                      <TableCell className="px-3 py-2 font-semibold text-foreground">
                        <span className="font-mono text-[10px] text-muted-foreground">{item.district_code}</span> {item.district_name}
                      </TableCell>
                      <TableCell className="px-2 py-2 font-mono text-[11px]">{item.type}</TableCell>
                      <TableCell className="px-2 py-2">
                        <Badge
                          variant="outline"
                          className={cn(
                            'rounded-full px-2 py-0.5 text-[10px] font-bold',
                            item.severity === 'tinggi'
                              ? 'bg-chip-ditolak-bg text-chip-ditolak-fg'
                              : item.severity === 'sedang'
                                ? 'bg-chip-warn-bg/40 text-chip-warn-fg'
                                : 'bg-chip-verifikasi-bg text-chip-verifikasi-fg',
                          )}
                        >
                          {item.severity}
                        </Badge>
                      </TableCell>
                      <TableCell className="px-2 py-2 text-right tabular-nums">{num(item.ksa_value, 2)}</TableCell>
                      <TableCell className="px-2 py-2 text-right tabular-nums">{num(item.field_value, 2)}</TableCell>
                      <TableCell className="px-2 py-2 text-muted-foreground">{item.explanation}</TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </div>
            {!isPrint && crosscheckPager.total > 0 && (
              <TablePagination
                page={crosscheckPager.page}
                pageCount={crosscheckPager.pageCount}
                total={crosscheckPager.total}
                pageSize={crosscheckPager.pageSize}
                onPageChange={crosscheckPager.setPage}
                onPageSizeChange={crosscheckPager.setPageSize}
                itemLabel="baris"
              />
            )}
            {summary.ksa_crosscheck_notes && summary.ksa_crosscheck_notes.length > 0 && (
              <p className="mt-2 text-[11px] text-muted-foreground italic">
                {summary.ksa_crosscheck_notes.join(' ')}
              </p>
            )}
          </div>
        )}
      </CardContent>
    </Card>
  );
}
