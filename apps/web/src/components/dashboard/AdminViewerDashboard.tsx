import { useMemo, useState } from 'react';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { BadgeCheck, FileStack, Inbox, Loader2, MapPinned, Send } from 'lucide-react';
import { BmkgForecastPanel } from '../BmkgForecastPanel';
import { KpiCard } from '../KpiCard';
import { MapLegend, MapView } from '../MapView';
import { Panel } from '../Panel';
import { StatusBadge } from '../StatusBadge';
import { Button } from '@/components/ui/button';
import { listDistricts, listReports, listVillages } from '../../lib/api';
import { useAuth } from '../../lib/auth';
import { getDashboardSummary, type DashboardGranularity, type DashboardMapPoint } from '../../lib/dashboardApi';
import type { Report, ReportStatus, ReportType } from '../../lib/types';
import { CategoryStatsGrid } from './CategoryStatsGrid';
import { ReporterStatsPanel } from './ReporterStatsPanel';
import { ReportTrendsPanel } from './ReportTrendsPanel';

const REPORT_TYPE_OPTIONS: Array<{ value: string; label: string }> = [
  { value: '', label: 'Semua Kategori' },
  { value: 'pest', label: 'Hama / OPT' },
  { value: 'equipment', label: 'Alsintan' },
  { value: 'fertilizer', label: 'Pupuk' },
  { value: 'bibit', label: 'Bibit / Benih' },
  { value: 'irrigation', label: 'Irigasi' },
  { value: 'harvest', label: 'Panen' },
  { value: 'weather', label: 'Cuaca' },
  { value: 'lainnya', label: 'Lainnya' },
];

function currentYear(): number {
  return new Date().getFullYear();
}

function greeting(): string {
  const hour = new Date().getHours();
  if (hour < 11) return 'Selamat pagi';
  if (hour < 15) return 'Selamat siang';
  if (hour < 19) return 'Selamat sore';
  return 'Selamat malam';
}

function formatDateId(value: string): string {
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return value;
  return new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }).format(date);
}

function toReportType(value: string): ReportType {
  const allowed: ReportType[] = ['pest', 'irrigation', 'fertilizer', 'harvest', 'weather', 'equipment'];
  return allowed.includes(value as ReportType) ? (value as ReportType) : 'pest';
}

function toReportStatus(value: string): ReportStatus {
  const allowed: ReportStatus[] = ['Draf', 'Submitted', 'Diverifikasi', 'Ditolak', 'Diarsipkan'];
  return allowed.includes(value as ReportStatus) ? (value as ReportStatus) : 'Submitted';
}

function mapPointToReport(point: DashboardMapPoint): Report {
  return {
    id: point.id,
    report_number: point.report_number,
    report_type: toReportType(point.report_type),
    status: toReportStatus(point.status),
    report_date: point.report_date,
    district_id: point.district_id,
    village_id: point.village_id,
    sls_id: null,
    location_name: point.location_name,
    address_detail: null,
    latitude: point.latitude,
    longitude: point.longitude,
    is_coordinate_mismatch: false,
    notes: point.notes,
    verified_at: null,
    verification_notes: null,
    created_at: point.report_date,
    district: point.district_name
      ? { id: point.district_id, code: '', name: point.district_name, latitude: null, longitude: null }
      : undefined,
    village: point.village_id
      ? { id: point.village_id, district_id: point.district_id, code: '', name: point.village_name ?? '', fallback_radius_m: null }
      : undefined,
    user: point.user_name ? { id: 0, name: point.user_name, email: '' } : undefined,
  };
}

export function AdminViewerDashboard() {
  const { user } = useAuth();
  const isViewer = !!user?.roles?.includes('viewer') && !user?.roles?.some((r) => r === 'admin' || r === 'superadmin' || r === 'operator' || r === 'statistisi');
  const canVerifyQueue = !isViewer && !!user?.roles?.some((r) => r === 'admin' || r === 'superadmin' || r === 'operator');

  const [granularity, setGranularity] = useState<DashboardGranularity>('monthly');
  const [districtId, setDistrictId] = useState<number | ''>('');
  const [villageId, setVillageId] = useState<number | ''>('');
  const [year, setYear] = useState<number | ''>(currentYear());
  const [reportType, setReportType] = useState<string>('');

  const districtsQuery = useQuery({
    queryKey: ['districts'],
    queryFn: listDistricts,
  });

  const villagesQuery = useQuery({
    queryKey: ['villages', districtId],
    queryFn: () => listVillages(Number(districtId)),
    enabled: districtId !== '',
  });

  const summaryQuery = useQuery({
    queryKey: ['dashboard-summary', { granularity, districtId, villageId, year, reportType, isViewer }],
    queryFn: () =>
      getDashboardSummary({
        granularity,
        district_id: districtId === '' ? undefined : Number(districtId),
        village_id: villageId === '' ? undefined : Number(villageId),
        year: year === '' ? undefined : Number(year),
        report_type: reportType || undefined,
        // Viewer sudah dikunci server-side; kirim verified_only untuk eksplisit.
        verified_only: isViewer ? true : undefined,
      }),
    placeholderData: keepPreviousData,
  });

  const verificationQueue = useQuery({
    queryKey: ['reports', { status: 'Submitted', page: 1, queue: true }],
    queryFn: () => listReports({ status: 'Submitted', page: 1 }),
    enabled: canVerifyQueue,
  });

  const data = summaryQuery.data?.data;
  const mapReports = useMemo(() => (data?.map_points ?? []).map(mapPointToReport), [data?.map_points]);
  const mapTypes = useMemo(
    () => Array.from(new Set(mapReports.map((r) => r.report_type))),
    [mapReports],
  );

  const years = useMemo(() => {
    const y = currentYear();
    return [y, y - 1, y - 2, y - 3];
  }, []);

  const onDistrictChange = (value: string) => {
    setDistrictId(value === '' ? '' : Number(value));
    setVillageId('');
  };

  const resetFilters = () => {
    setGranularity('monthly');
    setDistrictId('');
    setVillageId('');
    setYear(currentYear());
    setReportType('');
  };

  const todayId = new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  }).format(new Date());

  const isLoading = summaryQuery.isLoading;

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div>
          <p className="text-[11px] font-semibold uppercase tracking-wider text-tinta3">
            {todayId} · Kabupaten Jember
          </p>
          <h1 className="mt-1 font-display text-2xl font-bold tracking-tight text-tinta sm:text-3xl">
            {greeting()}, {user?.name?.split(' ')[0] ?? 'Pengguna'}
          </h1>
          <p className="mt-0.5 text-xs text-tinta2">
            {isViewer
              ? 'Dashboard eksekutif data laporan resmi yang telah tervalidasi.'
              : 'Dashboard pemantauan laporan lapangan lintas kecamatan dan desa.'}
          </p>
        </div>
        <span
          className={`inline-flex items-center rounded-full border px-3 py-1 text-[11px] font-semibold ${
            isViewer
              ? 'border-chip-verifikasi-bg bg-chip-verifikasi-bg/40 text-chip-verifikasi-fg'
              : 'border-cta/30 bg-cta/5 text-cta'
          }`}
        >
          {isViewer ? 'Dashboard Viewer · Data Tervalidasi' : 'Dashboard Admin'}
        </span>
      </div>

      <Panel
        title="Filter Dashboard"
        subtitle="Saring ringkasan berdasarkan wilayah, tahun, dan kategori laporan"
        actions={
          <Button type="button" variant="outline" size="sm" className="border-garis text-tinta2" onClick={resetFilters}>
            Reset Filter
          </Button>
        }
      >
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
          <label className="block">
            <span className="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-tinta3">Kecamatan</span>
            <select
              className="w-full rounded-md border border-garis bg-panel px-3 py-2 text-sm text-tinta focus:outline-none focus:ring-2 focus:ring-cta/40"
              value={districtId}
              onChange={(e) => onDistrictChange(e.target.value)}
            >
              <option value="">Semua Kecamatan</option>
              {(districtsQuery.data ?? []).map((d) => (
                <option key={d.id} value={d.id}>{d.name}</option>
              ))}
            </select>
          </label>
          <label className="block">
            <span className="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-tinta3">Desa</span>
            <select
              className="w-full rounded-md border border-garis bg-panel px-3 py-2 text-sm text-tinta focus:outline-none focus:ring-2 focus:ring-cta/40 disabled:cursor-not-allowed disabled:opacity-60"
              value={villageId}
              onChange={(e) => setVillageId(e.target.value === '' ? '' : Number(e.target.value))}
              disabled={districtId === ''}
            >
              <option value="">{districtId === '' ? 'Pilih kecamatan dulu' : 'Semua Desa'}</option>
              {(villagesQuery.data ?? []).map((v) => (
                <option key={v.id} value={v.id}>{v.name}</option>
              ))}
            </select>
          </label>
          <label className="block">
            <span className="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-tinta3">Tahun</span>
            <select
              className="w-full rounded-md border border-garis bg-panel px-3 py-2 text-sm text-tinta focus:outline-none focus:ring-2 focus:ring-cta/40"
              value={year}
              onChange={(e) => setYear(e.target.value === '' ? '' : Number(e.target.value))}
            >
              <option value="">Semua Tahun</option>
              {years.map((y) => (
                <option key={y} value={y}>{y}</option>
              ))}
            </select>
          </label>
          <label className="block">
            <span className="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-tinta3">Kategori</span>
            <select
              className="w-full rounded-md border border-garis bg-panel px-3 py-2 text-sm text-tinta focus:outline-none focus:ring-2 focus:ring-cta/40"
              value={reportType}
              onChange={(e) => setReportType(e.target.value)}
            >
              {REPORT_TYPE_OPTIONS.map((opt) => (
                <option key={opt.value || 'all'} value={opt.value}>{opt.label}</option>
              ))}
            </select>
          </label>
        </div>
      </Panel>

      {summaryQuery.isError && (
        <div className="rounded-md border border-chip-ditolak-bg bg-chip-ditolak-bg/20 px-4 py-3 text-sm text-chip-ditolak-fg">
          Gagal memuat ringkasan dashboard. {(summaryQuery.error as Error)?.message ?? 'Silakan coba lagi.'}
        </div>
      )}

      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        {isViewer ? (
          <>
            <KpiCard label="Total Laporan Resmi" value={data?.summary.total ?? '—'} icon={BadgeCheck} tone="green" hint="diverifikasi / diarsipkan" />
            <KpiCard label="Cakupan Kecamatan" value={data?.summary.districts_covered ?? '—'} icon={MapPinned} tone="blue" hint="kecamatan dengan laporan" />
            <KpiCard label="Cakupan Desa" value={data?.summary.villages_covered ?? '—'} icon={MapPinned} tone="amber" hint="desa dengan laporan" />
            <KpiCard label="Titik Peta GPS" value={data?.summary.with_coordinates ?? '—'} icon={FileStack} tone="blue" hint="laporan berkoordinat" />
          </>
        ) : (
          <>
            <KpiCard label="Total Laporan" value={data?.summary.total ?? '—'} icon={Inbox} tone="blue" hint="sesuai filter aktif" />
            <KpiCard label="Perlu Verifikasi" value={data?.summary.submitted ?? '—'} icon={Send} tone="amber" hint="status dikirim" />
            <KpiCard label="Diverifikasi" value={data?.summary.verified ?? '—'} icon={BadgeCheck} tone="green" hint="laporan resmi" />
            <KpiCard label="Cakupan Wilayah" value={data ? `${data.summary.districts_covered} kec.` : '—'} icon={MapPinned} tone="blue" hint={data ? `${data.summary.villages_covered} desa tercakup` : 'kecamatan / desa'} />
          </>
        )}
      </div>

      <Panel
        title="Statistik 6 Kategori Laporan"
        subtitle="Klik kartu untuk memfilter dashboard berdasarkan kategori"
      >
        {isLoading || !data ? (
          <div className="flex h-40 items-center justify-center">
            <Loader2 size={26} className="animate-spin text-tinta3" aria-hidden="true" />
            <span className="sr-only">Memuat kategori</span>
          </div>
        ) : (
          <CategoryStatsGrid
            categories={data.categories}
            activeCategory={reportType}
            onSelectCategory={(next) => setReportType(next)}
            isViewer={isViewer}
          />
        )}
      </Panel>

      <div className="grid gap-5 xl:grid-cols-5">
        <Panel
          className="xl:col-span-3"
          title="Peta Sebaran Laporan"
          subtitle={isViewer ? 'Titik laporan resmi tervalidasi dengan koordinat GPS' : 'Sebaran titik laporan berkoordinat GPS (maks. 500 titik terbaru)'}
        >
          {isLoading ? (
            <div className="flex h-[380px] items-center justify-center sm:h-[420px]">
              <Loader2 size={28} className="animate-spin text-tinta3" aria-hidden="true" />
            </div>
          ) : (
            <>
              <MapView reports={mapReports} />
              <div className="mt-3 flex flex-wrap items-center justify-between gap-3">
                <MapLegend types={mapTypes} />
                <p className="text-[11px] text-tinta3">
                  {mapReports.length > 0
                    ? `Menampilkan ${mapReports.length} titik laporan ber-GPS`
                    : 'Belum ada laporan berkoordinat GPS pada filter ini'}
                </p>
              </div>
            </>
          )}
        </Panel>

        {canVerifyQueue ? (
          <Panel
            className="xl:col-span-2"
            title="Antrean Verifikasi"
            subtitle="Laporan masuk yang menunggu tinjauan"
            bodyClassName="p-2"
          >
            {verificationQueue.isLoading ? (
              <div className="flex h-40 items-center justify-center">
                <Loader2 size={24} className="animate-spin text-tinta3" aria-hidden="true" />
              </div>
            ) : (verificationQueue.data?.data.length ?? 0) === 0 ? (
              <p className="px-4 py-10 text-center text-sm text-tinta2">Tidak ada laporan menunggu verifikasi.</p>
            ) : (
              <ul className="divide-y divide-garis">
                {(verificationQueue.data?.data ?? []).slice(0, 6).map((report) => (
                  <li key={report.id}>
                    <a
                      href={`/reports/${report.id}`}
                      className="flex items-center gap-3 rounded-md px-3 py-2.5 transition-colors hover:bg-panel2"
                    >
                      <div className="min-w-0 flex-1">
                        <p className="font-mono text-xs font-semibold text-tinta">
                          {report.report_number ?? 'DRAF'}
                        </p>
                        <p className="mt-0.5 truncate text-[11px] text-tinta2">
                          {report.district?.name ?? '—'} · {formatDateId(report.report_date)}
                        </p>
                      </div>
                      <StatusBadge status={report.status} size="sm" />
                    </a>
                  </li>
                ))}
              </ul>
            )}
          </Panel>
        ) : (
          <Panel
            className="xl:col-span-2"
            title="Ringkasan Sebaran Wilayah"
            subtitle="Kecamatan dengan jumlah laporan tertinggi pada filter aktif"
            bodyClassName="p-2"
          >
            {isLoading || !data ? (
              <div className="flex h-40 items-center justify-center">
                <Loader2 size={24} className="animate-spin text-tinta3" aria-hidden="true" />
              </div>
            ) : data.trends.by_district.length === 0 ? (
              <p className="px-4 py-10 text-center text-sm text-tinta2">Belum ada data sebaran wilayah.</p>
            ) : (
              <ul className="divide-y divide-garis">
                {data.trends.by_district.slice(0, 8).map((row) => (
                  <li key={row.district_id} className="flex items-center justify-between gap-3 px-3 py-2.5">
                    <div className="min-w-0">
                      <p className="truncate text-sm font-medium text-tinta">{row.district_name}</p>
                      <p className="text-[11px] text-tinta3">Terverifikasi: {row.verified}</p>
                    </div>
                    <span className="rounded-full bg-panel2 px-2.5 py-1 text-[11px] font-semibold tabular-nums text-tinta">
                      {row.total}
                    </span>
                  </li>
                ))}
              </ul>
            )}
          </Panel>
        )}
      </div>

      {data && (
        <ReportTrendsPanel
          trends={data.trends}
          granularity={granularity}
          onGranularityChange={setGranularity}
          selectedDistrictId={districtId === '' ? null : Number(districtId)}
          onSelectDistrict={(id) => {
            setDistrictId(id ?? '');
            setVillageId('');
          }}
          isLoading={summaryQuery.isFetching}
        />
      )}

      {data && <ReporterStatsPanel reporters={data.reporters} isViewer={isViewer} />}

      <BmkgForecastPanel defaultDistrictId={user?.assigned_district?.id ?? null} />
    </div>
  );
}
