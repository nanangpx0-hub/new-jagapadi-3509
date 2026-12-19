import { useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { CloudRain, Download, Loader2, Tags, TrendingDown, TrendingUp } from 'lucide-react';
import {
  Bar,
  CartesianGrid,
  ComposedChart,
  Legend,
  Line,
  LineChart,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { SelectField } from '@/components/ui/select-field';
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table';
import { TablePagination } from '@/components/ui/table-pagination';
import { usePagination } from '@/hooks/usePagination';
import { Panel } from '../components/Panel';
import { listDistricts } from '../lib/api';
import {
  DEFAULT_PRICE_CODES,
  PRIORITY_PRICE_CODES,
  getClimateSeries,
  getPriceItems,
  getPriceSeries,
  mergeMonthly,
  toCsv,
  yearlySummary,
} from '../lib/extData';

const COLORS = ['#2e7d32', '#c62828', '#ef6c00', '#1565c0', '#6a1b9a', '#00838f', '#5d4037', '#ad1457', '#558b2f'];
const THIS_YEAR = new Date().getFullYear();
const YEARS = Array.from({ length: THIS_YEAR - 2018 + 1 }, (_, i) => 2018 + i);

const rupiah = (v: number | null | undefined) =>
  v === null || v === undefined ? '—' : `Rp${Math.round(v).toLocaleString('id-ID')}`;
const mm = (v: number | null | undefined) => (v === null || v === undefined ? '—' : `${Math.round(v).toLocaleString('id-ID')} mm`);
const bulanLabel = (p: string) => {
  const [y, m] = p.split('-').map(Number);
  return new Intl.DateTimeFormat('id-ID', { month: 'short', year: '2-digit' }).format(new Date(y, m - 1, 1));
};

const selectClass = 'min-h-10 w-full border-garis bg-panel2 text-sm text-foreground';
const labelClass = 'mb-1 block text-[11px] font-semibold uppercase tracking-wider text-muted-foreground';

export function ExternalDataPage() {
  const [fromYear, setFromYear] = useState(2018);
  const [toYear, setToYear] = useState(THIS_YEAR);
  const [districtId, setDistrictId] = useState<number | ''>('');
  const [codes, setCodes] = useState<string[]>(DEFAULT_PRICE_CODES);
  const [indexed, setIndexed] = useState(false);

  const from = `${fromYear}-01-01`;
  const to = `${toYear}-12-31`;

  const districts = useQuery({ queryKey: ['districts'], queryFn: listDistricts, staleTime: 3_600_000 });
  const items = useQuery({ queryKey: ['ext-price-items'], queryFn: getPriceItems, staleTime: 600_000 });
  const prices = useQuery({
    queryKey: ['ext-prices', codes.join(','), from, to],
    queryFn: () => getPriceSeries({ kode: codes, from, to }),
    enabled: codes.length > 0,
  });
  const chirps = useQuery({
    queryKey: ['ext-climate', 'chirps', districtId, from, to],
    queryFn: () => getClimateSeries({ source: 'chirps', district_id: districtId || undefined, from, to }),
  });
  const era5 = useQuery({
    queryKey: ['ext-climate', 'era5', districtId, from, to],
    queryFn: () => getClimateSeries({ source: 'era5', district_id: districtId || undefined, from, to }),
  });

  const labels = useMemo(() => {
    const out: Record<string, string> = {};
    for (const it of items.data?.data ?? []) if (it.kode) out[it.kode] = `${it.item_name}${it.unit ? ` (${it.unit})` : ''}`;
    return out;
  }, [items.data]);
  const availableCodes = PRIORITY_PRICE_CODES.filter((k) => labels[k]);

  const rows = useMemo(
    () => mergeMonthly(chirps.data?.data ?? [], era5.data?.data ?? [], prices.data?.data ?? []),
    [chirps.data, era5.data, prices.data],
  );

  // Indeks harga: bulan pertama yang tersedia = 100, agar komoditas berbeda satuan dapat dibandingkan.
  const priceRows = useMemo(() => {
    if (!indexed) return rows;
    const base: Record<string, number> = {};
    for (const r of rows) for (const k of codes) {
      const v = r[`harga_${k}`];
      if (base[k] === undefined && typeof v === 'number' && v > 0) base[k] = v;
    }
    return rows.map((r) => {
      const out = { ...r };
      for (const k of codes) {
        const v = r[`harga_${k}`];
        out[`harga_${k}`] = typeof v === 'number' && base[k] ? Math.round((v / base[k]) * 1000) / 10 : null;
      }
      return out;
    });
  }, [rows, codes, indexed]);

  const yearly = useMemo(() => yearlySummary(rows, codes), [rows, codes]);
  const yearlyPager = usePagination(yearly);

  const latest = useMemo(() => {
    return codes.map((k) => {
      const series = rows.filter((r) => typeof r[`harga_${k}`] === 'number');
      const last = series.at(-1);
      const lastVal = last ? (last[`harga_${k}`] as number) : null;
      const yearAgo = last ? series.find((r) => r.periode === `${Number(last.periode.slice(0, 4)) - 1}${last.periode.slice(4)}`) : undefined;
      const prevVal = yearAgo ? (yearAgo[`harga_${k}`] as number) : null;
      return {
        kode: k,
        periode: last?.periode ?? null,
        harga: lastVal,
        yoy: lastVal !== null && prevVal ? ((lastVal - prevVal) / prevVal) * 100 : null,
      };
    });
  }, [rows, codes]);

  const toggleCode = (k: string) =>
    setCodes((cur) => (cur.includes(k) ? cur.filter((c) => c !== k) : cur.length >= 6 ? cur : [...cur, k]));

  const downloadCsv = () => {
    const blob = new Blob(['﻿' + toCsv(rows, codes, labels)], { type: 'text/csv;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    const wilayah = districtId ? districts.data?.find((d) => d.id === districtId)?.name ?? 'kecamatan' : 'kabupaten';
    a.download = `harga-iklim-jember-${wilayah.toLowerCase().replace(/\s+/g, '-')}-${fromYear}-${toYear}.csv`;
    a.click();
    URL.revokeObjectURL(url);
  };

  const loading = prices.isLoading || chirps.isLoading || era5.isLoading;
  const error = prices.isError || chirps.isError || era5.isError;
  const wilayahLabel = districtId ? `Kec. ${districts.data?.find((d) => d.id === districtId)?.name ?? ''}` : 'Rata-rata Kabupaten Jember';

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="font-display text-2xl font-semibold tracking-tight text-foreground sm:text-3xl">Statistik Harga &amp; Iklim</h1>
          <p className="mt-0.5 text-xs text-muted-foreground">
            Data eksternal 2018–sekarang: harga konsumen bahan pokok dan curah hujan/cuaca historis per kecamatan.
          </p>
        </div>
        <Button
          type="button"
          variant="outline"
          onClick={downloadCsv}
          disabled={rows.length === 0}
          className="min-h-10 border-garis bg-panel font-bold text-cta hover:bg-panel2"
        >
          <Download size={16} aria-hidden="true" /> Ekspor CSV
        </Button>
      </div>

      <Panel title="Filter" bodyClassName="p-4">
        <div className="grid gap-4 sm:grid-cols-3">
          <Label className="block">
            <span className={labelClass}>Dari tahun</span>
            <SelectField className={selectClass} value={fromYear} onChange={(e) => setFromYear(Math.min(Number(e.target.value), toYear))}>
              {YEARS.map((y) => <option key={y} value={y}>{y}</option>)}
            </SelectField>
          </Label>
          <Label className="block">
            <span className={labelClass}>Sampai tahun</span>
            <SelectField className={selectClass} value={toYear} onChange={(e) => setToYear(Math.max(Number(e.target.value), fromYear))}>
              {YEARS.map((y) => <option key={y} value={y}>{y}</option>)}
            </SelectField>
          </Label>
          <Label className="block">
            <span className={labelClass}>Wilayah cuaca</span>
            <SelectField className={selectClass} value={districtId} onChange={(e) => setDistrictId(e.target.value === '' ? '' : Number(e.target.value))}>
              <option value="">Rata-rata kabupaten</option>
              {(districts.data ?? []).map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
            </SelectField>
          </Label>
        </div>
        <div className="mt-4">
          <span className={labelClass}>Komoditas harga (maks. 6)</span>
          <div className="flex flex-wrap gap-2">
            {availableCodes.map((k) => {
              const active = codes.includes(k);
              return (
                <Button
                  key={k}
                  type="button"
                  variant={active ? 'default' : 'outline'}
                  aria-pressed={active}
                  onClick={() => toggleCode(k)}
                  className={`h-auto rounded-full border px-3 py-1 text-xs font-semibold ${active ? 'border-cta bg-cta text-ctafg' : 'border-garis bg-panel2 text-muted-foreground hover:text-foreground'}`}
                >
                  {labels[k]}
                </Button>
              );
            })}
            {items.isSuccess && availableCodes.length === 0 && <p className="text-xs text-muted-foreground">Data harga belum tersedia.</p>}
          </div>
        </div>
      </Panel>

      {error && (
        <Alert variant="destructive" className="border-chip-ditolak-bg/50 bg-transparent text-sm text-chip-ditolak-fg">
          Gagal memuat sebagian data. Coba muat ulang halaman.
        </Alert>
      )}

      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        {latest.slice(0, 4).map((l) => (
          <Card key={l.kode} className="rounded-lg border border-garis bg-panel p-4 shadow-card">
            <p className="flex items-center gap-1.5 text-xs font-semibold text-muted-foreground">
              <Tags size={14} aria-hidden="true" /> {labels[l.kode] ?? l.kode}
            </p>
            <p className="mt-1 font-display text-2xl font-bold tabular-nums text-foreground">{rupiah(l.harga)}</p>
            <p className="mt-0.5 flex items-center gap-1 text-[11px] text-muted-foreground">
              {l.periode ? bulanLabel(l.periode) : '—'}
              {l.yoy !== null && (
                <span className={`inline-flex items-center gap-0.5 font-semibold ${l.yoy >= 0 ? 'text-chip-ditolak-fg' : 'text-ok'}`}>
                  {l.yoy >= 0 ? <TrendingUp size={12} aria-hidden="true" /> : <TrendingDown size={12} aria-hidden="true" />}
                  {l.yoy >= 0 ? '+' : ''}
                  {l.yoy.toFixed(1).replace('.', ',')}% thd tahun lalu
                </span>
              )}
            </p>
          </Card>
        ))}
      </div>

      <Panel
        title="Harga Konsumen Bulanan"
        subtitle="Rata-rata harga konsumen Kabupaten Jember per bulan"
        actions={
          <Label className="flex items-center gap-2 text-xs text-muted-foreground">
            <input type="checkbox" checked={indexed} onChange={(e) => setIndexed(e.target.checked)} className="h-4 w-4 accent-[var(--cta)]" />
            Tampilkan sebagai indeks (bulan pertama = 100)
          </Label>
        }
      >
        {loading ? (
          <div className="flex h-72 items-center justify-center"><Loader2 className="animate-spin text-muted-foreground" aria-hidden="true" /></div>
        ) : (
          <div className="h-80" role="img" aria-label="Grafik garis harga konsumen bulanan">
            <ResponsiveContainer width="100%" height="100%">
              <LineChart data={priceRows} margin={{ top: 8, right: 16, left: 8, bottom: 0 }}>
                <CartesianGrid strokeDasharray="3 3" stroke="var(--garis)" />
                <XAxis dataKey="periode" tickFormatter={bulanLabel} minTickGap={28} tick={{ fontSize: 11, fill: 'var(--tinta-3)' }} />
                <YAxis
                  tick={{ fontSize: 11, fill: 'var(--tinta-3)' }}
                  width={indexed ? 44 : 72}
                  tickFormatter={(v: number) => (indexed ? String(v) : `${Math.round(v / 1000)}rb`)}
                />
                <Tooltip
                  labelFormatter={(p) => bulanLabel(String(p))}
                  formatter={(v, name) => [indexed ? String(v) : rupiah(Number(v)), labels[String(name).replace('harga_', '')] ?? String(name)]}
                  contentStyle={{ background: 'var(--panel)', border: '1px solid var(--garis)', fontSize: 12 }}
                />
                <Legend formatter={(name) => labels[String(name).replace('harga_', '')] ?? String(name)} wrapperStyle={{ fontSize: 12 }} />
                {codes.map((k, i) => (
                  <Line key={k} type="monotone" dataKey={`harga_${k}`} stroke={COLORS[i % COLORS.length]} dot={false} strokeWidth={2} connectNulls={false} />
                ))}
              </LineChart>
            </ResponsiveContainer>
          </div>
        )}
        <p className="mt-3 border-t border-garis pt-2 text-[11px] text-muted-foreground">
          <strong className="text-muted-foreground">{prices.data?.meta.atribusi ?? 'Sumber: SISKAPERBAPO, Disperindag Jatim'}</strong>
          {' · '}
          {prices.data?.meta.catatan}
          {prices.data?.meta.tanggal_awal && ` · data ${prices.data.meta.tanggal_awal} s.d. ${prices.data.meta.tanggal_akhir} (${prices.data.meta.jumlah_tanggal.toLocaleString('id-ID')} hari)`}
        </p>
      </Panel>

      <Panel title="Curah Hujan Bulanan" subtitle={`${wilayahLabel} · batang = CHIRPS, garis = ERA5 & normal bulanan`}>
        {loading ? (
          <div className="flex h-72 items-center justify-center"><Loader2 className="animate-spin text-muted-foreground" aria-hidden="true" /></div>
        ) : (
          <div className="h-80" role="img" aria-label="Grafik curah hujan bulanan CHIRPS dan ERA5 terhadap normal">
            <ResponsiveContainer width="100%" height="100%">
              <ComposedChart data={rows} margin={{ top: 8, right: 16, left: 8, bottom: 0 }}>
                <CartesianGrid strokeDasharray="3 3" stroke="var(--garis)" />
                <XAxis dataKey="periode" tickFormatter={bulanLabel} minTickGap={28} tick={{ fontSize: 11, fill: 'var(--tinta-3)' }} />
                <YAxis tick={{ fontSize: 11, fill: 'var(--tinta-3)' }} width={48} unit=" mm" />
                <Tooltip
                  labelFormatter={(p) => bulanLabel(String(p))}
                  formatter={(v, name) => [mm(Number(v)), { chirps_mm: 'CHIRPS', era5_mm: 'ERA5', normal_mm: 'Normal bulanan' }[String(name)] ?? String(name)]}
                  contentStyle={{ background: 'var(--panel)', border: '1px solid var(--garis)', fontSize: 12 }}
                />
                <Legend
                  formatter={(name) => ({ chirps_mm: 'CHIRPS (satelit)', era5_mm: 'ERA5 (reanalisis)', normal_mm: 'Normal bulanan' })[String(name)] ?? String(name)}
                  wrapperStyle={{ fontSize: 12 }}
                />
                <Bar dataKey="chirps_mm" fill="#1565c0" fillOpacity={0.75} />
                <Line type="monotone" dataKey="era5_mm" stroke="#ef6c00" dot={false} strokeWidth={2} connectNulls={false} />
                <Line type="monotone" dataKey="normal_mm" stroke="var(--tinta-3)" strokeDasharray="5 4" dot={false} strokeWidth={1.5} connectNulls={false} />
              </ComposedChart>
            </ResponsiveContainer>
          </div>
        )}
        <div className="mt-3 space-y-0.5 border-t border-garis pt-2 text-[11px] text-muted-foreground">
          <p><strong className="text-muted-foreground">{chirps.data?.meta.atribusi ?? 'Sumber: CHIRPS'}</strong>{chirps.data?.meta.tanggal_akhir && ` · s.d. ${chirps.data.meta.tanggal_akhir}`}</p>
          <p><strong className="text-muted-foreground">{era5.data?.meta.atribusi ?? 'Sumber: ERA5'}</strong>{era5.data?.meta.tanggal_akhir && ` · s.d. ${era5.data.meta.tanggal_akhir}`}</p>
          <p>Kedua sumber adalah estimasi dan dapat berbeda cukup jauh; gunakan sebagai indikasi tren dan anomali, bukan angka resmi.</p>
        </div>
      </Panel>

      <Panel title="Ringkasan Tahunan" subtitle={wilayahLabel} bodyClassName="overflow-x-auto p-0">
        <Table className="min-w-full text-sm">
          <TableHeader className="bg-panel2 text-[11px] uppercase tracking-wider text-muted-foreground">
            <TableRow className="border-0">
              <TableHead className="h-auto px-3 py-2 text-left">Tahun</TableHead>
              <TableHead className="h-auto px-3 py-2 text-right"><CloudRain size={12} className="mr-1 inline" aria-hidden="true" />Hujan CHIRPS</TableHead>
              <TableHead className="h-auto px-3 py-2 text-right">Hujan ERA5</TableHead>
              <TableHead className="h-auto px-3 py-2 text-right">Hari hujan</TableHead>
              {codes.map((k) => <TableHead key={k} className="h-auto px-3 py-2 text-right">{labels[k] ?? k}</TableHead>)}
            </TableRow>
          </TableHeader>
          <TableBody className="divide-y divide-garis">
            {yearlyPager.pageRows.map((y) => (
              <TableRow key={y.tahun} className="border-0 hover:bg-panel2">
                <TableCell className="px-3 py-2 font-semibold text-foreground">{y.tahun}</TableCell>
                <TableCell className="px-3 py-2 text-right font-mono tabular-nums">
                  {mm(y.chirps_mm)}{y.bulan_chirps > 0 && y.bulan_chirps < 12 && <span className="ml-1 text-[10px] text-muted-foreground">({y.bulan_chirps} bln)</span>}
                </TableCell>
                <TableCell className="px-3 py-2 text-right font-mono tabular-nums">
                  {mm(y.era5_mm)}{y.bulan_era5 > 0 && y.bulan_era5 < 12 && <span className="ml-1 text-[10px] text-muted-foreground">({y.bulan_era5} bln)</span>}
                </TableCell>
                <TableCell className="px-3 py-2 text-right font-mono tabular-nums">{y.hari_hujan ?? '—'}</TableCell>
                {codes.map((k) => <TableCell key={k} className="px-3 py-2 text-right font-mono tabular-nums">{rupiah(y.harga[k])}</TableCell>)}
              </TableRow>
            ))}
            {yearly.length === 0 && !loading && (
              <TableRow className="border-0"><TableCell colSpan={4 + codes.length} className="px-3 py-6 text-center text-muted-foreground">Belum ada data untuk rentang ini.</TableCell></TableRow>
            )}
          </TableBody>
        </Table>
        {yearlyPager.total > 0 && (
          <TablePagination
            page={yearlyPager.page}
            pageCount={yearlyPager.pageCount}
            total={yearlyPager.total}
            pageSize={yearlyPager.pageSize}
            onPageChange={yearlyPager.setPage}
            onPageSizeChange={yearlyPager.setPageSize}
            itemLabel="tahun"
          />
        )}
      </Panel>
    </div>
  );
}

export default ExternalDataPage;
