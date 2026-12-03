import { Loader2, MapPin } from 'lucide-react';
import { useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Alert } from '@/components/ui/alert';
import { Card } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { SelectField } from '@/components/ui/select-field';
import { EmptyState } from '../components/EmptyState';
import { MapLegend, MapView } from '../components/MapView';
import { Panel } from '../components/Panel';
import { districtSlsGeo, listDistricts, listPestClusters, listReports } from '../lib/api';
import { useAuth } from '../lib/auth';
import { REPORT_TYPE_LABEL, type ReportType } from '../lib/types';
import { kamusOpsi } from '../lib/kamus';
import { BmkgForecastPanel } from '../components/BmkgForecastPanel';

const COMMODITY_OPTIONS = [
  'padi', 'jagung', 'kedelai', 'tembakau', 'tebu', 'edamame', 'cabai', 'hortikultura', 'lainnya',
] as const;
type CommodityFilter = 'all' | (typeof COMMODITY_OPTIONS)[number];

/** 15 laporan per halaman API → maksimal 45 titik dimuat. */
const MAP_MAX_PAGES = 3;

export function MapPage() {
  const { user } = useAuth();
  const isPetugas = !!user?.roles.includes('petugas');
  const [reportType, setReportType] = useState<ReportType | 'all'>('all');
  const [subround, setSubround] = useState('');
  const [quarter, setQuarter] = useState('');
  const [commodity, setCommodity] = useState<CommodityFilter>('all');
  const [severity, setSeverity] = useState<'all' | 'Ringan' | 'Sedang' | 'Berat' | 'Puso'>('all');
  const [districtId, setDistrictId] = useState<number | 'all'>('all');
  const [showClusters, setShowClusters] = useState(false);
  const [clusterDays, setClusterDays] = useState(7);
  const [showSls, setShowSls] = useState(false);

  const districtsQuery = useQuery({ queryKey: ['districts'], queryFn: listDistricts });
  const reportsQuery = useQuery({
    // Filter jenis, kecamatan, periode, dan keparahan dikirim ke server dengan
    // has_coordinates=1, sehingga 45 laporan yang dimuat semuanya bisa dipetakan
    // dan sudah sesuai filter (bukan disaring dari 45 laporan terbaru saja).
    queryKey: ['reports-map', isPetugas ? user?.id : 'all', reportType, subround, quarter, districtId, severity],
    queryFn: async () => {
      const params = {
        has_coordinates: true,
        report_type: reportType === 'all' ? undefined : reportType,
        district_id: districtId === 'all' ? undefined : districtId,
        subround: subround ? Number(subround) : undefined,
        quarter: quarter ? Number(quarter) : undefined,
        intensity_level: severity === 'all' ? undefined : severity,
      };
      const first = await listReports({ ...params, page: 1 });
      const lastPage = Math.min(first.meta.last_page ?? 1, MAP_MAX_PAGES);
      const rest = lastPage > 1
        ? await Promise.all(
            Array.from({ length: lastPage - 1 }, (_, i) => listReports({ ...params, page: i + 2 })),
          )
        : [];
      return {
        reports: [first, ...rest].flatMap((p) => p.data),
        total: first.meta.total ?? first.data.length,
      };
    },
    staleTime: 60_000,
  });

  const clustersQuery = useQuery({
    queryKey: ['pest-clusters', clusterDays],
    queryFn: () => listPestClusters({ days: clusterDays }),
    enabled: showClusters,
    staleTime: 60_000,
  });

  const slsGeoQuery = useQuery({
    queryKey: ['district-sls-geo', districtId],
    queryFn: () => districtSlsGeo(districtId as number),
    enabled: showSls && districtId !== 'all',
    staleTime: 5 * 60_000,
  });

  const reports = useMemo(() => reportsQuery.data?.reports ?? [], [reportsQuery.data]);
  const serverTotal = reportsQuery.data?.total ?? 0;

  const filtered = useMemo(() => {
    return reports.filter((report) => {
      if (report.latitude == null || report.longitude == null) return false;
      if (isPetugas && user) {
        const ownerId = report.user_id ?? report.user?.id;
        if (ownerId !== user.id) return false;
      }
      if (districtId !== 'all' && report.district_id !== districtId) return false;
      if (reportType !== 'all' && report.report_type !== reportType) return false;
      if (subround && report.subround !== Number(subround)) return false;
      if (quarter && report.quarter !== Number(quarter)) return false;
      if (commodity !== 'all') {
        const reportComm = (
          report.commodity ?? report.harvestDetail?.commodity ?? report.pestDetail?.crop_type ?? ''
        ).toLowerCase();
        if (reportComm !== commodity) return false;
      }
      if (severity !== 'all' && report.pestDetail?.intensity_level !== severity) return false;
      return true;
    });
  }, [reports, isPetugas, user, commodity, severity, districtId, reportType, subround, quarter]);

  const legendTypes = Array.from(new Set(filtered.map((r) => r.report_type))) as Array<keyof typeof REPORT_TYPE_LABEL>;

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="font-display text-2xl font-semibold tracking-tight text-foreground">Peta Sebaran GIS</h1>
          <p className="mt-0.5 text-xs text-muted-foreground">
            {filtered.length} laporan dengan koordinat GPS
            {serverTotal > reports.length ? ` (dari ${serverTotal} yang sesuai filter)` : ''}
            {isPetugas ? ' · Hanya titik laporan milik akun Anda' : ''} · Kabupaten Jember
          </p>
        </div>
      </div>

      <Panel title="Filter Peta" bodyClassName="p-4">
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
          <Label className="block">
            <span className="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Jenis laporan</span>
            <SelectField
              value={reportType}
              onChange={(e) => setReportType(e.target.value as ReportType | 'all')}
              className="min-h-11 w-full border-garis bg-panel2 text-sm text-foreground"
            >
              <option value="all">Semua jenis</option>
              {(Object.keys(REPORT_TYPE_LABEL) as ReportType[]).map((type) => (
                <option key={type} value={type}>{REPORT_TYPE_LABEL[type]}</option>
              ))}
            </SelectField>
          </Label>
          <Label className="block">
            <span className="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Subround</span>
            <SelectField
              value={subround}
              onChange={(e) => { setSubround(e.target.value); if (e.target.value) setQuarter(''); }}
              className="min-h-11 w-full border-garis bg-panel2 text-sm text-foreground"
            >
              <option value="">Semua SR</option>
              <option value="1">SR I</option>
              <option value="2">SR II</option>
              <option value="3">SR III</option>
            </SelectField>
          </Label>
          <Label className="block">
            <span className="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Triwulan</span>
            <SelectField
              value={quarter}
              onChange={(e) => { setQuarter(e.target.value); if (e.target.value) setSubround(''); }}
              className="min-h-11 w-full border-garis bg-panel2 text-sm text-foreground"
            >
              <option value="">Semua Tw</option>
              <option value="1">Tw I</option>
              <option value="2">Tw II</option>
              <option value="3">Tw III</option>
              <option value="4">Tw IV</option>
            </SelectField>
          </Label>
          <Label className="block">
            <span className="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Komoditas</span>
            <SelectField
              value={commodity}
              onChange={(e) => setCommodity(e.target.value as typeof commodity)}
              className="min-h-11 w-full border-garis bg-panel2 text-sm text-foreground"
            >
              <option value="all">Semua komoditas</option>
              {COMMODITY_OPTIONS.map((item) => (
                <option key={item} value={item}>
                  {item.charAt(0).toUpperCase() + item.slice(1)}
                </option>
              ))}
            </SelectField>
          </Label>
          <Label className="block">
            <span className="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
              Tingkat keparahan
            </span>
            <SelectField
              value={severity}
              onChange={(e) => setSeverity(e.target.value as typeof severity)}
              className="min-h-11 w-full border-garis bg-panel2 text-sm text-foreground"
            >
              <option value="all">Semua tingkat</option>
              {kamusOpsi('pest_detail.intensity_level').map((o) => <option key={o.kode} value={o.kode}>{o.label}</option>)}
            </SelectField>
          </Label>
          <Label className="block">
            <span className="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Kecamatan</span>
            <SelectField
              value={districtId === 'all' ? '' : districtId}
              onChange={(e) => setDistrictId(e.target.value ? Number(e.target.value) : 'all')}
              className="min-h-11 w-full border-garis bg-panel2 text-sm text-foreground"
            >
              <option value="">Semua kecamatan</option>
              {(districtsQuery.data ?? []).map((district) => (
                <option key={district.id} value={district.id}>
                  {district.code} — {district.name}
                </option>
              ))}
            </SelectField>
          </Label>
          <Label className="block">
            <span className="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
              Rentang kluster
            </span>
            <SelectField
              value={clusterDays}
              onChange={(e) => setClusterDays(Number(e.target.value))}
              className="min-h-11 w-full border-garis bg-panel2 text-sm text-foreground"
            >
              <option value={7}>7 hari terakhir</option>
              <option value={14}>14 hari terakhir</option>
              <option value={30}>30 hari terakhir</option>
            </SelectField>
          </Label>
          <Label className="flex min-h-11 items-center gap-2 text-sm font-semibold text-foreground">
            <input
              type="checkbox"
              checked={showClusters}
              onChange={(e) => setShowClusters(e.target.checked)}
              className="h-4 w-4 accent-[var(--cta)]"
            />
            Tampilkan Zona Waspada / Kluster Outbreak
          </Label>
          <Label className="flex min-h-11 items-center gap-2 text-sm font-semibold text-foreground">
            <input
              type="checkbox"
              checked={showSls}
              onChange={(e) => setShowSls(e.target.checked)}
              className="h-4 w-4 accent-[var(--cta)]"
            />
            Tampilkan Batas SLS (RT/RW/Dusun)
          </Label>
        </div>
        {showSls && districtId === 'all' && (
          <p className="mt-2 text-[11px] text-muted-foreground">
            Pilih salah satu kecamatan pada filter di atas untuk memuat batas SLS.
          </p>
        )}
      </Panel>

      {reportsQuery.isLoading ? (
        <div className="flex h-96 items-center justify-center">
          <Loader2 size={28} className="animate-spin text-muted-foreground" aria-hidden="true" />
        </div>
      ) : reportsQuery.isError ? (
        <Alert variant="destructive" role="alert" className="rounded-md border-chip-ditolak-bg bg-chip-ditolak-bg/40 text-sm font-semibold text-chip-ditolak-fg">
          Gagal memuat peta laporan.
        </Alert>
      ) : filtered.length === 0 && !showSls ? (
        <EmptyState
          icon={MapPin}
          title="Tidak ada laporan dengan koordinat"
          description="Ubah filter atau buat laporan baru dengan titik GPS."
        />
      ) : (
        <>
          <MapView
            reports={filtered}
            clusters={showClusters ? clustersQuery.data ?? null : null}
            slsBoundary={showSls ? slsGeoQuery.data ?? null : null}
            showClusters={showClusters}
            heightClass="h-[520px] sm:h-[640px]"
          />
          {clustersQuery.data && showClusters && (
            <p className="mt-2 text-[11px] font-semibold text-muted-foreground">
              {clustersQuery.data.meta.cluster_count} kluster · {clustersQuery.data.meta.total_points} titik · buffer 2.000 m
            </p>
          )}
          <Card className="flex flex-wrap items-center justify-between gap-3 rounded-md border border-garis bg-panel px-4 py-3 shadow-none">
            <MapLegend types={legendTypes} showSls={showSls} />
            <p className="text-[11px] text-muted-foreground">
              Klik marker untuk detail laporan. Menampilkan hingga {MAP_MAX_PAGES * 15} laporan terbaru ber-GPS
              yang sesuai filter.
            </p>
          </Card>
        </>
      )}

      {/* Prakiraan BMKG mengikuti filter kecamatan (remount saat filter berubah). */}
      <BmkgForecastPanel key={String(districtId)} defaultDistrictId={districtId === 'all' ? null : districtId} />
    </div>
  );
}
