import { createContext, useContext, type ReactNode } from 'react';
import { readXsrfToken } from '../lib/api';
import { useAuth } from '../lib/auth';
import { useOfflineReports } from './use-offline-reports';

/**
 * Konteks sinkronisasi laporan offline yang dipakai bersama oleh tampilan desktop (AppShell)
 * dan tampilan mobile petugas (MobileShell). Cukup satu provider per shell.
 */
export type FieldSync = ReturnType<typeof useOfflineReports>;

const FieldSyncContext = createContext<FieldSync | null>(null);

export function useFieldSync(): FieldSync {
  const ctx = useContext(FieldSyncContext);
  if (!ctx) throw new Error('useFieldSync must be used within FieldSyncProvider');
  return ctx;
}

export function FieldSyncProvider({ children }: { children: ReactNode }) {
  const { user } = useAuth();
  const sync = useOfflineReports({
    endpoint: '/api/reports',
    ownerId: String(user?.id ?? 'anonymous'),
    getSession: async (): Promise<{ ownerId: string; headers: Record<string, string> } | null> => {
      if (!user) return null;
      const xsrf = readXsrfToken();
      const headers: Record<string, string> = xsrf ? { 'X-XSRF-TOKEN': xsrf } : {};
      return { ownerId: String(user.id), headers };
    },
  });
  return <FieldSyncContext.Provider value={sync}>{children}</FieldSyncContext.Provider>;
}
