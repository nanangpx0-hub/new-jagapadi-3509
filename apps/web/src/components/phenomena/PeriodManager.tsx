import React, { useState } from 'react';
import { X, Lock, Unlock, AlertCircle, ShieldAlert, CheckCircle2 } from 'lucide-react';
import type { PeriodClosure } from '../../lib/api';

interface PeriodManagerProps {
  isOpen: boolean;
  onClose: () => void;
  canClose: boolean;
  closures: PeriodClosure[];
  currentYear: number;
  onClosePeriod: (payload: { year: number; period_type: string; period_value: string; note?: string }) => Promise<void>;
  onReopenPeriod: (closureId: number, note: string) => Promise<void>;
}

export const PeriodManager: React.FC<PeriodManagerProps> = ({
  isOpen,
  onClose,
  canClose,
  closures,
  currentYear,
  onClosePeriod,
  onReopenPeriod,
}) => {
  const [closeType, setCloseType] = useState('quarter');
  const [closeValue, setCloseValue] = useState('1');
  const [closeYear, setCloseYear] = useState(String(currentYear));
  const [closeNote, setCloseNote] = useState('');
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);

  // State for reopening dialog
  const [reopenTarget, setReopenTarget] = useState<PeriodClosure | null>(null);
  const [reopenNote, setReopenNote] = useState('');
  const [reopenError, setReopenError] = useState<string | null>(null);

  if (!isOpen) return null;

  const handleClosePeriod = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!canClose) return;
    setErrorMsg(null);
    setIsSubmitting(true);
    try {
      await onClosePeriod({
        year: Number(closeYear) || currentYear,
        period_type: closeType,
        period_value: closeValue.trim(),
        note: closeNote.trim() || undefined,
      });
      setCloseNote('');
    } catch (err: unknown) {
      setErrorMsg(err instanceof Error ? err.message : 'Gagal menutup periode.');
    } finally {
      setIsSubmitting(false);
    }
  };

  const handleConfirmReopen = async () => {
    if (!reopenTarget) return;
    if (reopenNote.trim().length < 10) {
      setReopenError('Alasan pembukaan kembali minimal 10 karakter.');
      return;
    }
    setReopenError(null);
    setIsSubmitting(true);
    try {
      await onReopenPeriod(reopenTarget.id, reopenNote.trim());
      setReopenTarget(null);
      setReopenNote('');
    } catch (err: unknown) {
      setReopenError(err instanceof Error ? err.message : 'Gagal membuka kembali periode.');
    } finally {
      setIsSubmitting(false);
    }
  };

  const selectClass =
    'block w-full rounded-md border border-garis bg-panel px-3 py-2 text-xs font-semibold text-tinta outline-none focus:border-cta focus:ring-1 focus:ring-cta disabled:opacity-50';

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-labelledby="period-manager-title"
      className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm animate-in fade-in duration-200"
    >
      <div className="relative flex max-h-[90vh] w-full max-w-2xl flex-col rounded-xl border border-garis bg-panel shadow-2xl overflow-hidden">
        {/* Header */}
        <div className="flex items-center justify-between border-b border-garis bg-panel2 px-5 py-4">
          <div className="flex items-center gap-2">
            <Lock className="text-cta" size={20} />
            <h2 id="period-manager-title" className="text-sm font-bold text-tinta">
              Kelola Status Periode &amp; Snapshot BPS
            </h2>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="rounded-lg p-1.5 text-tinta3 hover:bg-panel hover:text-tinta"
            aria-label="Tutup jendela"
          >
            <X size={18} />
          </button>
        </div>

        {/* Body */}
        <div className="flex-1 overflow-y-auto p-5 space-y-6">
          {canClose ? (
            <div className="rounded-lg border border-garis bg-panel2/50 p-4 space-y-3">
              <div className="flex items-center gap-2">
                <span className="text-xs font-bold uppercase tracking-wider text-tinta">Tutup Periode Baru</span>
                <span className="rounded bg-chip-verifikasi-bg px-1.5 py-0.5 text-[10px] font-bold text-chip-verifikasi-fg">
                  Hak Akses: periods.close
                </span>
              </div>
              <p className="text-[11px] text-tinta3">
                Menutup periode akan membekukan data agregat fenomena dan mencatat cryptographic snapshot hash untuk integritas audit BPS.
              </p>

              {errorMsg ? (
                <div className="flex items-center gap-2 rounded-md bg-chip-ditolak-bg/30 p-2 text-xs font-semibold text-chip-ditolak-fg">
                  <AlertCircle size={16} />
                  <span>{errorMsg}</span>
                </div>
              ) : null}

              <form onSubmit={handleClosePeriod} className="space-y-3">
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                  <div>
                    <label className="mb-1 block text-[11px] font-semibold text-tinta3">Tahun</label>
                    <input
                      type="number"
                      min={2000}
                      max={2100}
                      className={selectClass}
                      value={closeYear}
                      onChange={(e) => setCloseYear(e.target.value)}
                      required
                    />
                  </div>
                  <div>
                    <label className="mb-1 block text-[11px] font-semibold text-tinta3">Jenis Periode</label>
                    <select
                      className={selectClass}
                      value={closeType}
                      onChange={(e) => setCloseType(e.target.value)}
                    >
                      <option value="quarter">Triwulan</option>
                      <option value="month">Bulan</option>
                      <option value="subround">Subround</option>
                      <option value="year">Tahun</option>
                    </select>
                  </div>
                  <div>
                    <label className="mb-1 block text-[11px] font-semibold text-tinta3">Nilai Periode</label>
                    <input
                      type="text"
                      placeholder="mis. 1, 2, Jan..."
                      className={selectClass}
                      value={closeValue}
                      onChange={(e) => setCloseValue(e.target.value)}
                      required
                    />
                  </div>
                </div>

                <div>
                  <label className="mb-1 block text-[11px] font-semibold text-tinta3">Catatan Penutupan (Opsional)</label>
                  <input
                    type="text"
                    placeholder="mis. Rilis final PDRB Triwulan I"
                    className={selectClass}
                    value={closeNote}
                    onChange={(e) => setCloseNote(e.target.value)}
                  />
                </div>

                <div className="flex justify-end pt-2">
                  <button
                    type="submit"
                    disabled={isSubmitting}
                    className="inline-flex items-center gap-2 rounded-md bg-cta px-4 py-2 text-xs font-bold text-ctafg hover:opacity-90 disabled:opacity-50 transition"
                  >
                    <Lock size={14} />
                    {isSubmitting ? 'Memproses...' : 'Tutup Periode & Simpan Snapshot'}
                  </button>
                </div>
              </form>
            </div>
          ) : (
            <div className="flex items-center gap-2 rounded-md border border-garis bg-panel2 p-3 text-xs text-tinta3">
              <ShieldAlert size={16} />
              <span>Anda hanya memiliki izin melihat status periode (bukan periods.close).</span>
            </div>
          )}

          {/* List of Closures */}
          <div>
            <h3 className="mb-2 text-xs font-bold uppercase tracking-wider text-tinta3">
              Riwayat Periode Ditutup ({closures.length})
            </h3>
            {closures.length === 0 ? (
              <p className="rounded-lg border border-dashed border-garis p-4 text-center text-xs text-tinta3">
                Belum ada periode yang ditutup.
              </p>
            ) : (
              <div className="space-y-2">
                {closures.map((closure) => (
                  <div
                    key={closure.id}
                    className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-garis bg-panel2/40 p-3 text-xs"
                  >
                    <div>
                      <div className="flex items-center gap-2">
                        <span className="font-bold text-tinta">
                          {closure.year} · {closure.period_type.toUpperCase()} {closure.period_value}
                        </span>
                        {closure.reopened_at ? (
                          <span className="rounded bg-amber-100 dark:bg-amber-950/60 px-2 py-0.5 text-[10px] font-bold text-amber-700 dark:text-amber-300">
                            Dibuka Kembali
                          </span>
                        ) : (
                          <span className="rounded bg-blue-100 dark:bg-blue-950/60 px-2 py-0.5 text-[10px] font-bold text-blue-700 dark:text-blue-300 flex items-center gap-1">
                            <CheckCircle2 size={10} /> Ditutup
                          </span>
                        )}
                      </div>
                      <p className="mt-1 font-mono text-[11px] text-tinta3">
                        Hash: {closure.snapshot_hash ? closure.snapshot_hash.slice(0, 16) : '—'}…
                        {closure.closed_at ? ` · Ditutup ${new Date(closure.closed_at).toLocaleDateString('id-ID')}` : ''}
                      </p>
                      {closure.note ? (
                        <p className="mt-0.5 text-[11px] italic text-tinta2">"{closure.note}"</p>
                      ) : null}
                    </div>

                    {canClose && !closure.reopened_at ? (
                      <button
                        type="button"
                        onClick={() => {
                          setReopenTarget(closure);
                          setReopenNote('');
                          setReopenError(null);
                        }}
                        className="inline-flex items-center gap-1.5 rounded-md border border-garis bg-panel px-3 py-1.5 text-xs font-semibold text-tinta2 hover:bg-panel2 transition"
                      >
                        <Unlock size={13} />
                        Buka Kembali
                      </button>
                    ) : null}
                  </div>
                ))}
              </div>
            )}
          </div>
        </div>

        {/* Footer */}
        <div className="border-t border-garis bg-panel2 px-5 py-3 flex justify-end">
          <button
            type="button"
            onClick={onClose}
            className="rounded-md border border-garis bg-panel px-4 py-1.5 text-xs font-semibold text-tinta hover:bg-panel2"
          >
            Tutup
          </button>
        </div>
      </div>

      {/* Inline Modal Reopen Confirmation */}
      {reopenTarget ? (
        <div className="fixed inset-0 z-[60] flex items-center justify-center bg-black/60 p-4">
          <div className="w-full max-w-md rounded-xl border border-garis bg-panel p-5 shadow-2xl space-y-4">
            <div className="flex items-center gap-2 text-amber-600 dark:text-amber-400 font-bold text-sm">
              <Unlock size={18} />
              <span>Konfirmasi Buka Kembali Periode</span>
            </div>
            <p className="text-xs text-tinta2">
              Anda akan membuka kembali periode <strong>{reopenTarget.year} {reopenTarget.period_type} {reopenTarget.period_value}</strong>.
              Sesuai aturan BPS, masukkan alasan yang valid (minimal 10 karakter).
            </p>

            {reopenError ? (
              <div className="rounded bg-red-50 dark:bg-red-950/50 p-2 text-xs font-semibold text-red-700 dark:text-red-300">
                {reopenError}
              </div>
            ) : null}

            <div>
              <label className="mb-1 block text-[11px] font-semibold text-tinta3">Alasan Pembukaan Kembali *</label>
              <textarea
                rows={3}
                className={selectClass}
                placeholder="mis. Koreksi anomali data lapangan berdasarkan verifikasi KSA terbaru..."
                value={reopenNote}
                onChange={(e) => setReopenNote(e.target.value)}
              />
              <div className="mt-1 flex justify-between text-[10px] text-tinta3">
                <span>Minimal 10 karakter</span>
                <span>{reopenNote.trim().length} karakter</span>
              </div>
            </div>

            <div className="flex justify-end gap-2 pt-2">
              <button
                type="button"
                disabled={isSubmitting}
                onClick={() => setReopenTarget(null)}
                className="rounded-md border border-garis px-3 py-1.5 text-xs font-semibold text-tinta2 hover:bg-panel2"
              >
                Batal
              </button>
              <button
                type="button"
                disabled={isSubmitting || reopenNote.trim().length < 10}
                onClick={handleConfirmReopen}
                className="rounded-md bg-amber-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-amber-700 disabled:opacity-50"
              >
                {isSubmitting ? 'Menyimpan...' : 'Buka Periode'}
              </button>
            </div>
          </div>
        </div>
      ) : null}
    </div>
  );
};
