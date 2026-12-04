import React, { useEffect, useState, useMemo } from 'react';
import { useSearchParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { Printer, ArrowLeft, AlertTriangle, ShieldCheck, Loader2 } from 'lucide-react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
  getPhenomenaSummary,
  downloadPhenomenaCsvUrl,
  downloadPhenomenaXlsxUrl,
  type PhenomenaParams,
  type PhenomenonSummary,
} from '../lib/api';
import { PhenomenaKpiRow } from '../components/phenomena/PhenomenaKpiRow';
import { DistrictChoropleth } from '../components/phenomena/DistrictChoropleth';
import { DomainDonut } from '../components/phenomena/DomainDonut';
import { MonthlyTrendChart } from '../components/phenomena/MonthlyTrendChart';
import { KsaGapChart } from '../components/phenomena/KsaGapChart';
import { PriceVsHppChart } from '../components/phenomena/PriceVsHppChart';
import { NarrativeCards } from '../components/phenomena/NarrativeCards';
import { PhenomenaMatrixTable } from '../components/phenomena/PhenomenaMatrixTable';

export const PhenomenaPrintPage: React.FC = () => {
  const [searchParams] = useSearchParams();
  const currentYear = new Date().getFullYear();

  const yearParam = searchParams.get('year') || String(currentYear);
  const monthParam = searchParams.get('month') || '';
  const subroundParam = searchParams.get('subround') || '';
  const quarterParam = searchParams.get('quarter') || '';
  const commodityParam = searchParams.get('commodity') || 'padi';
  const districtIdParam = searchParams.get('district_id') || '';

  const filterParams: PhenomenaParams = useMemo(() => {
    return {
      year: Number(yearParam) || currentYear,
      month: monthParam ? Number(monthParam) : undefined,
      subround: subroundParam ? Number(subroundParam) : undefined,
      quarter: quarterParam ? Number(quarterParam) : undefined,
      commodity: commodityParam.toLowerCase(),
      district_id: districtIdParam ? Number(districtIdParam) : undefined,
    };
  }, [yearParam, monthParam, subroundParam, quarterParam, commodityParam, districtIdParam, currentYear]);

  // Query
  const summaryQuery = useQuery<PhenomenonSummary>({
    queryKey: ['phenomena-summary', filterParams],
    queryFn: () => getPhenomenaSummary(filterParams),
  });

  const [hasTriggeredPrint, setHasTriggeredPrint] = useState(false);

  // Auto trigger print after summary query loads
  useEffect(() => {
    if (!hasTriggeredPrint && summaryQuery.isSuccess) {
      const timer = setTimeout(() => {
        setHasTriggeredPrint(true);
        window.print();
      }, 1500); // Wait 1.5s for Leaflet map & charts to render smoothly

      return () => clearTimeout(timer);
    }
  }, [hasTriggeredPrint, summaryQuery.isSuccess]);

  const summary = summaryQuery.data;
  const printDate = new Date().toLocaleDateString('id-ID', {
    weekday: 'long',
    year: 'numeric',
    month: 'long',
    day: 'numeric',
  });

  const isSimulated = summary?.ksa_meta?.is_simulated || (summary?.ksa_level_note ? summary.ksa_level_note.includes('SIMULASI') : false);
  const csvUrl = downloadPhenomenaCsvUrl(filterParams);
  const xlsxUrl = downloadPhenomenaXlsxUrl(filterParams);

  return (
    <div className="min-h-screen bg-white text-zinc-900 p-6 print:p-0 print-page text-xs font-sans">
      {/* Top Action Bar (Screen Only) */}
      <Card className="no-print mb-6 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-zinc-200 bg-zinc-50 p-4 shadow-card">
        <div className="flex items-center gap-3">
          <Button
            type="button"
            variant="outline"
            onClick={() => window.history.back()}
            className="h-auto gap-1.5 rounded-lg border-zinc-300 bg-white px-3 py-1.5 text-xs font-semibold text-zinc-700 hover:bg-zinc-100 [&_svg]:size-3.5"
          >
            <ArrowLeft size={14} />
            <span>Kembali ke Dashboard</span>
          </Button>
          <div>
            <h1 className="text-sm font-bold text-zinc-900">Mode Cetak Laporan BPS</h1>
            <p className="text-[11px] text-zinc-500">
              Pilih "Simpan sebagai PDF" dengan orientasi <strong>Lanskap (Landscape)</strong> dan margin <strong>Default</strong>.
            </p>
          </div>
        </div>

        <div className="flex items-center gap-2">
          <Button
            type="button"
            onClick={() => window.print()}
            className="h-auto gap-2 rounded-lg bg-emerald-600 px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-emerald-700 [&_svg]:size-[15px]"
          >
            <Printer size={15} />
            <span>Cetak / Simpan PDF</span>
          </Button>
        </div>
      </Card>

      {/* Loading indicator (Screen only) */}
      {summaryQuery.isLoading && (
        <div className="no-print flex h-40 items-center justify-center gap-2 text-zinc-500">
          <Loader2 size={24} className="animate-spin text-emerald-600" />
          <span>Memuat data laporan dan peta spasial...</span>
        </div>
      )}

      {/* Official BPS Report Header (Kop Dokumen Resmi) */}
      <header className="border-b-2 border-zinc-800 pb-4 mb-5">
        <div className="flex items-start justify-between">
          <div className="flex items-center gap-3">
            <div className="h-12 w-12 rounded-lg bg-blue-700 flex items-center justify-center text-white font-extrabold text-base tracking-tighter">
              BPS
            </div>
            <div>
              <div className="text-[10px] font-bold tracking-widest text-zinc-500 uppercase">
                Badan Pusat Statistik · Kabupaten Jember
              </div>
              <h1 className="text-lg font-black text-zinc-900 uppercase tracking-tight">
                Rekapitulasi Fenomena Pertanian &amp; Validasi Lapangan
              </h1>
              <div className="flex flex-wrap items-center gap-3 text-[11px] text-zinc-600 mt-0.5">
                <span>
                  <strong>Komoditas:</strong> {commodityParam.toUpperCase()}
                </span>
                <span>•</span>
                <span>
                  <strong>Periode Laporan:</strong> Tahun {filterParams.year}
                  {filterParams.quarter ? ` Triwulan ${filterParams.quarter}` : ''}
                  {filterParams.month ? ` Bulan ${filterParams.month}` : ''}
                  {filterParams.subround ? ` Subround ${filterParams.subround}` : ''}
                </span>
                <span>•</span>
                <span>
                  <strong>Status Data:</strong>{' '}
                  {summary?.data_status === 'terverifikasi' ? 'Terverifikasi' : 'Termasuk Belum Terverifikasi'}
                </span>
              </div>
            </div>
          </div>

          <div className="text-right text-[10px] text-zinc-500">
            <div>Dokumen Resmi BPS</div>
            <div className="font-semibold text-zinc-700">Dicetak: {printDate}</div>
            {summary?.snapshot_hash ? (
              <div className="font-mono text-[9px] text-zinc-400">
                Hash: {summary.snapshot_hash.slice(0, 16)}…
              </div>
            ) : null}
          </div>
        </div>

        {/* Warning Banner KSA Simulasi */}
        {isSimulated && (
          <Alert className="mt-3 flex items-center gap-2 rounded border border-red-300 bg-red-50 px-3 py-1.5 text-[11px] font-semibold text-red-800 [&>svg]:left-3 [&>svg]:top-1/2 [&>svg]:-translate-y-1/2">
            <AlertTriangle size={14} className="text-red-600" />
            <AlertDescription className="pl-6 text-[11px] font-semibold text-red-800">
              PERINGATAN: Data KSA yang ditampilkan adalah DATA SIMULASI dan belum dapat dijadikan dasar rilis resmi BPS.
            </AlertDescription>
          </Alert>
        )}

        {summary?.period_closed && (
          <Alert className="mt-2 flex items-center gap-2 rounded border border-blue-300 bg-blue-50 px-3 py-1.5 text-[11px] font-semibold text-blue-800 [&>svg]:left-3 [&>svg]:top-1/2 [&>svg]:-translate-y-1/2">
            <ShieldCheck size={14} className="text-blue-600" />
            <AlertDescription className="pl-6 text-[11px] font-semibold text-blue-800">
              Periode ini telah DITUTUP &amp; DIBEKUKAN sebagai snapshot resmi BPS ({summary.closed_at ? new Date(summary.closed_at).toLocaleDateString('id-ID') : '—'}).
            </AlertDescription>
          </Alert>
        )}
      </header>

      {summary ? (
        <div className="space-y-6">
          {/* Section 1: KPI Row */}
          <div className="print-avoid-break">
            <h2 className="text-xs font-bold uppercase tracking-wider text-zinc-600 mb-2 border-b border-zinc-200 pb-1">
              I. Ringkasan Eksekutif (Indikator Kunci)
            </h2>
            <PhenomenaKpiRow summary={summary} />
          </div>

          {/* Section 2: Spatial & Domain Analysis */}
          <div className="print-avoid-break grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
              <h2 className="text-xs font-bold uppercase tracking-wider text-zinc-600 mb-2 border-b border-zinc-200 pb-1">
                II. Sebaran Spasial Laporan per Kecamatan
              </h2>
              <DistrictChoropleth
                summary={summary}
                selectedDistrictId={districtIdParam}
                onSelectDistrict={() => {}}
                isPrint={true}
              />
            </div>
            <div>
              <h2 className="text-xs font-bold uppercase tracking-wider text-zinc-600 mb-2 border-b border-zinc-200 pb-1">
                III. Komposisi Fenomena (6 Domain)
              </h2>
              <DomainDonut
                regency={summary.regency}
                isPrint={true}
              />
            </div>
          </div>

          {/* Section 3: Monthly Trend & Gap Analysis */}
          <div className="print-avoid-break grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
              <h2 className="text-xs font-bold uppercase tracking-wider text-zinc-600 mb-2 border-b border-zinc-200 pb-1">
                IV. Tren Bulanan Laporan (Jan–Des)
              </h2>
              <MonthlyTrendChart
                params={filterParams}
                selectedMonth={monthParam}
                isPrint={true}
              />
            </div>
            <div>
              <h2 className="text-xs font-bold uppercase tracking-wider text-zinc-600 mb-2 border-b border-zinc-200 pb-1">
                V. Validasi Silang: Puso KSA vs Lapangan
              </h2>
              <KsaGapChart
                summary={summary}
                isPrint={true}
              />
            </div>
          </div>

          {/* Section 4: Price vs HPP */}
          <div className="print-avoid-break">
            <h2 className="text-xs font-bold uppercase tracking-wider text-zinc-600 mb-2 border-b border-zinc-200 pb-1">
              VI. Perbandingan Harga Produsen vs HPP Pemerintah
            </h2>
            <PriceVsHppChart
              summary={summary}
              isPrint={true}
            />
          </div>

          {/* Section 5: Narrative Cards */}
          <div className="print-avoid-break">
            <h2 className="text-xs font-bold uppercase tracking-wider text-zinc-600 mb-2 border-b border-zinc-200 pb-1">
              VII. Narasi Fenomena Resmi BPS
            </h2>
            <NarrativeCards
              narratives={summary.narratives}
              csvUrl={csvUrl}
              xlsxUrl={xlsxUrl}
              printUrl=""
            />
          </div>

          {/* Section 6: Full Matrix Table */}
          <div className="print-avoid-break">
            <h2 className="text-xs font-bold uppercase tracking-wider text-zinc-600 mb-2 border-b border-zinc-200 pb-1">
              VIII. Matriks Fenomena {summary.coverage.total_districts} Kecamatan Lengkap
            </h2>
            <PhenomenaMatrixTable
              summary={summary}
              defaultOpen={true}
              isPrint={true}
            />
          </div>

          {/* Footer & Disclaimer */}
          <footer className="print-avoid-break border-t-2 border-zinc-800 pt-3 text-[10px] text-zinc-500 space-y-1">
            <p>
              <strong>Dasar Hukum &amp; Ketentuan Kerahasiaan:</strong> Disusun berdasarkan Undang-Undang No. 16 Tahun 1997 tentang Statistik dan Undang-Undang No. 27 Tahun 2022 tentang Pelindungan Data Pribadi (UU PDP). Nilai agregasi mikro di bawah ambang batas privasi telah disupresi untuk melindungi kerahasiaan responden.
            </p>
            <div className="flex justify-between items-center text-[9px] text-zinc-400 pt-1">
              <span>Sistem Informasi Pertanian &amp; Fenomena BPS Kab. Jember (JagaPadi)</span>
              <span>Halaman Dokumen Laporan Resmi BPS</span>
            </div>
          </footer>
        </div>
      ) : null}
    </div>
  );
};
export default PhenomenaPrintPage;
