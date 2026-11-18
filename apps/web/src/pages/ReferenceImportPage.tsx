import { Download, Loader2, UploadCloud } from 'lucide-react';
import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Panel } from '../components/Panel';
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
  'min-h-11 w-full rounded-md border border-garis bg-panel2 px-3 text-sm text-tinta focus:outline-none focus:ring-2 focus:ring-cta';
const labelClass = 'mb-1 block text-[11px] font-semibold uppercase tracking-wider text-tinta3';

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
    return <p className="text-sm text-chip-ditolak-fg">Anda tidak memiliki hak mengimpor data referensi.</p>;
  }

  return (
    <div className="space-y-5">
      <div>
        <h1 className="font-display text-2xl font-bold tracking-tight text-tinta">Impor Data Referensi BPS</h1>
        <p className="mt-0.5 text-xs text-tinta2">
          Unggah CSV KSA, LBS, atau rilis ARAM/ATAP. Setiap berkas dicatat dengan hash SHA-256.
        </p>
      </div>

      <Panel title="Unggah Berkas" bodyClassName="p-5">
        <div className="grid gap-4 sm:grid-cols-2">
          <label>
            <span className={labelClass}>Jenis data</span>
            <select className={inputClass} value={jenis} onChange={(e) => setJenis(e.target.value as Jenis)}>
              {JENIS.map((item) => <option key={item.value} value={item.value}>{item.label}</option>)}
            </select>
          </label>
          <div>
            <span className={labelClass}>Template</span>
            <a href={template} download className="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-cta">
              <Download size={16} aria-hidden="true" /> Unduh template CSV
            </a>
          </div>
          <label className="sm:col-span-2">
            <span className={labelClass}>Berkas CSV</span>
            <input
              type="file"
              accept=".csv,.txt"
              className={inputClass}
              onChange={(e) => setFile(e.target.files?.[0] ?? null)}
            />
          </label>
          <label className="flex items-center gap-2 text-sm text-tinta2">
            <input type="checkbox" checked={force} onChange={(e) => setForce(e.target.checked)} className="h-5 w-5 accent-cta" />
            Timpa duplikat hash (<code>?force=1</code>)
          </label>
          <button
            type="button"
            disabled={!file || busy}
            onClick={() => void jalankan()}
            className="inline-flex min-h-11 items-center justify-center gap-2 rounded-md bg-cta px-4 text-sm font-bold text-ctafg disabled:opacity-40"
          >
            {busy ? <Loader2 size={16} className="animate-spin" /> : <UploadCloud size={16} />}
            Impor sekarang
          </button>
        </div>
        {error ? <p role="alert" className="mt-3 rounded-md bg-chip-ditolak-bg px-3 py-2 text-sm text-chip-ditolak-fg">{error}</p> : null}
        {result ? (
          <div className="mt-4 rounded-md border border-garis bg-panel2 p-4 text-sm">
            <p className="font-semibold text-tinta">
              Inserted: {result.inserted} · Updated: {result.updated} · Ditolak: {result.rejected.length}
            </p>
            {result.rejected.length > 0 ? (
              <ul className="mt-2 space-y-1 text-xs text-chip-warn-fg">
                {result.rejected.map((row) => <li key={row.baris}>Baris {row.baris}: {row.alasan}</li>)}
              </ul>
            ) : null}
          </div>
        ) : null}
      </Panel>

      <Panel title="Riwayat Impor" bodyClassName="p-0">
        <div className="overflow-x-auto">
          <table className="w-full min-w-[900px] text-left text-xs">
            <thead className="bg-panel2 text-[10px] font-bold uppercase tracking-wider text-tinta3">
              <tr>
                <th className="px-3 py-2.5">Waktu</th>
                <th className="px-2 py-2.5">Jenis</th>
                <th className="px-2 py-2.5">Berkas</th>
                <th className="px-2 py-2.5">Hash</th>
                <th className="px-2 py-2.5 text-right">Baris</th>
                <th className="px-2 py-2.5 text-right">Inserted</th>
                <th className="px-2 py-2.5 text-right">Updated</th>
                <th className="px-2 py-2.5 text-right">Ditolak</th>
                <th className="px-2 py-2.5">Oleh</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-garis">
              {(historyQuery.data ?? []).map((item: ReferenceImport) => (
                <tr key={item.id}>
                  <td className="px-3 py-2">{new Date(item.created_at).toLocaleString('id-ID')}</td>
                  <td className="px-2 py-2 font-mono">{item.type}</td>
                  <td className="px-2 py-2">{item.file_name}</td>
                  <td className="px-2 py-2 font-mono text-[10px]">{item.file_sha256.slice(0, 12)}…</td>
                  <td className="px-2 py-2 text-right tabular-nums">{item.rows_total}</td>
                  <td className="px-2 py-2 text-right tabular-nums">{item.inserted}</td>
                  <td className="px-2 py-2 text-right tabular-nums">{item.updated}</td>
                  <td className="px-2 py-2 text-right tabular-nums">{item.rejected}</td>
                  <td className="px-2 py-2">{item.importedBy?.name ?? '—'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Panel>
    </div>
  );
}
