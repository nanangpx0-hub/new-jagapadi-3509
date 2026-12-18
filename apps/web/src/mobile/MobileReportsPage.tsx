import { Bug, CloudSun, Droplets, FileText, Loader2, Sprout, Tractor, Wheat, type LucideIcon } from 'lucide-react';
import { Link, useSearchParams } from 'react-router-dom';
import { useInfiniteQuery } from '@tanstack/react-query';
import { StatusBadge } from '../components/StatusBadge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { listReports, publicPhotoUrl } from '../lib/api';
import { useAuth } from '../lib/auth';
import { REPORT_TYPE_LABEL, type Report, type ReportStatus, type ReportType } from '../lib/types';
import { isFieldOfficerOnly, isOfficerAndViewer } from '../lib/roles';

/** Ikon jenis laporan; dipakai sebagai thumbnail karena daftar laporan dari API tidak menyertakan foto. */
const TYPE_ICON: Record<ReportType, LucideIcon> = {
  pest: Bug,
  irrigation: Droplets,
  fertilizer: Sprout,
  harvest: Wheat,
  weather: CloudSun,
  equipment: Tractor,
};

const STATUS_FILTERS: Array<{ key: 'all' | ReportStatus; label: string }> = [
  { key: 'all', label: 'Semua' },
  { key: 'Draf', label: 'Draf' },
  { key: 'Submitted', label: 'Dikirim' },
  { key: 'Ditolak', label: 'Ditolak' },
  { key: 'Diverifikasi', label: 'Diverifikasi' },
];

function formatDateId(value: string): string {
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return value;
  return new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  }).format(date);
}

function locationLabel(report: Report): string {
  const parts = [
    report.location_name,
    report.village?.name,
    report.district?.name ? `Kec. ${report.district.name}` : null,
  ].filter((part): part is string => Boolean(part && part.trim()));
  return parts.join(', ') || 'Lokasi belum diisi';
}

export function MobileReportsPage() {
  const { user } = useAuth();
  // Petugas lapangan murni selalu melihat laporannya sendiri. Pengawas, operator,
  // dan akun dobel role petugas+viewer dapat berpindah antara semua laporan dan miliknya.
  const officerOnly = isFieldOfficerOnly(user?.roles);
  const dualRole = isOfficerAndViewer(user?.roles);
  const canChooseScope = !officerOnly;
  const [searchParams, setSearchParams] = useSearchParams();
  const mine = officerOnly || searchParams.get('mine') === '1';
  const rawStatus = searchParams.get('status');
  const activeStatus: 'all' | ReportStatus =
    rawStatus === 'Draf' ||
    rawStatus === 'Submitted' ||
    rawStatus === 'Ditolak' ||
    rawStatus === 'Diverifikasi'
      ? rawStatus
      : 'all';

  const query = useInfiniteQuery({
    queryKey: ['reports', 'mobile', { status: activeStatus, mine }],
    initialPageParam: 1,
    queryFn: ({ pageParam }) =>
      listReports({
        status: activeStatus === 'all' ? undefined : activeStatus,
        page: pageParam,
        per_page: 10,
        mine,
      }),
    getNextPageParam: (lastPage) =>
      lastPage.meta.current_page < lastPage.meta.last_page
        ? lastPage.meta.current_page + 1
        : undefined,
  });

  const reports = query.data?.pages.flatMap((page) => page.data) ?? [];

  const setStatus = (status: 'all' | ReportStatus) => {
    const next = new URLSearchParams(searchParams);
    if (status === 'all') next.delete('status');
    else next.set('status', status);
    setSearchParams(next, { replace: true });
  };

  const setMine = (value: boolean) => {
    const next = new URLSearchParams(searchParams);
    if (value) next.set('mine', '1');
    else next.delete('mine');
    setSearchParams(next, { replace: true });
  };

  return (
    <div className="mx-auto w-full max-w-md space-y-4 px-4 pb-24 pt-4">
      <div>
        <h1 className="font-display text-2xl font-bold tracking-tight text-tinta">{mine ? 'Laporan Saya' : 'Semua Laporan'}</h1>
        <p className="mt-0.5 text-xs text-tinta2">
          {mine
            ? 'Pantau status laporan yang Anda kirim dari lapangan.'
            : 'Buka laporan berstatus Dikirim untuk memvalidasinya.'}
          {dualRole ? ' Akun petugas + viewer.' : ''}
        </p>
      </div>

      {canChooseScope && (
        <div className="grid grid-cols-2 gap-2" role="group" aria-label="Cakupan laporan">
          {[false, true].map((value) => (
            <Button
              key={String(value)}
              type="button"
              variant="outline"
              aria-pressed={mine === value}
              onClick={() => setMine(value)}
              className={`min-h-11 text-xs font-bold ${
                mine === value
                  ? 'border-cta bg-cta text-ctafg hover:bg-sawah800 hover:text-ctafg'
                  : 'border-garis bg-panel text-tinta2 hover:text-tinta'
              }`}
            >
              {value ? 'Laporan saya' : 'Semua laporan'}
            </Button>
          ))}
        </div>
      )}

      <div
        className="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1"
        role="tablist"
        aria-label="Filter status laporan"
      >
        {STATUS_FILTERS.map((item) => {
          const active = activeStatus === item.key;
          return (
            <Button
              key={item.key}
              type="button"
              role="tab"
              aria-selected={active}
              onClick={() => setStatus(item.key)}
              variant="outline"
              className={`min-h-11 shrink-0 rounded-full px-4 text-xs font-bold ${
                active
                  ? 'border-cta bg-cta text-ctafg hover:bg-sawah800 hover:text-ctafg'
                  : 'border-garis bg-panel text-tinta2 hover:text-tinta'
              }`}
            >
              {item.label}
            </Button>
          );
        })}
      </div>

      {query.isLoading ? (
        <div className="space-y-3" aria-label="Memuat daftar laporan">
          {Array.from({ length: 3 }).map((_, index) => (
            <div key={index} className="rounded-lg border border-garis bg-panel p-4 shadow-card">
              <div className="flex gap-3">
                <Skeleton className="h-20 w-20 shrink-0 rounded-md" />
                <div className="flex-1 space-y-2">
                  <Skeleton className="h-4 w-32" />
                  <Skeleton className="h-3 w-24" />
                  <Skeleton className="h-3 w-full" />
                </div>
              </div>
            </div>
          ))}
        </div>
      ) : query.isError ? (
        <Alert variant="destructive" className="border-chip-ditolak-bg bg-chip-ditolak-bg/40 text-chip-ditolak-fg">
          <AlertDescription className="text-sm font-semibold">
            Gagal memuat daftar laporan. {(query.error as Error)?.message ?? 'Coba lagi beberapa saat.'}
          </AlertDescription>
        </Alert>
      ) : reports.length === 0 ? (
        <div className="flex flex-col items-center gap-3 rounded-lg border border-garis bg-panel px-6 py-10 text-center shadow-card">
          <span className="flex h-14 w-14 items-center justify-center rounded-full bg-panel2 text-tinta3">
            <FileText size={28} aria-hidden="true" />
          </span>
          <div>
            <p className="text-sm font-bold text-tinta">Belum ada laporan</p>
            <p className="mt-1 text-xs text-tinta2">
              {mine ? 'Laporan yang Anda buat akan muncul di sini.' : 'Tidak ada laporan untuk filter ini.'}
            </p>
          </div>
          <Link
            to="/m/laporan/baru"
            className="inline-flex min-h-11 items-center justify-center rounded-md bg-cta px-4 text-sm font-bold text-ctafg shadow-pop transition-colors hover:bg-sawah800"
          >
            Buat Laporan Baru
          </Link>
        </div>
      ) : (
        <div className="space-y-3">
          <ul className="space-y-3">
            {reports.map((report) => {
              const photo = report.photos?.[0];
              return (
                <li key={report.id}>
                  <Link
                    to={`/m/laporan/${report.id}`}
                    className="flex gap-3 rounded-lg border border-garis bg-panel p-3 shadow-card transition-colors hover:bg-panel2"
                  >
                    <div className="h-20 w-20 shrink-0 overflow-hidden rounded-md border border-garis bg-panel2">
                      {photo ? (
                        <img
                          src={publicPhotoUrl(photo.file_path)}
                          alt={`Foto laporan ${REPORT_TYPE_LABEL[report.report_type]}`}
                          loading="lazy"
                          className="h-full w-full object-cover"
                        />
                      ) : (
                        <div className="flex h-full w-full items-center justify-center text-tinta2">
                          {(() => {
                            const TypeIcon = TYPE_ICON[report.report_type] ?? FileText;
                            return <TypeIcon size={26} aria-hidden="true" />;
                          })()}
                        </div>
                      )}
                    </div>
                    <div className="min-w-0 flex-1">
                      <div className="flex items-start justify-between gap-2">
                        <p className="text-sm font-bold text-tinta">
                          {REPORT_TYPE_LABEL[report.report_type]}
                        </p>
                        <StatusBadge status={report.status} size="sm" />
                      </div>
                      <p className="mt-1 text-[11px] text-tinta2">{formatDateId(report.report_date)}</p>
                      <p className="mt-1 line-clamp-2 text-[11px] text-tinta3">{locationLabel(report)}</p>
                    </div>
                  </Link>
                </li>
              );
            })}
          </ul>

          {query.hasNextPage && (
            <Button
              type="button"
              variant="outline"
              onClick={() => void query.fetchNextPage()}
              disabled={query.isFetchingNextPage}
              className="min-h-11 w-full border-garis bg-panel text-sm font-semibold text-tinta hover:bg-panel2"
            >
              {query.isFetchingNextPage ? (
                <>
                  <Loader2 size={16} className="animate-spin" aria-hidden="true" />
                  Memuat…
                </>
              ) : (
                'Muat lebih banyak'
              )}
            </Button>
          )}
        </div>
      )}
    </div>
  );
}
