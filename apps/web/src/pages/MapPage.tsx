import { FilterX, Layers, Loader2, MapPin } from 'lucide-react';
import { useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { SelectField } from '@/components/ui/select-field';
import { EmptyState } from '../components/EmptyState';
import { MapLegend, MapView } from '../components/MapView';
import { Panel } from '../components/Panel';
import { districtSlsGeo, listDistricts, listPestClusters, listReports } from '../lib/api';
import { useAuth } from '../lib/auth';
import { isFieldOfficerOnly } from '../lib/roles';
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
  const isPetugas = isFieldOfficerOnly(user?.roles);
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
    queryKey: ['reports-map', 'verified', isPetugas ? user?.id : 'all', reportType, subround, quarter, districtId, severity],
    queryFn: async () => {
      const params = {
        has_coordinates: true,
        // Laporan belum tervalidasi tidak ditampilkan di peta/dashboard.
        verified_only: true,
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

  const activeFilterCount = [
    reportType !== 'all',
    !!subround,
    !!quarter,
    commodity !== 'all',
    severity !== 'all',
    districtId !== 'all',
  ].filter(Boolean).length;
  const hasActiveFilter = activeFilterCount > 0;

  function resetFilters() {
    setReportType('all');
    setSubround('');
    setQuarter('');
    setCommodity('all');
    setSeverity('all');
    setDistrictId('all');
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div className="space-y-1">
          <h1 className="font-display text-2xl font-semibold tracking-tight text-foreground">Peta Sebaran GIS</h1>
          <p className="text-xs text-muted-foreground">
            Sebaran laporan berkoordinat GPS di Kabupaten Jember{isPetugas ? ' · Hanya titik laporan milik akun Anda' : ''}.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <span className="inline-flex items-center gap-1.5 rounded-full border border-border/70 bg-background/80 px-3 py-1.5 text-[11px] font-semibold text-foreground shadow-sm">
            <MapPin size={13} className="text-primary" aria-hidden="true" />
            {filtered.length} titik terpetakan
          </span>
          <span className="inline-flex items-center gap-1.5 rounded-full border border-border/60 bg-muted/50 px-3 py-1.5 text-[11px] font-medium text-muted-foreground">
            <Layers size={13} aria-hidden="true" />
            {serverTotal > reports.length ? `${serverTotal} sesuai filter (memuat ${reports.length})` : `${reports.length} data dimuat`}
          </span>
          {hasActiveFilter && (
            <span className="inline-flex items-center rounded-full border border-amber-200 bg-amber-50 px-3 py-1.5 text-[11px] font-semibold text-amber-800 dark:border-amber-800/60 dark:bg-amber-950/30 dark:text-amber-300">
              {activeFilterCount} filter aktif
            </span>
          )}
        </div>
      </div>

      <Panel
        title="Filter Peta"
        subtitle="Saring titik laporan dan atur layer GIS yang ditampilkan."
        actions={
          hasActiveFilter ? (
            <Button type="button" variant="outline" size="sm" className="h-9 gap-1.5 rounded-full px-3 text-xs" onClick={resetFilters}>
              <FilterX size={14} aria-hidden="true" />
              Reset Filter
            </Button>
          ) : undefined
        }
        bodyClassName="p-4"
      >
        <div className="space-y-4">
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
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
          </div>

          <div className="border-t border-border/70 pt-4">
            <div className="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
              <div className="space-y-2">
                <p className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Kontrol layer GIS</p>
                <div className="flex flex-wrap items-center gap-2">
                  <label
                    className={`inline-flex min-h-10 cursor-pointer items-center gap-2 rounded-full border px-3 py-2 text-sm font-semibold transition-colors ${
                      showClusters
                        ? 'border-orange-300 bg-orange-50 text-orange-800 dark:border-orange-800/70 dark:bg-orange-950/30 dark:text-orange-300'
                        : 'border-border/70 bg-background/70 text-muted-foreground hover:bg-muted/50 hover:text-foreground'
                    }`}
                  >
                    <input
                      type="checkbox"
                      checked={showClusters}
                      onChange={(e) => setShowClusters(e.target.checked)}
                      className="h-4 w-4 accent-[var(--cta)]"
                      aria-label="Tampilkan Zona Waspada / Kluster Outbreak"
                    />
                    <span className="inline-flex items-center gap-2">
                      <span aria-hidden="true" className="h-2.5 w-2.5 rounded-full bg-orange-500 ring-2 ring-orange-200 dark:ring-orange-900/60" />
                      Zona Waspada / Kluster Outbreak
                    </span>
                  </label>

                  <label
                    className={`inline-flex min-h-10 cursor-pointer items-center gap-2 rounded-full border px-3 py-2 text-sm font-semibold transition-colors ${
                      showSls
                        ? 'border-teal-300 bg-teal-50 text-teal-800 dark:border-teal-800/70 dark:bg-teal-950/30 dark:text-teal-300'
                        : 'border-border/70 bg-background/70 text-muted-foreground hover:bg-muted/50 hover:text-foreground'
                    }`}
                  >
                    <input
                      type="checkbox"
                      checked={showSls}
                      onChange={(e) => setShowSls(e.target.checked)}
                      className="h-4 w-4 accent-[var(--cta)]"
                      aria-label="Tampilkan Batas SLS (RT/RW/Dusun)"
                    />
                    <span className="inline-flex items-center gap-2">
                      <span aria-hidden="true" className="h-2.5 w-2.5 rounded-sm border border-teal-700 bg-teal-500/30" />
                      Batas SLS (RT/RW/Dusun)
                    </span>
                  </label>
                </div>
              </div>

              <Label className="block w-full sm:max-w-xs">
                <span className="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                  Rentang kluster
                </span>
                <SelectField
                  value={clusterDays}
                  onChange={(e) => setClusterDays(Number(e.target.value))}
                  className="min-h-11 w-full border-garis bg-panel2 text-sm text-foreground"
                  aria-label="Rentang kluster"
                >
                  <option value={7}>7 hari terakhir</option>
                  <option value={14}>14 hari terakhir</option>
                  <option value={30}>30 hari terakhir</option>
                </SelectField>
              </Label>
            </div>
            {showSls && districtId === 'all' && (
              <p className="mt-3 text-[11px] text-muted-foreground">
                Pilih salah satu kecamatan pada filter di atas untuk memuat batas SLS.
              </p>
            )}
          </div>
        </div>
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
        <div className="space-y-3">
          <div className="overflow-hidden rounded-2xl border border-border/70 bg-card/40 shadow-sm ring-1 ring-black/[0.02]">
            <MapView
              reports={filtered}
              clusters={showClusters ? clustersQuery.data ?? null : null}
              slsBoundary={showSls ? slsGeoQuery.data ?? null : null}
              showClusters={showClusters}
              heightClass="h-[460px] sm:h-[540px] lg:h-[600px]"
            />
          </div>
          {clustersQuery.data && showClusters && (
            <p className="text-[11px] font-semibold text-muted-foreground">
              {clustersQuery.data.meta?.cluster_count ?? clustersQuery.data.features?.length ?? 0} kluster · {clustersQuery.data.meta?.total_points ?? 0} titik · buffer 2.000 m
            </p>
          )}
          <Card className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border/70 bg-panel/90 px-4 py-3 shadow-none backdrop-blur-sm">
            <MapLegend types={legendTypes} showSls={showSls} />
            <p className="text-[11px] text-muted-foreground">
              Klik marker untuk detail laporan. Menampilkan hingga {MAP_MAX_PAGES * 15} laporan terbaru ber-GPS yang sesuai filter.
            </p>
          </Card>
        </div>
      )}

      {/* Prakiraan BMKG mengikuti filter kecamatan (remount saat filter berubah). */}
      <BmkgForecastPanel key={String(districtId)} defaultDistrictId={districtId === 'all' ? null : districtId} />
    </div>
  );
}
