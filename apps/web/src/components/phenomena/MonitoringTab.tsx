import React, { useMemo, useState } from 'react';
import {
  BarChart,
  Bar,
  XAxis,
  YAxis,
  CartesianGrid,
  Tooltip,
  ResponsiveContainer,
  Legend,
} from 'recharts';
import {
  MapPinned,
  ShieldCheck,
  Clock3,
  Activity,
  Table as TableIcon,
  BarChart2,
  AlertTriangle,
  Loader2,
  CheckCircle2,
} from 'lucide-react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { TablePagination } from '@/components/ui/table-pagination';
import { usePagination } from '@/hooks/usePagination';
import { KpiCard } from '../KpiCard';
import { Panel } from '../Panel';
import { EmptyState } from '../EmptyState';
import { useChartColors, safeNum, formatMetric } from '../../lib/phenomenaCharts';
import type { MonitoringData } from '../../lib/api';

interface MonitoringTabProps {
  data?: MonitoringData;
  isLoading: boolean;
  isError: boolean;
  prefersReducedMotion?: boolean;
}

export const MonitoringTab: React.FC<MonitoringTabProps> = ({
  data,
  isLoading,
  isError,
  prefersReducedMotion = false,
}) => {
  const [showBacklogTable, setShowBacklogTable] = useState(false);
  const [showLagTable, setShowLagTable] = useState(false);
  const colors = useChartColors();

  const kecamatan = data?.kecamatan;

  const backlogDistricts = useMemo(
    () =>
      (kecamatan ?? [])
        .filter((k) => k.backlog_submitted > 0)
        .sort((a, b) => b.backlog_submitted - a.backlog_submitted)
        .map((k) => ({
          name: k.district_name,
          code: k.district_code,
          backlog: k.backlog_submitted,
          laporan: k.jumlah_laporan,
        })),
    [kecamatan],
  );

  const lagDistricts = useMemo(
    () =>
      (kecamatan ?? [])
        .filter((k) => k.jumlah_laporan > 0)
        .sort(
          (a, b) =>
            (safeNum(b.median_lag_verifikasi_hari) ?? 0) - (safeNum(a.median_lag_verifikasi_hari) ?? 0),
        )
        .slice(0, 15)
        .map((k) => ({
          name: k.district_name,
          lagLapor: safeNum(k.median_lag_lapor_hari) ?? 0,
          lagVerifikasi: safeNum(k.median_lag_verifikasi_hari) ?? 0,
        })),
    [kecamatan],
  );

  const backlogPager = usePagination(backlogDistricts);
  const lagPager = usePagination(lagDistricts);
  const kecamatanPager = usePagination(kecamatan);

  if (isLoading) {
    return (
      <div className="flex h-64 items-center justify-center">
        <Loader2 size={32} className="animate-spin text-tinta3" />
      </div>
    );
  }

  if (isError || !data) {
    return (
      <Panel title="Monitoring Lapangan" bodyClassName="p-5">
        <Alert variant="destructive" className="rounded-md border-0 bg-transparent p-0 text-sm font-semibold text-chip-ditolak-fg">
          <AlertDescription className="text-sm font-semibold text-chip-ditolak-fg">
            Gagal memuat data monitoring petugas lapangan.
          </AlertDescription>
        </Alert>
      </Panel>
    );
  }

  const { ringkasan } = data;

  return (
    <div className="space-y-6">
      {/* 4 KPI Cards */}
      <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
        <KpiCard
          label="Kecamatan Terlapor"
          value={`${formatMetric(ringkasan.persen_kecamatan_terlapor, 1)}%`}
          icon={MapPinned}
          tone="blue"
        />
        <KpiCard
          label="Laporan Terverifikasi"
          value={`${formatMetric(ringkasan.persen_laporan_terverifikasi, 1)}%`}
          icon={ShieldCheck}
          tone="green"
        />
        <KpiCard
          label="Median Lag Verifikasi"
          value={`${formatMetric(ringkasan.median_lag_verifikasi_hari, 1)} hari`}
          icon={Clock3}
          tone="blue"
        />
        <KpiCard
          label="Total Backlog Verifikasi"
          value={String(ringkasan.total_backlog ?? '0')}
          icon={Activity}
          tone={ringkasan.total_backlog > 0 ? 'amber' : 'green'}
        />
      </div>

      {/* Visual Charts Grid */}
      <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
        {/* Chart 1: Backlog Verifikasi per Kecamatan */}
        <Panel
          title="Backlog Verifikasi per Kecamatan"
          actions={
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={() => setShowBacklogTable(!showBacklogTable)}
              className="h-auto gap-1.5 rounded-md border-garis bg-panel px-2.5 py-1 text-xs font-semibold text-tinta2 shadow-none hover:bg-panel2 md:text-xs [&_svg]:size-[13px]"
              aria-label={showBacklogTable ? 'Tampilkan grafik backlog' : 'Tampilkan tabel backlog'}
            >
              {showBacklogTable ? <BarChart2 size={13} /> : <TableIcon size={13} />}
              <span>{showBacklogTable ? 'Lihat Grafik' : 'Lihat Tabel'}</span>
            </Button>
          }
          bodyClassName="p-5"
        >
          {backlogDistricts.length === 0 ? (
            <EmptyState
              icon={CheckCircle2}
              title="Tidak Ada Backlog"
              description="Semua laporan fenomena masuk telah selesai diverifikasi oleh verifikator."
            />
          ) : showBacklogTable ? (
            <div className="overflow-x-auto">
              <Table className="text-left text-xs">
                <TableHeader className="bg-panel2 text-[10px] font-bold uppercase tracking-wider text-tinta3">
                  <TableRow>
                    <TableHead className="px-3 py-2">Kecamatan</TableHead>
                    <TableHead className="px-3 py-2 text-right">Backlog Diajukan</TableHead>
                    <TableHead className="px-3 py-2 text-right">Total Laporan</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody className="divide-y divide-garis">
                  {backlogPager.pageRows.map((d) => (
                    <TableRow key={d.code}>
                      <TableCell className="px-3 py-1.5 font-medium">{d.name}</TableCell>
                      <TableCell className="px-3 py-1.5 text-right font-bold text-amber-600 dark:text-amber-400">
                        {d.backlog}
                      </TableCell>
                      <TableCell className="px-3 py-1.5 text-right">{d.laporan}</TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
              {backlogPager.total > 0 && (
                <TablePagination
                  page={backlogPager.page}
                  pageCount={backlogPager.pageCount}
                  total={backlogPager.total}
                  pageSize={backlogPager.pageSize}
                  onPageChange={backlogPager.setPage}
                  onPageSizeChange={backlogPager.setPageSize}
                  itemLabel="kecamatan"
                />
              )}
            </div>
          ) : (
            <figure
              role="img"
              aria-label={`Grafik batang backlog verifikasi untuk ${backlogDistricts.length} kecamatan.`}
              className="h-72 w-full"
            >
              <figcaption className="sr-only">
                Backlog verifikasi per kecamatan, menampilkan jumlah laporan yang belum diverifikasi.
              </figcaption>
              <ResponsiveContainer width="100%" height="100%">
                <BarChart
                  data={backlogDistricts}
                  layout="vertical"
                  margin={{ top: 10, right: 20, left: 20, bottom: 5 }}
                >
                  <CartesianGrid strokeDasharray="3 3" stroke={colors.grid} horizontal={false} />
                  <XAxis
                    type="number"
                    stroke={colors.axis}
                    fontSize={11}
                    tickLine={false}
                    allowDecimals={false}
                  />
                  <YAxis
                    type="category"
                    dataKey="name"
                    stroke={colors.axis}
                    fontSize={11}
                    tickLine={false}
                    width={100}
                  />
                  <Tooltip
                    contentStyle={{
                      backgroundColor: colors.tooltipBg,
                      borderColor: colors.tooltipBorder,
                      borderRadius: '8px',
                      fontSize: '12px',
                    }}
                    formatter={(val: unknown) => [`${val} laporan`, 'Backlog Belum Diverifikasi']}
                  />
                  <Bar
                    dataKey="backlog"
                    name="Backlog Diajukan"
                    fill="#d97706"
                    radius={[0, 4, 4, 0]}
                    isAnimationActive={!prefersReducedMotion}
                  />
                </BarChart>
              </ResponsiveContainer>
            </figure>
          )}
        </Panel>

        {/* Chart 2: Median Lag Lapor vs Lag Verifikasi */}
        <Panel
          title="Median Kecepatan (Lag Hari) per Kecamatan"
          actions={
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={() => setShowLagTable(!showLagTable)}
              className="h-auto gap-1.5 rounded-md border-garis bg-panel px-2.5 py-1 text-xs font-semibold text-tinta2 shadow-none hover:bg-panel2 md:text-xs [&_svg]:size-[13px]"
              aria-label={showLagTable ? 'Tampilkan grafik lag' : 'Tampilkan tabel lag'}
            >
              {showLagTable ? <BarChart2 size={13} /> : <TableIcon size={13} />}
              <span>{showLagTable ? 'Lihat Grafik' : 'Lihat Tabel'}</span>
            </Button>
          }
          bodyClassName="p-5"
        >
          {lagDistricts.length === 0 ? (
            <EmptyState
              icon={Clock3}
              title="Belum Ada Data Lag"
              description="Belum ada laporan lapangan yang terverifikasi untuk mengukur median lag."
            />
          ) : showLagTable ? (
            <div className="overflow-x-auto">
              <Table className="text-left text-xs">
                <TableHeader className="bg-panel2 text-[10px] font-bold uppercase tracking-wider text-tinta3">
                  <TableRow>
                    <TableHead className="px-3 py-2">Kecamatan</TableHead>
                    <TableHead className="px-3 py-2 text-right">Lag Lapor (hari)</TableHead>
                    <TableHead className="px-3 py-2 text-right">Lag Verifikasi (hari)</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody className="divide-y divide-garis">
                  {lagPager.pageRows.map((d) => (
                    <TableRow key={d.name}>
                      <TableCell className="px-3 py-1.5 font-medium">{d.name}</TableCell>
                      <TableCell className="px-3 py-1.5 text-right">{d.lagLapor.toFixed(1)}</TableCell>
                      <TableCell className="px-3 py-1.5 text-right font-semibold text-blue-600 dark:text-blue-400">
                        {d.lagVerifikasi.toFixed(1)}
                      </TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
              {lagPager.total > 0 && (
                <TablePagination
                  page={lagPager.page}
                  pageCount={lagPager.pageCount}
                  total={lagPager.total}
                  pageSize={lagPager.pageSize}
                  onPageChange={lagPager.setPage}
                  onPageSizeChange={lagPager.setPageSize}
                  itemLabel="kecamatan"
                />
              )}
            </div>
          ) : (
            <figure
              role="img"
              aria-label="Perbandingan median lag pelaporan dan lag verifikasi dalam hari per kecamatan."
              className="h-72 w-full"
            >
              <figcaption className="sr-only">
                Grafik batang median lag lapor vs lag verifikasi per kecamatan dalam satuan hari.
              </figcaption>
              <ResponsiveContainer width="100%" height="100%">
                <BarChart
                  data={lagDistricts}
                  margin={{ top: 10, right: 10, left: -10, bottom: 25 }}
                >
                  <CartesianGrid strokeDasharray="3 3" stroke={colors.grid} vertical={false} />
                  <XAxis
                    dataKey="name"
                    stroke={colors.axis}
                    fontSize={10}
                    angle={-30}
                    textAnchor="end"
                    interval={0}
                    tickLine={false}
                  />
                  <YAxis
                    stroke={colors.axis}
                    fontSize={11}
                    tickLine={false}
                    unit=" h"
                  />
                  <Tooltip
                    contentStyle={{
                      backgroundColor: colors.tooltipBg,
                      borderColor: colors.tooltipBorder,
                      borderRadius: '8px',
                      fontSize: '12px',
                    }}
                    formatter={(val: unknown) => [`${Number(val).toFixed(1)} hari`, '']}
                  />
                  <Legend
                    verticalAlign="top"
                    wrapperStyle={{ fontSize: '11px', paddingBottom: '8px' }}
                  />
                  <Bar
                    dataKey="lagLapor"
                    name="Lag Lapor (Kejadian → Lapor)"
                    fill="#3b82f6"
                    radius={[4, 4, 0, 0]}
                    isAnimationActive={!prefersReducedMotion}
                  />
                  <Bar
                    dataKey="lagVerifikasi"
                    name="Lag Verifikasi (Lapor → Verifikasi)"
                    fill="#10b981"
                    radius={[4, 4, 0, 0]}
                    isAnimationActive={!prefersReducedMotion}
                  />
                </BarChart>
              </ResponsiveContainer>
            </figure>
          )}
        </Panel>
      </div>

      {/* Monitoring per Kecamatan Table */}
      <Panel
        title="Detail Monitoring per Kecamatan"
        actions={
          <div className="flex items-center gap-3 text-xs text-tinta3">
            <span className="flex items-center gap-1.5">
              <span className="inline-block h-3 w-3 rounded bg-red-100 dark:bg-red-950/60 border border-red-300 dark:border-red-900" />
              <span>Silent (0 Laporan)</span>
            </span>
          </div>
        }
        bodyClassName="p-0"
      >
        <div className="overflow-x-auto">
          <Table className="min-w-[1000px] text-left text-xs">
            <TableHeader className="bg-panel2 text-[10px] font-bold uppercase tracking-wider text-tinta3">
              <TableRow>
                <TableHead className="px-3 py-2.5">Kecamatan</TableHead>
                <TableHead className="px-2 py-2.5 text-right">Laporan</TableHead>
                <TableHead className="px-2 py-2.5 text-right">Terverifikasi</TableHead>
                <TableHead className="px-2 py-2.5 text-right">Lag Lapor (hari)</TableHead>
                <TableHead className="px-2 py-2.5 text-right">Lag Verifikasi (hari)</TableHead>
                <TableHead className="px-2 py-2.5 text-right">Backlog</TableHead>
                <TableHead className="px-2 py-2.5 text-right">KSA Panen (Ha)</TableHead>
                <TableHead className="px-2 py-2.5 text-right">KSA Puso (Ha)</TableHead>
                <TableHead className="px-2 py-2.5">Status</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody className="divide-y divide-garis">
              {kecamatanPager.pageRows.map((row) => (
                <TableRow
                  key={row.district_id}
                  className={row.silent ? 'bg-red-50/70 dark:bg-red-950/30' : 'hover:bg-panel2/50'}
                >
                  <TableCell className="px-3 py-2 font-semibold">
                    <span className="font-mono text-[10px] text-tinta3">{row.district_code}</span>{' '}
                    {row.district_name}
                  </TableCell>
                  <TableCell className="px-2 py-2 text-right tabular-nums">{row.jumlah_laporan}</TableCell>
                  <TableCell className="px-2 py-2 text-right tabular-nums">{row.jumlah_terverifikasi}</TableCell>
                  <TableCell className="px-2 py-2 text-right tabular-nums">
                    {formatMetric(row.median_lag_lapor_hari, 1)}
                  </TableCell>
                  <TableCell className="px-2 py-2 text-right tabular-nums">
                    {formatMetric(row.median_lag_verifikasi_hari, 1)}
                  </TableCell>
                  <TableCell
                    className={`px-2 py-2 text-right tabular-nums ${
                      row.backlog_submitted > 0 ? 'font-bold text-amber-600 dark:text-amber-400' : ''
                    }`}
                  >
                    {row.backlog_submitted}
                  </TableCell>
                  <TableCell className="px-2 py-2 text-right tabular-nums">
                    {formatMetric(row.ksa_luas_panen_ha, 2)}
                  </TableCell>
                  <TableCell className="px-2 py-2 text-right tabular-nums">
                    {formatMetric(row.ksa_luas_puso_ha, 2)}
                  </TableCell>
                  <TableCell className="px-2 py-2">
                    {row.silent ? (
                      <Badge variant="outline" className="gap-1 rounded bg-red-100 px-2 py-0.5 text-[10px] font-bold text-red-700 dark:bg-red-950/80 dark:text-red-300 [&_svg]:size-[11px]">
                        <AlertTriangle size={11} /> SILENT
                      </Badge>
                    ) : (
                      <Badge variant="outline" className="rounded bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-700 dark:bg-emerald-950/80 dark:text-emerald-300">
                        Aktif
                      </Badge>
                    )}
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
        {kecamatanPager.total > 0 && (
          <TablePagination
            page={kecamatanPager.page}
            pageCount={kecamatanPager.pageCount}
            total={kecamatanPager.total}
            pageSize={kecamatanPager.pageSize}
            onPageChange={kecamatanPager.setPage}
            onPageSizeChange={kecamatanPager.setPageSize}
            itemLabel="kecamatan"
          />
        )}
      </Panel>
    </div>
  );
};
