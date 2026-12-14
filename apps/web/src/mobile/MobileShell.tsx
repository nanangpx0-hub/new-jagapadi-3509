import { useEffect, useState } from 'react';
import { Link, Navigate, Outlet, useLocation } from 'react-router-dom';
import {
  CircleUserRound,
  FileText,
  House,
  Loader2,
  PlusCircle,
  Sprout,
  UploadCloud,
  WifiOff,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import { useAuth } from '../lib/auth';
import { FieldSyncProvider, useFieldSync } from '../offline/field-sync';
import { listOutbox } from '../offline/database';

type NavKey = 'home' | 'reports' | 'new' | 'outbox' | 'account';

function isActive(pathname: string, key: NavKey): boolean {
  if (key === 'home') return pathname === '/m' || pathname === '/m/';
  if (key === 'new') return pathname === '/m/laporan/baru' || pathname.startsWith('/m/laporan/baru/');
  if (key === 'reports') {
    if (pathname === '/m/laporan/baru' || pathname.startsWith('/m/laporan/baru/')) return false;
    return pathname === '/m/laporan' || pathname.startsWith('/m/laporan/');
  }
  if (key === 'outbox') return pathname === '/m/antrian' || pathname.startsWith('/m/antrian/');
  if (key === 'account') return pathname === '/m/akun' || pathname.startsWith('/m/akun/');
  return false;
}

function ConnectionIndicator() {
  const { online, syncing } = useFieldSync();
  return (
    <div
      className={cn(
        'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[11px] font-semibold',
        online
          ? 'border-chip-verifikasi-bg bg-chip-verifikasi-bg/40 text-chip-verifikasi-fg'
          : 'border-chip-warn-bg bg-chip-warn-bg/40 text-chip-warn-fg',
      )}
      aria-live="polite"
      aria-label={online ? 'Status koneksi: online' : 'Status koneksi: offline'}
    >
      {syncing ? (
        <Loader2 size={13} className="animate-spin" aria-hidden="true" />
      ) : online ? (
        <span className="h-2 w-2 rounded-full bg-kpi-ok-fg" aria-hidden="true" />
      ) : (
        <WifiOff size={13} aria-hidden="true" />
      )}
      <span>{online ? 'Online' : 'Offline'}</span>
      {syncing ? <span className="sr-only">Sedang menyinkronkan</span> : null}
    </div>
  );
}

function OutboxBadge() {
  const { revision } = useFieldSync();
  const { user } = useAuth();
  const [count, setCount] = useState(0);

  useEffect(() => {
    let cancelled = false;
    const ownerId = String(user?.id ?? '');
    if (!ownerId) {
      setCount(0);
      return;
    }
    void listOutbox(ownerId)
      .then((items) => {
        if (cancelled) return;
        setCount(items.filter((item) => item.sync_status !== 'synced').length);
      })
      .catch(() => {
        if (!cancelled) setCount(0);
      });
    return () => {
      cancelled = true;
    };
  }, [revision, user?.id]);

  if (count <= 0) return null;
  return (
    <span className="absolute -right-1.5 -top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-chip-warn-fg px-1 text-[9px] font-bold text-white">
      {count > 9 ? '9+' : count}
    </span>
  );
}

function MobileShellInner() {
  const { pathname } = useLocation();

  return (
    <div className="min-h-screen bg-latar text-tinta">
      <header className="sticky top-0 z-30 border-b border-garis bg-panel/95 backdrop-blur">
        <div className="mx-auto flex h-14 max-w-md items-center justify-between gap-3 px-4">
          <div className="flex items-center gap-2.5">
            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-md bg-padi/20 text-cta">
              <Sprout size={20} strokeWidth={2} aria-hidden="true" />
            </span>
            <span className="block">
              <span className="block font-display text-base font-bold leading-5 tracking-tight text-tinta">
                JAGAPADI
              </span>
              <span className="block text-[10px] font-medium text-tinta3">Lapangan</span>
            </span>
          </div>
          <ConnectionIndicator />
        </div>
      </header>

      <main className="mx-auto w-full max-w-md px-4 pb-28 pt-4">
        <Outlet />
      </main>

      <nav
        aria-label="Navigasi mobile lapangan"
        className="fixed inset-x-0 bottom-0 z-30 border-t border-garis bg-panel pb-[env(safe-area-inset-bottom)]"
      >
        <div className="mx-auto grid max-w-md grid-cols-5">
          <Link
            to="/m"
            aria-label="Beranda"
            aria-current={isActive(pathname, 'home') ? 'page' : undefined}
            className={cn(
              'flex min-h-14 flex-col items-center justify-center gap-0.5 px-1 py-2 text-[11px] font-semibold transition-colors',
              isActive(pathname, 'home') ? 'text-cta' : 'text-tinta3',
            )}
          >
            <House size={22} strokeWidth={2} aria-hidden="true" />
            <span>Beranda</span>
          </Link>

          <Link
            to="/m/laporan"
            aria-label="Laporan"
            aria-current={isActive(pathname, 'reports') ? 'page' : undefined}
            className={cn(
              'flex min-h-14 flex-col items-center justify-center gap-0.5 px-1 py-2 text-[11px] font-semibold transition-colors',
              isActive(pathname, 'reports') ? 'text-cta' : 'text-tinta3',
            )}
          >
            <FileText size={22} strokeWidth={2} aria-hidden="true" />
            <span>Laporan</span>
          </Link>

          <Link
            to="/m/laporan/baru"
            aria-label="Buat laporan baru"
            aria-current={isActive(pathname, 'new') ? 'page' : undefined}
            className="group flex min-h-14 flex-col items-center justify-center gap-0.5 px-1 py-2"
          >
            <span className="flex h-11 w-11 items-center justify-center rounded-full bg-cta text-ctafg shadow-pop transition-transform group-active:scale-95">
              <PlusCircle size={22} strokeWidth={2.25} aria-hidden="true" />
            </span>
            <span className={cn('text-[11px] font-semibold', isActive(pathname, 'new') ? 'text-cta' : 'text-tinta2')}>
              Lapor
            </span>
          </Link>

          <Link
            to="/m/antrian"
            aria-label="Antrian"
            aria-current={isActive(pathname, 'outbox') ? 'page' : undefined}
            className={cn(
              'flex min-h-14 flex-col items-center justify-center gap-0.5 px-1 py-2 text-[11px] font-semibold transition-colors',
              isActive(pathname, 'outbox') ? 'text-cta' : 'text-tinta3',
            )}
          >
            <span className="relative">
              <UploadCloud size={22} strokeWidth={2} aria-hidden="true" />
              <OutboxBadge />
            </span>
            <span>Antrian</span>
          </Link>

          <Link
            to="/m/akun"
            aria-label="Akun"
            aria-current={isActive(pathname, 'account') ? 'page' : undefined}
            className={cn(
              'flex min-h-14 flex-col items-center justify-center gap-0.5 px-1 py-2 text-[11px] font-semibold transition-colors',
              isActive(pathname, 'account') ? 'text-cta' : 'text-tinta3',
            )}
          >
            <CircleUserRound size={22} strokeWidth={2} aria-hidden="true" />
            <span>Akun</span>
          </Link>
        </div>
      </nav>
    </div>
  );
}

export function MobileShell() {
  const { isAuthenticated, user, hasPermission } = useAuth();

  if (!isAuthenticated) return <Navigate to="/login" replace />;
  if (user?.must_change_password) return <Navigate to="/akun" replace />;
  if (!hasPermission('reports.create')) return <Navigate to="/" replace />;

  return (
    <FieldSyncProvider>
      <MobileShellInner />
    </FieldSyncProvider>
  );
}
