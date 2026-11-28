import { ChevronLeft, ChevronRight, History, Loader2, Search, ShieldAlert } from 'lucide-react';
import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { EmptyState } from '../components/EmptyState';
import { Alert } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { cn } from '@/lib/utils';
import { listAuditLogs } from '../lib/api';
import { useAuth } from '../lib/auth';

const CATEGORIES = ['all', 'auth', 'users', 'reports', 'opts'] as const;

function formatDateTime(value: string | null | undefined): string {
  if (!value) return '—';
  return new Intl.DateTimeFormat('id-ID', {
    day: 'numeric', month: 'short', year: 'numeric',
    hour: '2-digit', minute: '2-digit',
  }).format(new Date(value));
}

export function AuditLogsPage() {
  const { hasPermission } = useAuth();
  const [category, setCategory] = useState<(typeof CATEGORIES)[number]>('all');
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);

  const query = useQuery({
    queryKey: ['audit-logs', { category, search, page }],
    queryFn: () => listAuditLogs({
      log_name: category === 'all' ? undefined : category,
      search: search.trim() || undefined,
      per_page: 15,
      page,
    }),
    placeholderData: (previous) => previous,
    enabled: hasPermission('audit.view'),
  });

  const logs = query.data?.data ?? [];
  const meta = query.data?.meta;

  if (!hasPermission('audit.view')) {
    return (
      <div className="space-y-4">
        <h1 className="font-display text-2xl font-semibold tracking-tight text-foreground">Audit Log Sistem</h1>
        <Alert variant="destructive" className="rounded-md border border-chip-ditolak-bg bg-chip-ditolak-bg/40 px-4 py-3 text-sm font-semibold text-chip-ditolak-fg">
          Anda tidak memiliki hak akses ke halaman ini.
        </Alert>
      </div>
    );
  }

  return (
    <div className="space-y-4">
      <div>
        <h1 className="font-display text-2xl font-semibold tracking-tight text-foreground">Audit Log Sistem</h1>
        <p className="mt-0.5 text-xs text-muted-foreground">
          {meta ? `${meta.total} aktivitas tercatat` : 'Memuat…'} · Jejak login, pengguna, dan siklus laporan.
        </p>
      </div>

      <div className="-mx-1 flex flex-wrap items-center gap-1.5 px-1 pb-1">
        {CATEGORIES.map((item) => (
          <Button
            key={item}
            type="button"
            onClick={() => { setCategory(item); setPage(1); }}
            className={`min-h-10 rounded-full border px-4 text-xs font-bold capitalize transition-colors ${
              category === item
                ? 'border-cta bg-primary text-primary-foreground'
                : 'border-border bg-card text-muted-foreground hover:text-foreground'
            }`}
          >
            {item === 'all' ? 'Semua' : item}
          </Button>
        ))}
        <Label className="relative ml-auto block">
          <span className="sr-only">Cari aktivitas</span>
          <Search size={16} className="absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
          <Input
            type="search"
            value={search}
            onChange={(e) => { setSearch(e.target.value); setPage(1); }}
            placeholder="Cari deskripsi aktivitas…"
            className="min-h-11 w-64 rounded-md border border-border bg-card py-2 pl-9 pr-3 text-sm text-foreground placeholder:text-muted-foreground focus:outline-none focus:ring-2 focus:ring-ring"
          />
        </Label>
      </div>

      <Card className="rounded-xl border border-border bg-card shadow-sm">
        <CardContent className="p-0">
        {query.isLoading ? (
          <div className="flex h-48 items-center justify-center">
            <Loader2 size={28} className="animate-spin text-muted-foreground" aria-hidden="true" />
          </div>
        ) : logs.length === 0 ? (
          <div className="p-4">
            <EmptyState
              icon={History}
              title="Belum ada aktivitas"
              description="Tidak ada aktivitas yang cocok dengan filter ini."
            />
          </div>
        ) : (
          <div className="overflow-x-auto">
            <Table className="w-full min-w-[820px] text-left text-sm">
              <TableHeader className="bg-muted text-[11px] uppercase tracking-wider text-muted-foreground">
                <TableRow>
                  <TableHead className="px-4 py-3 font-semibold">Waktu</TableHead>
                  <TableHead className="px-4 py-3 font-semibold">Pelaku</TableHead>
                  <TableHead className="px-4 py-3 font-semibold">Kategori</TableHead>
                  <TableHead className="px-4 py-3 font-semibold">Event</TableHead>
                  <TableHead className="px-4 py-3 font-semibold">Deskripsi</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody className="divide-y divide-border">
                {logs.map((log) => (
                  <TableRow key={log.id} className="transition-colors hover:bg-muted/60">
                    <TableCell className="whitespace-nowrap px-4 py-3 text-xs text-muted-foreground">{formatDateTime(log.created_at)}</TableCell>
                    <TableCell className="px-4 py-3">
                      <p className="font-semibold text-foreground">{log.causer?.name ?? 'Sistem'}</p>
                      <p className="text-[11px] text-muted-foreground">{log.causer?.email ?? '—'}</p>
                    </TableCell>
                    <TableCell className="px-4 py-3 text-xs font-semibold text-muted-foreground">{log.log_name ?? '—'}</TableCell>
                    <TableCell className="px-4 py-3">
                      <Badge variant="outline" className={cn('rounded-full border-kpi-blue-bg bg-kpi-blue-bg/40 px-2 py-0.5 text-[10px] font-bold text-kpi-blue-fg')}>
                        {log.event ?? '—'}
                      </Badge>
                    </TableCell>
                    <TableCell className="px-4 py-3 text-xs text-muted-foreground">{log.description}</TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>
        )}
        </CardContent>
      </Card>

      {meta && meta.last_page > 1 && (
        <div className="flex items-center justify-between gap-3">
          <Button
            type="button"
            disabled={page <= 1}
            onClick={() => setPage((p) => Math.max(1, p - 1))}
            className="inline-flex min-h-11 items-center gap-1 rounded-md border border-border bg-card px-4 text-sm font-semibold text-muted-foreground disabled:opacity-40"
          >
            <ChevronLeft size={16} aria-hidden="true" /> Sebelumnya
          </Button>
          <p className="text-xs font-medium text-muted-foreground">
            Halaman {meta.current_page} dari {meta.last_page} · {meta.total} aktivitas
          </p>
          <Button
            type="button"
            disabled={page >= meta.last_page}
            onClick={() => setPage((p) => p + 1)}
            className="inline-flex min-h-11 items-center gap-1 rounded-md border border-border bg-card px-4 text-sm font-semibold text-muted-foreground disabled:opacity-40"
          >
            Berikutnya <ChevronRight size={16} aria-hidden="true" />
          </Button>
        </div>
      )}

      <p className="flex items-center gap-1.5 text-[11px] text-muted-foreground">
        <ShieldAlert size={12} aria-hidden="true" /> Data audit hanya dapat dilihat oleh administrator dan auditor.
      </p>
    </div>
  );
}
