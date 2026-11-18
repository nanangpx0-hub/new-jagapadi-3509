import { Activity, Check, ClipboardCopy, Clock3, Download, Loader2, MapPinned, ShieldCheck, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Panel } from '../components/Panel';
import { KpiCard } from '../components/KpiCard';
import {
  downloadPhenomenaCsvUrl,
  downloadPhenomenaXlsxUrl,
  getAccuracy,
  getMonitoring,
  getPdrbPhenomena,
  getPhenomenaSummary,
  listDistricts,
  listPeriodClosures,
  closePeriod,
  reopenPeriod,
  type PeriodClosure,
  type PhenomenaParams,
} from '../lib/api';
import { useAuth } from '../lib/auth';

const MONTHS = [
  [1, 'Januari'], [2, 'Februari'], [3, 'Maret'], [4, 'April'], [5, 'Mei'], [6, 'Juni'],
  [7, 'Juli'], [8, 'Agustus'], [9, 'September'], [10, 'Oktober'], [11, 'November'], [12, 'Desember'],
] as const;

const COMMODITIES = ['Jagung', 'Kedelai', 'Tembakau', 'Tebu', 'Edamame', 'Cabai', 'Hortikultura', 'Lainnya'];

const selectClass =
  'min-h-11 w-full rounded-md border border-garis bg-panel2 px-3 text-sm text-tinta focus:outline-none focus:ring-2 focus:ring-cta';
const labelClass = 'mb-1 block text-[11px] font-semibold uppercase tracking-wider text-tinta3';

function num(value: number | string | null | undefined, digits = 0): string {
  if (value === null || value === undefined) return '—';
  if (typeof value === 'string') return value; // nilai tersupresi, mis. "<3" (P3-2/FIX-4)
  return value.toLocaleString('id-ID', { minimumFractionDigits: digits, maximumFractionDigits: digits });
}

export function PhenomenaPage() {
  const currentYear = new Date().getFullYear();
  const [year, setYear] = useState(String(currentYear));
  const [month, setMonth] = useState('');
  const [subround, setSubround] = useState('');
  const [quarter, setQuarter] = useState('');
  const [commodity, setCommodity] = useState('padi');
  const [districtId, setDistrictId] = useState('');
  const [copied, setCopied] = useState(false);
  const [tab, setTab] = useState<'rekap' | 'pdrb' | 'akurasi' | 'monitoring'>('rekap');
  const { hasPermission } = useAuth();
  const queryClient = useQueryClient();
  const [closeType, setCloseType] = useState('quarter');
  const [closeValue, setCloseValue] = useState('1');
  const [closeNote, setCloseNote] = useState('');
  const periodsQuery = useQuery({
    queryKey: ['period-closures', year],
    queryFn: () => listPeriodClosures(Number(year) || currentYear),
  });
  const bisaTutup = hasPermission('periods.close');

  const params: PhenomenaParams = {
    year: Number(year) || undefined,
    month: month ? Number(month) : undefined,
    subround: subround ? Number(subround) : undefined,
    quarter: quarter ? Number(quarter) : undefined,
    commodity: commodity ? commodity.toLowerCase() : undefined,
    district_id: districtId ? Number(districtId) : undefined,
  };

  const summaryQuery = useQuery({
    queryKey: ['phenomena-summary', params],
    queryFn: () => getPhenomenaSummary(params),
  });
  const districtsQuery = useQuery({ queryKey: ['districts'], queryFn: listDistricts });
  const pdrbQuery = useQuery({
    queryKey: ['phenomena-pdrb', year, quarter],
    queryFn: () => getPdrbPhenomena(
      Number(year) || currentYear,
      quarter ? Number(quarter) : Math.ceil((new Date().getMonth() + 1) / 3),
    ),
    enabled: tab === 'pdrb',
  });
  const monitoringQuery = useQuery({
    queryKey: ['monitoring', year, month, quarter],
    queryFn: () => getMonitoring({
      year: Number(year) || currentYear,
      month: month ? Number(month) : undefined,
      quarter: quarter ? Number(quarter) : undefined,
    }),
    enabled: tab === 'monitoring',
  });
  const accuracyQuery = useQuery({
    queryKey: ['accuracy', year, commodity],
    queryFn: () => getAccuracy({ year: Number(year) || currentYear, commodity: commodity || undefined }),
    enabled: tab === 'akurasi',
  });

  const summary = summaryQuery.data;
  const narratives = summary?.narratives ?? [];
  const csvUrl = downloadPhenomenaCsvUrl(params);
  const xlsxUrl = downloadPhenomenaXlsxUrl(params);

  const copyAll = async () => {
    try {
      await navigator.clipboard.writeText(narratives.map((item) => item.narrative).join('\n\n'));
      setCopied(true);
      window.setTimeout(() => setCopied(false), 2000);
    } catch {
      setCopied(false);
    }
  };

  return (
    <div className="space-y-5">
      <div>
        <h1 className="font-display text-2xl font-bold tracking-tight text-tinta">Rekap Fenomena BPS</h1>
        <p className="mt-0.5 text-xs text-tinta2">
          Rekapitulasi 6 domain fenomena, cakupan wilayah, dan generator narasi KSA / Ubinan / PDRB.
        </p>
        {summary?.data_status ? (
          <span
            className={`mt-2 inline-flex rounded-full px-2.5 py-1 text-[11px] font-bold ${
              summary.data_status === 'terverifikasi'
                ? 'bg-chip-verifikasi-bg text-chip-verifikasi-fg'
                : 'bg-chip-warn-bg/40 text-chip-warn-fg'
            }`}
          >
            {summary.data_status === 'terverifikasi'
              ? 'Status data: Terverifikasi'
              : 'Status data: Termasuk belum terverifikasi'}
          </span>
        ) : null}
      </div>

      <div className="flex gap-2 border-b border-garis" role="tablist" aria-label="Jenis rekap">
        {([['rekap', 'Rekap Fenomena'], ['pdrb', 'Fenomena PDRB'], ['akurasi', 'Evaluasi Akurasi'], ['monitoring', 'Monitoring Lapangan']] as const).map(([key, label]) => (
          <button
            key={key}
            type="button"
            role="tab"
            aria-selected={tab === key}
            onClick={() => setTab(key)}
            className={`-mb-px border-b-2 px-3 py-2 text-sm font-semibold ${
              tab === key ? 'border-cta text-cta' : 'border-transparent text-tinta3 hover:text-tinta'
            }`}
          >
            {label}
          </button>
        ))}
      </div>

      {tab === 'rekap' ? (
        <>
      <Panel title="Filter Periode & Wilayah" bodyClassName="p-4">
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
          <label>
            <span className={labelClass}>Tahun</span>
            <select className={selectClass} value={year} onChange={(e) => { setYear(e.target.value); setMonth(''); setSubround(''); setQuarter(''); }}>
              {[currentYear, currentYear - 1, currentYear - 2].map((item) => (
                <option key={item} value={item}>{item}</option>
              ))}
            </select>
          </label>
          <label>
            <span className={labelClass}>Bulan</span>
            <select className={selectClass} value={month} onChange={(e) => { setMonth(e.target.value); setSubround(''); setQuarter(''); }}>
              <option value="">Semua bulan</option>
              {MONTHS.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
            </select>
          </label>
          <label>
            <span className={labelClass}>Subround Ubinan</span>
            <select className={selectClass} value={subround} onChange={(e) => { setSubround(e.target.value); setMonth(''); setQuarter(''); }}>
              <option value="">Semua SR</option>
              <option value="1">SR I (Jan–Apr)</option>
              <option value="2">SR II (Mei–Agu)</option>
              <option value="3">SR III (Sep–Des)</option>
            </select>
          </label>
          <label>
            <span className={labelClass}>Triwulan PDRB</span>
            <select className={selectClass} value={quarter} onChange={(e) => { setQuarter(e.target.value); setMonth(''); setSubround(''); }}>
              <option value="">Semua Tw</option>
              <option value="1">Tw I</option>
              <option value="2">Tw II</option>
              <option value="3">Tw III</option>
              <option value="4">Tw IV</option>
            </select>
          </label>
          <label>
            <span className={labelClass}>Komoditas</span>
            <select className={selectClass} value={commodity} onChange={(e) => setCommodity(e.target.value)}>
              <option value="padi">Padi (Default KSA)</option>
              <option value="all">Semua komoditas</option>
              {COMMODITIES.map((item) => <option key={item} value={item.toLowerCase()}>{item}</option>)}
            </select>
          </label>
          <label>
            <span className={labelClass}>Kecamatan</span>
            <select className={selectClass} value={districtId} onChange={(e) => setDistrictId(e.target.value)}>
              <option value="">Semua kecamatan</option>
              {(districtsQuery.data ?? []).map((district) => (
                <option key={district.id} value={district.id}>{district.code} — {district.name}</option>
              ))}
            </select>
          </label>
        </div>
      </Panel>

      <Panel title="Status Periode" bodyClassName="p-5">
        {bisaTutup ? (
          <div className="mb-3 flex flex-wrap items-end gap-2">
            <label className="text-[11px] font-semibold text-tinta3">
              Jenis
              <select className={selectClass} value={closeType} onChange={(e) => setCloseType(e.target.value)}>
                <option value="quarter">Triwulan</option>
                <option value="month">Bulan</option>
                <option value="subround">Subround</option>
                <option value="year">Tahun</option>
              </select>
            </label>
            <label className="text-[11px] font-semibold text-tinta3">
              Nilai
              <input className={selectClass} value={closeValue} onChange={(e) => setCloseValue(e.target.value)} />
            </label>
            <label className="text-[11px] font-semibold text-tinta3">
              Catatan
              <input className={selectClass} value={closeNote} onChange={(e) => setCloseNote(e.target.value)} />
            </label>
            <button
              type="button"
              className="inline-flex min-h-10 items-center rounded-md bg-cta px-3 py-2 text-xs font-bold text-ctafg"
              onClick={async () => {
                await closePeriod({
                  year: Number(year) || currentYear,
                  period_type: closeType,
                  period_value: closeValue,
                  note: closeNote || undefined,
                });
                setCloseNote('');
                await Promise.all([
                  queryClient.invalidateQueries({ queryKey: ['period-closures'] }),
                  queryClient.invalidateQueries({ queryKey: ['phenomena-summary'] }),
                  queryClient.invalidateQueries({ queryKey: ['phenomena-pdrb'] }),
                ]);
              }}
            >
              Tutup periode &amp; simpan snapshot
            </button>
          </div>
        ) : null}
        <div className="space-y-1">
          {(periodsQuery.data ?? []).length === 0 ? (
            <p className="text-xs text-tinta3">Belum ada periode yang ditutup.</p>
          ) : (periodsQuery.data ?? []).map((closure: PeriodClosure) => (
            <div key={closure.id} className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-garis bg-panel2 px-3 py-2 text-xs">
              <span className="font-mono">{closure.year} {closure.period_type} {closure.period_value}</span>
              <span className="text-tinta3">
                {closure.reopened_at ? 'Dibuka kembali' : `Ditutup ${closure.closed_at ? new Date(closure.closed_at).toLocaleDateString('id-ID') : '—'}`}
                {' · '}{closure.snapshot_hash.slice(0, 10)}
              </span>
              {bisaTutup && !closure.reopened_at ? (
                <button
                  type="button"
                  className="rounded-md border border-garis px-2 py-1 font-bold text-tinta2"
                  onClick={async () => {
                    const note = window.prompt('Alasan pembukaan kembali (min. 10 karakter)');
                    if (!note || note.length < 10) return;
                    await reopenPeriod(closure.id, note);
                    await Promise.all([
                      queryClient.invalidateQueries({ queryKey: ['period-closures'] }),
                      queryClient.invalidateQueries({ queryKey: ['phenomena-summary'] }),
                      queryClient.invalidateQueries({ queryKey: ['phenomena-pdrb'] }),
                    ]);
                  }}
                >
                  Buka kembali
                </button>
              ) : null}
            </div>
          ))}
        </div>
      </Panel>

      {summary?.period_closed ? (
        <div role="status" className="rounded-md border-2 border-blue-500 bg-blue-50 px-4 py-3 text-sm text-blue-800">
          Periode ditutup pada {summary.closed_at ? new Date(summary.closed_at).toLocaleString('id-ID') : '—'} —
          angka berasal dari snapshot ({summary.snapshot_hash?.slice(0, 12)}…).
          {summary.live_delta ? ` Selisih data live: ${summary.live_delta.total_laporan} laporan, ${summary.live_delta.luas_panen_ha} Ha panen.` : ''}
        </div>
      ) : null}

      {summary?.ksa_meta?.is_simulated ? (
        <div role="alert" className="rounded-md border-2 border-red-600 bg-red-50 px-4 py-3 text-sm font-bold text-red-700">
          <TriangleAlert size={16} className="mr-2 inline-block align-text-bottom" aria-hidden="true" />
          DATA KSA SIMULASI — bukan angka BPS
          <span className="ml-2 font-normal">
            (sumber: {summary.ksa_meta.source ?? '—'}, status: {summary.ksa_meta.release_status ?? '—'}, versi: {summary.ksa_meta.data_version ?? '—'})
          </span>
        </div>
      ) : null}

      {summaryQuery.isLoading ? (
        <div className="flex h-48 items-center justify-center">
          <Loader2 size={28} className="animate-spin text-tinta3" aria-hidden="true" />
        </div>
      ) : summaryQuery.isError ? (
        <p role="alert" className="rounded-md border border-chip-ditolak-bg bg-chip-ditolak-bg/40 px-4 py-3 text-sm font-semibold text-chip-ditolak-fg">
          Gagal memuat rekap. {(summaryQuery.error as Error)?.message}
        </p>
      ) : summary ? (
        <>
          <Panel title={`Cakupan Wilayah — ${summary.period_label}`} bodyClassName="p-5">
            <div className="grid gap-3 sm:grid-cols-3">
              <div className="rounded-lg border border-garis bg-panel2 p-4">
                <p className="text-[11px] font-semibold uppercase tracking-wider text-tinta3">Total Kecamatan</p>
                <p className="mt-1 text-2xl font-bold text-tinta">{summary.coverage.total_districts}</p>
              </div>
              <div className="rounded-lg border border-garis bg-panel2 p-4">
                <p className="text-[11px] font-semibold uppercase tracking-wider text-tinta3">Kecamatan Melapor</p>
                <p className="mt-1 text-2xl font-bold text-chip-verifikasi-fg">{summary.coverage.reporting_districts}</p>
              </div>
              <div className="rounded-lg border border-chip-warn-bg bg-chip-warn-bg/30 p-4">
                <p className="flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wider text-chip-warn-fg">
                  <TriangleAlert size={13} aria-hidden="true" /> Blank-Spot (0 Laporan)
                </p>
                <p className="mt-1 text-2xl font-bold text-chip-warn-fg">
                  {summary.coverage.blank_spot_districts.length}
                </p>
              </div>
            </div>
            {summary.coverage.blank_spot_districts.length > 0 && (
              <div className="mt-4 flex flex-wrap gap-2">
                {summary.coverage.blank_spot_districts.map((district) => (
                  <span key={district.id} className="inline-flex items-center gap-1 rounded-full border border-chip-warn-bg bg-chip-warn-bg/30 px-2.5 py-1 text-[11px] font-semibold text-chip-warn-fg">
                    <MapPinned size={12} aria-hidden="true" /> {district.code} — {district.name}
                  </span>
                ))}
              </div>
            )}
          </Panel>

          {(summary.ksa_crosscheck?.length ?? 0) > 0 && (
            <Panel title="Validasi Silang KSA (Dua Arah & Besaran)" bodyClassName="p-0">
              <div className="overflow-x-auto">
                <table className="w-full min-w-[900px] text-left text-xs">
                  <thead className="bg-panel2 text-[10px] font-bold uppercase tracking-wider text-tinta3">
                    <tr>
                      <th className="px-3 py-2.5">Kecamatan</th>
                      <th className="px-2 py-2.5">Tipe Anomali</th>
                      <th className="px-2 py-2.5">Keparahan</th>
                      <th className="px-2 py-2.5 text-right">Nilai KSA</th>
                      <th className="px-2 py-2.5 text-right">Nilai Lapangan</th>
                      <th className="px-2 py-2.5">Penjelasan</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-garis">
                    {summary.ksa_crosscheck?.map((item, index) => (
                      <tr key={`${item.district_id}-${item.type}-${index}`} className="hover:bg-panel2/60">
                        <td className="px-3 py-2 font-semibold text-tinta">
                          <span className="font-mono text-[10px] text-tinta3">{item.district_code}</span> {item.district_name}
                        </td>
                        <td className="px-2 py-2 font-mono text-[11px]">{item.type}</td>
                        <td className="px-2 py-2">
                          <span className={`inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold ${
                            item.severity === 'tinggi'
                              ? 'bg-chip-ditolak-bg text-chip-ditolak-fg'
                              : item.severity === 'sedang'
                                ? 'bg-chip-warn-bg/40 text-chip-warn-fg'
                                : 'bg-chip-verifikasi-bg text-chip-verifikasi-fg'
                          }`}>{item.severity}</span>
                        </td>
                        <td className="px-2 py-2 text-right tabular-nums">{num(item.ksa_value, 2)}</td>
                        <td className="px-2 py-2 text-right tabular-nums">{num(item.field_value, 2)}</td>
                        <td className="px-2 py-2 text-tinta2">{item.explanation}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              {summary.ksa_crosscheck_notes && summary.ksa_crosscheck_notes.length > 0 ? (
                <p className="border-t border-garis px-3 py-2 text-[11px] text-tinta3">
                  {summary.ksa_crosscheck_notes.join(' ')}
                </p>
              ) : null}
            </Panel>
          )}

          {(summary.ksa_anomalies?.length ?? 0) > 0 && (
            <Panel title="Deteksi Anomali KSA Tanpa Fenomena (lawas)" bodyClassName="p-5">
              <div className="rounded-md border border-chip-warn-bg bg-chip-warn-bg/30 p-3">
                <p className="text-sm font-semibold text-chip-warn-fg">
                  {summary.ksa_anomalies.length} kecamatan memiliki angka Puso pada KSA namun belum memiliki laporan fenomena pendukung.
                </p>
                <div className="mt-3 flex flex-wrap gap-2">
                  {summary.ksa_anomalies.map((item) => (
                    <span key={item.district_id} className="inline-flex items-center gap-1 rounded-full border border-chip-warn-bg bg-panel px-2.5 py-1 text-[11px] font-semibold text-chip-warn-fg">
                      <TriangleAlert size={12} aria-hidden="true" />
                      {item.district_code} — {item.district_name} (Puso {num(item.ksa_puso_ha, 2)} Ha)
                    </span>
                  ))}
                </div>
              </div>
            </Panel>
          )}

          <Panel
            title="Generator Narasi Fenomena BPS"
            actions={
              <div className="flex flex-wrap gap-2">
                <button
                  type="button"
                  onClick={() => void copyAll()}
                  className="inline-flex min-h-10 items-center gap-1.5 rounded-md border border-garis bg-panel2 px-3 py-2 text-xs font-bold text-tinta transition-colors hover:border-cta hover:text-cta"
                >
                  {copied ? <Check size={15} aria-hidden="true" /> : <ClipboardCopy size={15} aria-hidden="true" />}
                  {copied ? 'Tersalin' : 'Salin Semua Narasi'}
                </button>
                <a
                  href={csvUrl}
                  className="inline-flex min-h-10 items-center gap-1.5 rounded-md border border-garis bg-panel2 px-3 py-2 text-xs font-bold text-tinta transition-colors hover:border-cta hover:text-cta"
                >
                  <Download size={15} aria-hidden="true" /> Unduh CSV
                </a>
                <a
                  href={xlsxUrl}
                  className="inline-flex min-h-10 items-center gap-1.5 rounded-md bg-cta px-3 py-2 text-xs font-bold text-ctafg transition-colors hover:bg-sawah800"
                >
                  <Download size={15} aria-hidden="true" /> Unduh XLSX Multi-Sheet
                </a>
              </div>
            }
            bodyClassName="p-5"
          >
            <ol className="space-y-3">
              {narratives.map((item) => (
                <li key={item.district_id + '-' + item.district_code} className="rounded-md border border-garis bg-panel2/60 p-3">
                  <p className="text-[11px] font-bold uppercase tracking-wider text-tinta3">
                    {item.district_name} ({item.district_code})
                  </p>
                  <p className="mt-1 text-sm leading-6 text-tinta2">{item.narrative}</p>
                </li>
              ))}
            </ol>
          </Panel>

          <Panel title="Matriks Rekapitulasi per Kecamatan" bodyClassName="p-0">
            <div className="overflow-x-auto">
              <table className="w-full min-w-[1100px] text-left text-xs">
                <thead className="bg-panel2 text-[10px] font-bold uppercase tracking-wider text-tinta3">
                  <tr>
                    <th className="px-3 py-2.5">Kecamatan</th>
                    <th className="px-2 py-2.5 text-right">Total</th>
                    <th className="px-2 py-2.5 text-right">Terverifikasi</th>
                    <th className="px-2 py-2.5 text-right">OPT</th>
                    <th className="px-2 py-2.5 text-right">Irigasi</th>
                    <th className="px-2 py-2.5 text-right">Pupuk</th>
                    <th className="px-2 py-2.5 text-right">Panen</th>
                    <th className="px-2 py-2.5 text-right">Cuaca</th>
                    <th className="px-2 py-2.5 text-right">Alsintan</th>
                    <th className="px-2 py-2.5 text-right">Luas OPT (Ha)</th>
                    <th className="px-2 py-2.5 text-right">Luas Cuaca (Ha)</th>
                    <th className="px-2 py-2.5 text-right">Panen KSA (Ha)</th>
                    <th className="px-2 py-2.5 text-right">Puso KSA (Ha)</th>
                    <th className="px-2 py-2.5 text-right">Produktivitas (ku/ha GKG)</th>
                    <th className="px-2 py-2.5 text-right">Harga Petani (Rp)</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-garis">
                  {summary.matrix.map((row) => (
                    <tr key={row.district_id} className="hover:bg-panel2/60">
                      <td className="px-3 py-2 font-semibold text-tinta">
                        <span className="font-mono text-[10px] text-tinta3">{row.district_code}</span> {row.district_name}
                      </td>
                      <td className="px-2 py-2 text-right tabular-nums">{row.total_reports}</td>
                      <td className="px-2 py-2 text-right tabular-nums">{row.verified_reports}</td>
                      <td className="px-2 py-2 text-right tabular-nums">{row.pest_count}</td>
                      <td className="px-2 py-2 text-right tabular-nums">{row.irrigation_count}</td>
                      <td className="px-2 py-2 text-right tabular-nums">{row.fertilizer_count}</td>
                      <td className="px-2 py-2 text-right tabular-nums">{row.harvest_count}</td>
                      <td className="px-2 py-2 text-right tabular-nums">{row.weather_count}</td>
                      <td className="px-2 py-2 text-right tabular-nums">{row.equipment_count}</td>
                      <td className="px-2 py-2 text-right tabular-nums">{num(row.affected_pest_ha, 2)}</td>
                      <td className="px-2 py-2 text-right tabular-nums">{num(row.impacted_weather_ha, 2)}</td>
                      <td className="px-2 py-2 text-right tabular-nums">{num(row.ksa_harvest_ha, 2)}</td>
                      <td className={`px-2 py-2 text-right tabular-nums ${(row.ksa_puso_ha ?? 0) > 0 ? 'font-bold text-chip-warn-fg' : ''}`}>
                        {num(row.ksa_puso_ha, 2)}
                      </td>
                      <td className="px-2 py-2 text-right tabular-nums">{num(row.avg_productivity_ku_ha_gkg ?? row.avg_productivity_ton_ha, 2)}</td>
                      <td className="px-2 py-2 text-right tabular-nums">{num(row.avg_farmer_price_rp, 0)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <p className="border-t border-garis px-3 py-2 text-[11px] text-tinta3">
              Luas mentah: {num(summary.raw_sum_ha, 2)} Ha · Luas setelah deduplikasi: {num(summary.dedup_ha, 2)} Ha
            </p>
            {summary.ksa_level_note ? (
              <p className="border-t border-garis px-3 py-2 text-[11px] italic text-tinta3">
                Catatan: {summary.ksa_level_note}
              </p>
            ) : null}
          </Panel>

          <Panel title="Harga Produsen Gabah — Perbandingan HPP (Indikatif)" bodyClassName="p-5">
            <p className="mb-3 text-[11px] text-tinta3">
              Harga petani tertimbang volume panen. HPP GKP Rp{num(summary.harga_produsen.hpp_gabah_gkp, 0)}/kg ·
              HPP GKG Rp{num(summary.harga_produsen.hpp_gabah_gkg, 0)}/kg (default sementara, perlu konfirmasi BPS).
            </p>
            <div className="overflow-x-auto">
              <table className="w-full min-w-[640px] text-left text-xs">
                <thead className="bg-panel2 text-[10px] font-bold uppercase tracking-wider text-tinta3">
                  <tr>
                    <th className="px-3 py-2.5">Kualitas</th>
                    <th className="px-2 py-2.5 text-right">Harga tertimbang (Rp/kg)</th>
                    <th className="px-2 py-2.5 text-right">Volume (kg)</th>
                    <th className="px-2 py-2.5 text-right">HPP (Rp/kg)</th>
                    <th className="px-2 py-2.5 text-right">Selisih</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-garis">
                  {summary.harga_produsen.per_kualitas.map((item) => (
                    <tr key={item.kualitas} className="hover:bg-panel2/60">
                      <td className="px-3 py-2 font-semibold">{item.kualitas}</td>
                      <td className="px-2 py-2 text-right tabular-nums">{num(item.harga_rata_tertimbang, 0)}</td>
                      <td className="px-2 py-2 text-right tabular-nums">{num(item.volume_kg, 0)}</td>
                      <td className="px-2 py-2 text-right tabular-nums">{num(item.hpp, 0)}</td>
                      <td className="px-2 py-2 text-right tabular-nums">
                        {item.selisih_persen === null ? '—' : `${item.selisih_persen > 0 ? '+' : ''}${num(item.selisih_persen, 1)}%`}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </Panel>
        </>
      ) : null}
        </>
      ) : tab === 'pdrb' ? (
        <Panel title="Fenomena Pendukung PDRB Lapangan Usaha A" bodyClassName="p-5">
          {pdrbQuery.isLoading ? (
            <div className="flex h-40 items-center justify-center"><Loader2 size={26} className="animate-spin text-tinta3" /></div>
          ) : pdrbQuery.isError ? (
            <p role="alert" className="text-sm font-semibold text-chip-ditolak-fg">Gagal memuat template PDRB.</p>
          ) : pdrbQuery.data ? (
            <div className="space-y-4">
              <p className="text-xs text-tinta2">
                Periode {pdrbQuery.data.period_label} · sumber: laporan terverifikasi &amp; KSA · {pdrbQuery.data.catatan}
              </p>
              {pdrbQuery.data.subkategori.map((item) => (
                <div key={item.kode} className="rounded-lg border border-garis bg-panel2/60 p-4">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <h3 className="text-sm font-bold text-tinta">{item.kode} — {item.nama}</h3>
                    {item.cakupan === 'tidak_tercakup' ? (
                      <span className="rounded-full bg-chip-warn-bg/40 px-2 py-0.5 text-[10px] font-bold text-chip-warn-fg">
                        {item.catatan}
                      </span>
                    ) : null}
                    {item.ksa_simulasi ? (
                      <span className="rounded-full bg-red-50 px-2 py-0.5 text-[10px] font-bold text-red-700">KSA SIMULASI</span>
                    ) : null}
                  </div>
                  <p className="mt-1 text-xs text-tinta2">
                    {item.indikator_utama.nama}: <strong>{num(item.indikator_utama.nilai, 2)} {item.indikator_utama.satuan}</strong>
                    <span className="ml-2 text-tinta3">(sumber: {item.indikator_utama.sumber_nilai})</span>
                  </p>
                  {item.cakupan !== 'tidak_tercakup' ? (
                    <p className="mt-1 text-xs text-tinta2">
                      Produksi estimasi: <strong>{num(item.produksi_estimasi_ton, 2)} ton</strong>
                      {item.harga_produsen_rata2 ? ` · Harga produsen Rp${num(item.harga_produsen_rata2, 0)}/kg` : ''}
                      {item.kekuatan_bukti ? (
                        <span className="ml-2 rounded-full bg-panel2 px-2 py-0.5 text-[10px] font-bold">
                          bukti: {item.kekuatan_bukti.label}
                        </span>
                      ) : null}
                    </p>
                  ) : null}
                  {item.narasi ? <p className="mt-2 text-[11px] italic text-tinta3">{item.narasi}</p> : null}
                  <div className="mt-2 grid gap-2 sm:grid-cols-2">
                    {Object.entries(item.perubahan).map(([kode, perubahan]) => (
                      <p key={kode} className="text-[11px] text-tinta3">
                        <span className="font-mono">{kode}</span>: {perubahan.absolut > 0 ? '+' : ''}{num(perubahan.absolut, 2)}
                        {perubahan.persen !== null ? ` (${perubahan.persen > 0 ? '+' : ''}${num(perubahan.persen, 2)}%)` : ''}
                      </p>
                    ))}
                  </div>
                  {item.penyebab_rinci && item.penyebab_rinci.length > 0 ? (
                    <ul className="mt-2 space-y-0.5 text-[11px] text-tinta2">
                      {item.penyebab_rinci.map((rinci) => (
                        <li key={rinci.penyebab}>
                          {rinci.penyebab} — {rinci.jumlah_laporan} laporan, {num(rinci.luas_ha, 2)} Ha
                        </li>
                      ))}
                    </ul>
                  ) : item.penyebab.length > 0 ? (
                    <p className="mt-2 text-[11px] text-tinta2">Penyebab: {item.penyebab.join('; ')}</p>
                  ) : null}
                  {item.sumber.length > 0 ? (
                    <p className="mt-1 font-mono text-[10px] text-tinta3">Sumber: {item.sumber.join(', ')}</p>
                  ) : null}
                </div>
              ))}
            </div>
          ) : null}
        </Panel>
      ) : tab === 'monitoring' ? (
        <div className="space-y-5">
          <div className="grid gap-3 sm:grid-cols-4">
            <KpiCard label="Kecamatan Terlapor" value={`${num(monitoringQuery.data?.ringkasan.persen_kecamatan_terlapor, 1)}%`} icon={MapPinned} tone="blue" />
            <KpiCard label="Laporan Terverifikasi" value={`${num(monitoringQuery.data?.ringkasan.persen_laporan_terverifikasi, 1)}%`} icon={ShieldCheck} tone="green" />
            <KpiCard label="Median Lag Verifikasi" value={`${num(monitoringQuery.data?.ringkasan.median_lag_verifikasi_hari, 1)} hari`} icon={Clock3} tone="blue" />
            <KpiCard label="Backlog Verifikasi" value={monitoringQuery.data?.ringkasan.total_backlog ?? '—'} icon={Activity} tone="amber" />
          </div>
          <Panel title="Monitoring per Kecamatan" bodyClassName="p-0">
            <div className="overflow-x-auto">
              <table className="w-full min-w-[1000px] text-left text-xs">
                <thead className="bg-panel2 text-[10px] font-bold uppercase tracking-wider text-tinta3">
                  <tr>
                    <th className="px-3 py-2.5">Kecamatan</th>
                    <th className="px-2 py-2.5 text-right">Laporan</th>
                    <th className="px-2 py-2.5 text-right">Terverifikasi</th>
                    <th className="px-2 py-2.5 text-right">Lag Lapor (hari)</th>
                    <th className="px-2 py-2.5 text-right">Lag Verifikasi (hari)</th>
                    <th className="px-2 py-2.5 text-right">Backlog</th>
                    <th className="px-2 py-2.5 text-right">KSA Panen (Ha)</th>
                    <th className="px-2 py-2.5 text-right">KSA Puso (Ha)</th>
                    <th className="px-2 py-2.5">Status</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-garis">
                  {(monitoringQuery.data?.kecamatan ?? []).map((row) => (
                    <tr key={row.district_id} className={row.silent ? 'bg-chip-ditolak-bg/30' : ''}>
                      <td className="px-3 py-2 font-semibold"><span className="font-mono text-[10px] text-tinta3">{row.district_code}</span> {row.district_name}</td>
                      <td className="px-2 py-2 text-right tabular-nums">{row.jumlah_laporan}</td>
                      <td className="px-2 py-2 text-right tabular-nums">{row.jumlah_terverifikasi}</td>
                      <td className="px-2 py-2 text-right tabular-nums">{num(row.median_lag_lapor_hari, 1)}</td>
                      <td className="px-2 py-2 text-right tabular-nums">{num(row.median_lag_verifikasi_hari, 1)}</td>
                      <td className={`px-2 py-2 text-right tabular-nums ${row.backlog_submitted > 0 ? 'font-bold text-chip-warn-fg' : ''}`}>{row.backlog_submitted}</td>
                      <td className="px-2 py-2 text-right tabular-nums">{num(row.ksa_luas_panen_ha, 2)}</td>
                      <td className="px-2 py-2 text-right tabular-nums">{num(row.ksa_luas_puso_ha, 2)}</td>
                      <td className="px-2 py-2">
                        {row.silent ? <span className="font-bold text-chip-ditolak-fg">SILENT</span> : 'Aktif'}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </Panel>
        </div>
      ) : (
        <Panel title="Evaluasi Akurasi — Estimasi Internal vs Rilis BPS" bodyClassName="p-5">
          <p className="mb-3 text-[11px] text-tinta3">
            Selisih absolut & persen antara angka KSA internal dan rilis BPS (ARAM/ATAP). Gunakan filter tahun/komoditas di atas.
          </p>
          {accuracyQuery.isLoading ? (
            <div className="flex h-40 items-center justify-center"><Loader2 size={26} className="animate-spin text-tinta3" /></div>
          ) : accuracyQuery.data && accuracyQuery.data.length > 0 ? (
            <div className="space-y-3">
              {accuracyQuery.data.map((row, index) => {
                const lebar = Math.min(100, Math.abs(row.selisih_persen ?? 0));
                return (
                  <div key={`${row.indikator}-${row.periode}-${index}`} className="rounded-md border border-garis bg-panel2/60 p-3">
                    <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                      <span className="font-semibold text-tinta">{row.indikator} · {row.periode} {row.tahun}</span>
                      <span className={`rounded-full px-2 py-0.5 text-[10px] font-bold ${row.status === 'ATAP' ? 'bg-chip-verifikasi-bg text-chip-verifikasi-fg' : 'bg-chip-warn-bg/40 text-chip-warn-fg'}`}>{row.status}</span>
                    </div>
                    <div className="mt-2 grid grid-cols-3 gap-2 text-[11px] text-tinta2">
                      <span>Internal: {num(row.nilai_internal, 2)}</span>
                      <span>BPS: {num(row.nilai_bps, 2)}</span>
                      <span>Selisih: {row.selisih_persen === null ? '—' : `${row.selisih_persen > 0 ? '+' : ''}${num(row.selisih_persen, 1)}%`}</span>
                    </div>
                    <div className="mt-2 h-2 w-full overflow-hidden rounded-full bg-garis">
                      <div className="h-full bg-cta" style={{ width: `${lebar}%` }} />
                    </div>
                  </div>
                );
              })}
            </div>
          ) : (
            <p className="text-sm text-tinta3">Belum ada rilis BPS yang diimpor untuk filter ini.</p>
          )}
        </Panel>
      )}
    </div>
  );
}
