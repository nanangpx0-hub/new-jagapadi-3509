import { useState, useMemo } from 'react';
import { useQuery } from '@tanstack/react-query';
import {
  ResponsiveContainer,
  ComposedChart,
  Area,
  Line,
  XAxis,
  YAxis,
  CartesianGrid,
  Tooltip,
  Legend,
  ReferenceLine,
} from 'recharts';
import { Table as TableIcon, LineChart as ChartIcon, Info } from 'lucide-react';
import { getPhenomenaTrend, type PhenomenonTrend, type PhenomenaParams } from '../../lib/api';
import { isSuppressed, safeNum, useChartColors } from '../../lib/phenomenaCharts';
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

interface MonthlyTrendChartProps {
  params: PhenomenaParams;
  selectedMonth?: string;
  isPrint?: boolean;
}

const MONTH_LABELS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

export function MonthlyTrendChart({ params, selectedMonth, isPrint = false }: MonthlyTrendChartProps) {
  const colors = useChartColors();
  const [showTable, setShowTable] = useState(false);

  const { data: trendData, isLoading, isError } = useQuery<PhenomenonTrend>({
    queryKey: ['phenomena-trend', params.year, params.commodity, params.district_id, params.include_submitted],
    queryFn: () => getPhenomenaTrend({
      year: params.year,
      commodity: params.commodity,
      district_id: params.district_id,
      include_submitted: params.include_submitted,
    }),
  });

  const chartData = useMemo(() => {
    if (!trendData?.months) return [];
    return trendData.months.map((m, idx) => {
      const prevM = trendData.previous_year?.[idx];
      const prevTotal = prevM && !isSuppressed(prevM.total) ? (safeNum(prevM.total) ?? 0) : 0;

      return {
        month: m.month,
        monthName: MONTH_LABELS[m.month - 1] ?? `Bln ${m.month}`,
        total: isSuppressed(m.total) ? 0 : (safeNum(m.total) ?? 0),
        pest: isSuppressed(m.pest) ? 0 : (safeNum(m.pest) ?? 0),
        irrigation: isSuppressed(m.irrigation) ? 0 : (safeNum(m.irrigation) ?? 0),
        fertilizer: isSuppressed(m.fertilizer) ? 0 : (safeNum(m.fertilizer) ?? 0),
        harvest: isSuppressed(m.harvest) ? 0 : (safeNum(m.harvest) ?? 0),
        weather: isSuppressed(m.weather) ? 0 : (safeNum(m.weather) ?? 0),
        equipment: isSuppressed(m.equipment) ? 0 : (safeNum(m.equipment) ?? 0),
        previousTotal: prevTotal,
        isSuppressedMonth: isSuppressed(m.total),
      };
    });
  }, [trendData]);

  const pager = usePagination(chartData, { disabled: isPrint });

  const hasData = useMemo(() => {
    return chartData.some((d) => d.total > 0 || d.previousTotal > 0 || d.isSuppressedMonth);
  }, [chartData]);

  const selectedMonthName = selectedMonth ? MONTH_LABELS[Number(selectedMonth) - 1] : undefined;

  return (
    <Card
      role="img"
      aria-label="Grafik Tren Bulanan Jumlah Laporan per Domain"
      className="flex flex-col rounded-xl border-garis bg-panel text-foreground shadow-sm"
    >
      <CardHeader className="flex flex-col space-y-0 border-b border-garis p-3.5">
        <div className="flex items-center justify-between gap-2">
          <div>
            <CardTitle className="text-sm font-bold leading-normal text-foreground">
              Tren Bulanan Laporan per Domain ({params.year ?? new Date().getFullYear()})
            </CardTitle>
            <CardDescription className="text-[11px] text-muted-foreground">
              Jumlah laporan per domain Jan–Des bertumpuk vs garis tipis tahun lalu sebagai pembanding.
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
            {showTable ? <ChartIcon size={13} aria-hidden="true" /> : <TableIcon size={13} aria-hidden="true" />}
            <span>{showTable ? 'Grafik' : 'Tabel'}</span>
          </Button>
        </div>
      </CardHeader>

      <CardContent className="p-4">
        {isLoading ? (
          <div className="flex h-72 items-center justify-center text-xs text-muted-foreground">
            Memuat tren data bulanan...
          </div>
        ) : isError ? (
          <div className="flex h-72 items-center justify-center text-xs text-chip-ditolak-fg">
            Gagal memuat data tren.
          </div>
        ) : !hasData ? (
          <div className="flex h-72 flex-col items-center justify-center rounded-lg border border-dashed border-border bg-muted/40 p-4 text-center">
            <Info size={28} className="mb-2 text-muted-foreground" aria-hidden="true" />
            <p className="text-xs font-semibold text-foreground">Belum Ada Riwayat Laporan untuk Tahun Ini</p>
            <p className="mt-1 max-w-xs text-[11px] text-muted-foreground">
              Data tren bulanan akan muncul secara otomatis ketika laporan lapangan diverifikasi.
            </p>
          </div>
        ) : showTable ? (
          <>
            <Table className="w-full min-w-[600px] text-left text-xs">
              <TableHeader className="bg-panel2 text-[10px] font-bold uppercase tracking-wider text-tinta3 [&_tr]:border-0">
                <TableRow className="border-0 hover:bg-transparent">
                  <TableHead className="h-auto px-3 py-2">Bulan</TableHead>
                  <TableHead className="h-auto px-2 py-2 text-right">Total</TableHead>
                  <TableHead className="h-auto px-2 py-2 text-right">OPT</TableHead>
                  <TableHead className="h-auto px-2 py-2 text-right">Irigasi</TableHead>
                  <TableHead className="h-auto px-2 py-2 text-right">Pupuk</TableHead>
                  <TableHead className="h-auto px-2 py-2 text-right">Panen</TableHead>
                  <TableHead className="h-auto px-2 py-2 text-right">Cuaca</TableHead>
                  <TableHead className="h-auto px-2 py-2 text-right">Alsintan</TableHead>
                  <TableHead className="h-auto px-2 py-2 text-right">Thn Lalu</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody className="divide-y divide-garis [&_tr]:border-0">
                {pager.pageRows.map((d) => (
                  <TableRow
                    key={d.month}
                    className={`border-0 hover:bg-muted/50 ${selectedMonthName === d.monthName ? 'bg-cta/10 font-bold' : ''}`}
                  >
                    <TableCell className="px-3 py-2 font-medium">{d.monthName}</TableCell>
                    <TableCell className="px-2 py-2 text-right font-mono tabular-nums">{d.isSuppressedMonth ? '<3' : d.total}</TableCell>
                    <TableCell className="px-2 py-2 text-right font-mono tabular-nums">{d.pest}</TableCell>
                    <TableCell className="px-2 py-2 text-right font-mono tabular-nums">{d.irrigation}</TableCell>
                    <TableCell className="px-2 py-2 text-right font-mono tabular-nums">{d.fertilizer}</TableCell>
                    <TableCell className="px-2 py-2 text-right font-mono tabular-nums">{d.harvest}</TableCell>
                    <TableCell className="px-2 py-2 text-right font-mono tabular-nums">{d.weather}</TableCell>
                    <TableCell className="px-2 py-2 text-right font-mono tabular-nums">{d.equipment}</TableCell>
                    <TableCell className="px-2 py-2 text-right font-mono tabular-nums text-muted-foreground">{d.previousTotal}</TableCell>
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
          <div className="h-72 w-full">
            <ResponsiveContainer width="100%" height="100%">
              <ComposedChart data={chartData} margin={{ top: 10, right: 10, left: -20, bottom: 0 }}>
                <CartesianGrid strokeDasharray="3 3" stroke={colors.grid} />
                <XAxis
                  dataKey="monthName"
                  stroke={colors.muted}
                  tick={{ fontSize: 11, fill: colors.muted }}
                />
                <YAxis
                  stroke={colors.muted}
                  tick={{ fontSize: 11, fill: colors.muted }}
                  allowDecimals={false}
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
                          {label} {params.year}
                        </p>
                        <div className="space-y-1">
                          {payload.map((entry) => (
                            <div key={entry.name} className="flex items-center justify-between gap-3 text-[11px]">
                              <span className="flex items-center gap-1.5" style={{ color: entry.color }}>
                                <span className="h-2 w-2 rounded-full" style={{ backgroundColor: entry.color }} />
                                <span>{entry.name}:</span>
                              </span>
                              <span className="font-mono font-bold">{entry.value}</span>
                            </div>
                          ))}
                        </div>
                      </div>
                    );
                  }}
                />
                <Legend
                  wrapperStyle={{ fontSize: '11px', paddingTop: '8px' }}
                  iconType="circle"
                />
                {selectedMonthName && (
                  <ReferenceLine
                    x={selectedMonthName}
                    stroke={colors.secondary}
                    strokeWidth={2}
                    strokeDasharray="3 3"
                    label={{ value: 'Bulan Aktif', position: 'top', fill: colors.secondary, fontSize: 10 }}
                  />
                )}
                {/* 6 domain bertumpuk */}
                <Area
                  type="monotone"
                  dataKey="pest"
                  name="OPT"
                  stackId="domain"
                  stroke={colors.domains.pest}
                  fill={colors.domains.pest}
                  fillOpacity={0.6}
                  isAnimationActive={!isPrint}
                />
                <Area
                  type="monotone"
                  dataKey="irrigation"
                  name="Irigasi"
                  stackId="domain"
                  stroke={colors.domains.irrigation}
                  fill={colors.domains.irrigation}
                  fillOpacity={0.6}
                  isAnimationActive={!isPrint}
                />
                <Area
                  type="monotone"
                  dataKey="fertilizer"
                  name="Pupuk"
                  stackId="domain"
                  stroke={colors.domains.fertilizer}
                  fill={colors.domains.fertilizer}
                  fillOpacity={0.6}
                  isAnimationActive={!isPrint}
                />
                <Area
                  type="monotone"
                  dataKey="harvest"
                  name="Panen"
                  stackId="domain"
                  stroke={colors.domains.harvest}
                  fill={colors.domains.harvest}
                  fillOpacity={0.6}
                  isAnimationActive={!isPrint}
                />
                <Area
                  type="monotone"
                  dataKey="weather"
                  name="Cuaca"
                  stackId="domain"
                  stroke={colors.domains.weather}
                  fill={colors.domains.weather}
                  fillOpacity={0.6}
                  isAnimationActive={!isPrint}
                />
                <Area
                  type="monotone"
                  dataKey="equipment"
                  name="Alsintan"
                  stackId="domain"
                  stroke={colors.domains.equipment}
                  fill={colors.domains.equipment}
                  fillOpacity={0.6}
                  isAnimationActive={!isPrint}
                />
                {/* Garis pembanding tahun lalu */}
                <Line
                  type="monotone"
                  dataKey="previousTotal"
                  name="Tahun Lalu (Total)"
                  stroke={colors.muted}
                  strokeWidth={1.5}
                  strokeDasharray="4 4"
                  dot={false}
                  isAnimationActive={!isPrint}
                />
              </ComposedChart>
            </ResponsiveContainer>
          </div>
        )}
      </CardContent>
    </Card>
  );
}
