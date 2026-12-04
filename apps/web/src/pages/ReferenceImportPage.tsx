import { Download, Loader2, UploadCloud } from 'lucide-react';
import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SelectField } from '@/components/ui/select-field';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { TablePagination } from '@/components/ui/table-pagination';
import { usePagination } from '@/hooks/usePagination';
import {
  importReference,
  listReferenceImports,
  type ReferenceImport,
} from '../lib/api';
import { useAuth } from '../lib/auth';

const JENIS = [
  { value: 'ksa', label: 'KSA Bulanan', template: '/templates/ksa-import-template.csv' },
  { value: 'lbs', label: 'Luas Baku Sawah (LBS)', template: '/templates/lbs-import-template.csv' },
  { value: 'bps_release', label: 'Rilis BPS ARAM/ATAP', template: '/templates/bps-releases-import-template.csv' },
] as const;

type Jenis = (typeof JENIS)[number]['value'];

const inputClass =
  'min-h-11 w-full rounded-md border border-border bg-muted px-3 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-ring';
const labelClass = 'mb-1 block text-[11px] font-semibold uppercase tracking-wider text-muted-foreground';

export function ReferenceImportPage() {
  const { hasPermission } = useAuth();
  const queryClient = useQueryClient();
  const [jenis, setJenis] = useState<Jenis>('ksa');
  const [file, setFile] = useState<File | null>(null);
  const [force, setForce] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [result, setResult] = useState<{
    inserted: number;
    updated: number;
    rejected: Array<{ baris: number; alasan: string }>;
  } | null>(null);

  const historyQuery = useQuery({
    queryKey: ['reference-imports'],
    queryFn: listReferenceImports,
    enabled: hasPermission('reference-data.view'),
  });

  const template = JENIS.find((item) => item.value === jenis)?.template ?? '';
  const historyRows = historyQuery.data;
  const historyPager = usePagination(historyRows);

  const jalankan = async () => {
    if (!file) return;
    setBusy(true);
    setError(null);
    setResult(null);
    try {
      const data = await importReference(jenis, file, force);
      setResult(data);
      await queryClient.invalidateQueries({ queryKey: ['reference-imports'] });
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Impor gagal.');
    } finally {
      setBusy(false);
    }
  };

  if (!hasPermission('reference-data.manage')) {
    return <Alert variant="destructive" className="text-sm text-chip-ditolak-fg">Anda tidak memiliki hak mengimpor data referensi.</Alert>;
  }

  return (
    <div className="space-y-5">
      <div>
        <h1 className="font-display text-2xl font-semibold tracking-tight text-foreground">Impor Data Referensi BPS</h1>
        <p className="mt-0.5 text-xs text-muted-foreground">
          Unggah CSV KSA, LBS, atau rilis ARAM/ATAP. Setiap berkas dicatat dengan hash SHA-256.
        </p>
      </div>

      <Card className="rounded-xl border border-border bg-card shadow-sm">
        <CardHeader className="flex flex-row items-start justify-between gap-3 space-y-0 border-b border-border px-5 py-4">
          <div>
            <CardTitle className="font-display text-base font-semibold tracking-tight text-foreground">Unggah Berkas</CardTitle>
          </div>
        </CardHeader>
        <CardContent className="p-5">
        <div className="grid gap-4 sm:grid-cols-2">
          <Label>
            <span className={labelClass}>Jenis data</span>
            <SelectField className={inputClass} value={jenis} onChange={(e) => setJenis(e.target.value as Jenis)}>
              {JENIS.map((item) => <option key={item.value} value={item.value}>{item.label}</option>)}
            </SelectField>
          </Label>
          <div>
            <span className={labelClass}>Template</span>
            <a href={template} download className="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-primary">
              <Download size={16} aria-hidden="true" /> Unduh template CSV
            </a>
          </div>
          <Label className="sm:col-span-2">
            <span className={labelClass}>Berkas CSV</span>
            <Input
              type="file"
              accept=".csv,.txt"
              className={inputClass}
              onChange={(e) => setFile(e.target.files?.[0] ?? null)}
            />
          </Label>
          <Label className="flex items-center gap-2 text-sm text-muted-foreground">
            <input type="checkbox" checked={force} onChange={(e) => setForce(e.target.checked)} className="h-4 w-4 accent-[var(--cta)]" />
            Timpa duplikat hash (<code>?force=1</code>)
          </Label>
          <Button
            type="button"
            disabled={!file || busy}
            onClick={() => void jalankan()}
            className="inline-flex min-h-11 items-center justify-center gap-2 rounded-md bg-primary px-4 text-sm font-bold text-primary-foreground disabled:opacity-40"
          >
            {busy ? <Loader2 size={16} className="animate-spin" /> : <UploadCloud size={16} />}
            Impor sekarang
          </Button>
        </div>
        {error ? <Alert variant="destructive" className="mt-3 rounded-md bg-chip-ditolak-bg px-3 py-2 text-sm text-chip-ditolak-fg">{error}</Alert> : null}
        {result ? (
          <div className="mt-4 rounded-md border border-border bg-muted p-4 text-sm">
            <p className="font-semibold text-foreground">
              Inserted: {result.inserted} · Updated: {result.updated} · Ditolak: {result.rejected.length}
            </p>
            {result.rejected.length > 0 ? (
              <ul className="mt-2 space-y-1 text-xs text-chip-warn-fg">
                {result.rejected.map((row) => <li key={row.baris}>Baris {row.baris}: {row.alasan}</li>)}
              </ul>
            ) : null}
          </div>
        ) : null}
        </CardContent>
      </Card>

      <Card className="rounded-xl border border-border bg-card shadow-sm">
        <CardHeader className="flex flex-row items-start justify-between gap-3 space-y-0 border-b border-border px-5 py-4">
          <div>
            <CardTitle className="font-display text-base font-semibold tracking-tight text-foreground">Riwayat Impor</CardTitle>
          </div>
        </CardHeader>
        <CardContent className="p-0">
        <div className="overflow-x-auto">
          <Table className="w-full min-w-[900px] text-left text-xs">
            <TableHeader className="bg-muted text-[10px] font-bold uppercase tracking-wider text-muted-foreground">
              <TableRow>
                <TableHead className="px-3 py-2.5">Waktu</TableHead>
                <TableHead className="px-2 py-2.5">Jenis</TableHead>
                <TableHead className="px-2 py-2.5">Berkas</TableHead>
                <TableHead className="px-2 py-2.5">Hash</TableHead>
                <TableHead className="px-2 py-2.5 text-right">Baris</TableHead>
                <TableHead className="px-2 py-2.5 text-right">Inserted</TableHead>
                <TableHead className="px-2 py-2.5 text-right">Updated</TableHead>
                <TableHead className="px-2 py-2.5 text-right">Ditolak</TableHead>
                <TableHead className="px-2 py-2.5">Oleh</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody className="divide-y divide-border">
              {historyPager.pageRows.map((item: ReferenceImport) => (
                <TableRow key={item.id}>
                  <TableCell className="px-3 py-2">{new Date(item.created_at).toLocaleString('id-ID')}</TableCell>
                  <TableCell className="px-2 py-2 font-mono">{item.type}</TableCell>
                  <TableCell className="px-2 py-2">{item.file_name}</TableCell>
                  <TableCell className="px-2 py-2 font-mono text-[10px]">{item.file_sha256.slice(0, 12)}…</TableCell>
                  <TableCell className="px-2 py-2 text-right tabular-nums">{item.rows_total}</TableCell>
                  <TableCell className="px-2 py-2 text-right tabular-nums">{item.inserted}</TableCell>
                  <TableCell className="px-2 py-2 text-right tabular-nums">{item.updated}</TableCell>
                  <TableCell className="px-2 py-2 text-right tabular-nums">{item.rejected}</TableCell>
                  <TableCell className="px-2 py-2">{item.importedBy?.name ?? '—'}</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
        {historyPager.total > 0 && (
          <TablePagination
            page={historyPager.page}
            pageCount={historyPager.pageCount}
            total={historyPager.total}
            pageSize={historyPager.pageSize}
            onPageChange={historyPager.setPage}
            onPageSizeChange={historyPager.setPageSize}
            itemLabel="impor"
          />
        )}
        </CardContent>
      </Card>
    </div>
  );
}
