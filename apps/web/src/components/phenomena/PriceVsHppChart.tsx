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
  ReferenceLine,
} from 'recharts';
import { Table as TableIcon, BarChart3, Info } from 'lucide-react';
import type { PhenomenonSummary } from '../../lib/api';
import { useChartColors } from '../../lib/phenomenaCharts';
import { usePagination } from '@/hooks/usePagination';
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

interface PriceVsHppChartProps {
  summary: PhenomenonSummary;
  isPrint?: boolean;
}

function num(val: number | string | null | undefined, digits = 0): string {
  if (val === null || val === undefined) return '—';
  if (typeof val === 'string') return val;
  return val.toLocaleString('id-ID', { minimumFractionDigits: digits, maximumFractionDigits: digits });
}

export function PriceVsHppChart({ summary, isPrint = false }: PriceVsHppChartProps) {
  const colors = useChartColors();
  const [showTable, setShowTable] = useState(false);

  const priceData = summary.harga_produsen;
  const items = priceData.per_kualitas ?? [];

  const pager = usePagination(priceData.per_kualitas, { disabled: isPrint });

  const chartData = useMemo(() => {
    return items.map((item) => ({
      kualitas: item.kualitas,
      harga: item.harga_rata_tertimbang ?? 0,
      hpp: item.hpp,
      volume: item.volume_kg,
      selisih_persen: item.selisih_persen,
    }));
  }, [items]);

  const totalVolume = useMemo(() => {
    return chartData.reduce((acc, curr) => acc + curr.volume, 0);
  }, [chartData]);

  const isEmpty = totalVolume === 0 || chartData.length === 0;

  return (
    <Card
      role="img"
      aria-label="Grafik Batang Perbandingan Harga Produsen Gabah vs HPP"
      className="flex flex-col rounded-xl border-garis bg-panel text-foreground shadow-sm"
    >
      <CardHeader className="flex flex-col space-y-0 border-b border-garis p-3.5">
        <div className="flex items-center justify-between gap-2">
          <div>
            <CardTitle className="text-sm font-bold leading-normal text-foreground">
              Harga Produsen vs HPP Pemerintah
            </CardTitle>
            <CardDescription className="text-[11px] text-muted-foreground">
              Harga rata-rata tertimbang petani per kualitas gabah vs Harga Pembelian Pemerintah (HPP).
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
            {showTable ? <BarChart3 size={13} aria-hidden="true" /> : <TableIcon size={13} aria-hidden="true" />}
            <span>{showTable ? 'Grafik' : 'Tabel'}</span>
          </Button>
        </div>
      </CardHeader>

      <CardContent className="p-4">
        {isEmpty ? (
          <div className="flex h-56 flex-col items-center justify-center rounded-lg border border-dashed border-border bg-muted/40 p-4 text-center">
            <Info size={28} className="mb-2 text-muted-foreground" aria-hidden="true" />
            <p className="text-xs font-semibold text-foreground">Belum Ada Transaksi Panen / Penjualan Gabah</p>
            <p className="mt-1 max-w-xs text-[11px] text-muted-foreground">
              Data harga produsen akan dihitung otomatis saat ada laporan panen berbobot volume di sistem.
            </p>
          </div>
        ) : showTable ? (
          <>
            <Table className="w-full text-left text-xs">
              <TableHeader className="bg-panel2 text-[10px] font-bold uppercase tracking-wider text-tinta3 [&_tr]:border-0">
                <TableRow className="border-0 hover:bg-transparent">
                  <TableHead className="h-auto px-3 py-2">Kualitas Gabah</TableHead>
                  <TableHead className="h-auto px-2 py-2 text-right">Harga Tertimbang</TableHead>
                  <TableHead className="h-auto px-2 py-2 text-right">Volume (kg)</TableHead>
                  <TableHead className="h-auto px-2 py-2 text-right">HPP Resmi</TableHead>
                  <TableHead className="h-auto px-2 py-2 text-right">Selisih (%)</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody className="divide-y divide-garis [&_tr]:border-0">
                {pager.pageRows.map((item) => (
                  <TableRow key={item.kualitas} className="border-0 hover:bg-muted/50">
                    <TableCell className="px-3 py-2 font-semibold text-foreground">{item.kualitas}</TableCell>
                    <TableCell className="px-2 py-2 text-right font-mono tabular-nums">
                      Rp{num(item.harga_rata_tertimbang, 0)}
                    </TableCell>
                    <TableCell className="px-2 py-2 text-right font-mono tabular-nums">{num(item.volume_kg, 0)} kg</TableCell>
                    <TableCell className="px-2 py-2 text-right font-mono tabular-nums">Rp{num(item.hpp, 0)}</TableCell>
                    <TableCell className="px-2 py-2 text-right font-mono tabular-nums font-bold">
                      {item.selisih_persen === null ? (
                        '—'
                      ) : (
                        <span className={item.selisih_persen >= 0 ? 'text-emerald-600' : 'text-red-600'}>
                          {item.selisih_persen > 0 ? '+' : ''}
                          {num(item.selisih_persen, 1)}%
                        </span>
                      )}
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
          <div className="h-64 w-full">
            <ResponsiveContainer width="100%" height="100%">
              <BarChart
                data={chartData}
                margin={{ top: 15, right: 20, left: 0, bottom: 5 }}
              >
                <CartesianGrid strokeDasharray="3 3" stroke={colors.grid} />
                <XAxis
                  dataKey="kualitas"
                  stroke={colors.muted}
                  tick={{ fontSize: 11, fill: colors.muted }}
                />
                <YAxis
                  stroke={colors.muted}
                  tick={{ fontSize: 11, fill: colors.muted }}
                  tickFormatter={(v) => `Rp${(v / 1000).toFixed(0)}k`}
                />
                <Tooltip
                  content={({ active, payload, label }) => {
                    if (!active || !payload?.length) return null;
                    const item = payload[0].payload as (typeof chartData)[0];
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
                          Kualitas: {label}
                        </p>
                        <div className="space-y-1">
                          <p className="flex justify-between gap-3 text-emerald-600 dark:text-emerald-400">
                            <span>Harga Produsen:</span>
                            <span className="font-mono font-bold">Rp{num(item.harga, 0)}/kg</span>
                          </p>
                          <p className="flex justify-between gap-3 text-amber-600 dark:text-amber-400">
                            <span>HPP Pemerintah:</span>
                            <span className="font-mono font-bold">Rp{num(item.hpp, 0)}/kg</span>
                          </p>
                          <p className="flex justify-between gap-3 text-muted-foreground text-[10px]">
                            <span>Volume Panen:</span>
                            <span className="font-mono">{num(item.volume, 0)} kg</span>
                          </p>
                        </div>
                      </div>
                    );
                  }}
                />
                <Legend wrapperStyle={{ fontSize: '11px', paddingTop: '6px' }} />
                {priceData.hpp_gabah_gkp > 0 && (
                  <ReferenceLine
                    y={priceData.hpp_gabah_gkp}
                    stroke={colors.amber}
                    strokeDasharray="4 4"
                    label={{
                      value: `HPP GKP Rp${num(priceData.hpp_gabah_gkp, 0)}`,
                      position: 'insideTopRight',
                      fill: colors.amber,
                      fontSize: 10,
                    }}
                  />
                )}
                {priceData.hpp_gabah_gkg > 0 && (
                  <ReferenceLine
                    y={priceData.hpp_gabah_gkg}
                    stroke={colors.red}
                    strokeDasharray="4 4"
                    label={{
                      value: `HPP GKG Rp${num(priceData.hpp_gabah_gkg, 0)}`,
                      position: 'insideTopRight',
                      fill: colors.red,
                      fontSize: 10,
                    }}
                  />
                )}
                <Bar
                  dataKey="harga"
                  name="Harga Petani (Rp/kg)"
                  fill={colors.primary}
                  radius={[4, 4, 0, 0]}
                  isAnimationActive={!isPrint}
                />
                <Bar
                  dataKey="hpp"
                  name="HPP Referensi (Rp/kg)"
                  fill={colors.amber}
                  radius={[4, 4, 0, 0]}
                  isAnimationActive={!isPrint}
                />
              </BarChart>
            </ResponsiveContainer>
          </div>
        )}

        {/* Existing price table */}
        <div className="mt-4 border-t border-garis pt-3">
          <div className="flex flex-wrap items-center justify-between text-[11px] text-muted-foreground">
            <span>
              HPP GKP: Rp{num(priceData.hpp_gabah_gkp, 0)}/kg · HPP GKG: Rp{num(priceData.hpp_gabah_gkg, 0)}/kg
            </span>
            <span className="font-mono">
              Total volume: {num(totalVolume, 0)} kg
            </span>
          </div>
        </div>
      </CardContent>
    </Card>
  );
}
