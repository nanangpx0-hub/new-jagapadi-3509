import { useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import {
  AlertTriangle,
  BarChart3,
  Info,
  Loader2,
  Sprout,
  TrendingUp,
} from 'lucide-react';
import {
  Area,
  AreaChart,
  Bar,
  BarChart,
  CartesianGrid,
  Cell,
  Legend,
  Line,
  LineChart,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
} from '@/components/ui/card';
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
import { cn } from '@/lib/utils';
import {
  getBpsRanking,
  getBpsStats,
  getHarvestOutlook,
  getRiceBalance,
  getUbinanSummary,
  type BpsRegionalStatRow,
} from '../lib/api';

const BULAN_SINGKAT = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Ags', 'Sep', 'Okt', 'Nov', 'Des'];

const STATUS_BADGE: Record<string, string> = {
  atap: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300',
  asem: 'bg-sky-100 text-sky-800 dark:bg-sky-950/60 dark:text-sky-300',
  sementara: 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300',
  potensi: 'bg-orange-100 text-orange-800 dark:bg-orange-950/60 dark:text-orange-300',
};

const PROVITAS_COMMODITIES = [
  { code: 'padi_sawah', label: 'Padi Sawah (GKP)' },
  { code: 'padi_ladang', label: 'Padi Ladang (GKP)' },
  { code: 'jagung', label: 'Jagung (Pipilan)' },
  { code: 'kedelai', label: 'Kedelai' },
  { code: 'ubi_kayu', label: 'Ubi Kayu' },
  { code: 'kacang_tanah', label: 'Kacang Tanah' },
  { code: 'ubi_jalar', label: 'Ubi Jalar' },
];

function fmt(n: number | null | undefined, digits = 1): string {
  if (n === null || n === undefined || Number.isNaN(n)) return '-';
  return n.toLocaleString('id-ID', { maximumFractionDigits: digits, minimumFractionDigits: digits });
}

function EmptyPanel({ text }: { text: string }) {
  return (
    <Card className="flex h-48 items-center justify-center rounded-lg border border-dashed border-garis bg-transparent text-sm text-muted-foreground shadow-none">
      {text}
    </Card>
  );
}

export function StrategicDataPage() {
  const maxYear = Math.max(2026, new Date().getFullYear());
  const rankYears = useMemo(
    () => Array.from({ length: maxYear - 2018 + 1 }, (_, i) => maxYear - i),
    [maxYear],
  );
  const ubinanYears = useMemo(
    () => Array.from({ length: maxYear - 2023 + 1 }, (_, i) => maxYear - i),
    [maxYear],
  );

  const [trendMode, setTrendMode] = useState<'bulan' | 'subround' | 'tahun'>('bulan');
  const [rankIndicator, setRankIndicator] = useState<'luas_panen_ha' | 'produksi_gkg_ton' | 'produksi_beras_ton'>('luas_panen_ha');
  const [rankYear, setRankYear] = useState<number>(2025);
  const [provitasCommodity, setProvitasCommodity] = useState<string>('padi_sawah');
  const [riceYear, setRiceYear] = useState<number>(2025);
  const [ubinanYear, setUbinanYear] = useState<string>('');
  const [ubinanSr, setUbinanSr] = useState<string>('');

  // 1. Tren Luas Panen & Produksi Jember (3509)
  const luasTrendQ = useQuery({
    queryKey: ['bps-stats', '3509', 'luas_panen_ha', trendMode],
    queryFn: () =>
      getBpsStats({
        wilayah_kode: '3509',
        indikator: 'luas_panen_ha',
        komoditas: 'padi',
        periode_jenis: trendMode,
        tahun_dari: 2018,
      }),
  });

  const prodTrendQ = useQuery({
    queryKey: ['bps-stats', '3509', 'produksi_gkg_ton', trendMode],
    queryFn: () =>
      getBpsStats({
        wilayah_kode: '3509',
        indikator: 'produksi_gkg_ton',
        komoditas: 'padi',
        periode_jenis: trendMode,
        tahun_dari: 2018,
      }),
  });

  // 2. Fase Tumbuh Padi Jember + Prakiraan Panen
  const phaseIndicators = [
    'luas_v1_ha',
    'luas_v2_ha',
    'luas_generatif_ha',
    'luas_persiapan_lahan_ha',
    'luas_bera_ha',
    'luas_gagal_panen_ha',
  ];

  const phasesQ = useQuery({
    queryKey: ['bps-stats', '3509', 'phases'],
    queryFn: () =>
      getBpsStats({
        wilayah_kode: '3509',
        komoditas: 'padi',
        periode_jenis: 'bulan',
        tahun_dari: 2024,
      }),
  });

  const outlookQ = useQuery({
    queryKey: ['harvest-outlook', '3509'],
    queryFn: () => getHarvestOutlook('3509'),
  });

  // 3. Peringkat Jember di Jawa Timur
  const rankingQ = useQuery({
    queryKey: ['bps-ranking', rankIndicator, rankYear],
    queryFn: () =>
      getBpsRanking({
        indikator: rankIndicator,
        komoditas: 'padi',
        tahun: rankYear,
        periode_jenis: 'tahun',
        periode: 0,
      }),
  });

  // 4. Provitas Jember vs Jatim
  const provJemberQ = useQuery({
    queryKey: ['bps-stats', 'provitas', '3509', provitasCommodity],
    queryFn: () =>
      getBpsStats({
        wilayah_kode: '3509',
        indikator: 'provitas_ku_ha',
        komoditas: provitasCommodity,
        periode_jenis: 'subround',
      }),
  });

  const provJatimQ = useQuery({
    queryKey: ['bps-stats', 'provitas', '35', provitasCommodity],
    queryFn: () =>
      getBpsStats({
        wilayah_kode: '35',
        indikator: 'provitas_ku_ha',
        komoditas: provitasCommodity,
        periode_jenis: 'subround',
      }),
  });

  // 5. Neraca Beras
  const riceQ = useQuery({
    queryKey: ['rice-balance', riceYear],
    queryFn: () => getRiceBalance(riceYear, '3509'),
  });

  // 6. Ubinan per kecamatan
  const ubinanQ = useQuery({
    queryKey: ['ubinan-summary', ubinanYear, ubinanSr],
    queryFn: () =>
      getUbinanSummary({
        tahun: ubinanYear ? Number(ubinanYear) : undefined,
        subround: ubinanSr ? Number(ubinanSr) : undefined,
        komoditas_kode: 'padi_sawah',
      }),
  });

  // Gabungkan data tren Luas Panen + Produksi GKG
  const trendChartData = useMemo(() => {
    const map = new Map<
      string,
      { label: string; sortKey: string; luas_ha: number | null; produksi_ton: number | null; status: string }
    >();
    const toKey = (r: BpsRegionalStatRow) => {
      if (r.periode_jenis === 'tahun') return { sortKey: `${r.tahun}`, label: `${r.tahun}` };
      if (r.periode_jenis === 'subround') return { sortKey: `${r.tahun}-SR${r.periode}`, label: `SR${r.periode} ${r.tahun}` };
      return {
        sortKey: `${r.tahun}-${String(r.periode).padStart(2, '0')}`,
        label: `${BULAN_SINGKAT[r.periode] ?? r.periode} ${String(r.tahun).slice(2)}`,
      };
    };

    for (const r of luasTrendQ.data?.data ?? []) {
      const { sortKey, label } = toKey(r);
      const cur = map.get(sortKey) ?? { label, sortKey, luas_ha: null, produksi_ton: null, status: r.status_rilis };
      cur.luas_ha = r.nilai;
      cur.status = r.status_rilis;
      map.set(sortKey, cur);
    }
    for (const r of prodTrendQ.data?.data ?? []) {
      const { sortKey, label } = toKey(r);
      const cur = map.get(sortKey) ?? { label, sortKey, luas_ha: null, produksi_ton: null, status: r.status_rilis };
      cur.produksi_ton = r.nilai;
      map.set(sortKey, cur);
    }

    return Array.from(map.values()).sort((a, b) => a.sortKey.localeCompare(b.sortKey));
  }, [luasTrendQ.data, prodTrendQ.data]);

  // Pivot fase tumbuh bulanan
  const phaseChartData = useMemo(() => {
    const map = new Map<string, Record<string, string | number>>();
    for (const r of phasesQ.data?.data ?? []) {
      if (!phaseIndicators.includes(r.indikator)) continue;
      const sortKey = `${r.tahun}-${String(r.periode).padStart(2, '0')}`;
      const label = `${BULAN_SINGKAT[r.periode] ?? r.periode} ${String(r.tahun).slice(2)}`;
      const cur = map.get(sortKey) ?? { sortKey, label };
      cur[r.indikator] = r.nilai;
      map.set(sortKey, cur);
    }
    return Array.from(map.values()).sort((a, b) => String(a.sortKey).localeCompare(String(b.sortKey)));
  }, [phasesQ.data]);

  // Pivot Provitas Jember vs Jatim
  const provitasChartData = useMemo(() => {
    const map = new Map<string, { sortKey: string; label: string; jember: number | null; jatim: number | null }>();
    for (const r of provJemberQ.data?.data ?? []) {
      const sortKey = `${r.tahun}-SR${r.periode}`;
      const label = `${r.tahun} SR${r.periode}`;
      const cur = map.get(sortKey) ?? { sortKey, label, jember: null, jatim: null };
      cur.jember = r.nilai;
      map.set(sortKey, cur);
    }
    for (const r of provJatimQ.data?.data ?? []) {
      const sortKey = `${r.tahun}-SR${r.periode}`;
      const label = `${r.tahun} SR${r.periode}`;
      const cur = map.get(sortKey) ?? { sortKey, label, jember: null, jatim: null };
      cur.jatim = r.nilai;
      map.set(sortKey, cur);
    }
    return Array.from(map.values())
      .sort((a, b) => a.sortKey.localeCompare(b.sortKey))
      .slice(-15);
  }, [provJemberQ.data, provJatimQ.data]);

  const hasAnyProvisional = Boolean(
    luasTrendQ.data?.meta.has_provisional ||
      prodTrendQ.data?.meta.has_provisional ||
      phasesQ.data?.meta.has_provisional ||
      riceQ.data?.meta.has_provisional,
  );

  const rankingRows = rankingQ.data?.data.ranking ?? [];
  const jemberRank = rankingQ.data?.data.jember;
  const ubinanRows = ubinanQ.data?.data;
  const ubinanPager = usePagination(ubinanRows);

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <h1 className="font-display text-2xl font-semibold tracking-tight text-foreground">Data Strategis BPS</h1>
          <p className="mt-1 text-sm text-muted-foreground">
            Statistik tanaman pangan Kabupaten Jember &amp; Jawa Timur (KSA Padi, Angka Tetap, Fase Tumbuh, Provitas,
            Neraca Beras, dan Survei Ubinan).
          </p>
        </div>
      </div>

      {/* Banner kuning jika terdapat angka sementara / potensi */}
      {hasAnyProvisional && (
        <Alert className="border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
          <AlertTriangle size={18} className="text-amber-700 dark:text-amber-300" />
          <AlertDescription>
            <strong>Terdapat angka berstatus Sementara / Potensi:</strong> sebagian titik terbaru berasal dari KSA
            bulanan berjalan yang masih dapat berubah hingga penetapan Angka Tetap (ATAP) BPS.
          </AlertDescription>
        </Alert>
      )}

      {/* PANEL 1: Tren Luas Panen & Produksi Padi Jember 2018-2026 */}
      <Card className="rounded-xl border border-garis bg-panel p-5 shadow-card">
        <CardHeader className="mb-4 flex flex-wrap items-center justify-between gap-3 space-y-0 p-0">
          <div>
            <h2 className="flex items-center gap-2 font-display text-lg font-bold text-tinta">
              <TrendingUp size={18} className="text-emerald-600" />
              Tren Luas Panen &amp; Produksi Padi Jember (2018–2026)
            </h2>
            <CardDescription className="text-xs text-tinta3">
              Sumber: {luasTrendQ.data?.meta.sources.slice(0, 3).join(' · ') || 'BPS Jawa Timur / Jember'}
            </CardDescription>
          </div>
          <div className="flex rounded-lg border border-garis bg-panel2 p-0.5 text-xs font-medium">
            {(['bulan', 'subround', 'tahun'] as const).map((m) => (
              <Button
                key={m}
                type="button"
                variant={trendMode === m ? 'default' : 'ghost'}
                size="sm"
                onClick={() => setTrendMode(m)}
                className={`h-auto rounded-md px-3 py-1.5 text-xs capitalize transition ${
                  trendMode === m
                    ? 'bg-cta font-semibold text-ctafg hover:bg-cta'
                    : 'text-tinta2 hover:text-tinta'
                }`}
              >
                {m === 'bulan' ? 'Bulanan' : m === 'subround' ? 'Subround' : 'Tahunan'}
              </Button>
            ))}
          </div>
        </CardHeader>

        <CardContent className="p-0">
          {luasTrendQ.isLoading ? (
          <div className="flex h-64 items-center justify-center">
            <Loader2 className="animate-spin text-tinta3" />
          </div>
        ) : trendChartData.length === 0 ? (
          <EmptyPanel text="Belum ada data tren luas panen/produksi padi yang tersedia." />
        ) : (
          <>
            <div className="h-72 w-full">
              <ResponsiveContainer width="100%" height="100%">
                <LineChart data={trendChartData} margin={{ top: 8, right: 16, left: 8, bottom: 4 }}>
                  <CartesianGrid strokeDasharray="3 3" strokeOpacity={0.25} />
                  <XAxis dataKey="label" tick={{ fontSize: 11 }} minTickGap={18} />
                  <YAxis yAxisId="left" tick={{ fontSize: 11 }} />
                  <YAxis yAxisId="right" orientation="right" tick={{ fontSize: 11 }} />
                  <Tooltip />
                  <Legend />
                  <Line
                    yAxisId="left"
                    type="monotone"
                    dataKey="luas_ha"
                    name="Luas Panen (ha)"
                    stroke="#059669"
                    strokeWidth={2}
                    dot={false}
                  />
                  <Line
                    yAxisId="right"
                    type="monotone"
                    dataKey="produksi_ton"
                    name="Produksi GKG (ton)"
                    stroke="#2563eb"
                    strokeWidth={2}
                    dot={false}
                  />
                </LineChart>
              </ResponsiveContainer>
            </div>
            <div className="mt-3 flex flex-wrap items-center gap-2 text-xs text-tinta3">
              <span>Status rilis tersedia:</span>
              {Array.from(new Set(trendChartData.map((d) => d.status))).map((st) => (
                <Badge
                  key={st}
                  variant="outline"
                  className={cn('rounded-full px-2 py-0.5 font-semibold uppercase', STATUS_BADGE[st] ?? '')}
                >
                  {st}
                </Badge>
              ))}
            </div>
          </>
          )}
        </CardContent>
      </Card>

      {/* PANEL 2: Fase Tumbuh & Prakiraan Panen 1-3 Bulan */}
      <Card className="rounded-xl border border-garis bg-panel p-5 shadow-card">
        <CardHeader className="mb-4 flex flex-wrap items-start justify-between gap-3 space-y-0 p-0">
          <div>
            <h2 className="flex items-center gap-2 font-display text-lg font-bold text-tinta">
              <Sprout size={18} className="text-emerald-600" />
              Fase Tumbuh Padi &amp; Prakiraan Panen 1–3 Bulan (Jember)
            </h2>
            <CardDescription className="text-xs text-tinta3">
              {outlookQ.data?.meta.catatan || 'Prakiraan indikatif berbasis fase tumbuh KSA, bukan angka resmi BPS.'}
            </CardDescription>
          </div>
          {outlookQ.data?.data.bulan_dasar && (
            <Badge variant="secondary" className="rounded-md bg-panel2 px-2.5 py-1 text-xs font-medium text-tinta2">
              Amatan terakhir: {outlookQ.data.data.bulan_dasar}
            </Badge>
          )}
        </CardHeader>

        <CardContent className="p-0">
          {/* Kartu prakiraan 1-3 bulan */}
          {(outlookQ.data?.data.outlook ?? []).length > 0 && (
            <div className="mb-5 grid gap-3 sm:grid-cols-3">
              {outlookQ.data!.data.outlook.map((o) => (
                <Card key={o.horizon_bulan} className="rounded-lg border border-garis bg-panel2 p-3.5 shadow-none">
                  <div className="flex items-center justify-between text-xs text-tinta3">
                    <span>
                      Bulan +{o.horizon_bulan}: {BULAN_SINGKAT[o.bulan]} {o.tahun}
                    </span>
                    <Badge
                      variant="outline"
                      className="rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold text-amber-800 dark:bg-amber-950/60 dark:text-amber-300"
                    >
                      Indikatif
                    </Badge>
                  </div>
                  <div className="mt-1.5 text-xl font-bold text-tinta">{fmt(o.potensi_luas_panen_ha, 1)} ha</div>
                  <div className="mt-1 text-xs text-tinta2">Dari fase {o.fase_sumber}</div>
                  {o.luas_panen_aktual_ha !== null && (
                    <div className="mt-1 text-xs text-tinta3">
                      Aktual ({o.status_aktual}): {fmt(o.luas_panen_aktual_ha, 1)} ha
                    </div>
                  )}
                </Card>
              ))}
            </div>
          )}

          {phaseChartData.length === 0 ? (
          <EmptyPanel text="Data fase tumbuh belum tersedia untuk peran ini atau belum diimpor." />
        ) : (
          <div className="h-64 w-full">
            <ResponsiveContainer width="100%" height="100%">
              <AreaChart data={phaseChartData} margin={{ top: 8, right: 16, left: 8, bottom: 4 }}>
                <CartesianGrid strokeDasharray="3 3" strokeOpacity={0.25} />
                <XAxis dataKey="label" tick={{ fontSize: 11 }} />
                <YAxis tick={{ fontSize: 11 }} />
                <Tooltip />
                <Legend />
                <Area type="monotone" dataKey="luas_generatif_ha" stackId="1" name="Generatif (G)" stroke="#eab308" fill="#fef08a" />
                <Area type="monotone" dataKey="luas_v2_ha" stackId="1" name="Vegetatif Akhir (V2)" stroke="#16a34a" fill="#86efac" />
                <Area type="monotone" dataKey="luas_v1_ha" stackId="1" name="Vegetatif Awal (V1)" stroke="#0ea5e9" fill="#bae6fd" />
                <Area type="monotone" dataKey="luas_persiapan_lahan_ha" stackId="1" name="Persiapan Lahan" stroke="#a855f7" fill="#e9d5ff" />
                <Area type="monotone" dataKey="luas_bera_ha" stackId="1" name="Bera" stroke="#9ca3af" fill="#e5e7eb" />
                <Area type="monotone" dataKey="luas_gagal_panen_ha" stackId="1" name="Gagal Panen" stroke="#dc2626" fill="#fecaca" />
              </AreaChart>
            </ResponsiveContainer>
          </div>
        )}
        </CardContent>
      </Card>

      {/* PANEL 3: Peringkat Jember di Jawa Timur (38 Kab/Kota) */}
      <Card className="rounded-xl border border-garis bg-panel p-5 shadow-card">
        <CardHeader className="mb-4 flex flex-wrap items-center justify-between gap-3 space-y-0 p-0">
          <div>
            <h2 className="flex items-center gap-2 font-display text-lg font-bold text-tinta">
              <BarChart3 size={18} className="text-blue-600" />
              Peringkat Kabupaten Jember di Jawa Timur ({rankingQ.data?.meta.total_kabkota ?? rankingRows.length} Kab/Kota)
            </h2>
            {jemberRank && (
              <p className="mt-0.5 text-sm text-muted-foreground">
                Jember peringkat <strong className="text-emerald-700 dark:text-emerald-400">#{jemberRank.rank}</strong>{' '}
                dari {rankingRows.length} kab/kota ({fmt(jemberRank.nilai, 1)} {jemberRank.satuan} · pangsa{' '}
                <strong>{fmt(jemberRank.share_pct, 2)}%</strong> dari total Jatim).
              </p>
            )}
          </div>
          <div className="flex flex-wrap gap-2 text-xs">
            <div className="w-full sm:w-auto">
              <SelectField
                value={rankIndicator}
                onChange={(e) => setRankIndicator(e.target.value as typeof rankIndicator)}
                className="h-9 border-garis bg-panel2 text-xs text-tinta"
                aria-label="Indikator peringkat"
              >
                <option value="luas_panen_ha">Luas Panen (ha)</option>
                <option value="produksi_gkg_ton">Produksi GKG (ton)</option>
                <option value="produksi_beras_ton">Produksi Beras (ton)</option>
              </SelectField>
            </div>
            <div className="w-full sm:w-auto">
              <SelectField
                value={rankYear}
                onChange={(e) => setRankYear(Number(e.target.value))}
                className="h-9 border-garis bg-panel2 text-xs text-tinta"
                aria-label="Tahun peringkat"
              >
                {rankYears.map((y) => (
                  <option key={y} value={y}>
                    {y}
                  </option>
                ))}
              </SelectField>
            </div>
          </div>
        </CardHeader>

        <CardContent className="p-0">
          {rankingRows.length === 0 ? (
          <EmptyPanel text="Data peringkat kab/kota Jawa Timur belum tersedia untuk tahun terpilih." />
        ) : (
          <div className="h-[520px] w-full">
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={rankingRows.slice(0, 20)} layout="vertical" margin={{ top: 4, right: 24, left: 95, bottom: 4 }}>
                <CartesianGrid strokeDasharray="3 3" strokeOpacity={0.25} />
                <XAxis type="number" tick={{ fontSize: 11 }} />
                <YAxis type="category" dataKey="wilayah_nama" tick={{ fontSize: 11 }} width={90} />
                <Tooltip />
                <Bar dataKey="nilai" name="Nilai">
                  {rankingRows.slice(0, 20).map((entry) => (
                    <Cell key={entry.wilayah_kode} fill={entry.is_jember ? '#059669' : '#94a3b8'} />
                  ))}
                </Bar>
              </BarChart>
            </ResponsiveContainer>
          </div>
        )}
          <p className="mt-2 text-xs text-tinta3">
            Menampilkan 20 besar dari {rankingRows.length} kab/kota Jatim. Sumber: {rankingQ.data?.meta.source_file ?? '-'}{' '}
            ({rankingQ.data?.meta.status_rilis ?? '-'}).
          </p>
        </CardContent>
      </Card>

      {/* PANEL 4 & 5: Provitas Jember vs Jatim & Neraca Beras */}
      <div className="grid gap-6 lg:grid-cols-2">
        <Card className="rounded-xl border border-garis bg-panel p-5 shadow-card">
          <CardHeader className="mb-3 flex flex-wrap items-center justify-between gap-2 space-y-0 p-0">
            <div>
              <h2 className="font-display text-base font-bold text-tinta">Provitas Jember vs Jawa Timur</h2>
              <CardDescription className="text-xs text-tinta3">Perbandingan produktivitas per subround (ku/ha)</CardDescription>
            </div>
            <div className="w-full sm:w-auto">
              <SelectField
                value={provitasCommodity}
                onChange={(e) => setProvitasCommodity(e.target.value)}
                className="h-9 border-garis bg-panel2 text-xs text-tinta"
                aria-label="Komoditas provitas"
              >
                {PROVITAS_COMMODITIES.map((c) => (
                  <option key={c.code} value={c.code}>
                    {c.label}
                  </option>
                ))}
              </SelectField>
            </div>
          </CardHeader>
          <CardContent className="p-0">
            {provitasChartData.length === 0 ? (
            <EmptyPanel text="Data provitas belum tersedia untuk komoditas ini." />
          ) : (
            <div className="h-64 w-full">
              <ResponsiveContainer width="100%" height="100%">
                <BarChart data={provitasChartData}>
                  <CartesianGrid strokeDasharray="3 3" strokeOpacity={0.25} />
                  <XAxis dataKey="label" tick={{ fontSize: 10 }} />
                  <YAxis tick={{ fontSize: 11 }} />
                  <Tooltip />
                  <Legend />
                  <Bar dataKey="jember" name="Kab. Jember" fill="#059669" />
                  <Bar dataKey="jatim" name="Prov. Jawa Timur" fill="#64748b" />
                </BarChart>
              </ResponsiveContainer>
            </div>
            )}
          </CardContent>
        </Card>

        <Card className="rounded-xl border border-garis bg-panel p-5 shadow-card">
          <CardHeader className="mb-3 flex flex-wrap items-center justify-between gap-2 space-y-0 p-0">
            <div>
              <h2 className="font-display text-base font-bold text-tinta">Neraca Beras Kabupaten Jember</h2>
              <CardDescription className="text-xs text-tinta3">
                Konsumsi: {fmt(riceQ.data?.meta.konsumsi_kg_kapita_tahun, 2)} kg/kapita/thn (thn{' '}
                {riceQ.data?.meta.konsumsi_tahun ?? '-'})
              </CardDescription>
            </div>
            <div className="w-full sm:w-auto">
              <SelectField
                value={riceYear}
                onChange={(e) => setRiceYear(Number(e.target.value))}
                className="h-9 border-garis bg-panel2 text-xs text-tinta"
                aria-label="Tahun neraca beras"
              >
                {[2026, 2025, 2024, 2023].map((y) => (
                  <option key={y} value={y}>
                    {y}
                  </option>
                ))}
              </SelectField>
            </div>
          </CardHeader>

          <CardContent className="p-0">
            {riceQ.data && (
            <div className="mb-3 grid grid-cols-3 gap-2 text-center text-xs">
              <Card className="rounded-lg border border-garis bg-panel2 p-2 shadow-none">
                <div className="text-muted-foreground">Produksi Beras</div>
                <div className="font-bold text-foreground">{fmt(riceQ.data.data.tahunan.produksi_beras_ton, 0)} ton</div>
              </Card>
              <Card className="rounded-lg border border-garis bg-panel2 p-2 shadow-none">
                <div className="text-muted-foreground">Kebutuhan</div>
                <div className="font-bold text-foreground">{fmt(riceQ.data.data.tahunan.kebutuhan_beras_ton, 0)} ton</div>
              </Card>
              <Card className="rounded-lg border border-garis bg-panel2 p-2 shadow-none">
                <div className="text-muted-foreground">Surplus / Defisit</div>
                <div
                  className={`font-bold ${
                    riceQ.data.data.tahunan.surplus_defisit_ton >= 0
                      ? 'text-emerald-700 dark:text-emerald-400'
                      : 'text-rose-600 dark:text-rose-400'
                  }`}
                >
                  {fmt(riceQ.data.data.tahunan.surplus_defisit_ton, 0)} ton
                </div>
              </Card>
            </div>
            )}

          {(riceQ.data?.data.bulanan ?? []).every((b) => b.produksi_beras_ton === null) ? (
            <EmptyPanel text="Belum ada data produksi beras untuk tahun ini." />
          ) : (
            <div className="h-52 w-full">
              <ResponsiveContainer width="100%" height="100%">
                <BarChart
                  data={(riceQ.data?.data.bulanan ?? []).map((b) => ({
                    ...b,
                    label: BULAN_SINGKAT[b.bulan],
                  }))}
                >
                  <CartesianGrid strokeDasharray="3 3" strokeOpacity={0.25} />
                  <XAxis dataKey="label" tick={{ fontSize: 11 }} />
                  <YAxis tick={{ fontSize: 11 }} />
                  <Tooltip />
                  <Legend />
                  <Bar dataKey="produksi_beras_ton" name="Produksi (ton)" fill="#059669" />
                  <Bar dataKey="kebutuhan_beras_ton" name="Kebutuhan (ton)" fill="#f59e0b" />
                </BarChart>
              </ResponsiveContainer>
            </div>
            )}
          </CardContent>
        </Card>
      </div>

      {/* PANEL 6: Ringkasan Ubinan BPS per Kecamatan */}
      <Card className="rounded-xl border border-garis bg-panel p-5 shadow-card">
        <CardHeader className="mb-3 flex flex-wrap items-center justify-between gap-2 space-y-0 p-0">
          <div>
            <h2 className="font-display text-base font-bold text-tinta">Ringkasan Survei Ubinan BPS per Kecamatan</h2>
            <CardDescription className="text-xs text-tinta3">
              Hanya sampel final (Approved/Completed) Padi Sawah · Total sampel:{' '}
              {ubinanQ.data?.meta.total_samples ?? 0}
              {ubinanQ.data?.meta.privacy_threshold
                ? ` · Ambang privasi viewer: n < ${ubinanQ.data.meta.privacy_threshold} disupresi`
                : ''}
            </CardDescription>
          </div>
          <div className="flex flex-wrap gap-2 text-xs">
            <div className="w-full sm:w-auto">
              <SelectField
                value={ubinanYear}
                onChange={(e) => setUbinanYear(e.target.value)}
                className="h-9 border-garis bg-panel2 text-xs text-tinta"
                aria-label="Filter tahun ubinan"
              >
                <option value="">Semua Tahun</option>
                {ubinanYears.map((y) => (
                  <option key={y} value={String(y)}>
                    {y}
                  </option>
                ))}
              </SelectField>
            </div>
            <div className="w-full sm:w-auto">
              <SelectField
                value={ubinanSr}
                onChange={(e) => setUbinanSr(e.target.value)}
                className="h-9 border-garis bg-panel2 text-xs text-tinta"
                aria-label="Filter subround ubinan"
              >
                <option value="">Semua Subround</option>
                <option value="1">Subround 1 (Jan–Apr)</option>
                <option value="2">Subround 2 (Mei–Ags)</option>
                <option value="3">Subround 3 (Sep–Des)</option>
              </SelectField>
            </div>
          </div>
        </CardHeader>

        <CardContent className="p-0">
          {(ubinanQ.data?.data ?? []).length === 0 ? (
          <EmptyPanel text="Belum ada data sampel ubinan final yang diimpor." />
        ) : (
          <div className="overflow-x-auto">
            <Table className="text-xs">
              <TableHeader className="border-b border-garis text-tinta3">
                <TableRow>
                  <TableHead className="h-auto px-3 py-2">Kecamatan</TableHead>
                  <TableHead className="h-auto px-3 py-2">Subround</TableHead>
                  <TableHead className="h-auto px-3 py-2 text-right">n Sampel</TableHead>
                  <TableHead className="h-auto px-3 py-2 text-right">Rata-rata (ku/ha)</TableHead>
                  <TableHead className="h-auto px-3 py-2 text-right">Median (ku/ha)</TableHead>
                  <TableHead className="h-auto px-3 py-2 text-right">Min–Maks</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody className="divide-y divide-garis text-tinta">
                {ubinanPager.pageRows.map((r) => (
                  <TableRow key={`${r.district_id}-${r.subround}-${r.tahun}`}>
                    <TableCell className="px-3 py-2 font-medium">{r.district_name ?? r.district_code}</TableCell>
                    <TableCell className="px-3 py-2">
                      SR{r.subround} {r.tahun}
                    </TableCell>
                    <TableCell className="px-3 py-2 text-right">{r.n_sampel}</TableCell>
                    <TableCell className="px-3 py-2 text-right">
                      {r.suppressed ? (
                        <span className="inline-flex items-center gap-1 text-tinta3">
                          <Info size={12} /> Disupresi
                        </span>
                      ) : (
                        fmt(r.rata_rata_ku_ha, 2)
                      )}
                    </TableCell>
                    <TableCell className="px-3 py-2 text-right">{r.suppressed ? '-' : fmt(r.median_ku_ha, 2)}</TableCell>
                    <TableCell className="px-3 py-2 text-right">
                      {r.suppressed ? '-' : `${fmt(r.min_ku_ha, 1)}–${fmt(r.maks_ku_ha, 1)}`}
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>
          )}
          {ubinanPager.total > 0 && (
            <TablePagination
              page={ubinanPager.page}
              pageCount={ubinanPager.pageCount}
              total={ubinanPager.total}
              pageSize={ubinanPager.pageSize}
              onPageChange={ubinanPager.setPage}
              onPageSizeChange={ubinanPager.setPageSize}
              itemLabel="kecamatan"
            />
          )}
        </CardContent>
      </Card>
    </div>
  );
}

export default StrategicDataPage;
