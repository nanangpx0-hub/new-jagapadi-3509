import { useState, useMemo } from 'react';
import { ResponsiveContainer, PieChart, Pie, Cell, Tooltip } from 'recharts';
import { Table as TableIcon, PieChart as PieIcon, Info } from 'lucide-react';
import type { PhenomenonMatrixRow } from '../../lib/api';
import { buildDomainComposition, useChartColors } from '../../lib/phenomenaCharts';
import { usePagination } from '@/hooks/usePagination';
import { Button } from '@/components/ui/button';
import {
  Card,
  CardHeader,
  CardTitle,
  CardDescription,
  CardContent,
} from '@/components/ui/card';
import {
  Table,
  TableHeader,
  TableBody,
  TableRow,
  TableHead,
  TableCell,
} from '@/components/ui/table';
import { TablePagination } from '@/components/ui/table-pagination';

interface DomainDonutProps {
  regency: PhenomenonMatrixRow | undefined;
  isPrint?: boolean;
}

export function DomainDonut({ regency, isPrint = false }: DomainDonutProps) {
  const colors = useChartColors();
  const [showTable, setShowTable] = useState(false);

  const data = useMemo(() => {
    return buildDomainComposition(regency, colors.domains);
  }, [regency, colors.domains]);

  const totalReports = useMemo(() => {
    return data.reduce((acc, d) => acc + d.count, 0);
  }, [data]);

  const pager = usePagination(data, { disabled: isPrint });

  const isEmpty = totalReports === 0;

  return (
    <Card
      role="img"
      aria-label="Grafik Donat Komposisi 6 Domain Fenomena Pertanian Kabupaten Jember"
      className="flex flex-col rounded-xl border-garis bg-panel text-foreground shadow-sm"
    >
      <CardHeader className="flex flex-col space-y-0 border-b border-garis p-3.5">
        <div className="flex items-center justify-between gap-2">
          <div>
            <CardTitle className="text-sm font-bold leading-normal text-foreground">
              Komposisi 6 Domain Fenomena
            </CardTitle>
            <CardDescription className="text-[11px] text-muted-foreground">
              Distribusi laporan: OPT, Irigasi, Pupuk, Panen, Cuaca, dan Alsintan.
            </CardDescription>
          </div>
          <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={() => setShowTable((prev) => !prev)}
            title="Alihkan tampilan grafik / tabel data"
            className="h-auto gap-1.5 rounded-lg border-garis bg-panel2 px-2.5 py-1 text-xs font-semibold text-tinta3 hover:bg-panel2 hover:text-tinta"
          >
            {showTable ? <PieIcon size={13} aria-hidden="true" /> : <TableIcon size={13} aria-hidden="true" />}
            <span>{showTable ? 'Grafik' : 'Tabel'}</span>
          </Button>
        </div>
      </CardHeader>

      <CardContent className="p-4">
        {isEmpty ? (
          <div className="flex h-64 flex-col items-center justify-center rounded-lg border border-dashed border-border bg-muted/40 p-4 text-center">
            <Info size={28} className="mb-2 text-muted-foreground" aria-hidden="true" />
            <p className="text-xs font-semibold text-foreground">Belum Ada Data Laporan Domain</p>
            <p className="mt-1 max-w-xs text-[11px] text-muted-foreground">
              Tidak ada laporan terverifikasi pada periode dan komoditas yang dipilih.
            </p>
          </div>
        ) : showTable ? (
          <>
            <Table className="w-full text-left text-xs">
              <TableHeader className="bg-panel2 text-[10px] font-bold uppercase tracking-wider text-tinta3 [&_tr]:border-0">
                <TableRow className="border-0 hover:bg-transparent">
                  <TableHead className="h-auto px-3 py-2">Domain</TableHead>
                  <TableHead className="h-auto px-3 py-2 text-right">Laporan</TableHead>
                  <TableHead className="h-auto px-3 py-2 text-right">Pangsa (%)</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody className="divide-y divide-garis [&_tr]:border-0">
                {pager.pageRows.map((item) => (
                  <TableRow key={item.code} className="border-0 hover:bg-muted/50">
                    <TableCell className="flex items-center gap-2 px-3 py-2 font-medium text-foreground">
                      <span className="h-2.5 w-2.5 rounded-full" style={{ backgroundColor: item.color }} />
                      {item.name}
                    </TableCell>
                    <TableCell className="px-3 py-2 text-right font-mono tabular-nums">
                      {item.isSuppressed ? '<3' : item.count}
                    </TableCell>
                    <TableCell className="px-3 py-2 text-right font-mono tabular-nums">
                      {totalReports > 0 ? `${Math.round((item.count / totalReports) * 1000) / 10}%` : '0%'}
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
            {!isPrint && pager.total > 0 && (
              <TablePagination
                page={pager.page}
                pageCount={pager.pageCount}
                total={pager.total}
                pageSize={pager.pageSize}
                onPageChange={pager.setPage}
                onPageSizeChange={pager.setPageSize}
                itemLabel="baris"
              />
            )}
          </>
        ) : (
          <div className="grid grid-cols-1 sm:grid-cols-12 items-center gap-3">
            <div className="sm:col-span-7 h-64 w-full">
              <ResponsiveContainer width="100%" height="100%">
                <PieChart>
                  <Tooltip
                    content={({ active, payload }) => {
                      if (!active || !payload?.length) return null;
                      const item = payload[0].payload as (typeof data)[0];
                      const pct = totalReports > 0 ? Math.round((item.count / totalReports) * 1000) / 10 : 0;
                      return (
                        <div
                          className="rounded-lg border px-2.5 py-1.5 shadow-md text-xs font-medium"
                          style={{
                            backgroundColor: colors.panel,
                            borderColor: colors.border,
                            color: colors.text,
                          }}
                        >
                          <div className="flex items-center gap-1.5 font-bold">
                            <span className="h-2 w-2 rounded-full" style={{ backgroundColor: item.color }} />
                            <span>{item.name}</span>
                          </div>
                          <p className="mt-1 font-mono text-[11px] text-muted-foreground">
                            {item.isSuppressed ? '<3 (tersupresi)' : `${item.count} laporan (${pct}%)`}
                          </p>
                        </div>
                      );
                    }}
                  />
                  <Pie
                    data={data}
                    dataKey="count"
                    nameKey="name"
                    cx="50%"
                    cy="50%"
                    innerRadius={55}
                    outerRadius={85}
                    paddingAngle={3}
                    isAnimationActive={!isPrint}
                  >
                    {data.map((entry) => (
                      <Cell key={`cell-${entry.code}`} fill={entry.color} />
                    ))}
                  </Pie>
                </PieChart>
              </ResponsiveContainer>
            </div>

            {/* Custom accessible legend */}
            <div className="sm:col-span-5 flex flex-col justify-center space-y-2 text-xs">
              {data.map((item) => {
                const pct = totalReports > 0 ? Math.round((item.count / totalReports) * 100) : 0;
                return (
                  <div key={item.code} className="flex items-center justify-between">
                    <span className="flex items-center gap-2 text-muted-foreground">
                      <span className="h-2.5 w-2.5 rounded-full shrink-0" style={{ backgroundColor: item.color }} />
                      <span>{item.name}</span>
                    </span>
                    <span className="font-mono text-foreground font-semibold">
                      {item.isSuppressed ? '<3' : item.count} <span className="text-[10px] text-muted-foreground font-normal">({pct}%)</span>
                    </span>
                  </div>
                );
              })}
            </div>
          </div>
        )}
      </CardContent>
    </Card>
  );
}
