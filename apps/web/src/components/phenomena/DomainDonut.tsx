import { useState, useMemo } from 'react';
import { ResponsiveContainer, PieChart, Pie, Cell, Tooltip } from 'recharts';
import { Table, PieChart as PieIcon, Info } from 'lucide-react';
import type { PhenomenonMatrixRow } from '../../lib/api';
import { buildDomainComposition, useChartColors } from '../../lib/phenomenaCharts';

interface DomainDonutProps {
  regency: PhenomenonMatrixRow | undefined;
  isPrint?: boolean;
}

export function DomainDonut({ regency, isPrint = false }: DomainDonutProps) {
  const colors = useChartColors();
  const [showTable, setShowTable] = useState(false);

  const data = useMemo(() => {
    return buildDomainComposition(regency, colors.domains);
  }, [regency, colors.domains]);

  const totalReports = useMemo(() => {
    return data.reduce((acc, d) => acc + d.count, 0);
  }, [data]);

  const isEmpty = totalReports === 0;

  return (
    <figure
      className="flex flex-col rounded-xl border border-garis bg-panel shadow-sm"
      role="img"
      aria-label="Grafik Donat Komposisi 6 Domain Fenomena Pertanian Kabupaten Jember"
    >
      <figcaption className="flex items-center justify-between border-b border-garis p-3.5">
        <div>
          <h2 className="text-sm font-bold text-tinta">Komposisi 6 Domain Fenomena</h2>
          <p className="text-[11px] text-tinta3">
            Distribusi laporan: OPT, Irigasi, Pupuk, Panen, Cuaca, dan Alsintan.
          </p>
        </div>
        <button
          type="button"
          onClick={() => setShowTable((prev) => !prev)}
          className="inline-flex items-center gap-1.5 rounded-lg border border-garis bg-panel2 px-2.5 py-1 text-xs font-semibold text-tinta3 hover:text-tinta"
          title="Alihkan tampilan grafik / tabel data"
        >
          {showTable ? <PieIcon size={13} aria-hidden="true" /> : <Table size={13} aria-hidden="true" />}
          <span>{showTable ? 'Grafik' : 'Tabel'}</span>
        </button>
      </figcaption>

      <div className="p-4">
        {isEmpty ? (
          <div className="flex h-64 flex-col items-center justify-center rounded-lg border border-dashed border-garis bg-panel2/40 text-center p-4">
            <Info size={28} className="text-tinta3 mb-2" aria-hidden="true" />
            <p className="text-xs font-semibold text-tinta">Belum Ada Data Laporan Domain</p>
            <p className="text-[11px] text-tinta3 max-w-xs mt-1">
              Tidak ada laporan terverifikasi pada periode dan komoditas yang dipilih.
            </p>
          </div>
        ) : showTable ? (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="bg-panel2 text-[10px] font-bold uppercase tracking-wider text-tinta3">
                <tr>
                  <th className="px-3 py-2">Domain</th>
                  <th className="px-3 py-2 text-right">Laporan</th>
                  <th className="px-3 py-2 text-right">Pangsa (%)</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-garis">
                {data.map((item) => (
                  <tr key={item.code} className="hover:bg-panel2/60">
                    <td className="px-3 py-2 font-medium text-tinta flex items-center gap-2">
                      <span className="h-2.5 w-2.5 rounded-full" style={{ backgroundColor: item.color }} />
                      {item.name}
                    </td>
                    <td className="px-3 py-2 text-right font-mono tabular-nums">
                      {item.isSuppressed ? '<3' : item.count}
                    </td>
                    <td className="px-3 py-2 text-right font-mono tabular-nums">
                      {totalReports > 0 ? `${Math.round((item.count / totalReports) * 1000) / 10}%` : '0%'}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        ) : (
          <div className="grid grid-cols-1 sm:grid-cols-12 items-center gap-3">
            <div className="sm:col-span-7 h-64 w-full">
              <ResponsiveContainer width="100%" height="100%">
                <PieChart>
                  <Tooltip
                    content={({ active, payload }) => {
                      if (!active || !payload?.length) return null;
                      const item = payload[0].payload as (typeof data)[0];
                      const pct = totalReports > 0 ? Math.round((item.count / totalReports) * 1000) / 10 : 0;
                      return (
                        <div
                          className="rounded-lg border px-2.5 py-1.5 shadow-md text-xs font-medium"
                          style={{
                            backgroundColor: colors.panel,
                            borderColor: colors.border,
                            color: colors.text,
                          }}
                        >
                          <div className="flex items-center gap-1.5 font-bold">
                            <span className="h-2 w-2 rounded-full" style={{ backgroundColor: item.color }} />
                            <span>{item.name}</span>
                          </div>
                          <p className="mt-1 font-mono text-[11px] text-tinta2">
                            {item.isSuppressed ? '<3 (tersupresi)' : `${item.count} laporan (${pct}%)`}
                          </p>
                        </div>
                      );
                    }}
                  />
                  <Pie
                    data={data}
                    dataKey="count"
                    nameKey="name"
                    cx="50%"
                    cy="50%"
                    innerRadius={55}
                    outerRadius={85}
                    paddingAngle={3}
                    isAnimationActive={!isPrint}
                  >
                    {data.map((entry) => (
                      <Cell key={`cell-${entry.code}`} fill={entry.color} />
                    ))}
                  </Pie>
                </PieChart>
              </ResponsiveContainer>
            </div>

            {/* Custom accessible legend */}
            <div className="sm:col-span-5 flex flex-col justify-center space-y-2 text-xs">
              {data.map((item) => {
                const pct = totalReports > 0 ? Math.round((item.count / totalReports) * 100) : 0;
                return (
                  <div key={item.code} className="flex items-center justify-between">
                    <span className="flex items-center gap-2 text-tinta2">
                      <span className="h-2.5 w-2.5 rounded-full shrink-0" style={{ backgroundColor: item.color }} />
                      <span>{item.name}</span>
                    </span>
                    <span className="font-mono text-tinta font-semibold">
                      {item.isSuppressed ? '<3' : item.count} <span className="text-[10px] text-tinta3 font-normal">({pct}%)</span>
                    </span>
                  </div>
                );
              })}
            </div>
          </div>
        )}
      </div>
    </figure>
  );
}
