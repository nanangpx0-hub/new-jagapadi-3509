import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { AlertTriangle, ChevronRight, ClipboardList, PlusCircle, ShieldCheck, WifiOff } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { StatusBadge } from '../components/StatusBadge';
import { listReports } from '../lib/api';
import { useAuth } from '../lib/auth';
import { REPORT_STATUS_LABEL, REPORT_TYPE_LABEL, type Report, type ReportStatus } from '../lib/types';
import { useFieldSync } from '../offline/field-sync';

const STATUS_CARDS: Array<{ status: ReportStatus; label: string; tone: string }> = [
  { status: 'Draf', label: 'Draf', tone: 'border-chip-draf-bg bg-chip-draf-bg/20 text-chip-draf-fg' },
  { status: 'Submitted', label: 'Dikirim', tone: 'border-chip-dikirim-bg bg-chip-dikirim-bg/20 text-chip-dikirim-fg' },
  { status: 'Ditolak', label: 'Ditolak', tone: 'border-chip-ditolak-bg bg-chip-ditolak-bg/20 text-chip-ditolak-fg' },
  {
    status: 'Diverifikasi',
    label: 'Diverifikasi',
    tone: 'border-chip-verifikasi-bg bg-chip-verifikasi-bg/20 text-chip-verifikasi-fg',
  },
];

function formatDateLong(date: Date): string {
  return date.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long' });
}

function formatReportDate(value: string): string {
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return value;
  return date.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
}

function firstName(name: string | undefined): string {
  const trimmed = (name ?? '').trim();
  if (!trimmed) return 'Petugas';
  return trimmed.split(/\s+/)[0] ?? 'Petugas';
}

function reportLocation(report: Report): string {
  return report.location_name || report.village?.name || report.district?.name || 'Lokasi belum diisi';
}

function StatusCountCard({
  status,
  label,
  tone,
}: {
  status: ReportStatus;
  label: string;
  tone: string;
}) {
  const query = useQuery({
    queryKey: ['reports', 'mobile-home-count', status],
    queryFn: () => listReports({ status, per_page: 5, mine: true }),
    staleTime: 30_000,
  });

  return (
    <Link
      to={`/m/laporan?status=${encodeURIComponent(status)}&mine=1`}
      className={`block rounded-xl border p-3 transition-colors hover:bg-panel2 ${tone}`}
    >
      <p className="text-[11px] font-semibold uppercase tracking-wide">{label}</p>
      {query.isLoading ? (
        <Skeleton className="mt-2 h-7 w-12 bg-panel2" />
      ) : query.isError ? (
        <p className="mt-2 text-sm font-semibold">-</p>
      ) : (
        <p className="mt-1 text-2xl font-bold text-tinta">{query.data?.meta.total ?? 0}</p>
      )}
      <p className="mt-1 text-[10px] text-tinta3">Lihat daftar</p>
    </Link>
  );
}

function RecentReportCard({ report }: { report: Report }) {
  return (
    <Link
      to={`/m/laporan/${report.id}`}
      className="flex min-h-11 items-start justify-between gap-3 rounded-xl border border-garis bg-panel p-3 transition-colors hover:bg-panel2"
    >
      <div className="min-w-0 flex-1">
        <div className="flex flex-wrap items-center gap-2">
          <p className="text-sm font-semibold text-tinta">{REPORT_TYPE_LABEL[report.report_type]}</p>
          <StatusBadge status={report.status} size="sm" />
        </div>
        <p className="mt-1 text-xs text-tinta2">{formatReportDate(report.report_date)}</p>
        <p className="mt-0.5 truncate text-xs text-tinta3">{reportLocation(report)}</p>
      </div>
      <ChevronRight size={18} className="mt-1 shrink-0 text-tinta3" aria-hidden="true" />
    </Link>
  );
}

export function MobileHomePage() {
  const { user, hasPermission } = useAuth();
  const { online } = useFieldSync();
  const today = new Date();

  const recentQuery = useQuery({
    queryKey: ['reports', 'mobile-home-recent'],
    queryFn: () => listReports({ per_page: 5, mine: true }),
    staleTime: 30_000,
  });

  const canVerify = hasPermission('reports.verify');
  const queueQuery = useQuery({
    queryKey: ['reports', 'mobile-home-queue'],
    queryFn: () => listReports({ status: 'Submitted', per_page: 5 }),
    staleTime: 30_000,
    enabled: canVerify,
  });

  const reports = recentQuery.data?.data ?? [];

  return (
    <div className="space-y-4">
      <div>
        <p className="text-xs font-medium text-tinta3">{formatDateLong(today)}</p>
        <h1 className="mt-1 font-display text-2xl font-bold tracking-tight text-tinta">
          Halo, {firstName(user?.name)}
        </h1>
        <p className="mt-1 text-sm text-tinta2">Catat kondisi lapangan langsung dari perangkat Anda.</p>
      </div>

      {!online && (
        <Alert className="border-chip-warn-bg bg-chip-warn-bg/30 text-tinta">
          <WifiOff size={16} aria-hidden="true" />
          <AlertTitle>Anda sedang offline</AlertTitle>
          <AlertDescription>
            Laporan disimpan di perangkat dan dikirim otomatis saat online.
          </AlertDescription>
        </Alert>
      )}

      <Card className="border-cta/20 bg-gradient-to-br from-cta/10 to-panel shadow-sm">
        <CardContent className="p-4">
          <p className="text-sm font-semibold text-tinta">Butuh kirim laporan sekarang?</p>
          <p className="mt-1 text-xs text-tinta2">
            Isi jenis laporan, lokasi, foto, dan detail kejadian dalam satu alur.
          </p>
          <Button asChild className="mt-4 min-h-11 w-full bg-cta text-ctafg hover:bg-cta/90">
            <Link to="/m/laporan/baru" aria-label="Buat Laporan Baru">
              <PlusCircle size={18} aria-hidden="true" />
              Buat Laporan Baru
            </Link>
          </Button>
        </CardContent>
      </Card>

      {canVerify && (
        <Link
          to="/m/laporan?status=Submitted"
          className="flex min-h-14 items-center gap-3 rounded-xl border border-chip-dikirim-bg bg-chip-dikirim-bg/20 p-4 transition-colors hover:bg-panel2"
        >
          <ShieldCheck size={22} className="shrink-0 text-chip-dikirim-fg" aria-hidden="true" />
          <span className="min-w-0 flex-1">
            <span className="block text-sm font-semibold text-tinta">Validasi Laporan</span>
            <span className="block text-xs text-tinta2">
              {queueQuery.data ? `${queueQuery.data.meta.total} laporan menunggu validasi` : 'Periksa laporan yang masuk'}
            </span>
          </span>
          <ChevronRight size={18} className="shrink-0 text-tinta3" aria-hidden="true" />
        </Link>
      )}

      <section aria-labelledby="ringkasan-status">
        <div className="mb-2 flex items-center justify-between gap-2">
          <h2 id="ringkasan-status" className="text-sm font-bold text-tinta">
            Ringkasan Laporan Saya
          </h2>
          <Link to="/m/laporan?mine=1" className="text-xs font-semibold text-cta hover:underline">
            Lihat semua
          </Link>
        </div>
        <div className="grid grid-cols-2 gap-3">
          {STATUS_CARDS.map((card) => (
            <StatusCountCard key={card.status} status={card.status} label={card.label} tone={card.tone} />
          ))}
        </div>
      </section>

      <section aria-labelledby="laporan-terakhir">
        <div className="mb-2 flex items-center justify-between gap-2">
          <h2 id="laporan-terakhir" className="text-sm font-bold text-tinta">
            Laporan Terakhir
          </h2>
          <span className="text-[11px] text-tinta3">5 terbaru</span>
        </div>

        {recentQuery.isLoading ? (
          <div className="space-y-3" aria-label="Memuat laporan terakhir">
            {[0, 1, 2].map((item) => (
              <div key={item} className="rounded-xl border border-garis bg-panel p-3">
                <Skeleton className="h-4 w-32" />
                <Skeleton className="mt-2 h-3 w-24" />
                <Skeleton className="mt-2 h-3 w-40" />
              </div>
            ))}
          </div>
        ) : recentQuery.isError ? (
          <Alert variant="destructive">
            <AlertTriangle size={16} aria-hidden="true" />
            <AlertTitle>Gagal memuat laporan</AlertTitle>
            <AlertDescription>
              Tidak dapat mengambil laporan terakhir. Coba muat ulang halaman ini.
            </AlertDescription>
          </Alert>
        ) : reports.length === 0 ? (
          <Card className="border-dashed">
            <CardHeader className="pb-2">
              <CardTitle className="flex items-center gap-2 text-base">
                <ClipboardList size={18} className="text-tinta3" aria-hidden="true" />
                Belum ada laporan
              </CardTitle>
            </CardHeader>
            <CardContent className="pt-0">
              <p className="text-sm text-tinta2">
                Laporan yang Anda buat akan muncul di sini.
              </p>
              <Button asChild variant="outline" className="mt-3 min-h-11 w-full">
                <Link to="/m/laporan/baru">Buat laporan pertama</Link>
              </Button>
            </CardContent>
          </Card>
        ) : (
          <div className="space-y-3">
            {reports.map((report) => (
              <RecentReportCard key={report.id} report={report} />
            ))}
          </div>
        )}
      </section>

      <p className="pt-1 text-center text-[11px] text-tinta3">
        Status ringkasan: {STATUS_CARDS.map((c) => REPORT_STATUS_LABEL[c.status]).join(', ')}.
      </p>
    </div>
  );
}
