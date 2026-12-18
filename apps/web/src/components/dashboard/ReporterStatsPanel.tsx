import { Users } from 'lucide-react';
import { KpiCard } from '../KpiCard';
import { Panel } from '../Panel';
import type { DashboardSummaryData } from '../../lib/dashboardApi';

function formatDateId(value: string | null): string {
  if (!value) return '—';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return value;
  return new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }).format(date);
}

export function ReporterStatsPanel({
  reporters,
  isViewer,
}: {
  reporters: DashboardSummaryData['reporters'];
  isViewer: boolean;
}) {
  const { summary, top_reporters: rows } = reporters;
  const maxTotal = rows.reduce((max, row) => Math.max(max, row.total_laporan), 0);

  return (
    <Panel
      title="Statistik Petugas Pelapor"
      subtitle="Kinerja pelaporan petugas lapangan berdasarkan filter aktif"
    >
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <KpiCard label="Petugas Aktif" value={summary.total_petugas_aktif} icon={Users} tone="blue" hint="akun petugas aktif" />
        <KpiCard label="Petugas Melapor" value={summary.petugas_melapor} icon={Users} tone="green" hint="punya laporan pada filter" />
        <KpiCard label="Total Laporan" value={summary.total_laporan} icon={Users} tone="amber" hint="dari petugas pelapor" />
        <KpiCard
          label="Rata-rata / Petugas"
          value={summary.rata_rata_laporan.toLocaleString('id-ID', { maximumFractionDigits: 2 })}
          icon={Users}
          tone="blue"
          hint="laporan per petugas melapor"
        />
      </div>

      <div className="mt-4 overflow-auto">
        {rows.length === 0 ? (
          <div className="flex h-40 items-center justify-center rounded-md border border-dashed border-garis bg-panel2/40 px-4 text-center text-sm text-tinta2">
            Belum ada data petugas pelapor untuk filter ini.
          </div>
        ) : (
          <table className="min-w-full text-left text-[12px]">
            <thead className="border-b border-garis text-tinta3">
              <tr>
                <th className="px-2 py-2 font-semibold">#</th>
                <th className="px-2 py-2 font-semibold">Nama Petugas</th>
                <th className="px-2 py-2 font-semibold">Kecamatan Tugas</th>
                <th className="px-2 py-2 font-semibold">Total Laporan</th>
                <th className="px-2 py-2 font-semibold text-right">Terverifikasi</th>
                {!isViewer && <th className="px-2 py-2 font-semibold text-right">Dikirim</th>}
                {!isViewer && <th className="px-2 py-2 font-semibold text-right">Ditolak</th>}
                <th className="px-2 py-2 font-semibold">Laporan Terakhir</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-garis">
              {rows.map((row, index) => {
                const pct = maxTotal > 0 ? Math.round((row.total_laporan / maxTotal) * 100) : 0;
                return (
                  <tr key={row.user_id} className="hover:bg-panel2/60">
                    <td className="px-2 py-2 tabular-nums text-tinta3">{index + 1}</td>
                    <td className="px-2 py-2">
                      <p className="font-medium text-tinta">{row.name}</p>
                      {row.mitra_code && <p className="text-[11px] text-tinta3">Kode: {row.mitra_code}</p>}
                    </td>
                    <td className="px-2 py-2 text-tinta2">{row.district_name ?? '—'}</td>
                    <td className="px-2 py-2">
                      <div className="min-w-[140px]">
                        <div className="flex items-center justify-between gap-2">
                          <span className="font-semibold tabular-nums text-tinta">{row.total_laporan}</span>
                          <span className="text-[10px] tabular-nums text-tinta3">{pct}%</span>
                        </div>
                        <div className="mt-1 h-1.5 w-full overflow-hidden rounded-full bg-panel2">
                          <div className="h-full rounded-full bg-cta" style={{ width: `${pct}%` }} aria-hidden="true" />
                        </div>
                      </div>
                    </td>
                    <td className="px-2 py-2 text-right font-medium tabular-nums text-chip-verifikasi-fg">{row.diverifikasi}</td>
                    {!isViewer && <td className="px-2 py-2 text-right tabular-nums text-chip-dikirim-fg">{row.dikirim}</td>}
                    {!isViewer && <td className="px-2 py-2 text-right tabular-nums text-chip-ditolak-fg">{row.ditolak}</td>}
                    <td className="px-2 py-2 text-tinta2">{formatDateId(row.last_report_date)}</td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        )}
      </div>
    </Panel>
  );
}
