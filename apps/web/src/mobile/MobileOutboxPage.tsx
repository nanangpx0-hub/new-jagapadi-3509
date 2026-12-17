import { ArrowLeft, FileText, Image, Loader2, RefreshCw, RotateCcw, Trash2, UploadCloud, Wifi, WifiOff } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { useAuth } from '../lib/auth';
import { REPORT_TYPE_LABEL, type ReportType } from '../lib/types';
import { useFieldSync } from '../offline/field-sync';
import {
  listDrafts,
  listOutbox,
  type JsonValue,
  type OutboxItem,
  type ReportDraft,
  type SyncStatus,
} from '../offline/database';

const STATUS_META: Record<SyncStatus, { label: string; className: string }> = {
  draft: { label: 'Draf', className: 'border-garis bg-panel2 text-tinta2' },
  queued: { label: 'Menunggu', className: 'border-chip-warn-bg bg-chip-warn-bg/40 text-chip-warn-fg' },
  syncing: { label: 'Mengirim', className: 'border-kpi-blue-bg bg-kpi-blue-bg/40 text-kpi-blue-fg' },
  failed: { label: 'Gagal', className: 'border-chip-ditolak-bg bg-chip-ditolak-bg/40 text-chip-ditolak-fg' },
  synced: { label: 'Terkirim', className: 'border-chip-verifikasi-bg bg-chip-verifikasi-bg/40 text-chip-verifikasi-fg' },
};

function textField(form: Record<string, JsonValue> | undefined, key: string): string {
  const value = form?.[key];
  return typeof value === 'string' ? value : '';
}

function typeLabel(value: JsonValue | undefined): string {
  if (typeof value === 'string' && value in REPORT_TYPE_LABEL) {
    return REPORT_TYPE_LABEL[value as ReportType];
  }
  return typeof value === 'string' && value ? value : 'Laporan';
}

function formatWaktu(ms: number): string {
  return new Date(ms).toLocaleString('id-ID', {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
  });
}

function jumlahFoto(fotos: unknown): number {
  return Array.isArray(fotos) ? fotos.length : 0;
}

export function MobileOutboxPage() {
  const { user } = useAuth();
  const { online, syncing, lastError, revision, retry, syncNow, submitDraft, discardDraft, discardFailed } = useFieldSync();
  const [reload, setReload] = useState(0);
  const [busyId, setBusyId] = useState<string | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);

  /** Jalankan aksi pada satu item, lalu muat ulang daftar (juga saat offline). */
  const act = async (id: string, action: () => Promise<unknown>) => {
    setBusyId(id);
    setActionError(null);
    try {
      await action();
    } catch (error) {
      setActionError(error instanceof Error ? error.message : 'Aksi gagal. Coba lagi.');
    } finally {
      setBusyId(null);
      setReload((value) => value + 1);
    }
  };
  const ownerId = user ? String(user.id) : null;

  const [outbox, setOutbox] = useState<OutboxItem[]>([]);
  const [drafts, setDrafts] = useState<ReportDraft[]>([]);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState<string | null>(null);

  useEffect(() => {
    if (!ownerId) {
      setLoading(false);
      return;
    }
    let active = true;
    setLoading(true);
    Promise.all([listOutbox(ownerId), listDrafts(ownerId)])
      .then(([items, draftItems]) => {
        if (!active) return;
        setOutbox(items);
        setDrafts(draftItems);
        setLoadError(null);
      })
      .catch(() => {
        if (!active) return;
        setLoadError('Tidak dapat membaca antrian di perangkat ini. Muat ulang halaman lalu coba lagi.');
      })
      .finally(() => {
        if (active) setLoading(false);
      });
    return () => {
      active = false;
    };
  }, [ownerId, revision, reload]);

  // Riwayat yang sudah terkirim tidak dihitung sebagai antrian.
  const kosong = !loading && outbox.every((item) => item.sync_status === 'synced') && drafts.length === 0;

  return (
    <div className="mx-auto w-full max-w-md space-y-4 pb-4">
      <div className="flex items-start gap-2">
        <Link
          to="/m"
          aria-label="Kembali ke beranda"
          className="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-md text-tinta2 hover:text-tinta"
        >
          <ArrowLeft size={20} aria-hidden="true" />
        </Link>
        <div>
          <h1 className="font-display text-2xl font-bold tracking-tight text-tinta">Antrian Kirim</h1>
          <p className="mt-0.5 text-xs text-tinta2">Laporan di perangkat ini yang menunggu dikirim.</p>
        </div>
      </div>

      <Card className="p-4">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <span
            className={`inline-flex items-center gap-2 text-sm font-semibold ${online ? 'text-chip-verifikasi-fg' : 'text-chip-ditolak-fg'}`}
          >
            {online ? (
              <Wifi size={18} aria-hidden="true" />
            ) : (
              <WifiOff size={18} aria-hidden="true" />
            )}
            {online ? (syncing ? 'Menyinkronkan…' : 'Online') : 'Offline'}
          </span>
          <Button
            type="button"
            onClick={syncNow}
            disabled={!online || syncing}
            className="min-h-11 gap-2 bg-cta text-sm font-bold text-ctafg hover:bg-sawah800 disabled:opacity-60"
          >
            {syncing ? (
              <Loader2 size={17} className="animate-spin" aria-hidden="true" />
            ) : (
              <RefreshCw size={17} aria-hidden="true" />
            )}
            Sinkronkan sekarang
          </Button>
        </div>
      </Card>

      {lastError && (
        <Alert variant="destructive" role="alert" className="border-chip-ditolak-bg bg-chip-ditolak-bg/40 text-chip-ditolak-fg">
          <AlertDescription className="text-xs font-semibold">{lastError}</AlertDescription>
        </Alert>
      )}

      {loadError && (
        <Alert variant="destructive" role="alert" className="border-chip-ditolak-bg bg-chip-ditolak-bg/40 text-chip-ditolak-fg">
          <AlertDescription className="text-xs font-semibold">{loadError}</AlertDescription>
        </Alert>
      )}

      {loading && (
        <div className="space-y-3" aria-label="Memuat antrian">
          <Skeleton className="h-24 w-full" />
          <Skeleton className="h-24 w-full" />
        </div>
      )}

      {actionError && (
        <p role="alert" className="rounded-md bg-chip-ditolak-bg/40 p-3 text-xs font-semibold text-chip-ditolak-fg">
          {actionError}
        </p>
      )}

      {kosong && (
        <Card className="flex flex-col items-center gap-2 p-8 text-center">
          <span className="flex h-14 w-14 items-center justify-center rounded-full bg-panel2 text-tinta3">
            <UploadCloud size={26} aria-hidden="true" />
          </span>
          <p className="text-sm font-semibold text-tinta">Tidak ada antrian. Semua laporan sudah terkirim.</p>
        </Card>
      )}

      {!loading && outbox.length > 0 && (
        <ul className="space-y-3">
          {outbox.map((item) => {
            const form = item.payload.form;
            const meta = STATUS_META[item.sync_status];
            return (
              <li key={item.id}>
                <Card className="space-y-2 p-4">
                  <div className="flex items-start justify-between gap-2">
                    <p className="text-sm font-bold text-tinta">{typeLabel(form?.report_type)}</p>
                    <Badge variant="outline" className={`shrink-0 text-[10px] font-bold ${meta.className}`}>
                      {meta.label}
                    </Badge>
                  </div>
                  <p className="text-xs text-tinta2">
                    {textField(form, 'location_name') || 'Lokasi belum diisi'}
                  </p>
                  <p className="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-tinta3">
                    <span className="inline-flex items-center gap-1">
                      <Image size={13} aria-hidden="true" />
                      {jumlahFoto(item.payload.photos)} foto
                    </span>
                    <span>{formatWaktu(item.created_at)}</span>
                    {item.retry_count > 0 && <span>Percobaan ke-{item.retry_count + 1}</span>}
                  </p>

                  {item.sync_status === 'failed' && (
                    <div className="space-y-2 rounded-md border border-chip-ditolak-bg bg-chip-ditolak-bg/30 p-3">
                      <p className="text-xs font-semibold text-chip-ditolak-fg">
                        {item.last_error || 'Pengiriman gagal. Periksa koneksi lalu coba lagi.'}
                      </p>
                      <div className="flex flex-wrap gap-2">
                        <Button
                          type="button"
                          variant="outline"
                          disabled={busyId === item.id}
                          onClick={() => void act(item.id, () => retry(item.id))}
                          className="min-h-11 gap-2 border-chip-ditolak-fg/40 text-xs font-bold text-chip-ditolak-fg hover:bg-chip-ditolak-bg/40"
                        >
                          <RotateCcw size={15} aria-hidden="true" />
                          Coba lagi
                        </Button>
                        <Button
                          type="button"
                          variant="ghost"
                          disabled={busyId === item.id}
                          onClick={() => {
                            if (window.confirm('Buang laporan ini dari antrian? Isian dan fotonya di perangkat akan dihapus.')) {
                              void act(item.id, () => discardFailed(item.id));
                            }
                          }}
                          className="min-h-11 gap-2 text-xs font-bold text-tinta2"
                        >
                          <Trash2 size={15} aria-hidden="true" />
                          Buang
                        </Button>
                      </div>
                    </div>
                  )}

                  {item.sync_status === 'synced' && item.response_id && (
                    <Link
                      to={`/m/laporan/${item.response_id}`}
                      className="inline-flex min-h-11 items-center gap-1.5 text-xs font-bold text-cta hover:underline"
                    >
                      <FileText size={15} aria-hidden="true" />
                      Lihat laporan
                    </Link>
                  )}
                </Card>
              </li>
            );
          })}
        </ul>
      )}

      {!loading && drafts.length > 0 && (
        <section className="space-y-3" aria-labelledby="draf-perangkat">
          <h2 id="draf-perangkat" className="font-display text-base font-bold tracking-tight text-tinta">
            Draf di perangkat
          </h2>
          <ul className="space-y-3">
            {drafts.map((draft) => {
              const form = draft.payload.form;
              return (
                <li key={draft.id}>
                  <Card className="space-y-1 p-4">
                    <p className="text-sm font-bold text-tinta">{typeLabel(form?.report_type)}</p>
                    <p className="text-xs text-tinta2">
                      {textField(form, 'location_name') || 'Lokasi belum diisi'}
                    </p>
                    <p className="text-[11px] text-tinta3">
                      Tersimpan {formatWaktu(draft.updated_at)} · {jumlahFoto(draft.payload.photos)} foto
                    </p>
                    <p className="text-[11px] text-tinta2">
                      Unggah agar masuk sebagai draf di server, lalu lengkapi dan kirim dari daftar laporan.
                    </p>
                    <div className="flex flex-wrap gap-2 pt-1">
                      <Button
                        type="button"
                        disabled={busyId === draft.id}
                        onClick={() => void act(draft.id, () => submitDraft(draft.id))}
                        className="min-h-11 gap-2 text-xs font-bold"
                      >
                        <UploadCloud size={15} aria-hidden="true" />
                        Unggah ke server
                      </Button>
                      <Button
                        type="button"
                        variant="ghost"
                        disabled={busyId === draft.id}
                        onClick={() => {
                          if (window.confirm('Hapus draf ini dari perangkat? Isian dan fotonya tidak bisa dikembalikan.')) {
                            void act(draft.id, () => discardDraft(draft.id));
                          }
                        }}
                        className="min-h-11 gap-2 text-xs font-bold text-tinta2"
                      >
                        <Trash2 size={15} aria-hidden="true" />
                        Hapus
                      </Button>
                    </div>
                  </Card>
                </li>
              );
            })}
          </ul>
        </section>
      )}
    </div>
  );
}
