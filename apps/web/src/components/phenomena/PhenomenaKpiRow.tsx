import { FileText, ShieldCheck, MapPin, Layers, TriangleAlert, CheckCircle2, TrendingUp, TrendingDown, Minus } from 'lucide-react';
import type { PhenomenonSummary } from '../../lib/api';
import { calculatePercentChange, formatMetric, isSuppressed } from '../../lib/phenomenaCharts';

interface KpiRowProps {
  summary: PhenomenonSummary;
}

function DeltaBadge({
  label,
  current,
  previous,
  isPct = false,
}: {
  label: string;
  current: number | string | null | undefined;
  previous: number | string | null | undefined;
  isPct?: boolean;
}) {
  if (previous === undefined || previous === null) return null;
  if (isSuppressed(current) || isSuppressed(previous)) {
    return (
      <span className="inline-flex items-center gap-0.5 rounded-full bg-panel2 px-1.5 py-0.5 text-[9px] font-semibold text-tinta3">
        {label}: <span className="italic">tersupresi</span>
      </span>
    );
  }

  const change = calculatePercentChange(current, previous);
  if (!change) return null;

  const isUp = change.direction === 'up';
  const isDown = change.direction === 'down';

  return (
    <span
      className={`inline-flex items-center gap-0.5 rounded-md px-1.5 py-0.5 text-[10px] font-bold ${
        isUp
          ? 'bg-chip-verifikasi-bg/50 text-chip-verifikasi-fg'
          : isDown
            ? 'bg-chip-ditolak-bg/50 text-chip-ditolak-fg'
            : 'bg-panel2 text-tinta3'
      }`}
      title={`${label}: ${change.diff > 0 ? '+' : ''}${change.diff}${isPct ? '%' : ''} (${change.pct !== null ? `${change.pct > 0 ? '+' : ''}${change.pct}%` : 'N/A'})`}
    >
      {isUp ? (
        <TrendingUp size={11} aria-hidden="true" />
      ) : isDown ? (
        <TrendingDown size={11} aria-hidden="true" />
      ) : (
        <Minus size={11} aria-hidden="true" />
      )}
      <span>{label}</span>
      <span>
        {change.pct !== null ? `${change.pct > 0 ? '+' : ''}${change.pct}%` : `${change.diff > 0 ? '+' : ''}${change.diff}`}
      </span>
    </span>
  );
}

function ProgressRing({ current, total }: { current: number; total: number }) {
  const radius = 18;
  const circumference = 2 * Math.PI * radius;
  const ratio = total > 0 ? Math.min(1, Math.max(0, current / total)) : 0;
  const strokeDashoffset = circumference - ratio * circumference;

  return (
    <div className="relative inline-flex items-center justify-center">
      <svg className="h-12 w-12 -rotate-90 transform" aria-hidden="true">
        <circle
          cx="24"
          cy="24"
          r={radius}
          className="stroke-garis"
          strokeWidth="3.5"
          fill="transparent"
        />
        <circle
          cx="24"
          cy="24"
          r={radius}
          className="stroke-cta transition-all duration-500 ease-in-out"
          strokeWidth="3.5"
          strokeDasharray={circumference}
          strokeDashoffset={strokeDashoffset}
          strokeLinecap="round"
          fill="transparent"
        />
      </svg>
      <span className="absolute text-[10px] font-mono font-bold text-tinta">
        {Math.round(ratio * 100)}%
      </span>
    </div>
  );
}

export function PhenomenaKpiRow({ summary }: KpiRowProps) {
  const regency = summary.regency;
  const total = regency.total_reports;
  const verified = regency.verified_reports;

  const totalNum = typeof total === 'number' ? total : 0;
  const verifiedNum = typeof verified === 'number' ? verified : 0;
  const verifiedPct = totalNum > 0 ? Math.round((verifiedNum / totalNum) * 1000) / 10 : 0;

  const comparison = summary.comparison;
  const prev = comparison?.previous;
  const yearAgo = comparison?.year_ago;

  const prevTotalNum = typeof prev?.total_reports === 'number' ? prev.total_reports : 0;
  const prevVerifiedNum = typeof prev?.verified_reports === 'number' ? prev.verified_reports : 0;
  const prevVerifiedPct = prevTotalNum > 0 ? Math.round((prevVerifiedNum / prevTotalNum) * 1000) / 10 : 0;

  const yearAgoTotalNum = typeof yearAgo?.total_reports === 'number' ? yearAgo.total_reports : 0;
  const yearAgoVerifiedNum = typeof yearAgo?.verified_reports === 'number' ? yearAgo.verified_reports : 0;
  const yearAgoVerifiedPct = yearAgoTotalNum > 0 ? Math.round((yearAgoVerifiedNum / yearAgoTotalNum) * 1000) / 10 : 0;

  const anomalyCount = summary.ksa_crosscheck?.length ?? 0;
  const isAnomaly = anomalyCount > 0;

  return (
    <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
      {/* 1. Total Laporan */}
      <div className="rounded-xl border border-garis bg-panel p-3.5 shadow-2xs">
        <div className="flex items-center justify-between">
          <span className="text-[10px] font-bold uppercase tracking-wider text-tinta3">Total Laporan</span>
          <div className="rounded-lg bg-panel2 p-1.5 text-cta">
            <FileText size={16} aria-hidden="true" />
          </div>
        </div>
        <p className="mt-1 font-mono text-2xl font-bold text-tinta">{formatMetric(total)}</p>
        <div className="mt-2 flex flex-wrap gap-1">
          <DeltaBadge label="vs lalu" current={total} previous={prev?.total_reports} />
          <DeltaBadge label="y-on-y" current={total} previous={yearAgo?.total_reports} />
        </div>
      </div>

      {/* 2. % Terverifikasi */}
      <div className="rounded-xl border border-garis bg-panel p-3.5 shadow-2xs">
        <div className="flex items-center justify-between">
          <span className="text-[10px] font-bold uppercase tracking-wider text-tinta3">% Terverifikasi</span>
          <div className="rounded-lg bg-chip-verifikasi-bg/40 p-1.5 text-chip-verifikasi-fg">
            <ShieldCheck size={16} aria-hidden="true" />
          </div>
        </div>
        <p className="mt-1 font-mono text-2xl font-bold text-tinta">
          {isSuppressed(verified) ? '<3' : `${verifiedPct}%`}
        </p>
        <div className="mt-2 flex flex-wrap gap-1">
          <DeltaBadge label="vs lalu" current={verifiedPct} previous={prevVerifiedPct} isPct />
          <DeltaBadge label="y-on-y" current={verifiedPct} previous={yearAgoVerifiedPct} isPct />
        </div>
      </div>

      {/* 3. Kecamatan Melapor */}
      <div className="rounded-xl border border-garis bg-panel p-3.5 shadow-2xs">
        <div className="flex items-center justify-between">
          <span className="text-[10px] font-bold uppercase tracking-wider text-tinta3">Kecamatan Melapor</span>
          <div className="rounded-lg bg-panel2 p-1.5 text-tinta3">
            <MapPin size={16} aria-hidden="true" />
          </div>
        </div>
        <div className="mt-1 flex items-center justify-between">
          <div>
            <p className="font-mono text-2xl font-bold text-tinta">
              {summary.coverage.reporting_districts}
              <span className="text-sm font-normal text-tinta3">/{summary.coverage.total_districts}</span>
            </p>
            <p className="text-[11px] text-tinta3">
              {summary.coverage.blank_spot_districts.length} blank-spot
            </p>
          </div>
          <ProgressRing
            current={summary.coverage.reporting_districts}
            total={summary.coverage.total_districts}
          />
        </div>
      </div>

      {/* 4. Luas Terdampak Dedup */}
      <div className="rounded-xl border border-garis bg-panel p-3.5 shadow-2xs">
        <div className="flex items-center justify-between">
          <span className="text-[10px] font-bold uppercase tracking-wider text-tinta3">Luas Terdampak (Dedup)</span>
          <div className="rounded-lg bg-panel2 p-1.5 text-cta">
            <Layers size={16} aria-hidden="true" />
          </div>
        </div>
        <p className="mt-1 font-mono text-2xl font-bold text-tinta">
          {formatMetric(summary.dedup_ha, 2)} <span className="text-xs font-normal text-tinta3">Ha</span>
        </p>
        <div className="mt-2 flex flex-wrap gap-1">
          <DeltaBadge label="vs lalu" current={summary.dedup_ha} previous={prev?.dedup_ha} />
          <DeltaBadge label="y-on-y" current={summary.dedup_ha} previous={yearAgo?.dedup_ha} />
        </div>
      </div>

      {/* 5. Jumlah Anomali KSA */}
      <div
        className={`col-span-2 sm:col-span-1 rounded-xl border p-3.5 shadow-2xs transition-colors ${
          isAnomaly
            ? 'border-red-300 bg-red-50/50 dark:border-red-900/60 dark:bg-red-950/20'
            : 'border-garis bg-panel'
        }`}
      >
        <div className="flex items-center justify-between">
          <span className={`text-[10px] font-bold uppercase tracking-wider ${isAnomaly ? 'text-red-700 dark:text-red-400' : 'text-tinta3'}`}>
            Anomali KSA
          </span>
          <div className={`rounded-lg p-1.5 ${isAnomaly ? 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300' : 'bg-chip-verifikasi-bg/40 text-chip-verifikasi-fg'}`}>
            {isAnomaly ? <TriangleAlert size={16} aria-hidden="true" /> : <CheckCircle2 size={16} aria-hidden="true" />}
          </div>
        </div>
        <p className={`mt-1 font-mono text-2xl font-bold ${isAnomaly ? 'text-red-700 dark:text-red-400' : 'text-tinta'}`}>
          {anomalyCount}
        </p>
        <p className={`mt-2 text-[10px] ${isAnomaly ? 'font-bold text-red-600 dark:text-red-400' : 'text-tinta3'}`}>
          {isAnomaly ? 'Perlu konfirmasi lapangan' : 'Tidak ada anomali terdeteksi'}
        </p>
      </div>
    </div>
  );
}
