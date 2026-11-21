import { useState, useMemo } from 'react';
import {
  ResponsiveContainer,
  BarChart,
  Bar,
  XAxis,
  YAxis,
  CartesianGrid,
  Tooltip,
  Legend,
} from 'recharts';
import { Table, BarChart2, Info, TriangleAlert } from 'lucide-react';
import type { PhenomenonSummary } from '../../lib/api';
import { buildKsaGapData, useChartColors } from '../../lib/phenomenaCharts';

interface KsaGapChartProps {
  summary: PhenomenonSummary;
  isPrint?: boolean;
}

function num(val: number | string | null | undefined, digits = 2): string {
  if (val === null || val === undefined) return '—';
  if (typeof val === 'string') return val;
  return val.toLocaleString('id-ID', { minimumFractionDigits: digits, maximumFractionDigits: digits });
}

export function KsaGapChart({ summary, isPrint = false }: KsaGapChartProps) {
  const colors = useChartColors();
  const [showTable, setShowTable] = useState(false);

  const data = useMemo(() => {
    return buildKsaGapData(summary.matrix);
  }, [summary.matrix]);

  const isEmpty = data.length === 0;

  // Dynamic height based on number of items, min 220px, max 450px
  const chartHeight = Math.min(480, Math.max(220, data.length * 32 + 60));

  return (
    <figure
      className="flex flex-col rounded-xl border border-garis bg-panel shadow-sm"
      role="img"
      aria-label="Grafik Batang Perbandingan Puso KSA vs Luas Terdampak Lapangan"
    >
      <figcaption className="flex items-center justify-between border-b border-garis p-3.5">
        <div>
          <h2 className="text-sm font-bold text-tinta">Puso KSA vs Terdampak Lapangan (Ha)</h2>
          <p className="text-[11px] text-tinta3">
            Perbandingan estimasi puso KSA vs luas terdampak lapangan terverifikasi (diurutkan selisih terbesar).
          </p>
        </div>
        <button
          type="button"
          onClick={() => setShowTable((prev) => !prev)}
          className="inline-flex items-center gap-1.5 rounded-lg border border-garis bg-panel2 px-2.5 py-1 text-xs font-semibold text-tinta3 hover:text-tinta"
          title="Alihkan tampilan grafik / tabel data"
        >
          {showTable ? <BarChart2 size={13} aria-hidden="true" /> : <Table size={13} aria-hidden="true" />}
          <span>{showTable ? 'Grafik' : 'Tabel'}</span>
        </button>
      </figcaption>

      <div className="p-4">
        {isEmpty ? (
          <div className="flex h-56 flex-col items-center justify-center rounded-lg border border-dashed border-garis bg-panel2/40 text-center p-4">
            <Info size={28} className="text-tinta3 mb-2" aria-hidden="true" />
            <p className="text-xs font-semibold text-tinta">Tidak Ada Selisih Signifikan KSA &amp; Lapangan</p>
            <p className="text-[11px] text-tinta3 max-w-xs mt-1">
              Tidak ada kecamatan dengan angka puso KSA &gt; 0 atau luas terdampak lapangan &gt; 0 pada periode ini.
            </p>
          </div>
        ) : showTable ? (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="bg-panel2 text-[10px] font-bold uppercase tracking-wider text-tinta3">
                <tr>
                  <th className="px-3 py-2">Kecamatan</th>
                  <th className="px-3 py-2 text-right">Puso KSA (Ha)</th>
                  <th className="px-3 py-2 text-right">Lapangan (Ha)</th>
                  <th className="px-3 py-2 text-right">Selisih Gap</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-garis">
                {data.map((item) => (
                  <tr key={item.district_id} className="hover:bg-panel2/60">
                    <td className="px-3 py-2 font-medium">
                      <span className="font-mono text-[10px] text-tinta3 mr-1">{item.district_code}</span>
                      {item.district_name}
                    </td>
                    <td className="px-3 py-2 text-right font-mono tabular-nums text-red-600 dark:text-red-400">
                      {num(item.ksa_puso_ha, 2)}
                    </td>
                    <td className="px-3 py-2 text-right font-mono tabular-nums text-emerald-600 dark:text-emerald-400">
                      {item.isSuppressed ? '<3' : num(item.field_ha, 2)}
                    </td>
                    <td className="px-3 py-2 text-right font-mono font-bold tabular-nums">
                      {num(item.gap, 2)} Ha
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        ) : (
          <div style={{ height: `${chartHeight}px` }} className="w-full">
            <ResponsiveContainer width="100%" height="100%">
              <BarChart
                layout="vertical"
                data={data}
                margin={{ top: 10, right: 20, left: 20, bottom: 0 }}
              >
                <CartesianGrid strokeDasharray="3 3" stroke={colors.grid} />
                <XAxis
                  type="number"
                  stroke={colors.muted}
                  tick={{ fontSize: 11, fill: colors.muted }}
                  unit=" Ha"
                />
                <YAxis
                  type="category"
                  dataKey="district_name"
                  stroke={colors.muted}
                  tick={{ fontSize: 11, fill: colors.muted }}
                  width={90}
                />
                <Tooltip
                  content={({ active, payload, label }) => {
                    if (!active || !payload?.length) return null;
                    return (
                      <div
                        className="rounded-lg border px-3 py-2 shadow-md text-xs font-medium"
                        style={{
                          backgroundColor: colors.panel,
                          borderColor: colors.border,
                          color: colors.text,
                        }}
                      >
                        <p className="font-bold border-b pb-1 mb-1" style={{ borderColor: colors.border }}>
                          Kecamatan {label}
                        </p>
                        {payload.map((entry) => (
                          <div key={entry.name} className="flex items-center justify-between gap-3 text-[11px]">
                            <span style={{ color: entry.color }}>{entry.name}:</span>
                            <span className="font-mono font-bold">{entry.value} Ha</span>
                          </div>
                        ))}
                      </div>
                    );
                  }}
                />
                <Legend wrapperStyle={{ fontSize: '11px', paddingTop: '6px' }} />
                <Bar
                  dataKey="ksa_puso_ha"
                  name="Puso KSA (Ha)"
                  fill={colors.red}
                  radius={[0, 4, 4, 0]}
                  isAnimationActive={!isPrint}
                />
                <Bar
                  dataKey="field_ha"
                  name="Terdampak Lapangan (Ha)"
                  fill={colors.primary}
                  radius={[0, 4, 4, 0]}
                  isAnimationActive={!isPrint}
                />
              </BarChart>
            </ResponsiveContainer>
          </div>
        )}

        {/* Tabel Validasi Silang KSA yang sudah ada */}
        {(summary.ksa_crosscheck?.length ?? 0) > 0 && (
          <div className="mt-5 border-t border-garis pt-4">
            <h3 className="text-xs font-bold uppercase tracking-wider text-tinta3 mb-2 flex items-center gap-1.5">
              <TriangleAlert size={14} className="text-red-500" aria-hidden="true" />
              <span>Detail Validasi Silang KSA vs Lapangan (Dua Arah &amp; Besaran)</span>
            </h3>
            <div className="overflow-x-auto rounded-lg border border-garis">
              <table className="w-full min-w-[700px] text-left text-xs">
                <thead className="bg-panel2 text-[10px] font-bold uppercase tracking-wider text-tinta3">
                  <tr>
                    <th className="px-3 py-2">Kecamatan</th>
                    <th className="px-2 py-2">Tipe Anomali</th>
                    <th className="px-2 py-2">Keparahan</th>
                    <th className="px-2 py-2 text-right">Nilai KSA</th>
                    <th className="px-2 py-2 text-right">Nilai Lapangan</th>
                    <th className="px-2 py-2">Penjelasan</th>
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
                        }`}>
                          {item.severity}
                        </span>
                      </td>
                      <td className="px-2 py-2 text-right tabular-nums">{num(item.ksa_value, 2)}</td>
                      <td className="px-2 py-2 text-right tabular-nums">{num(item.field_value, 2)}</td>
                      <td className="px-2 py-2 text-tinta2">{item.explanation}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            {summary.ksa_crosscheck_notes && summary.ksa_crosscheck_notes.length > 0 && (
              <p className="mt-2 text-[11px] text-tinta3 italic">
                {summary.ksa_crosscheck_notes.join(' ')}
              </p>
            )}
          </div>
        )}
      </div>
    </figure>
  );
}
