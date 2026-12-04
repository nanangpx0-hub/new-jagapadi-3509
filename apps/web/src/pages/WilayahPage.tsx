import { Building2, Database, Layers, Loader2, MapPin, Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { CascadingRegionSelect, type DistrictItem, type VillageItem } from '../components/CascadingRegionSelect';
import { Alert } from '@/components/ui/alert';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { TablePagination } from '@/components/ui/table-pagination';
import { usePagination } from '@/hooks/usePagination';
import { SlsBoundaryMap } from '../components/SlsBoundaryLayer';
import { districtSlsStats, listVillageSls, regionSummary, villageSlsGeo } from '../lib/api';
import { formatSlsCode } from '../lib/types';

const fmt = (n: number | undefined) => (n == null ? '…' : n.toLocaleString('id-ID'));

export function WilayahPage() {
  const [district, setDistrict] = useState<DistrictItem | null>(null);
  const [village, setVillage] = useState<VillageItem | null>(null);
  const [slsSearch, setSlsSearch] = useState('');
  const [debounced, setDebounced] = useState('');

  useEffect(() => {
    const timer = window.setTimeout(() => setDebounced(slsSearch.trim()), 300);
    return () => window.clearTimeout(timer);
  }, [slsSearch]);

  // Cakupan dihitung dari database (bukan angka tetap) agar ikut berubah saat master SLS diperbarui.
  const totalsQuery = useQuery({
    queryKey: ['region-summary'],
    queryFn: regionSummary,
    staleTime: 10 * 60_000,
  });
  const totals = totalsQuery.data;

  const statsQuery = useQuery({
    queryKey: ['district-sls-stats', district?.id],
    queryFn: () => districtSlsStats(district!.id),
    enabled: !!district,
  });

  const slsQuery = useQuery({
    queryKey: ['village-sls', village?.id, debounced],
    queryFn: () => listVillageSls(village!.id, debounced || undefined),
    enabled: !!village,
  });

  const slsGeoQuery = useQuery({
    queryKey: ['village-sls-geo', village?.id],
    queryFn: () => villageSlsGeo(village!.id),
    enabled: !!village,
    staleTime: 5 * 60_000,
  });

  const rows = slsQuery.data?.data ?? [];
  const summary = slsQuery.data?.summary;
  const slsPager = usePagination(rows);

  return (
    <div className="space-y-4">
      <div>
        <h1 className="font-display text-2xl font-semibold tracking-tight text-foreground">Master Wilayah &amp; SLS</h1>
        <p className="mt-0.5 text-xs text-muted-foreground">
          {fmt(totals?.total_districts)} kecamatan, {fmt(totals?.total_villages)} desa/kelurahan, dan {fmt(totals?.total_sls)} SLS
          (sub-SLS RT/RW/Dusun) Kabupaten Jember (BPS 3509)
          {totals?.mfd_period ? ` · MFD ${totals.mfd_period}` : ''} — terhubung PostGIS.
        </p>
      </div>

      <Card className="rounded-xl border border-border bg-card shadow-sm">
        <CardHeader className="flex flex-row items-start justify-between gap-3 space-y-0 border-b border-border px-5 py-4">
          <div>
            <CardTitle className="font-display text-base font-semibold tracking-tight text-foreground">Pemilihan Wilayah Bertingkat</CardTitle>
            <CardDescription className="mt-0.5 text-xs text-muted-foreground">Kecamatan → Desa/Kelurahan → SLS (RT/RW/Dusun)</CardDescription>
          </div>
        </CardHeader>
        <CardContent className="p-5">
        <CascadingRegionSelect
          onDistrictChange={setDistrict}
          onVillageChange={setVillage}
        />
        </CardContent>
      </Card>

      {!district && (
        <div className="grid gap-4 sm:grid-cols-3">
          <Card className="rounded-xl border border-border bg-card p-5 shadow-sm">
            <div className="flex items-center gap-3">
              <span className="flex h-10 w-10 items-center justify-center rounded-lg bg-kpi-green-bg text-kpi-green-fg">
                <Building2 size={20} />
              </span>
              <div>
                <p className="text-[11px] font-bold uppercase tracking-wider text-muted-foreground">Cakupan Wilayah</p>
                <p className="font-display text-xl font-bold text-foreground">{fmt(totals?.total_districts)} Kecamatan</p>
              </div>
            </div>
            <p className="mt-3 text-xs text-muted-foreground">
              Terdiri dari {fmt(totals?.total_villages)} desa dan kelurahan di seluruh Kabupaten Jember (BPS 3509)
              {totals?.mfd_period ? ` · MFD ${totals.mfd_period}` : ''}.
            </p>
          </Card>

          <Card className="rounded-xl border border-border bg-card p-5 shadow-sm">
            <div className="flex items-center gap-3">
              <span className="flex h-10 w-10 items-center justify-center rounded-lg bg-kpi-blue-bg text-kpi-blue-fg">
                <Layers size={20} />
              </span>
              <div>
                <p className="text-[11px] font-bold uppercase tracking-wider text-muted-foreground">Satuan Lingkungan</p>
                <p className="font-display text-xl font-bold text-foreground">{fmt(totals?.total_sls)} SLS</p>
              </div>
            </div>
            <p className="mt-3 text-xs text-muted-foreground">
              Dihitung per sub-SLS (unit terkecil Wilkerstat) dari {fmt(totals?.total_sls_induk)} SLS induk
              {totals?.period ? ` · periode ${totals.period}` : ''}.
            </p>
          </Card>

          <Card className="rounded-xl border border-border bg-card p-5 shadow-sm">
            <div className="flex items-center gap-3">
              <span className="flex h-10 w-10 items-center justify-center rounded-lg bg-kpi-amber-bg text-kpi-amber-fg">
                <Database size={20} />
              </span>
              <div>
                <p className="text-[11px] font-bold uppercase tracking-wider text-muted-foreground">Geospasial</p>
                <p className="font-display text-xl font-bold text-foreground">PostGIS Spatial</p>
              </div>
            </div>
            <p className="mt-3 text-xs text-muted-foreground">
              Batas polygon wilayah terintegrasi langsung dengan pemetaan GIS dan peta sebaran.
            </p>
          </Card>
        </div>
      )}

      {district && (
        <>
        <p className="text-[11px] text-muted-foreground">
          Kecamatan {district.name} — kode BPS {district.code}
          {district.kemendagri_code ? ` · kode Kemendagri ${district.kemendagri_code}` : ''}
        </p>
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
          <StatCard label="SLS di Kecamatan" value={statsQuery.data ? statsQuery.data.total_sls.toLocaleString('id-ID') : '—'} />
          <StatCard label="Desa/Kelurahan" value={statsQuery.data ? String(statsQuery.data.total_villages) : '—'} />
          <StatCard label="Jiwa (Muatan KK)" value={statsQuery.data ? statsQuery.data.total_muatan.toLocaleString('id-ID') : '—'} />
          <StatCard label="Luas Wilayah (ha)" value={statsQuery.data ? statsQuery.data.total_luas_ha.toLocaleString('id-ID', { maximumFractionDigits: 1 }) : '—'} />
        </div>
        </>
      )}

      {village && (
        <Card className="rounded-xl border border-border bg-card shadow-sm">
          <CardHeader className="flex flex-row items-start justify-between gap-3 space-y-0 border-b border-border px-5 py-4">
            <div>
              <CardTitle className="font-display text-base font-semibold tracking-tight text-foreground">{`SLS di Desa/Kelurahan ${village.name}`}</CardTitle>
              <CardDescription className="mt-0.5 text-xs text-muted-foreground">{village
                ? `BPS ${village.code}${village.kemendagri_code ? ` · Kemendagri ${village.kemendagri_code}` : ''} · ${village.name}`
                : undefined}</CardDescription>
            </div>
            <div className="flex shrink-0 items-center gap-2">
              {summary && (
                <span className="text-[11px] font-semibold text-muted-foreground">
                  {summary.total_sls} SLS · {summary.total_kk.toLocaleString('id-ID')} KK · {summary.total_muatan.toLocaleString('id-ID')} jiwa · {summary.total_luas_ha.toLocaleString('id-ID', { maximumFractionDigits: 2 })} ha
                </span>
              )}
            </div>
          </CardHeader>
          <CardContent className="p-0">
          <div className="border-b border-border p-4">
            <p className="mb-2 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
              Peta Batas SLS
            </p>
            {slsGeoQuery.isLoading ? (
              <div className="flex h-[320px] items-center justify-center rounded-md border border-border bg-muted">
                <Loader2 size={24} className="animate-spin text-muted-foreground" aria-hidden="true" />
              </div>
            ) : slsGeoQuery.data && slsGeoQuery.data.features.length > 0 ? (
              <SlsBoundaryMap data={slsGeoQuery.data} heightClass="h-[360px]" />
            ) : (
              <p className="rounded-md border border-border bg-muted px-4 py-6 text-center text-xs text-muted-foreground">
                Batas poligon SLS untuk desa/kelurahan ini belum tersedia.
              </p>
            )}
          </div>

          <div className="border-b border-border p-4">
            <Label className="relative block max-w-md">
              <span className="sr-only">Cari SLS</span>
              <Search size={16} className="absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
              <Input
                type="search"
                value={slsSearch}
                onChange={(e) => setSlsSearch(e.target.value)}
                placeholder="Cari nama RT/RW/Dusun atau kode…"
                className="min-h-11 w-full rounded-md border border-border bg-muted py-2 pl-9 pr-3 text-sm text-foreground placeholder:text-muted-foreground focus:outline-none focus:ring-2 focus:ring-ring"
              />
            </Label>
          </div>

          {slsQuery.isLoading ? (
            <div className="flex h-48 items-center justify-center">
              <Loader2 size={24} className="animate-spin text-muted-foreground" aria-hidden="true" />
            </div>
          ) : slsQuery.isError ? (
            <Alert variant="destructive" className="px-5 py-4 text-sm font-semibold text-destructive">
              Gagal memuat data SLS.
            </Alert>
          ) : rows.length === 0 ? (
            <p className="px-5 py-8 text-center text-sm text-muted-foreground">Tidak ada SLS cocok dengan pencarian.</p>
          ) : (
            <>
            <div className="max-h-[520px] overflow-auto [&>div]:max-h-[520px]">
              <Table className="w-full text-sm">
                <TableHeader className="sticky top-0 bg-card">
                  <TableRow className="border-b border-border text-left text-[11px] uppercase tracking-wider text-muted-foreground">
                    <TableHead className="px-4 py-2.5 font-semibold">SLS</TableHead>
                    <TableHead className="px-4 py-2.5 font-semibold">Kode</TableHead>
                    <TableHead className="px-4 py-2.5 text-right font-semibold">KK</TableHead>
                    <TableHead className="px-4 py-2.5 text-right font-semibold">Muatan</TableHead>
                    <TableHead className="px-4 py-2.5 text-right font-semibold">Luas (ha)</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody className="divide-y divide-border">
                  {slsPager.pageRows.map((sls) => (
                    <TableRow key={sls.id} className="transition-colors hover:bg-muted">
                      <TableCell className="px-4 py-2 text-foreground">{sls.name}</TableCell>
                      <TableCell className="px-4 py-2 font-mono text-xs text-muted-foreground">{formatSlsCode(sls)}</TableCell>
                      <TableCell className="px-4 py-2 text-right tabular-nums text-muted-foreground">{sls.kk?.toLocaleString('id-ID') ?? '—'}</TableCell>
                      <TableCell className="px-4 py-2 text-right tabular-nums text-muted-foreground">{sls.muatan?.toLocaleString('id-ID') ?? '—'}</TableCell>
                      <TableCell className="px-4 py-2 text-right tabular-nums text-muted-foreground">
                        {sls.luas != null ? Number(sls.luas).toLocaleString('id-ID', { maximumFractionDigits: 3 }) : '—'}
                      </TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </div>
            <TablePagination
              page={slsPager.page}
              pageCount={slsPager.pageCount}
              total={slsPager.total}
              pageSize={slsPager.pageSize}
              onPageChange={slsPager.setPage}
              onPageSizeChange={slsPager.setPageSize}
              itemLabel="SLS"
            />
            </>
          )}
          </CardContent>
        </Card>
      )}

      {!village && district && (
        <div className="flex items-start gap-2 rounded-md border border-border bg-muted px-4 py-3 text-xs text-muted-foreground">
          <MapPin size={16} className="mt-0.5 shrink-0" aria-hidden="true" />
          Pilih desa/kelurahan di atas untuk melihat daftar SLS (RT/RW/Dusun) beserta jumlah KK, muatan (jiwa), dan luas wilayahnya.
        </div>
      )}
    </div>
  );
}

function StatCard({ label, value }: { label: string; value: string }) {
  return (
    <Card className="rounded-xl border border-border bg-card p-3 shadow-sm">
      <p className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">{label}</p>
      <p className="mt-1 font-display text-xl font-bold tabular-nums text-foreground">{value}</p>
    </Card>
  );
}
