import { useMemo, useState } from 'react';
import {
  Bar,
  BarChart,
  CartesianGrid,
  Legend,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts';
import { Panel } from '../Panel';
import { Button } from '@/components/ui/button';
import type {
  DashboardDistrictTrend,
  DashboardGranularity,
  DashboardSummaryData,
  DashboardVillageTrend,
} from '../../lib/dashboardApi';

type RegionTab = 'district' | 'village';

const GRANULARITY_OPTIONS: Array<{ value: DashboardGranularity; label: string }> = [
  { value: 'daily', label: 'Per Hari' },
  { value: 'weekly', label: 'Per Minggu' },
  { value: 'monthly', label: 'Per Bulan' },
  { value: 'yearly', label: 'Per Tahun' },
];

const CATEGORY_SERIES = [
  { key: 'hama', name: 'Hama', color: '#16A34A' },
  { key: 'alsintan', name: 'Alsintan', color: '#78716C' },
  { key: 'pupuk', name: 'Pupuk', color: '#7C3AED' },
  { key: 'bibit', name: 'Bibit', color: '#65A30D' },
  { key: 'irigasi', name: 'Irigasi', color: '#2563EB' },
  { key: 'lainnya', name: 'Lainnya', color: '#D97706' },
] as const;

function shortLabel(value: string, max = 14): string {
  return value.length > max ? `${value.slice(0, max - 1)}…` : value;
}

function EmptyState({ message }: { message: string }) {
  return (
    <div className="flex h-56 items-center justify-center rounded-md border border-dashed border-garis bg-panel2/40 px-4 text-center text-sm text-tinta2">
      {message}
    </div>
  );
}

export function ReportTrendsPanel({
  trends,
  granularity,
  onGranularityChange,
  selectedDistrictId,
  onSelectDistrict,
  isLoading = false,
}: {
  trends: DashboardSummaryData['trends'];
  granularity: DashboardGranularity;
  onGranularityChange: (g: DashboardGranularity) => void;
  selectedDistrictId: number | null;
  onSelectDistrict: (id: number | null) => void;
  isLoading?: boolean;
}) {
  const [regionTab, setRegionTab] = useState<RegionTab>('district');

  const timeData = useMemo(
    () => trends.series.map((point) => ({ ...point, labelShort: shortLabel(point.label, 10) })),
    [trends.series],
  );

  const districtData = useMemo(
    () =>
      [...trends.by_district]
        .sort((a, b) => b.total - a.total || a.district_name.localeCompare(b.district_name))
        .slice(0, 10)
        .map((d) => ({ ...d, name: shortLabel(d.district_name, 16) })),
    [trends.by_district],
  );

  const villageData = useMemo(() => {
    const filtered = selectedDistrictId
      ? trends.by_village.filter((v) => v.district_id === selectedDistrictId)
      : trends.by_village;
    return [...filtered]
      .sort((a, b) => b.total - a.total || a.village_name.localeCompare(b.village_name))
      .slice(0, 10)
      .map((v) => ({ ...v, name: shortLabel(v.village_name, 16) }));
  }, [trends.by_village, selectedDistrictId]);

  const districtRows = useMemo(
    () => [...trends.by_district].sort((a, b) => b.total - a.total || a.district_name.localeCompare(b.district_name)),
    [trends.by_district],
  );
  const villageRows = useMemo(() => {
    const filtered = selectedDistrictId
      ? trends.by_village.filter((v) => v.district_id === selectedDistrictId)
      : trends.by_village;
    return [...filtered].sort((a, b) => b.total - a.total || a.village_name.localeCompare(b.village_name));
  }, [trends.by_village, selectedDistrictId]);

  const selectedDistrictName = useMemo(() => {
    if (!selectedDistrictId) return null;
    return trends.by_district.find((d) => d.district_id === selectedDistrictId)?.district_name ?? `ID ${selectedDistrictId}`;
  }, [trends.by_district, selectedDistrictId]);

  return (
    <div className="grid gap-5 xl:grid-cols-2">
      <Panel
        title="Tren Waktu Laporan"
        subtitle={granularity === 'daily' ? 'Perkembangan jumlah laporan harian (30 hari terakhir)' : 'Perkembangan jumlah laporan berdasarkan periode waktu'}
        actions={
          <div className="flex flex-wrap gap-1">
            {GRANULARITY_OPTIONS.map((opt) => {
              const active = granularity === opt.value;
              return (
                <Button
                  key={opt.value}
                  type="button"
                  size="sm"
                  variant={active ? 'default' : 'outline'}
                  className={active ? 'bg-cta text-ctafg hover:bg-sawah800' : 'border-garis text-tinta2'}
                  onClick={() => onGranularityChange(opt.value)}
                  aria-pressed={active}
                >
                  {opt.label}
                </Button>
              );
            })}
          </div>
        }
      >
        {timeData.length === 0 ? (
          <EmptyState message="Belum ada data tren untuk filter ini." />
        ) : (
          <div className={`h-[320px] w-full transition-opacity ${isLoading ? 'opacity-60' : 'opacity-100'}`}>
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={timeData} margin={{ top: 8, right: 8, left: -8, bottom: 0 }}>
                <CartesianGrid strokeDasharray="3 3" stroke="var(--garis, #e5e7eb)" vertical={false} />
                <XAxis dataKey="labelShort" tick={{ fontSize: 11, fill: 'var(--tinta3, #6b7280)' }} tickLine={false} axisLine={false} />
                <YAxis tick={{ fontSize: 11, fill: 'var(--tinta3, #6b7280)' }} tickLine={false} axisLine={false} allowDecimals={false} />
                <Tooltip
                  cursor={{ fill: 'rgba(15,23,42,0.04)' }}
                  contentStyle={{ borderRadius: 8, border: '1px solid var(--garis, #e5e7eb)', fontSize: 12 }}
                  labelFormatter={(_label, payload) => {
                    const row = payload?.[0]?.payload as { label?: string } | undefined;
                    return row?.label ?? '';
                  }}
                />
                <Legend wrapperStyle={{ fontSize: 11 }} />
                {CATEGORY_SERIES.map((s) => (
                  <Bar key={s.key} dataKey={s.key} name={s.name} stackId="total" fill={s.color} radius={s.key === 'lainnya' ? [3, 3, 0, 0] : [0, 0, 0, 0]} />
                ))}
              </BarChart>
            </ResponsiveContainer>
          </div>
        )}
      </Panel>

      <Panel
        title="Tren Wilayah"
        subtitle="Perbandingan jumlah laporan per kecamatan dan per desa"
        actions={
          <div className="flex flex-wrap gap-1">
            {([
              { key: 'district', label: 'Per Kecamatan' },
              { key: 'village', label: 'Per Desa' },
            ] as const).map((tab) => {
              const active = regionTab === tab.key;
              return (
                <Button
                  key={tab.key}
                  type="button"
                  size="sm"
                  variant={active ? 'default' : 'outline'}
                  className={active ? 'bg-cta text-ctafg hover:bg-sawah800' : 'border-garis text-tinta2'}
                  onClick={() => setRegionTab(tab.key)}
                >
                  {tab.label}
                </Button>
              );
            })}
          </div>
        }
      >
        {regionTab === 'district' ? (
          <RegionDistrictView
            chartData={districtData}
            rows={districtRows}
            selectedDistrictId={selectedDistrictId}
            onSelectDistrict={onSelectDistrict}
          />
        ) : (
          <RegionVillageView
            chartData={villageData}
            rows={villageRows}
            selectedDistrictId={selectedDistrictId}
            selectedDistrictName={selectedDistrictName}
            onSelectDistrict={onSelectDistrict}
          />
        )}
      </Panel>
    </div>
  );
}

function RegionDistrictView({
  chartData,
  rows,
  selectedDistrictId,
  onSelectDistrict,
}: {
  chartData: Array<DashboardDistrictTrend & { name: string }>;
  rows: DashboardDistrictTrend[];
  selectedDistrictId: number | null;
  onSelectDistrict: (id: number | null) => void;
}) {
  if (rows.length === 0) return <EmptyState message="Belum ada data kecamatan untuk filter ini." />;
  return (
    <div className="space-y-4">
      <div className="h-[260px] w-full">
        <ResponsiveContainer width="100%" height="100%">
          <BarChart data={chartData} layout="vertical" margin={{ top: 4, right: 12, left: 8, bottom: 0 }}>
            <CartesianGrid strokeDasharray="3 3" stroke="var(--garis, #e5e7eb)" horizontal={false} />
            <XAxis type="number" tick={{ fontSize: 11, fill: 'var(--tinta3, #6b7280)' }} tickLine={false} axisLine={false} allowDecimals={false} />
            <YAxis type="category" dataKey="name" width={110} tick={{ fontSize: 11, fill: 'var(--tinta2, #374151)' }} tickLine={false} axisLine={false} />
            <Tooltip contentStyle={{ borderRadius: 8, border: '1px solid var(--garis, #e5e7eb)', fontSize: 12 }} />
            <Bar dataKey="total" name="Total" fill="#0F766E" radius={[0, 4, 4, 0]} />
          </BarChart>
        </ResponsiveContainer>
      </div>
      <div className="overflow-auto">
        <table className="min-w-full text-left text-[11px]">
          <thead className="border-b border-garis text-tinta3">
            <tr>
              <th className="px-2 py-2 font-semibold">Kecamatan</th>
              <th className="px-2 py-2 font-semibold text-right">Total</th>
              <th className="px-2 py-2 font-semibold text-right">Hama</th>
              <th className="px-2 py-2 font-semibold text-right">Alsintan</th>
              <th className="px-2 py-2 font-semibold text-right">Pupuk</th>
              <th className="px-2 py-2 font-semibold text-right">Bibit</th>
              <th className="px-2 py-2 font-semibold text-right">Irigasi</th>
              <th className="px-2 py-2 font-semibold text-right">Lainnya</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-garis">
            {rows.map((row) => {
              const active = row.district_id === selectedDistrictId;
              return (
                <tr
                  key={row.district_id}
                  className={`cursor-pointer transition-colors hover:bg-panel2 ${active ? 'bg-cta/5' : ''}`}
                  onClick={() => onSelectDistrict(active ? null : row.district_id)}
                  onKeyDown={(e) => {
                    if (e.key === 'Enter' || e.key === ' ') {
                      e.preventDefault();
                      onSelectDistrict(active ? null : row.district_id);
                    }
                  }}
                  tabIndex={0}
                  aria-selected={active}
                >
                  <td className="px-2 py-2 font-medium text-tinta">
                    {row.district_name}
                    {active && <span className="ml-2 text-[10px] font-semibold text-cta">(dipilih)</span>}
                  </td>
                  <td className="px-2 py-2 text-right font-semibold tabular-nums text-tinta">{row.total}</td>
                  <td className="px-2 py-2 text-right tabular-nums text-tinta2">{row.hama}</td>
                  <td className="px-2 py-2 text-right tabular-nums text-tinta2">{row.alsintan}</td>
                  <td className="px-2 py-2 text-right tabular-nums text-tinta2">{row.pupuk}</td>
                  <td className="px-2 py-2 text-right tabular-nums text-tinta2">{row.bibit}</td>
                  <td className="px-2 py-2 text-right tabular-nums text-tinta2">{row.irigasi}</td>
                  <td className="px-2 py-2 text-right tabular-nums text-tinta2">{row.lainnya}</td>
                </tr>
              );
            })}
          </tbody>
        </table>
        <p className="mt-2 text-[10px] text-tinta3">Klik baris kecamatan untuk menapis data desa.</p>
      </div>
    </div>
  );
}

function RegionVillageView({
  chartData,
  rows,
  selectedDistrictId,
  selectedDistrictName,
  onSelectDistrict,
}: {
  chartData: Array<DashboardVillageTrend & { name: string }>;
  rows: DashboardVillageTrend[];
  selectedDistrictId: number | null;
  selectedDistrictName: string | null;
  onSelectDistrict: (id: number | null) => void;
}) {
  return (
    <div className="space-y-4">
      {selectedDistrictId && (
        <div className="flex flex-wrap items-center gap-2">
          <span className="inline-flex items-center rounded-full border border-cta/30 bg-cta/5 px-2.5 py-1 text-[11px] font-semibold text-cta">
            Kecamatan: {selectedDistrictName}
          </span>
          <Button type="button" size="sm" variant="outline" className="border-garis text-tinta2" onClick={() => onSelectDistrict(null)}>
            Reset filter kecamatan
          </Button>
        </div>
      )}
      {rows.length === 0 ? (
        <EmptyState message={selectedDistrictId ? 'Belum ada data desa untuk kecamatan ini.' : 'Belum ada data desa untuk filter ini.'} />
      ) : (
        <>
          <div className="h-[260px] w-full">
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={chartData} layout="vertical" margin={{ top: 4, right: 12, left: 8, bottom: 0 }}>
                <CartesianGrid strokeDasharray="3 3" stroke="var(--garis, #e5e7eb)" horizontal={false} />
                <XAxis type="number" tick={{ fontSize: 11, fill: 'var(--tinta3, #6b7280)' }} tickLine={false} axisLine={false} allowDecimals={false} />
                <YAxis type="category" dataKey="name" width={110} tick={{ fontSize: 11, fill: 'var(--tinta2, #374151)' }} tickLine={false} axisLine={false} />
                <Tooltip contentStyle={{ borderRadius: 8, border: '1px solid var(--garis, #e5e7eb)', fontSize: 12 }} />
                <Bar dataKey="total" name="Total" fill="#2563EB" radius={[0, 4, 4, 0]} />
              </BarChart>
            </ResponsiveContainer>
          </div>
          <div className="overflow-auto">
            <table className="min-w-full text-left text-[11px]">
              <thead className="border-b border-garis text-tinta3">
                <tr>
                  <th className="px-2 py-2 font-semibold">Desa</th>
                  <th className="px-2 py-2 font-semibold">Kecamatan</th>
                  <th className="px-2 py-2 font-semibold text-right">Total</th>
                  <th className="px-2 py-2 font-semibold text-right">Hama</th>
                  <th className="px-2 py-2 font-semibold text-right">Alsintan</th>
                  <th className="px-2 py-2 font-semibold text-right">Pupuk</th>
                  <th className="px-2 py-2 font-semibold text-right">Bibit</th>
                  <th className="px-2 py-2 font-semibold text-right">Irigasi</th>
                  <th className="px-2 py-2 font-semibold text-right">Lainnya</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-garis">
                {rows.map((row) => (
                  <tr key={row.village_id} className="hover:bg-panel2">
                    <td className="px-2 py-2 font-medium text-tinta">{row.village_name}</td>
                    <td className="px-2 py-2 text-tinta2">{row.district_name}</td>
                    <td className="px-2 py-2 text-right font-semibold tabular-nums text-tinta">{row.total}</td>
                    <td className="px-2 py-2 text-right tabular-nums text-tinta2">{row.hama}</td>
                    <td className="px-2 py-2 text-right tabular-nums text-tinta2">{row.alsintan}</td>
                    <td className="px-2 py-2 text-right tabular-nums text-tinta2">{row.pupuk}</td>
                    <td className="px-2 py-2 text-right tabular-nums text-tinta2">{row.bibit}</td>
                    <td className="px-2 py-2 text-right tabular-nums text-tinta2">{row.irigasi}</td>
                    <td className="px-2 py-2 text-right tabular-nums text-tinta2">{row.lainnya}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </>
      )}
    </div>
  );
}
