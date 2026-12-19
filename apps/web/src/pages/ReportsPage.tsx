import { FileText, Loader2, PenLine } from 'lucide-react';
import { Link, useSearchParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { EmptyState } from '../components/EmptyState';
import { KpiCard } from '../components/KpiCard';
import { StatusBadge } from '../components/StatusBadge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { SelectField } from '@/components/ui/select-field';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { TablePagination } from '@/components/ui/table-pagination';
import { getReportMetrics, listDistricts, listReports } from '../lib/api';
import { useAuth } from '../lib/auth';
import { REPORT_STATUS_LABEL, REPORT_TYPE_LABEL, type ReportStatus, type Institution } from '../lib/types';
import { isFieldOfficerOnly, isOfficerAndViewer } from '../lib/roles';

const STATUS_FILTERS: Array<ReportStatus | 'all'> = ['all', 'Draf', 'Submitted', 'Diverifikasi', 'Ditolak', 'Diarsipkan'];
const INSTITUTION_FILTERS = ['all', 'bps', 'dinas_tphp'] as const;

const INSTITUTION_LABEL: Record<Institution, string> = {
  bps: 'BPS',
  dinas_tphp: 'Dinas TPHP',
};

/** Badge instansi pelapor; `report.institution` diutamakan, lalu instansi akun pelapor. */
function institutionOf(report: { institution?: Institution; user?: { institution?: Institution } | null }): Institution | undefined {
  return report.institution ?? report.user?.institution;
}

function formatDateId(date: string): string {
  return new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  }).format(new Date(date));
}

export function ReportsPage() {
  const { hasPermission, user } = useAuth();
  const [searchParams, setSearchParams] = useSearchParams();
  const status = (searchParams.get('status') ?? 'all') as ReportStatus | 'all';
  const reportType = searchParams.get('report_type') ?? 'all';
  const districtId = searchParams.get('district_id') ? Number(searchParams.get('district_id')) : undefined;
  const subround = searchParams.get('subround') ?? '';
  const quarter = searchParams.get('quarter') ?? '';
  const page = Math.max(1, Number(searchParams.get('page') ?? '1') || 1);
  const perPage = Number(searchParams.get('per_page') ?? '10') || 10;
  const institution = (searchParams.get('institution') ?? 'all') as Institution | 'all';

  // Petugas lapangan murni selalu dibatasi ke laporan miliknya. Akun lain (termasuk
  // dobel role petugas+viewer) dapat berpindah antara "Laporan saya" dan "Semua laporan".
  const officerOnly = isFieldOfficerOnly(user?.roles);
  const dualRole = isOfficerAndViewer(user?.roles);
  const canChooseScope = !officerOnly;
  const mine = officerOnly || searchParams.get('mine') === '1';
  const mineParam = mine ? true : undefined;

  const query = useQuery({
    queryKey: ['reports', { status, report_type: reportType, district_id: districtId, subround, quarter, page, per_page: perPage, institution, mine }],
    queryFn: () =>
      listReports({
        status: status === 'all' ? undefined : status,
        report_type: reportType === 'all' ? undefined : reportType,
        district_id: districtId,
        subround: subround ? Number(subround) : undefined,
        quarter: quarter ? Number(quarter) : undefined,
        page,
        per_page: perPage,
        mine: mineParam,
        institution:
          institution === 'all' ? undefined : institution,
      }),
    placeholderData: (previous) => previous,
  });

  const metricsQuery = useQuery({
    queryKey: ['report-metrics', { report_type: reportType, district_id: districtId, subround, quarter }],
    queryFn: () => getReportMetrics({
      report_type: reportType === 'all' ? undefined : reportType,
      district_id: districtId,
      subround: subround ? Number(subround) : undefined,
      quarter: quarter ? Number(quarter) : undefined,
    }),
  });

  const districtsQuery = useQuery({ queryKey: ['districts'], queryFn: listDistricts });

  const reports = query.data?.data ?? [];
  const meta = query.data?.meta;
  const metrics = metricsQuery.data;

  const setParams = (updates: Record<string, string | null>) => {
    const next = new URLSearchParams(searchParams);
    for (const [key, value] of Object.entries(updates)) {
      if (value === null) next.delete(key);
      else next.set(key, value);
    }
    if (!('page' in updates)) next.delete('page');
    setSearchParams(next, { replace: true });
  };

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="font-display text-2xl font-bold tracking-tight text-tinta">Laporan</h1>
          <p className="mt-0.5 text-xs text-tinta2">
            {meta ? `${meta.total} laporan` : 'Memuat…'} · Kabupaten Jember
            {dualRole ? ' · Akun petugas + viewer' : ''}
          </p>
        </div>
        {hasPermission('reports.create') && (
          <Link
            to="/reports/new"
            className="inline-flex min-h-11 items-center gap-2 rounded-md bg-cta px-4 text-sm font-bold text-ctafg shadow-pop transition-colors hover:bg-sawah800"
          >
            <PenLine size={17} aria-hidden="true" />
            Buat Laporan
          </Link>
        )}
      </div>

      {/* Cakupan data: laporan sendiri vs seluruh kabupaten */}
      {canChooseScope && (
        <div className="grid grid-cols-2 gap-2 sm:max-w-sm" role="group" aria-label="Cakupan laporan">
          {[false, true].map((value) => (
            <Button
              key={String(value)}
              type="button"
              variant="outline"
              aria-pressed={mine === value}
              onClick={() => setParams({ mine: value ? '1' : null })}
              className={`min-h-10 text-xs font-bold ${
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

      <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
        <KpiCard label="Total Laporan" value={metrics?.total ?? '—'} icon={FileText} tone="blue" />
        <KpiCard label="Diverifikasi" value={metrics?.diverifikasi ?? '—'} icon={FileText} tone="green" />
        <KpiCard
          label={hasPermission('reports.verify') ? 'Perlu Verifikasi' : 'Menunggu Verifikasi'}
          value={metrics?.submitted ?? '—'}
          icon={FileText}
          tone="amber"
        />
        <KpiCard label="Luas Terdampak (Ha)" value={metrics ? metrics.affected_area_ha.toLocaleString('id-ID') : '—'} icon={FileText} tone="green" />
      </div>

      {/* Filter status */}
      <div className="-mx-1 flex gap-1.5 overflow-x-auto px-1 pb-1" role="tablist" aria-label="Filter status">
        {STATUS_FILTERS.map((item) => {
          const active = status === item;
          const label = item === 'all' ? 'Semua' : REPORT_STATUS_LABEL[item];
          return (
            <Button
              key={item}
              type="button"
              role="tab"
              aria-selected={active}
              onClick={() => setParams({ status: item === 'all' ? null : item })}
              size="sm"
              className={`min-h-10 shrink-0 rounded-full border px-4 text-xs font-bold transition-colors ${
                active
                  ? 'border-cta bg-cta text-ctafg'
                  : 'border-garis bg-panel text-tinta2 hover:text-tinta'
              }`}
            >
              {label}
            </Button>
          );
        })}
        <SelectField
          aria-label="Filter jenis laporan"
          className="ml-auto min-h-10 shrink-0 rounded-full border border-garis bg-panel px-3 text-xs font-semibold text-tinta2 focus:outline-none focus:ring-2 focus:ring-cta"
          value={reportType}
          onChange={(e) => setParams({ report_type: e.target.value === 'all' ? null : e.target.value })}
        >
          <option value="all">Semua jenis</option>
          {(Object.keys(REPORT_TYPE_LABEL) as Array<keyof typeof REPORT_TYPE_LABEL>).map((type) => (
            <option key={type} value={type}>{REPORT_TYPE_LABEL[type]}</option>
          ))}
        </SelectField>
        <SelectField
          aria-label="Filter subround"
          className="min-h-10 shrink-0 rounded-full border border-garis bg-panel px-3 text-xs font-semibold text-tinta2 focus:outline-none focus:ring-2 focus:ring-cta"
          value={subround}
          onChange={(e) => setParams({ subround: e.target.value || null, quarter: null })}
        >
          <option value="">Semua SR</option>
          <option value="1">SR I</option>
          <option value="2">SR II</option>
          <option value="3">SR III</option>
        </SelectField>
        <SelectField
          aria-label="Filter triwulan"
          className="min-h-10 shrink-0 rounded-full border border-garis bg-panel px-3 text-xs font-semibold text-tinta2 focus:outline-none focus:ring-2 focus:ring-cta"
          value={quarter}
          onChange={(e) => setParams({ quarter: e.target.value || null, subround: null })}
        >
          <option value="">Semua Tw</option>
          <option value="1">Tw I</option>
          <option value="2">Tw II</option>
          <option value="3">Tw III</option>
          <option value="4">Tw IV</option>
        </SelectField>
        <SelectField
          aria-label="Filter instansi"
          className="min-h-10 shrink-0 rounded-full border border-garis bg-panel px-3 text-xs font-semibold text-tinta2 focus:outline-none focus:ring-2 focus:ring-cta"
          value={institution}
          onChange={(e) => setParams({ institution: e.target.value === 'all' ? null : e.target.value })}
        >
          {INSTITUTION_FILTERS.map((item) => (
            <option key={item} value={item}>
              {item === 'all' ? 'Semua instansi' : INSTITUTION_LABEL[item]}
            </option>
          ))}
        </SelectField>
        <SelectField
          aria-label="Filter kecamatan"
          className="min-h-10 shrink-0 rounded-full border border-garis bg-panel px-3 text-xs font-semibold text-tinta2 focus:outline-none focus:ring-2 focus:ring-cta"
          value={districtId ?? ''}
          onChange={(e) => setParams({ district_id: e.target.value || null })}
        >
          <option value="">Semua kecamatan</option>
          {(districtsQuery.data ?? []).map((district) => (
            <option key={district.id} value={district.id}>
              {district.code} — {district.name}
            </option>
          ))}
        </SelectField>
      </div>

      {query.isLoading ? (
        <div className="flex h-48 items-center justify-center">
          <Loader2 size={28} className="animate-spin text-tinta3" aria-hidden="true" />
        </div>
      ) : query.isError ? (
        <Alert variant="destructive" className="border-chip-ditolak-bg bg-chip-ditolak-bg/40 text-chip-ditolak-fg">
          <AlertDescription className="text-sm font-semibold">
            Gagal memuat daftar laporan. {(query.error as Error)?.message}
          </AlertDescription>
        </Alert>
      ) : reports.length === 0 ? (
        <EmptyState
          icon={FileText}
          title="Belum ada laporan"
          description={
            hasPermission('reports.create')
              ? 'Tidak ada laporan yang cocok dengan filter ini. Buat laporan baru dari lapangan atau ubah filternya.'
              : 'Tidak ada laporan yang cocok dengan filter ini.'
          }
          action={
            hasPermission('reports.create') ? (
              <Link to="/reports/new" className="inline-flex min-h-11 items-center gap-2 rounded-md bg-cta px-4 text-sm font-bold text-ctafg">
                <PenLine size={17} aria-hidden="true" /> Buat Laporan
              </Link>
            ) : undefined
          }
        />
      ) : (
        <>
          {/* Tabel — desktop */}
          <div className="hidden overflow-hidden rounded-lg border border-garis bg-panel shadow-card md:block">
            <Table className="text-sm">
              <TableHeader>
                <TableRow className="border-b border-garis text-left text-[11px] uppercase tracking-wider text-tinta3 hover:bg-transparent">
                  <TableHead className="px-4 py-3 font-semibold">Nomor</TableHead>
                  <TableHead className="px-4 py-3 font-semibold">Jenis</TableHead>
                  <TableHead className="px-4 py-3 font-semibold">Wilayah</TableHead>
                  <TableHead className="px-4 py-3 font-semibold">Tanggal</TableHead>
                  <TableHead className="px-4 py-3 font-semibold">Pelapor</TableHead>
                  <TableHead className="px-4 py-3 font-semibold">Status</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody className="divide-y divide-garis">
                {reports.map((report) => (
                  <TableRow key={report.id} className="transition-colors hover:bg-panel2">
                    <TableCell className="px-4 py-3">
                      <Link to={`/reports/${report.id}`} className="font-mono text-xs font-semibold text-cta underline underline-offset-2 hover:text-sawah800">
                        {report.report_number ?? 'DRAF'}
                      </Link>
                    </TableCell>
                    <TableCell className="px-4 py-3 text-tinta2">{REPORT_TYPE_LABEL[report.report_type]}</TableCell>
                    <TableCell className="px-4 py-3 text-tinta2">{report.district?.name ?? '—'}</TableCell>
                    <TableCell className="px-4 py-3 text-tinta2">{formatDateId(report.report_date)}</TableCell>
                    <TableCell className="px-4 py-3 text-tinta2">
                      <span className="block">{report.user?.name ?? '—'}</span>
                      {institutionOf(report) && (
                        <span className="mt-0.5 inline-flex rounded-full bg-panel2 px-2 py-0.5 text-[10px] font-bold text-tinta2">
                          {INSTITUTION_LABEL[institutionOf(report)!]}
                        </span>
                      )}
                    </TableCell>
                    <TableCell className="px-4 py-3">
                      <StatusBadge status={report.status} size="sm" />
                      {(report.quality_flags?.length ?? 0) > 0 ? (
                        <span
                          title={report.quality_flags?.map((flag) => flag.pesan).join('\n')}
                          className="ml-1 inline-flex rounded-full bg-chip-warn-bg/40 px-2 py-0.5 text-[10px] font-bold text-chip-warn-fg"
                        >
                          ⚠ Mutu
                        </span>
                      ) : null}
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>

          {/* Kartu — mobile */}
          <ul className="grid gap-2 md:hidden">
            {reports.map((report) => (
              <li key={report.id}>
                <Link
                  to={`/reports/${report.id}`}
                  className="flex items-center justify-between gap-3 rounded-lg border border-garis bg-panel p-4 shadow-card"
                >
                  <span className="min-w-0">
                    <span className="block font-mono text-xs font-bold text-tinta">{report.report_number ?? 'DRAF'}</span>
                    <span className="mt-0.5 block text-[11px] text-tinta2">
                      {REPORT_TYPE_LABEL[report.report_type]} · {report.district?.name ?? '—'}
                      {institutionOf(report) ? ` · ${INSTITUTION_LABEL[institutionOf(report)!]}` : ''}
                    </span>
                    <span className="block text-[11px] text-tinta3">{formatDateId(report.report_date)}</span>
                  </span>
                  <span className="flex items-center gap-1">
                    <StatusBadge status={report.status} size="sm" />
                    {(report.quality_flags?.length ?? 0) > 0 ? (
                      <span className="inline-flex rounded-full bg-chip-warn-bg/40 px-2 py-0.5 text-[10px] font-bold text-chip-warn-fg">⚠ Mutu</span>
                    ) : null}
                  </span>
                </Link>
              </li>
            ))}
          </ul>

          {/* Paginasi */}
          {meta && meta.total > 0 && (
            <TablePagination
              page={meta.current_page}
              pageCount={meta.last_page}
              total={meta.total}
              pageSize={perPage}
              onPageChange={(p) => setParams({ page: String(p) })}
              onPageSizeChange={(n) => setParams({ per_page: String(n) })}
              itemLabel="laporan"
              disabled={query.isFetching}
            />
          )}
        </>
      )}
    </div>
  );
}
