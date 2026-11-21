import React from 'react';
import { Loader2, ArrowUpRight, ArrowDownRight, Minus } from 'lucide-react';
import { Panel } from '../Panel';
import { safeNum, formatMetric } from '../../lib/phenomenaCharts';
import type { PdrbPhenomena, PdrbSubkategori, PdrbChange } from '../../lib/api';

interface PdrbTabProps {
  data?: PdrbPhenomena;
  isLoading: boolean;
  isError: boolean;
}

export const PdrbTab: React.FC<PdrbTabProps> = ({
  data,
  isLoading,
  isError,
}) => {
  if (isLoading) {
    return (
      <div className="flex h-64 items-center justify-center">
        <Loader2 size={32} className="animate-spin text-tinta3" />
      </div>
    );
  }

  if (isError || !data) {
    return (
      <Panel title="Fenomena Pendukung PDRB Lapangan Usaha A" bodyClassName="p-5">
        <p role="alert" className="text-sm font-semibold text-chip-ditolak-fg">
          Gagal memuat template fenomena PDRB.
        </p>
      </Panel>
    );
  }

  return (
    <Panel
      title="Fenomena Pendukung PDRB Lapangan Usaha A (Pertanian, Kehutanan & Perikanan)"
      bodyClassName="p-5"
    >
      <div className="space-y-5">
        <div className="rounded-lg border border-garis bg-panel2/50 p-3 text-xs text-tinta2">
          <p>
            <strong>Periode:</strong> {data.period_label} · <strong>Sumber:</strong> Laporan terverifikasi &amp; Kerangka Sampel Area (KSA) · {data.catatan}
          </p>
        </div>

        {data.subkategori.map((item: PdrbSubkategori) => {
          // Find max luas_ha in penyebab_rinci to scale mini bars
          const maxLuas = item.penyebab_rinci && item.penyebab_rinci.length > 0
            ? Math.max(...item.penyebab_rinci.map((r) => safeNum(r.luas_ha) ?? 0), 1)
            : 1;

          return (
            <div
              key={item.kode}
              className="rounded-xl border border-garis bg-panel2/40 p-4 transition hover:bg-panel2/60 space-y-3"
            >
              {/* Header */}
              <div className="flex flex-wrap items-center justify-between gap-2 border-b border-garis pb-2.5">
                <div className="flex items-center gap-2">
                  <span className="rounded bg-panel2 px-2 py-0.5 font-mono text-xs font-bold text-tinta">
                    {item.kode}
                  </span>
                  <h3 className="text-sm font-bold text-tinta">{item.nama}</h3>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                  {item.cakupan === 'tidak_tercakup' ? (
                    <span className="rounded-full bg-amber-100 dark:bg-amber-950/70 px-2.5 py-0.5 text-[10px] font-bold text-amber-800 dark:text-amber-300">
                      {item.catatan}
                    </span>
                  ) : null}
                  {item.ksa_simulasi ? (
                    <span className="rounded-full bg-red-100 dark:bg-red-950/80 px-2.5 py-0.5 text-[10px] font-bold text-red-700 dark:text-red-300">
                      KSA SIMULASI
                    </span>
                  ) : null}
                </div>
              </div>

              {/* Main Indicator & Stats */}
              <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                <div className="rounded-lg border border-garis bg-panel p-2.5">
                  <span className="text-[10px] font-bold uppercase tracking-wider text-tinta3">
                    {item.indikator_utama.nama}
                  </span>
                  <p className="mt-0.5 text-sm font-bold text-tinta">
                    {formatMetric(item.indikator_utama.nilai, 2)}{' '}
                    <span className="text-xs font-normal text-tinta3">{item.indikator_utama.satuan}</span>
                  </p>
                  <span className="text-[10px] text-tinta3">Sumber: {item.indikator_utama.sumber_nilai}</span>
                </div>

                {item.cakupan !== 'tidak_tercakup' ? (
                  <>
                    <div className="rounded-lg border border-garis bg-panel p-2.5">
                      <span className="text-[10px] font-bold uppercase tracking-wider text-tinta3">
                        Produksi Estimasi
                      </span>
                      <p className="mt-0.5 text-sm font-bold text-tinta">
                        {formatMetric(item.produksi_estimasi_ton, 2)}{' '}
                        <span className="text-xs font-normal text-tinta3">ton</span>
                      </p>
                      {item.kekuatan_bukti ? (
                        <span className="text-[10px] font-semibold text-emerald-600 dark:text-emerald-400">
                          Bukti: {item.kekuatan_bukti.label}
                        </span>
                      ) : null}
                    </div>

                    <div className="rounded-lg border border-garis bg-panel p-2.5">
                      <span className="text-[10px] font-bold uppercase tracking-wider text-tinta3">
                        Harga Produsen
                      </span>
                      <p className="mt-0.5 text-sm font-bold text-tinta">
                        {item.harga_produsen_rata2 ? `Rp${formatMetric(item.harga_produsen_rata2, 0)}` : '—'}
                        <span className="text-xs font-normal text-tinta3"> / kg</span>
                      </p>
                    </div>
                  </>
                ) : null}
              </div>

              {/* Narasi */}
              {item.narasi ? (
                <div className="rounded-md bg-panel p-3 text-xs text-tinta2 italic leading-relaxed border-l-2 border-cta">
                  "{item.narasi}"
                </div>
              ) : null}

              {/* Perubahan Chips (q-to-q, y-on-y, etc.) */}
              {item.perubahan && Object.keys(item.perubahan).length > 0 ? (
                <div>
                  <span className="text-[10px] font-bold uppercase tracking-wider text-tinta3">
                    Perubahan Laju Pertumbuhan
                  </span>
                  <div className="mt-1 flex flex-wrap gap-2">
                    {Object.entries(item.perubahan).map(([kode, perubahan]: [string, PdrbChange]) => {
                      const pct = safeNum(perubahan.persen);
                      const abs = safeNum(perubahan.absolut) ?? 0;
                      const isUp = abs > 0;
                      const isDown = abs < 0;

                      return (
                        <div
                          key={kode}
                          className={`inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-xs font-semibold ${
                            isUp
                              ? 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/60 dark:text-emerald-300'
                              : isDown
                              ? 'border-red-200 bg-red-50 text-red-800 dark:border-red-900/60 dark:bg-red-950/60 dark:text-red-300'
                              : 'border-garis bg-panel text-tinta2'
                          }`}
                        >
                          <span className="font-mono text-[10px] font-bold uppercase text-tinta3">
                            {kode}:
                          </span>
                          {isUp ? (
                            <ArrowUpRight size={13} className="text-emerald-600 dark:text-emerald-400" />
                          ) : isDown ? (
                            <ArrowDownRight size={13} className="text-red-600 dark:text-red-400" />
                          ) : (
                            <Minus size={13} className="text-tinta3" />
                          )}
                          <span>
                            {isUp ? '+' : ''}{formatMetric(abs, 2)}
                            {pct !== null ? ` (${pct > 0 ? '+' : ''}${formatMetric(pct, 2)}%)` : ''}
                          </span>
                        </div>
                      );
                    })}
                  </div>
                </div>
              ) : null}

              {/* Penyebab Rinci (Mini horizontal bars) */}
              {item.penyebab_rinci && item.penyebab_rinci.length > 0 ? (
                <div className="pt-1">
                  <span className="text-[10px] font-bold uppercase tracking-wider text-tinta3">
                    Faktor Penyebab Rinci (Luas Ha Terdampak)
                  </span>
                  <div className="mt-2 space-y-1.5">
                    {item.penyebab_rinci.map((rinci) => {
                      const luas = safeNum(rinci.luas_ha) ?? 0;
                      const barWidth = Math.min(100, Math.max(5, (luas / maxLuas) * 100));

                      return (
                        <div key={rinci.penyebab} className="text-xs">
                          <div className="flex justify-between items-center text-tinta2 mb-0.5">
                            <span className="font-medium">{rinci.penyebab}</span>
                            <span className="tabular-nums font-mono text-[11px] text-tinta3">
                              {rinci.jumlah_laporan} laporan · {formatMetric(luas, 2)} Ha
                            </span>
                          </div>
                          <div className="h-1.5 w-full rounded-full bg-garis overflow-hidden">
                            <div
                              className="h-full rounded-full bg-cta transition-all"
                              style={{ width: `${barWidth}%` }}
                            />
                          </div>
                        </div>
                      );
                    })}
                  </div>
                </div>
              ) : item.penyebab && item.penyebab.length > 0 ? (
                <p className="text-xs text-tinta2">
                  <strong>Penyebab:</strong> {item.penyebab.join('; ')}
                </p>
              ) : null}

              {/* Sources */}
              {item.sumber && item.sumber.length > 0 ? (
                <p className="font-mono text-[10px] text-tinta3">
                  Sumber data: {item.sumber.join(', ')}
                </p>
              ) : null}
            </div>
          );
        })}
      </div>
    </Panel>
  );
};
