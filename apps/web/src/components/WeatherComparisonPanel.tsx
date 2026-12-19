import { useQuery } from '@tanstack/react-query';
import { CircleCheck, CloudRain, Info, Loader2, TriangleAlert } from 'lucide-react';
import { apiFetch } from '../lib/api';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Card } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { TablePagination } from '@/components/ui/table-pagination';
import { usePagination } from '@/hooks/usePagination';

interface ComparisonSource {
  sumber: string;
  label: string;
  hujan_hari_mm: number | null;
  hujan_kemarin_mm: number | null;
  hujan_30_hari_mm: number | null;
  kondisi: string | null;
  catatan: string;
}

interface ComparisonResponse {
  data: {
    tanggal: string | null;
    kondisi_laporan: string | null;
    sumber: ComparisonSource[];
    kesimpulan: 'sesuai' | 'berbeda' | 'tidak_ada_data';
    pesan: string;
  };
  meta: { catatan: string };
}

const mm = (v: number | null) => (v === null ? '—' : `${v.toLocaleString('id-ID', { maximumFractionDigits: 1 })} mm`);

/** Pembanding laporan cuaca dengan prakiraan BMKG dan estimasi CHIRPS/ERA5 (bahan verifikasi). */
export function WeatherComparisonPanel({ reportId }: { reportId: number }) {
  const query = useQuery({
    queryKey: ['weather-comparison', reportId],
    queryFn: () => apiFetch<ComparisonResponse>(`/api/reports/${reportId}/weather-comparison`),
    staleTime: 600_000,
  });
  const sumberPager = usePagination(query.data?.data.sumber);

  if (query.isLoading) {
    return (
      <div className="mt-4 flex items-center gap-2 text-xs text-tinta3">
        <Loader2 size={14} className="animate-spin" aria-hidden="true" /> Memuat pembanding cuaca…
      </div>
    );
  }
  if (query.isError || !query.data) return null;

  const { data, meta } = query.data;
  const tone =
    data.kesimpulan === 'berbeda'
      ? { Icon: TriangleAlert, cls: 'border-chip-warn-bg text-chip-warn-fg', label: 'Perlu dicek: berbeda dengan data eksternal' }
      : data.kesimpulan === 'sesuai'
        ? { Icon: CircleCheck, cls: 'border-garis text-ok', label: 'Tidak ada pertentangan jelas' }
        : { Icon: Info, cls: 'border-garis text-tinta2', label: 'Data eksternal belum tersedia' };

  return (
    <Card className="mt-5 rounded-md border border-garis bg-panel2 p-4" aria-label="Pembanding cuaca eksternal">
      <h3 className="flex items-center gap-1.5 text-sm font-bold text-tinta">
        <CloudRain size={16} aria-hidden="true" /> Pembanding Cuaca Eksternal
        {data.tanggal && <span className="font-normal text-tinta3">· {data.tanggal}</span>}
      </h3>
      <Alert role={undefined} className={`mt-2 flex items-start gap-1.5 rounded-md border bg-panel px-3 py-2 text-xs font-semibold ${tone.cls}`}>
        <AlertDescription className={`flex items-start gap-1.5 text-xs font-semibold ${tone.cls}`}>
          <tone.Icon size={14} className="mt-0.5 shrink-0" aria-hidden="true" />
          <span>
            {tone.label}
            <span className="block font-normal text-tinta2">{data.pesan}</span>
          </span>
        </AlertDescription>
      </Alert>
      {data.sumber.length > 0 && (
        <>
        <div className="mt-3 overflow-x-auto">
          <Table className="min-w-full text-xs">
            <TableHeader className="text-[11px] uppercase tracking-wider text-tinta3">
              <TableRow>
                <TableHead className="py-1 pr-3 text-left">Sumber</TableHead>
                <TableHead className="py-1 pr-3 text-right">Hujan hari itu</TableHead>
                <TableHead className="py-1 pr-3 text-right">Kemarin</TableHead>
                <TableHead className="py-1 pr-3 text-right">30 hari</TableHead>
                <TableHead className="py-1 text-left">Kondisi</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody className="divide-y divide-garis">
              {sumberPager.pageRows.map((s) => (
                <TableRow key={s.sumber}>
                  <TableCell className="py-1.5 pr-3 font-semibold text-tinta" title={s.catatan}>{s.label}</TableCell>
                  <TableCell className="py-1.5 pr-3 text-right font-mono tabular-nums">{mm(s.hujan_hari_mm)}</TableCell>
                  <TableCell className="py-1.5 pr-3 text-right font-mono tabular-nums">{mm(s.hujan_kemarin_mm)}</TableCell>
                  <TableCell className="py-1.5 pr-3 text-right font-mono tabular-nums">{mm(s.hujan_30_hari_mm)}</TableCell>
                  <TableCell className="py-1.5 text-tinta2">{s.kondisi ?? '—'}</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
        <TablePagination
          page={sumberPager.page}
          pageCount={sumberPager.pageCount}
          total={sumberPager.total}
          pageSize={sumberPager.pageSize}
          onPageChange={sumberPager.setPage}
          onPageSizeChange={sumberPager.setPageSize}
          itemLabel="sumber"
        />
        </>
      )}
      <p className="mt-2 text-[11px] text-tinta3">{meta.catatan}</p>
    </Card>
  );
}
