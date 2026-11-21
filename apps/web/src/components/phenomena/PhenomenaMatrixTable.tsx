import { useState, useMemo } from 'react';
import { ChevronDown, ChevronUp, ArrowUpDown, Eye, EyeOff } from 'lucide-react';
import type { PhenomenonMatrixRow, PhenomenonSummary } from '../../lib/api';
import { isSuppressed, safeNum } from '../../lib/phenomenaCharts';

interface MatrixTableProps {
  summary: PhenomenonSummary;
  defaultOpen?: boolean;
}

type SortField =
  | 'district_name'
  | 'total_reports'
  | 'verified_reports'
  | 'pest_count'
  | 'irrigation_count'
  | 'fertilizer_count'
  | 'harvest_count'
  | 'weather_count'
  | 'equipment_count'
  | 'affected_pest_ha'
  | 'impacted_weather_ha'
  | 'ksa_harvest_ha'
  | 'ksa_puso_ha'
  | 'avg_productivity_ton_ha'
  | 'avg_farmer_price_rp';

function num(val: number | string | null | undefined, digits = 0): string {
  if (val === null || val === undefined) return '—';
  if (typeof val === 'string') return val;
  return val.toLocaleString('id-ID', { minimumFractionDigits: digits, maximumFractionDigits: digits });
}

export function PhenomenaMatrixTable({ summary, defaultOpen = true }: MatrixTableProps) {
  const [isOpen, setIsOpen] = useState(defaultOpen);
  const [hideEmpty, setHideEmpty] = useState(true);
  const [sortField, setSortField] = useState<SortField>('district_name');
  const [sortAsc, setSortAsc] = useState(true);

  const handleSort = (field: SortField) => {
    if (sortField === field) {
      setSortAsc((prev) => !prev);
    } else {
      setSortField(field);
      setSortAsc(false); // default descending for numbers
    }
  };

  const rows = useMemo(() => {
    let list = summary.matrix.filter((r) => r.district_id !== 0);

    if (hideEmpty) {
      list = list.filter((r) => {
        const total = safeNum(r.total_reports) ?? 0;
        const puso = safeNum(r.ksa_puso_ha) ?? 0;
        const harvest = safeNum(r.ksa_harvest_ha) ?? 0;
        return total > 0 || puso > 0 || harvest > 0 || isSuppressed(r.total_reports);
      });
    }

    return list.sort((a, b) => {
      const valA = a[sortField];
      const valB = b[sortField];

      if (typeof valA === 'string' && typeof valB === 'string') {
        return sortAsc ? valA.localeCompare(valB) : valB.localeCompare(valA);
      }

      const numA = safeNum(valA) ?? (sortAsc ? Infinity : -Infinity);
      const numB = safeNum(valB) ?? (sortAsc ? Infinity : -Infinity);

      return sortAsc ? numA - numB : numB - numA;
    });
  }, [summary.matrix, hideEmpty, sortField, sortAsc]);

  // Max per column for heatmaps
  const colMax = useMemo(() => {
    const calcMax = (f: keyof PhenomenonMatrixRow) => {
      let max = 0;
      for (const r of summary.matrix) {
        if (r.district_id === 0) continue;
        const n = safeNum(r[f]);
        if (n && n > max) max = n;
      }
      return max > 0 ? max : 1;
    };

    return {
      total: calcMax('total_reports'),
      pest: calcMax('pest_count'),
      pestHa: calcMax('affected_pest_ha'),
      weatherHa: calcMax('impacted_weather_ha'),
      puso: calcMax('ksa_puso_ha'),
    };
  }, [summary.matrix]);

  const regency = summary.regency;

  return (
    <div className="rounded-xl border border-garis bg-panel shadow-sm overflow-hidden">
      <div className="flex items-center justify-between border-b border-garis p-3.5 sm:p-4 bg-panel2/40">
        <button
          type="button"
          onClick={() => setIsOpen((prev) => !prev)}
          className="flex items-center gap-2 text-left text-sm font-bold text-tinta hover:text-cta"
        >
          {isOpen ? <ChevronUp size={16} /> : <ChevronDown size={16} />}
          <span>Matriks Rekapitulasi per Kecamatan</span>
          <span className="rounded-full bg-panel2 border border-garis px-2 py-0.5 text-[10px] text-tinta3 font-normal">
            {rows.length} kecamatan tampil
          </span>
        </button>

        <div className="flex items-center gap-2 text-xs">
          <button
            type="button"
            onClick={() => setHideEmpty((prev) => !prev)}
            className={`inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-xs font-semibold transition-colors ${
              hideEmpty
                ? 'border-cta/40 bg-cta/10 text-cta'
                : 'border-garis bg-panel2 text-tinta3 hover:text-tinta'
            }`}
          >
            {hideEmpty ? <EyeOff size={13} /> : <Eye size={13} />}
            <span className="hidden sm:inline">Sembunyikan Kecamatan Tanpa Data</span>
            <span className="sm:hidden">Filter Kosong</span>
          </button>
        </div>
      </div>

      {isOpen && (
        <>
          <div className="overflow-x-auto">
            <table className="w-full min-w-[1200px] text-left text-xs">
              <thead>
                {/* Grouped Header */}
                <tr className="border-b border-garis bg-panel2 text-[9px] font-bold uppercase tracking-wider text-tinta3">
                  <th className="sticky left-0 z-10 bg-panel2 px-3 py-1.5 border-r border-garis">Wilayah</th>
                  <th colSpan={8} className="px-2 py-1.5 text-center border-r border-garis">Jumlah Laporan Lapangan</th>
                  <th colSpan={2} className="px-2 py-1.5 text-center border-r border-garis">Luas Terdampak (Ha)</th>
                  <th colSpan={2} className="px-2 py-1.5 text-center border-r border-garis">Estimasi KSA (Ha)</th>
                  <th colSpan={2} className="px-2 py-1.5 text-center">Ubinan &amp; Harga</th>
                </tr>
                {/* Column Headers */}
                <tr className="border-b border-garis bg-panel2/60 text-[10px] font-bold uppercase tracking-wider text-tinta3">
                  <th
                    className="sticky left-0 z-10 bg-panel2/95 px-3 py-2 cursor-pointer hover:text-cta border-r border-garis"
                    onClick={() => handleSort('district_name')}
                  >
                    <div className="flex items-center gap-1">
                      <span>Kecamatan</span>
                      <ArrowUpDown size={11} />
                    </div>
                  </th>
                  <th className="px-2 py-2 text-right cursor-pointer hover:text-cta" onClick={() => handleSort('total_reports')}>
                    Total
                  </th>
                  <th className="px-2 py-2 text-right cursor-pointer hover:text-cta" onClick={() => handleSort('verified_reports')}>
                    Verif
                  </th>
                  <th className="px-2 py-2 text-right cursor-pointer hover:text-cta" onClick={() => handleSort('pest_count')}>
                    OPT
                  </th>
                  <th className="px-2 py-2 text-right cursor-pointer hover:text-cta" onClick={() => handleSort('irrigation_count')}>
                    Irigasi
                  </th>
                  <th className="px-2 py-2 text-right cursor-pointer hover:text-cta" onClick={() => handleSort('fertilizer_count')}>
                    Pupuk
                  </th>
                  <th className="px-2 py-2 text-right cursor-pointer hover:text-cta" onClick={() => handleSort('harvest_count')}>
                    Panen
                  </th>
                  <th className="px-2 py-2 text-right cursor-pointer hover:text-cta" onClick={() => handleSort('weather_count')}>
                    Cuaca
                  </th>
                  <th className="px-2 py-2 text-right cursor-pointer hover:text-cta border-r border-garis" onClick={() => handleSort('equipment_count')}>
                    Alsintan
                  </th>
                  <th className="px-2 py-2 text-right cursor-pointer hover:text-cta" onClick={() => handleSort('affected_pest_ha')}>
                    OPT (Ha)
                  </th>
                  <th className="px-2 py-2 text-right cursor-pointer hover:text-cta border-r border-garis" onClick={() => handleSort('impacted_weather_ha')}>
                    Cuaca (Ha)
                  </th>
                  <th className="px-2 py-2 text-right cursor-pointer hover:text-cta" onClick={() => handleSort('ksa_harvest_ha')}>
                    Panen
                  </th>
                  <th className="px-2 py-2 text-right cursor-pointer hover:text-cta border-r border-garis" onClick={() => handleSort('ksa_puso_ha')}>
                    Puso
                  </th>
                  <th className="px-2 py-2 text-right cursor-pointer hover:text-cta" onClick={() => handleSort('avg_productivity_ton_ha')}>
                    Produktivitas
                  </th>
                  <th className="px-2 py-2 text-right cursor-pointer hover:text-cta" onClick={() => handleSort('avg_farmer_price_rp')}>
                    Harga Gabah
                  </th>
                </tr>
              </thead>
              <tbody className="divide-y divide-garis">
                {rows.map((row) => {
                  const totalN = safeNum(row.total_reports) ?? 0;
                  const pusoN = safeNum(row.ksa_puso_ha) ?? 0;

                  // Subtle heatmap alpha
                  const totalAlpha = totalN > 0 ? Math.min(0.2, (totalN / colMax.total) * 0.25) : 0;
                  const pusoAlpha = pusoN > 0 ? Math.min(0.25, (pusoN / colMax.puso) * 0.3) : 0;

                  return (
                    <tr key={row.district_id} className="hover:bg-panel2/80 transition-colors">
                      <td className="sticky left-0 z-1 bg-panel px-3 py-2 font-semibold text-tinta border-r border-garis">
                        <span className="font-mono text-[10px] text-tinta3 mr-1">{row.district_code}</span>
                        {row.district_name}
                      </td>
                      <td
                        className="px-2 py-2 text-right font-mono tabular-nums font-bold"
                        style={{ backgroundColor: totalAlpha > 0 ? `rgba(16, 185, 129, ${totalAlpha})` : undefined }}
                      >
                        {row.total_reports}
                      </td>
                      <td className="px-2 py-2 text-right font-mono tabular-nums">{row.verified_reports}</td>
                      <td className="px-2 py-2 text-right font-mono tabular-nums">{row.pest_count}</td>
                      <td className="px-2 py-2 text-right font-mono tabular-nums">{row.irrigation_count}</td>
                      <td className="px-2 py-2 text-right font-mono tabular-nums">{row.fertilizer_count}</td>
                      <td className="px-2 py-2 text-right font-mono tabular-nums">{row.harvest_count}</td>
                      <td className="px-2 py-2 text-right font-mono tabular-nums">{row.weather_count}</td>
                      <td className="px-2 py-2 text-right font-mono tabular-nums border-r border-garis">{row.equipment_count}</td>
                      <td className="px-2 py-2 text-right font-mono tabular-nums">{num(row.affected_pest_ha, 2)}</td>
                      <td className="px-2 py-2 text-right font-mono tabular-nums border-r border-garis">{num(row.impacted_weather_ha, 2)}</td>
                      <td className="px-2 py-2 text-right font-mono tabular-nums">{num(row.ksa_harvest_ha, 2)}</td>
                      <td
                        className="px-2 py-2 text-right font-mono tabular-nums border-r border-garis"
                        style={{ backgroundColor: pusoAlpha > 0 ? `rgba(239, 68, 68, ${pusoAlpha})` : undefined }}
                      >
                        {pusoN > 0 ? <strong className="text-red-600">{num(row.ksa_puso_ha, 2)}</strong> : '0,00'}
                      </td>
                      <td className="px-2 py-2 text-right font-mono tabular-nums">
                        {num(row.avg_productivity_ku_ha_gkg ?? row.avg_productivity_ton_ha, 2)}
                      </td>
                      <td className="px-2 py-2 text-right font-mono tabular-nums">
                        {row.avg_farmer_price_rp ? `Rp${num(row.avg_farmer_price_rp, 0)}` : '—'}
                      </td>
                    </tr>
                  );
                })}
              </tbody>
              {/* Footer Kabupaten Jember Summary */}
              <tfoot>
                <tr className="border-t-2 border-garis bg-panel2 font-bold text-tinta">
                  <td className="sticky left-0 z-1 bg-panel2 px-3 py-2.5 border-r border-garis">
                    Kabupaten Jember (Total)
                  </td>
                  <td className="px-2 py-2.5 text-right font-mono tabular-nums">{regency.total_reports}</td>
                  <td className="px-2 py-2.5 text-right font-mono tabular-nums">{regency.verified_reports}</td>
                  <td className="px-2 py-2.5 text-right font-mono tabular-nums">{regency.pest_count}</td>
                  <td className="px-2 py-2.5 text-right font-mono tabular-nums">{regency.irrigation_count}</td>
                  <td className="px-2 py-2.5 text-right font-mono tabular-nums">{regency.fertilizer_count}</td>
                  <td className="px-2 py-2.5 text-right font-mono tabular-nums">{regency.harvest_count}</td>
                  <td className="px-2 py-2.5 text-right font-mono tabular-nums">{regency.weather_count}</td>
                  <td className="px-2 py-2.5 text-right font-mono tabular-nums border-r border-garis">{regency.equipment_count}</td>
                  <td className="px-2 py-2.5 text-right font-mono tabular-nums">{num(regency.affected_pest_ha, 2)}</td>
                  <td className="px-2 py-2.5 text-right font-mono tabular-nums border-r border-garis">{num(regency.impacted_weather_ha, 2)}</td>
                  <td className="px-2 py-2.5 text-right font-mono tabular-nums">{num(regency.ksa_harvest_ha, 2)}</td>
                  <td className="px-2 py-2.5 text-right font-mono tabular-nums border-r border-garis">{num(regency.ksa_puso_ha, 2)}</td>
                  <td className="px-2 py-2.5 text-right font-mono tabular-nums">
                    {num(regency.avg_productivity_ku_ha_gkg ?? regency.avg_productivity_ton_ha, 2)}
                  </td>
                  <td className="px-2 py-2.5 text-right font-mono tabular-nums">
                    {regency.avg_farmer_price_rp ? `Rp${num(regency.avg_farmer_price_rp, 0)}` : '—'}
                  </td>
                </tr>
              </tfoot>
            </table>
          </div>

          <div className="border-t border-garis p-3 text-[11px] text-tinta3 space-y-1 bg-panel2/20">
            <p>
              <strong>Metodologi Area:</strong> Luas mentah: {num(summary.raw_sum_ha, 2)} Ha · Luas setelah deduplikasi: <strong>{num(summary.dedup_ha, 2)} Ha</strong>
            </p>
            {summary.ksa_level_note && (
              <p className="italic">
                <strong>Catatan KSA:</strong> {summary.ksa_level_note}
              </p>
            )}
          </div>
        </>
      )}
    </div>
  );
}
