import { ArrowLeft, BadgeCheck, ExternalLink, Loader2, MapPin, Trash2, X } from 'lucide-react';
import { useState } from 'react';
import { Link, useLocation, useNavigate, useParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { StatusBadge } from '../components/StatusBadge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { Skeleton } from '@/components/ui/skeleton';
import { Textarea } from '@/components/ui/textarea';
import { deleteReport, getReport, publicPhotoUrl, rejectReport, submitReport, verifyReport } from '../lib/api';
import { useAuth } from '../lib/auth';
import { REPORT_TYPE_LABEL, type Report } from '../lib/types';
import { formatCropPhaseLabel } from '../lib/cropPhases';

function formatDateId(value: string | null | undefined): string {
  if (!value) return '-';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return value;
  return new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  }).format(date);
}

function formatDateTimeId(value: string | null | undefined): string {
  if (!value) return '-';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return value;
  return new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(date);
}

function DetailRow({ label, value }: { label: string; value: string | number | null | undefined }) {
  if (value === null || value === undefined || value === '') return null;
  return (
    <div className="flex items-start justify-between gap-3 py-2">
      <dt className="text-[11px] font-semibold uppercase tracking-wider text-tinta3">{label}</dt>
      <dd className="text-right text-sm font-medium text-tinta">{String(value)}</dd>
    </div>
  );
}

function formatHa(value: number | string | null | undefined): string | null {
  if (value === null || value === undefined || value === '') return null;
  const n = typeof value === 'number' ? value : Number(value);
  if (Number.isNaN(n)) return String(value);
  return `${n.toLocaleString('id-ID')} ha`;
}

function domainDetails(report: Report): Array<{ label: string; value: string | number | null | undefined }> {
  if (report.report_type === 'pest' && report.pestDetail) {
    const d = report.pestDetail;
    return [
      { label: 'OPT', value: d.opt?.name ?? (d.opt_id ? `#${d.opt_id}` : null) },
      { label: 'Komoditas', value: d.crop_type },
      { label: 'Umur tanaman (hari)', value: d.crop_age_days },
      { label: 'Fase tanaman', value: d.crop_phase ? formatCropPhaseLabel(d.crop_type, d.crop_phase) : null },
      { label: 'Tingkat intensitas', value: d.intensity_level },
      { label: 'Luas terserang', value: formatHa(d.affected_area_ha) },
      { label: 'Luas terancam', value: formatHa(d.threatened_area_ha) },
      { label: 'Populasi', value: d.population_intensity != null ? `${d.population_intensity} ${d.etl_unit ?? ''}`.trim() : null },
      { label: 'Di atas ETL', value: d.is_above_etl == null ? null : d.is_above_etl ? 'Ya' : 'Tidak' },
      { label: 'Rekomendasi kendali', value: d.control_recommendation },
    ];
  }
  if (report.report_type === 'irrigation' && report.irrigationDetail) {
    const d = report.irrigationDetail;
    return [
      { label: 'Daerah irigasi', value: d.irrigation_area_name },
      { label: 'Jenis saluran', value: d.channel_type },
      { label: 'Kondisi fisik', value: d.physical_condition },
      { label: 'Debit air', value: d.water_discharge_status },
      { label: 'Luas layanan', value: formatHa(d.service_area_ha) },
      { label: 'Status perbaikan', value: d.repair_status },
      { label: 'Tindakan', value: d.action_taken },
    ];
  }
  if (report.report_type === 'fertilizer' && report.fertilizerDetail) {
    const d = report.fertilizerDetail;
    const dosage =
      d.dosage_amount != null && d.dosage_amount !== '' && d.dosage_unit
        ? `${d.dosage_amount} ${d.dosage_unit}`
        : null;
    return [
      { label: 'Jenis pupuk', value: d.fertilizer_type },
      { label: 'Takaran', value: dosage },
      { label: 'Cara aplikasi', value: d.application_method },
      { label: 'Ketersediaan', value: d.availability_status },
    ];
  }
  if (report.report_type === 'harvest' && report.harvestDetail) {
    const d = report.harvestDetail;
    return [
      { label: 'Komoditas', value: d.commodity },
      { label: 'Varietas', value: d.variety },
      { label: 'Luas panen', value: formatHa(d.harvest_area_ha) },
      { label: 'Volume panen', value: d.harvest_volume != null ? `${d.harvest_volume} ${d.volume_unit ?? ''}`.trim() : null },
      { label: 'Produktivitas', value: d.productivity_ton_ha != null ? `${Number(d.productivity_ton_ha).toLocaleString('id-ID')} ton/ha` : null },
      { label: 'Harga petani', value: d.farmer_price_per_kg != null ? `Rp ${Number(d.farmer_price_per_kg).toLocaleString('id-ID')}/kg` : null },
    ];
  }
  if (report.report_type === 'weather' && report.weatherDetail) {
    const d = report.weatherDetail;
    return [
      { label: 'Kondisi cuaca', value: d.weather_condition },
      { label: 'Suhu', value: d.temperature_c != null ? `${d.temperature_c} °C` : null },
      { label: 'Kelembapan', value: d.humidity_pct != null ? `${d.humidity_pct} %` : null },
      { label: 'Curah hujan', value: d.rainfall_mm != null ? `${d.rainfall_mm} mm` : null },
      { label: 'Kecepatan angin', value: d.wind_speed_kmh != null ? `${d.wind_speed_kmh} km/jam` : null },
      { label: 'Arah angin', value: d.wind_direction },
      { label: 'Luas terdampak', value: formatHa(d.impacted_area_ha) },
    ];
  }
  if (report.report_type === 'equipment' && report.equipmentDetail) {
    const d = report.equipmentDetail;
    return [
      { label: 'Kategori alat', value: d.equipment_category },
      { label: 'Nama alat', value: d.equipment_name },
      { label: 'Jumlah unit', value: d.unit_count },
      { label: 'Kondisi', value: d.condition_status },
      { label: 'Kelompok pemilik', value: d.ownership_group },
    ];
  }
  return [];
}

/** Pesan hasil tampil di atas halaman, sedangkan tombol aksi ada di bawah. */
function showResultMessage() {
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

export function MobileReportDetailPage() {
  const { id } = useParams<{ id: string }>();
  const reportId = Number(id);
  const location = useLocation();
  const navigate = useNavigate();
  const queryClient = useQueryClient();

  const [toast, setToast] = useState<string | null>(
    (location.state as { toast?: string } | null)?.toast ?? null,
  );
  const [actionError, setActionError] = useState<string | null>(null);
  const [confirmDeleteOpen, setConfirmDeleteOpen] = useState(false);
  const [rejectOpen, setRejectOpen] = useState(false);
  const [reviewNote, setReviewNote] = useState('');
  const { user, hasPermission } = useAuth();

  const query = useQuery({
    queryKey: ['report', reportId],
    queryFn: () => getReport(reportId),
    enabled: Number.isFinite(reportId),
  });

  const submitMutation = useMutation({
    mutationFn: () => submitReport(reportId),
    onSuccess: () => {
      setActionError(null);
      setToast('Laporan berhasil dikirim untuk verifikasi.');
      void queryClient.invalidateQueries({ queryKey: ['report', reportId] });
      void queryClient.invalidateQueries({ queryKey: ['reports'] });
    },
    onError: (err: unknown) => {
      setActionError(err instanceof Error ? err.message : 'Gagal mengirim laporan.');
    },
    onSettled: showResultMessage,
  });

  const reviewMutation = useMutation({
    mutationFn: (decision: 'verify' | 'reject') =>
      decision === 'verify'
        ? verifyReport(reportId, reviewNote.trim() || undefined)
        : rejectReport(reportId, reviewNote.trim()),
    onSuccess: (_, decision) => {
      setActionError(null);
      setRejectOpen(false);
      setReviewNote('');
      setToast(decision === 'verify' ? 'Laporan terverifikasi.' : 'Laporan ditolak.');
      void queryClient.invalidateQueries({ queryKey: ['report', reportId] });
      void queryClient.invalidateQueries({ queryKey: ['reports'] });
    },
    onError: (err: unknown) => {
      setActionError(err instanceof Error ? err.message : 'Gagal menyimpan hasil validasi.');
    },
    onSettled: showResultMessage,
  });

  const deleteMutation = useMutation({
    mutationFn: () => deleteReport(reportId),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['reports'] });
      navigate('/m/laporan', { replace: true });
    },
    onError: (err: unknown) => {
      setActionError(err instanceof Error ? err.message : 'Gagal menghapus laporan.');
      setConfirmDeleteOpen(false);
    },
  });

  if (query.isLoading) {
    return (
      <div className="mx-auto w-full max-w-md space-y-4 px-4 pb-24 pt-4">
        <Skeleton className="h-10 w-32" />
        <Skeleton className="h-24 w-full rounded-lg" />
        <Skeleton className="h-40 w-full rounded-lg" />
        <Skeleton className="h-40 w-full rounded-lg" />
      </div>
    );
  }

  if (query.isError || !query.data) {
    return (
      <div className="mx-auto w-full max-w-md space-y-4 px-4 pb-24 pt-4">
        <Link
          to="/m/laporan"
          className="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-tinta2 hover:text-tinta"
        >
          <ArrowLeft size={17} aria-hidden="true" />
          Kembali
        </Link>
        <Alert variant="destructive" className="border-chip-ditolak-bg bg-chip-ditolak-bg/40 text-chip-ditolak-fg">
          <AlertDescription className="text-sm font-semibold">
            Laporan tidak ditemukan atau gagal dimuat.
          </AlertDescription>
        </Alert>
      </div>
    );
  }

  const report = query.data;
  // Pengawas juga membuka laporan orang lain: aksi pemilik dan aksi validasi dipisah.
  const isOwner = (report.user_id ?? report.user?.id) === user?.id;
  const canEdit = isOwner && (report.status === 'Draf' || report.status === 'Ditolak');
  const canSubmit = isOwner && report.status === 'Draf';
  const canDelete = isOwner && report.status === 'Draf';
  const canVerify = !isOwner && report.status === 'Submitted' && hasPermission('reports.verify');
  const details = domainDetails(report);
  const coords =
    report.latitude != null && report.longitude != null
      ? { lat: Number(report.latitude), lng: Number(report.longitude) }
      : null;

  return (
    <div className="mx-auto w-full max-w-md space-y-4 px-4 pb-28 pt-4">
      <Link
        to="/m/laporan"
        className="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-tinta2 hover:text-tinta"
      >
        <ArrowLeft size={17} aria-hidden="true" />
        Kembali ke daftar
      </Link>

      {toast && (
        <Alert className="border-chip-verifikasi-bg bg-chip-verifikasi-bg/40 text-chip-verifikasi-fg">
          <div className="flex items-start justify-between gap-2">
            <AlertDescription className="text-xs font-semibold">{toast}</AlertDescription>
            <button
              type="button"
              onClick={() => setToast(null)}
              className="inline-flex min-h-11 min-w-11 items-center justify-center rounded-md text-chip-verifikasi-fg/80 hover:text-chip-verifikasi-fg"
              aria-label="Tutup pesan"
            >
              ×
            </button>
          </div>
        </Alert>
      )}

      {actionError && (
        <Alert variant="destructive" className="border-chip-ditolak-bg bg-chip-ditolak-bg/40 text-chip-ditolak-fg">
          <AlertDescription className="text-xs font-semibold">{actionError}</AlertDescription>
        </Alert>
      )}

      <section className="rounded-lg border border-garis bg-panel p-4 shadow-card">
        <p className="text-[11px] font-semibold uppercase tracking-wider text-tinta3">Detail Laporan</p>
        <div className="mt-2 flex items-start justify-between gap-3">
          <div>
            <h1 className="font-display text-xl font-bold tracking-tight text-tinta">
              {REPORT_TYPE_LABEL[report.report_type]}
            </h1>
            <p className="mt-1 text-xs text-tinta2">{report.report_number ?? 'Draf (belum bernomor)'}</p>
            {!isOwner && report.user?.name && (
              <p className="mt-0.5 text-xs text-tinta3">Pelapor: {report.user.name}</p>
            )}
          </div>
          <StatusBadge status={report.status} />
        </div>
      </section>

      {report.status === 'Ditolak' && report.verification_notes && (
        <Alert variant="destructive" className="border-chip-ditolak-bg bg-chip-ditolak-bg/40 text-chip-ditolak-fg">
          <AlertTitle className="text-sm font-bold">Alasan penolakan</AlertTitle>
          <AlertDescription className="mt-1 text-xs">{report.verification_notes}</AlertDescription>
        </Alert>
      )}

      <section className="rounded-lg border border-garis bg-panel p-4 shadow-card">
        <h2 className="text-sm font-bold text-tinta">Foto Bukti</h2>
        {report.photos && report.photos.length > 0 ? (
          <ul className="mt-3 grid grid-cols-2 gap-2">
            {report.photos.map((photo) => (
              <li key={photo.id}>
                <a
                  href={publicPhotoUrl(photo.file_path)}
                  target="_blank"
                  rel="noreferrer"
                  className="block overflow-hidden rounded-md border border-garis bg-panel2"
                >
                  <img
                    src={publicPhotoUrl(photo.file_path)}
                    alt={photo.caption ?? 'Foto bukti laporan'}
                    loading="lazy"
                    className="aspect-[4/3] w-full object-cover"
                  />
                </a>
              </li>
            ))}
          </ul>
        ) : (
          <p className="mt-2 text-xs text-tinta2">Belum ada foto.</p>
        )}
      </section>

      <section className="rounded-lg border border-garis bg-panel p-4 shadow-card">
        <h2 className="text-sm font-bold text-tinta">Lokasi</h2>
        <dl className="mt-2 divide-y divide-garis">
          <DetailRow label="Kecamatan" value={report.district?.name ?? '-'} />
          <DetailRow label="Desa/Kelurahan" value={report.village?.name ?? '-'} />
          <DetailRow label="Nama lokasi" value={report.location_name ?? '-'} />
          <DetailRow
            label="Koordinat"
            value={coords ? `${coords.lat.toFixed(6)}, ${coords.lng.toFixed(6)}` : '-'}
          />
        </dl>
        {coords && (
          <a
            href={`https://www.google.com/maps?q=${coords.lat},${coords.lng}`}
            target="_blank"
            rel="noreferrer"
            className="mt-3 inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-cta underline underline-offset-2"
          >
            <MapPin size={15} aria-hidden="true" />
            Buka di Google Maps
            <ExternalLink size={13} aria-hidden="true" />
          </a>
        )}
      </section>

      <section className="rounded-lg border border-garis bg-panel p-4 shadow-card">
        <h2 className="text-sm font-bold text-tinta">Waktu</h2>
        <dl className="mt-2 divide-y divide-garis">
          <DetailRow label="Tanggal laporan" value={formatDateTimeId(report.report_date)} />
          <DetailRow label="Tanggal kejadian" value={formatDateId(report.event_date)} />
        </dl>
      </section>

      <section className="rounded-lg border border-garis bg-panel p-4 shadow-card">
        <h2 className="text-sm font-bold text-tinta">Detail {REPORT_TYPE_LABEL[report.report_type]}</h2>
        {details.length > 0 ? (
          <dl className="mt-2 divide-y divide-garis">
            {details.map((item) => (
              <DetailRow key={item.label} label={item.label} value={item.value} />
            ))}
          </dl>
        ) : (
          <p className="mt-2 text-xs text-tinta2">Detail belum diisi.</p>
        )}
        {report.notes && (
          <div className="mt-3 border-t border-garis pt-3">
            <p className="text-[11px] font-semibold uppercase tracking-wider text-tinta3">Catatan</p>
            <p className="mt-1 text-sm text-tinta">{report.notes}</p>
          </div>
        )}
      </section>

      {canVerify && (
        <section className="space-y-3 rounded-lg border border-garis bg-panel p-4 shadow-card">
          <h2 className="text-sm font-bold text-tinta">Validasi Laporan</h2>
          <label className="block text-xs font-semibold text-tinta2" htmlFor="review_note">
            {rejectOpen ? 'Alasan penolakan (min. 5 karakter) *' : 'Catatan verifikasi (opsional)'}
          </label>
          <Textarea
            id="review_note"
            value={reviewNote}
            maxLength={1000}
            onChange={(e) => setReviewNote(e.target.value)}
            className="min-h-20 w-full border-garis bg-panel text-sm text-tinta"
          />
          {rejectOpen ? (
            <div className="grid grid-cols-2 gap-2">
              <Button
                type="button"
                variant="outline"
                onClick={() => setRejectOpen(false)}
                disabled={reviewMutation.isPending}
                className="min-h-11 border-garis text-tinta"
              >
                Batal
              </Button>
              <Button
                type="button"
                onClick={() => reviewMutation.mutate('reject')}
                disabled={reviewMutation.isPending || reviewNote.trim().length < 5}
                className="min-h-11 bg-chip-ditolak-fg text-white hover:bg-chip-ditolak-fg/90"
              >
                Tolak Laporan
              </Button>
            </div>
          ) : (
            <div className="grid grid-cols-2 gap-2">
              <Button
                type="button"
                variant="outline"
                onClick={() => setRejectOpen(true)}
                disabled={reviewMutation.isPending}
                className="min-h-11 border-chip-ditolak-fg/40 text-chip-ditolak-fg"
              >
                <X size={16} aria-hidden="true" />
                Tolak…
              </Button>
              <Button
                type="button"
                onClick={() => reviewMutation.mutate('verify')}
                disabled={reviewMutation.isPending}
                className="min-h-11 bg-cta text-ctafg hover:bg-sawah800"
              >
                <BadgeCheck size={16} aria-hidden="true" />
                Verifikasi
              </Button>
            </div>
          )}
        </section>
      )}

      {(canEdit || canSubmit || canDelete) && (
        <div className="sticky bottom-[calc(4.75rem+env(safe-area-inset-bottom))] z-10 space-y-2 rounded-lg border border-garis bg-panel/95 p-3 shadow-pop backdrop-blur">
          {canEdit && (
            <Button asChild className="min-h-11 w-full bg-cta text-ctafg hover:bg-sawah800">
              <Link to={`/m/laporan/${report.id}/edit`}>Perbaiki</Link>
            </Button>
          )}
          {canSubmit && (
            <Button
              type="button"
              variant="outline"
              onClick={() => {
                setActionError(null);
                submitMutation.mutate();
              }}
              disabled={submitMutation.isPending}
              className="min-h-11 w-full border-garis text-tinta"
            >
              {submitMutation.isPending ? (
                <>
                  <Loader2 size={16} className="animate-spin" aria-hidden="true" />
                  Mengirim…
                </>
              ) : (
                'Kirim'
              )}
            </Button>
          )}
          {canDelete && (
            <Button
              type="button"
              variant="ghost"
              onClick={() => setConfirmDeleteOpen(true)}
              className="min-h-11 w-full text-err hover:bg-chip-ditolak-bg/20 hover:text-err"
            >
              <Trash2 size={16} aria-hidden="true" />
              Hapus
            </Button>
          )}
        </div>
      )}

      <Dialog open={confirmDeleteOpen} onOpenChange={setConfirmDeleteOpen}>
        <DialogContent className="max-w-[calc(100%-2rem)] rounded-lg">
          <DialogHeader>
            <DialogTitle>Hapus laporan?</DialogTitle>
            <DialogDescription>
              Laporan draf ini akan dihapus. Tindakan ini tidak dapat dibatalkan.
            </DialogDescription>
          </DialogHeader>
          <DialogFooter className="flex-row gap-2 sm:flex-row">
            <Button
              type="button"
              variant="outline"
              onClick={() => setConfirmDeleteOpen(false)}
              className="min-h-11 flex-1"
            >
              Batal
            </Button>
            <Button
              type="button"
              onClick={() => deleteMutation.mutate()}
              disabled={deleteMutation.isPending}
              className="min-h-11 flex-1 bg-chip-ditolak-fg text-white hover:bg-chip-ditolak-fg/90"
            >
              {deleteMutation.isPending ? 'Menghapus…' : 'Hapus'}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
