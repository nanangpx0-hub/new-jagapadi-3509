import React, { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
  Lock,
  Loader2,
  AlertTriangle,
  ShieldCheck,
  CheckCircle2,
} from 'lucide-react';
import {
  getAccuracy,
  getBpsPhenomena,
  getMonitoring,
  getPdrbPhenomena,
  getPhenomenaSummary,
  listDistricts,
  listPeriodClosures,
  closePeriod,
  reopenPeriod,
  downloadPhenomenaCsvUrl,
  downloadPhenomenaXlsxUrl,
  type PhenomenaParams,
} from '../lib/api';
import { useAuth } from '../lib/auth';
import { PhenomenaFilterBar } from '../components/phenomena/PhenomenaFilterBar';
import { PhenomenaKpiRow } from '../components/phenomena/PhenomenaKpiRow';
import { DistrictChoropleth } from '../components/phenomena/DistrictChoropleth';
import { DomainDonut } from '../components/phenomena/DomainDonut';
import { MonthlyTrendChart } from '../components/phenomena/MonthlyTrendChart';
import { KsaGapChart } from '../components/phenomena/KsaGapChart';
import { PriceVsHppChart } from '../components/phenomena/PriceVsHppChart';
import { NarrativeCards } from '../components/phenomena/NarrativeCards';
import { PhenomenaMatrixTable } from '../components/phenomena/PhenomenaMatrixTable';
import { PeriodManager } from '../components/phenomena/PeriodManager';
import { MonitoringTab } from '../components/phenomena/MonitoringTab';
import { AccuracyTab } from '../components/phenomena/AccuracyTab';
import { PdrbTab } from '../components/phenomena/PdrbTab';

export function PhenomenaPage() {
  const currentYear = new Date().getFullYear();
  const [year, setYear] = useState(String(currentYear));
  const [month, setMonth] = useState('');
  const [subround, setSubround] = useState('');
  const [quarter, setQuarter] = useState('');
  const [commodity, setCommodity] = useState('padi');
  const [districtId, setDistrictId] = useState('');
  const [tab, setTab] = useState<'rekap' | 'pdrb' | 'akurasi' | 'monitoring' | 'arsip'>('rekap');
  const [arsipSumber, setArsipSumber] = useState<string>('');
  const [isPeriodManagerOpen, setIsPeriodManagerOpen] = useState(false);

  const { hasPermission } = useAuth();
  const queryClient = useQueryClient();
  const bisaTutup = hasPermission('periods.close');

  const params: PhenomenaParams = {
    year: Number(year) || undefined,
    month: month ? Number(month) : undefined,
    subround: subround ? Number(subround) : undefined,
    quarter: quarter ? Number(quarter) : undefined,
    commodity: commodity ? commodity.toLowerCase() : undefined,
    district_id: districtId ? Number(districtId) : undefined,
  };

  // Queries
  const districtsQuery = useQuery({
    queryKey: ['districts'],
    queryFn: listDistricts,
    staleTime: 86400000,
  });

  const summaryQuery = useQuery({
    queryKey: ['phenomena-summary', params],
    queryFn: () => getPhenomenaSummary(params),
  });

  const periodsQuery = useQuery({
    queryKey: ['period-closures', year],
    queryFn: () => listPeriodClosures(Number(year) || currentYear),
  });

  const pdrbQuery = useQuery({
    queryKey: ['phenomena-pdrb', year, quarter],
    queryFn: () =>
      getPdrbPhenomena(
        Number(year) || currentYear,
        quarter ? Number(quarter) : Math.ceil((new Date().getMonth() + 1) / 3)
      ),
    enabled: tab === 'pdrb',
  });

  const monitoringQuery = useQuery({
    queryKey: ['monitoring', year, month, quarter],
    queryFn: () =>
      getMonitoring({
        year: Number(year) || currentYear,
        month: month ? Number(month) : undefined,
        quarter: quarter ? Number(quarter) : undefined,
      }),
    enabled: tab === 'monitoring',
  });

  const accuracyQuery = useQuery({
    queryKey: ['accuracy', year, commodity],
    queryFn: () =>
      getAccuracy({
        year: Number(year) || currentYear,
        commodity: commodity || undefined,
      }),
    enabled: tab === 'akurasi',
  });

  const bpsPhenomenaQuery = useQuery({
    queryKey: ['bps-phenomena', arsipSumber, districtId, year, commodity],
    queryFn: () =>
      getBpsPhenomena({
        sumber: arsipSumber || undefined,
        tahun: Number(year) || undefined,
        district_id: districtId ? Number(districtId) : undefined,
        komoditas: commodity || undefined,
      }),
    enabled: tab === 'arsip',
  });

  const summary = summaryQuery.data;

  // URLs for downloads and print
  const csvUrl = downloadPhenomenaCsvUrl(params);
  const xlsxUrl = downloadPhenomenaXlsxUrl(params);
  const printUrl = `/fenomena/cetak?year=${year}&month=${month}&subround=${subround}&quarter=${quarter}&commodity=${commodity}&district_id=${districtId}`;

  // Handlers for closing and reopening periods
  const handleClosePeriod = async (payload: {
    year: number;
    period_type: string;
    period_value: string;
    note?: string;
  }) => {
    await closePeriod(payload);
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: ['period-closures'] }),
      queryClient.invalidateQueries({ queryKey: ['phenomena-summary'] }),
      queryClient.invalidateQueries({ queryKey: ['phenomena-pdrb'] }),
    ]);
  };

  const handleReopenPeriod = async (closureId: number, note: string) => {
    await reopenPeriod(closureId, note);
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: ['period-closures'] }),
      queryClient.invalidateQueries({ queryKey: ['phenomena-summary'] }),
      queryClient.invalidateQueries({ queryKey: ['phenomena-pdrb'] }),
    ]);
  };

  const isSimulated = summary?.ksa_meta?.is_simulated || (summary?.ksa_level_note ? summary.ksa_level_note.includes('SIMULASI') : false);

  return (
    <div className="space-y-6">
      {/* Page Header */}
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <div className="flex items-center gap-3">
            <h1 className="font-display text-2xl font-bold tracking-tight text-tinta">
              Rekap Fenomena BPS
            </h1>
            {summary?.data_status ? (
              <span
                className={`inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-bold ${
                  summary.data_status === 'terverifikasi'
                    ? 'bg-chip-verifikasi-bg text-chip-verifikasi-fg'
                    : 'bg-chip-warn-bg/40 text-chip-warn-fg'
                }`}
              >
                {summary.data_status === 'terverifikasi' ? (
                  <>
                    <CheckCircle2 size={12} /> Data Terverifikasi
                  </>
                ) : (
                  'Termasuk Belum Terverifikasi'
                )}
              </span>
            ) : null}
          </div>
          <p className="mt-1 text-xs text-tinta2">
            Dashboard analitik visual 6 domain fenomena, validasi silang KSA, disparitas harga produsen, dan narasi rilis BPS.
          </p>
        </div>

        {/* Header Right Actions */}
        <div className="flex items-center gap-2">
          <button
            type="button"
            onClick={() => setIsPeriodManagerOpen(true)}
            className="inline-flex items-center gap-1.5 rounded-lg border border-garis bg-panel px-3 py-1.5 text-xs font-semibold text-tinta hover:bg-panel2 transition shadow-sm"
          >
            <Lock size={13} className="text-cta" />
            <span>Kelola Status Periode</span>
            {(periodsQuery.data ?? []).length > 0 && (
              <span className="rounded bg-cta/15 px-1.5 py-0.2 font-mono text-[10px] font-bold text-cta">
                {(periodsQuery.data ?? []).length}
              </span>
            )}
          </button>
        </div>
      </div>

      {/* Sticky Filter Bar */}
      <PhenomenaFilterBar
        year={year}
        setYear={setYear}
        month={month}
        setMonth={setMonth}
        subround={subround}
        setSubround={setSubround}
        quarter={quarter}
        setQuarter={setQuarter}
        commodity={commodity}
        setCommodity={setCommodity}
        districtId={districtId}
        setDistrictId={setDistrictId}
        districts={districtsQuery.data ?? []}
      />

      {/* Compact Alert Banners */}
      {isSimulated && (
        <div
          role="alert"
          className="flex items-center justify-between rounded-lg border border-red-300 bg-red-50/90 dark:border-red-900/60 dark:bg-red-950/40 px-4 py-2 text-xs font-semibold text-red-800 dark:text-red-300"
        >
          <div className="flex items-center gap-2">
            <AlertTriangle size={15} className="text-red-600 shrink-0" />
            <span>DATA KSA SIMULASI — Menggunakan angka tiruan untuk pengujian visual dashboard analitik.</span>
          </div>
          <span className="rounded bg-red-200 dark:bg-red-900/80 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-red-900 dark:text-red-200">
            Simulasi
          </span>
        </div>
      )}

      {summary?.period_closed && (
        <div
          role="status"
          className="flex items-center justify-between rounded-lg border border-blue-300 bg-blue-50/90 dark:border-blue-900/60 dark:bg-blue-950/40 px-4 py-2 text-xs font-semibold text-blue-800 dark:text-blue-300"
        >
          <div className="flex items-center gap-2">
            <ShieldCheck size={15} className="text-blue-600 shrink-0" />
            <span>
              Periode ini telah dibekukan sebagai snapshot resmi BPS{' '}
              ({summary.closed_at ? new Date(summary.closed_at).toLocaleDateString('id-ID') : '—'})
            </span>
          </div>
          {summary.snapshot_hash && (
            <span className="font-mono text-[10px] text-blue-700 dark:text-blue-400">
              Hash: {summary.snapshot_hash.slice(0, 10)}…
            </span>
          )}
        </div>
      )}

      {/* Tab Navigation */}
      <div className="border-b border-garis">
        <div className="flex gap-2" role="tablist" aria-label="Menu Fenomena BPS">
          {(
            [
              ['rekap', 'Rekap Fenomena'],
              ['pdrb', 'Fenomena PDRB'],
              ['monitoring', 'Monitoring Lapangan'],
              ['akurasi', 'Evaluasi Akurasi'],
              ['arsip', 'Arsip Fenomena BPS'],
            ] as const
          ).map(([key, label]) => (
            <button
              key={key}
              type="button"
              role="tab"
              aria-selected={tab === key}
              onClick={() => setTab(key)}
              className={`border-b-2 px-3 py-2 text-xs font-bold transition ${
                tab === key
                  ? 'border-cta text-cta'
                  : 'border-transparent text-tinta3 hover:text-tinta'
              }`}
            >
              {label}
            </button>
          ))}
        </div>
      </div>

      {/* Tab Content */}
      {tab === 'rekap' ? (
        summaryQuery.isLoading ? (
          <div className="flex h-64 items-center justify-center">
            <Loader2 size={32} className="animate-spin text-tinta3" />
          </div>
        ) : summaryQuery.isError || !summary ? (
          <div className="rounded-xl border border-garis bg-panel p-8 text-center">
            <p className="text-sm font-semibold text-chip-ditolak-fg">
              Gagal memuat ringkasan fenomena. Pastikan koneksi backend aktif.
            </p>
          </div>
        ) : (
          <div className="space-y-6">
            {/* 1. KPI Row (5 Cards) */}
            <PhenomenaKpiRow summary={summary} />

            {/* 2. Grid 2 Columns: Choropleth Map & Domain Donut */}
            <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
              <DistrictChoropleth
                summary={summary}
                selectedDistrictId={districtId}
                onSelectDistrict={setDistrictId}
              />
              <DomainDonut regency={summary.regency} />
            </div>

            {/* 3. Grid 2 Columns: Monthly Trend Chart & KSA Gap Chart */}
            <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
              <MonthlyTrendChart
                params={params}
                selectedMonth={month}
              />
              <KsaGapChart summary={summary} />
            </div>

            {/* 4. Price vs HPP Chart */}
            <PriceVsHppChart summary={summary} />

            {/* 5. Narrative Cards */}
            <NarrativeCards
              narratives={summary.narratives}
              csvUrl={csvUrl}
              xlsxUrl={xlsxUrl}
              printUrl={printUrl}
            />

            {/* 6. Phenomena Matrix Table */}
            <PhenomenaMatrixTable summary={summary} />
          </div>
        )
      ) : tab === 'pdrb' ? (
        <PdrbTab
          data={pdrbQuery.data}
          isLoading={pdrbQuery.isLoading}
          isError={pdrbQuery.isError}
        />
      ) : tab === 'monitoring' ? (
        <MonitoringTab
          data={monitoringQuery.data}
          isLoading={monitoringQuery.isLoading}
          isError={monitoringQuery.isError}
        />
      ) : tab === 'akurasi' ? (
        <AccuracyTab
          data={accuracyQuery.data}
          isLoading={accuracyQuery.isLoading}
          isError={accuracyQuery.isError}
        />
      ) : (
        <div className="space-y-4 rounded-xl border border-garis bg-panel p-5">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <div>
              <h2 className="font-display text-base font-bold text-tinta">Arsip Fenomena KSA &amp; Ubinan BPS</h2>
              <p className="text-xs text-tinta3">
                Catatan fenomena lapangan resmi Kabupaten Jember (identitas petugas dan nomor HP telah disaring).
              </p>
            </div>
            <select
              value={arsipSumber}
              onChange={(e) => setArsipSumber(e.target.value)}
              className="rounded-md border border-garis bg-panel2 px-2.5 py-1.5 text-xs text-tinta"
              aria-label="Sumber fenomena BPS"
            >
              <option value="">Semua Sumber (KSA &amp; Ubinan)</option>
              <option value="ksa">KSA Padi</option>
              <option value="ubinan">Survei Ubinan</option>
            </select>
          </div>
          {bpsPhenomenaQuery.isLoading ? (
            <div className="flex h-40 items-center justify-center">
              <Loader2 size={24} className="animate-spin text-tinta3" />
            </div>
          ) : bpsPhenomenaQuery.isError ? (
            <div className="rounded-lg border border-red-200 bg-red-50/70 p-4 text-center text-xs text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">
              Gagal memuat arsip fenomena BPS. Periksa koneksi atau hak akses Anda.
            </div>
          ) : (bpsPhenomenaQuery.data?.data ?? []).length === 0 ? (
            <div className="rounded-lg border border-dashed border-garis py-10 text-center text-xs text-tinta3">
              Belum ada arsip fenomena KSA/Ubinan BPS untuk filter terpilih.
            </div>
          ) : (
            <div className="space-y-2.5">
              {bpsPhenomenaQuery.data!.data.map((item) => (
                <div key={item.id} className="rounded-lg border border-garis bg-panel p-3.5 text-xs">
                  <div className="flex flex-wrap items-center justify-between gap-2 text-tinta3">
                    <div className="flex items-center gap-2">
                      <span className="rounded bg-cta/15 px-2 py-0.5 font-bold uppercase text-cta">
                        {item.sumber}
                      </span>
                      <span className="font-semibold text-tinta">
                        {item.district_name ?? 'Jember'}
                        {item.desa_nama ? ` · ${item.desa_nama}` : ''}
                      </span>
                      {item.komoditas && <span className="capitalize">({item.komoditas})</span>}
                    </div>
                    <span>{item.tanggal_pelaksanaan ?? '-'}</span>
                  </div>
                  {item.fenomena_titik && (
                    <p className="mt-2 text-tinta">
                      <strong className="text-tinta2">Titik amatan:</strong> {item.fenomena_titik}
                    </p>
                  )}
                  {item.fenomena_sekitar && (
                    <p className="mt-1 text-tinta">
                      <strong className="text-tinta2">Sekitar titik:</strong> {item.fenomena_sekitar}
                    </p>
                  )}
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {/* Period Manager Drawer / Modal */}
      <PeriodManager
        isOpen={isPeriodManagerOpen}
        onClose={() => setIsPeriodManagerOpen(false)}
        canClose={bisaTutup}
        closures={periodsQuery.data ?? []}
        currentYear={Number(year) || currentYear}
        onClosePeriod={handleClosePeriod}
        onReopenPeriod={handleReopenPeriod}
      />
    </div>
  );
}
export default PhenomenaPage;
