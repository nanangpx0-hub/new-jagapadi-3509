import { ArrowLeft, Loader2 } from 'lucide-react';
import { Link, Navigate, useParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { ReportForm } from '../components/ReportForm';
import { getReport } from '../lib/api';
import { useAuth } from '../lib/auth';

export function MobileReportEditPage() {
  const { id } = useParams<{ id: string }>();
  const reportId = Number(id);
  const { user } = useAuth();

  const query = useQuery({
    queryKey: ['report', reportId],
    queryFn: () => getReport(reportId),
    enabled: Number.isFinite(reportId),
  });
  const report = query.data;

  if (query.isLoading) {
    return (
      <div className="flex h-64 items-center justify-center">
        <Loader2 size={28} className="animate-spin text-tinta3" aria-hidden="true" />
      </div>
    );
  }

  if (query.isError || !report) {
    return <Navigate to="/m/laporan" replace />;
  }

  // Hanya Draf/Ditolak milik sendiri atau admin/superadmin yang boleh mengedit (ditegakkan server; ini guard UI)
  const isEditable = report.status === 'Draf' || report.status === 'Ditolak';
  const isOwner = user?.id === report.user?.id;
  const isAdmin = Boolean(user?.roles.includes('superadmin') || user?.roles.includes('admin'));
  if (!isEditable || (!isOwner && !isAdmin)) {
    return <Navigate to={`/m/laporan/${report.id}`} replace />;
  }

  return (
    <div className="mx-auto w-full max-w-md space-y-4 pb-4">
      <Link
        to={`/m/laporan/${report.id}`}
        className="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-tinta2 hover:text-tinta"
      >
        <ArrowLeft size={17} aria-hidden="true" />
        Kembali ke detail
      </Link>
      <div>
        <h1 className="font-display text-2xl font-bold tracking-tight text-tinta">Perbaiki Laporan</h1>
        <p className="mt-0.5 text-xs text-tinta2">
          Status {report.status} — perubahan hanya untuk draf/laporan ditolak dan dikunci setelah dikirim.
        </p>
      </div>
      <ReportForm mode="edit" report={report} detailPath={(id) => `/m/laporan/${id}`} />
    </div>
  );
}
