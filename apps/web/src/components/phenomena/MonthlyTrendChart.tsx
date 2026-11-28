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
import { Table, LineChart as ChartIcon, Info } from 'lucide-react';
import { getPhenomenaTrend, type PhenomenonTrend, type PhenomenaParams } from '../../lib/api';
import { isSuppressed, safeNum, useChartColors } from '../../lib/phenomenaCharts';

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

  const hasData = useMemo(() => {
    return chartData.some((d) => d.total > 0 || d.previousTotal > 0 || d.isSuppressedMonth);
  }, [chartData]);

  const selectedMonthName = selectedMonth ? MONTH_LABELS[Number(selectedMonth) - 1] : undefined;

  return (
    <figure
      className="flex flex-col rounded-xl border border-garis bg-panel shadow-sm"
      role="img"
      aria-label="Grafik Tren Bulanan Jumlah Laporan per Domain"
    >
      <figcaption className="flex items-center justify-between border-b border-garis p-3.5">
        <div>
          <h2 className="text-sm font-bold text-tinta">
            Tren Bulanan Laporan per Domain ({params.year ?? new Date().getFullYear()})
          </h2>
          <p className="text-[11px] text-tinta3">
            Jumlah laporan per domain Jan–Des bertumpuk vs garis tipis tahun lalu sebagai pembanding.
          </p>
        </div>
        <button
          type="button"
          onClick={() => setShowTable((prev) => !prev)}
          className="inline-flex items-center gap-1.5 rounded-lg border border-garis bg-panel2 px-2.5 py-1 text-xs font-semibold text-tinta3 hover:text-tinta"
          title="Alihkan tampilan grafik / tabel data"
        >
          {showTable ? <ChartIcon size={13} aria-hidden="true" /> : <Table size={13} aria-hidden="true" />}
          <span>{showTable ? 'Grafik' : 'Tabel'}</span>
        </button>
      </figcaption>

      <div className="p-4">
        {isLoading ? (
          <div className="flex h-72 items-center justify-center text-xs text-tinta3">
            Memuat tren data bulanan...
          </div>
        ) : isError ? (
          <div className="flex h-72 items-center justify-center text-xs text-chip-ditolak-fg">
            Gagal memuat data tren.
          </div>
        ) : !hasData ? (
          <div className="flex h-72 flex-col items-center justify-center rounded-lg border border-dashed border-garis bg-panel2/40 text-center p-4">
            <Info size={28} className="text-tinta3 mb-2" aria-hidden="true" />
            <p className="text-xs font-semibold text-tinta">Belum Ada Riwayat Laporan untuk Tahun Ini</p>
            <p className="text-[11px] text-tinta3 max-w-xs mt-1">
              Data tren bulanan akan muncul secara otomatis ketika laporan lapangan diverifikasi.
            </p>
          </div>
        ) : showTable ? (
          <div className="overflow-x-auto">
            <table className="w-full min-w-[600px] text-left text-xs">
              <thead className="bg-panel2 text-[10px] font-bold uppercase tracking-wider text-tinta3">
                <tr>
                  <th className="px-3 py-2">Bulan</th>
                  <th className="px-2 py-2 text-right">Total</th>
                  <th className="px-2 py-2 text-right">OPT</th>
                  <th className="px-2 py-2 text-right">Irigasi</th>
                  <th className="px-2 py-2 text-right">Pupuk</th>
                  <th className="px-2 py-2 text-right">Panen</th>
                  <th className="px-2 py-2 text-right">Cuaca</th>
                  <th className="px-2 py-2 text-right">Alsintan</th>
                  <th className="px-2 py-2 text-right">Thn Lalu</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-garis">
                {chartData.map((d) => (
                  <tr
                    key={d.month}
                    className={`hover:bg-panel2/60 ${selectedMonthName === d.monthName ? 'bg-cta/10 font-bold' : ''}`}
                  >
                    <td className="px-3 py-2 font-medium">{d.monthName}</td>
                    <td className="px-2 py-2 text-right font-mono tabular-nums">{d.isSuppressedMonth ? '<3' : d.total}</td>
                    <td className="px-2 py-2 text-right font-mono tabular-nums">{d.pest}</td>
                    <td className="px-2 py-2 text-right font-mono tabular-nums">{d.irrigation}</td>
                    <td className="px-2 py-2 text-right font-mono tabular-nums">{d.fertilizer}</td>
                    <td className="px-2 py-2 text-right font-mono tabular-nums">{d.harvest}</td>
                    <td className="px-2 py-2 text-right font-mono tabular-nums">{d.weather}</td>
                    <td className="px-2 py-2 text-right font-mono tabular-nums">{d.equipment}</td>
                    <td className="px-2 py-2 text-right font-mono tabular-nums text-tinta3">{d.previousTotal}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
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
      </div>
    </figure>
  );
}
