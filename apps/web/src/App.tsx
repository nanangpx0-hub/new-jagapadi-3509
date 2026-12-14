import React, { lazy, Suspense, useState } from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import { AppShell } from './components/AppShell';
import { AuthProvider, useAuth } from './lib/auth';
import { ThemeProvider } from './lib/theme';
import { AkunPage } from './pages/AkunPage';
import { AuditLogsPage } from './pages/AuditLogsPage';
import { HomePage } from './pages/HomePage';
import { LoginPage } from './pages/LoginPage';
import { MapPage } from './pages/MapPage';
import { OptsPage } from './pages/OptsPage';
import { ReferenceImportPage } from './pages/ReferenceImportPage';
import { ReportDetailPage } from './pages/ReportDetailPage';
import { ReportEditPage } from './pages/ReportEditPage';
import { ReportNewPage } from './pages/ReportNewPage';
import { ReportsPage } from './pages/ReportsPage';
import { StatusPage } from './pages/StatusPage';
import { UsersPage } from './pages/UsersPage';
import { WilayahPage } from './pages/WilayahPage';
import { MobileShell } from './mobile/MobileShell';
import { MobileHomePage } from './mobile/MobileHomePage';
import { MobileReportsPage } from './mobile/MobileReportsPage';
import { MobileReportDetailPage } from './mobile/MobileReportDetailPage';
import { MobileReportNewPage } from './mobile/MobileReportNewPage';
import { MobileReportEditPage } from './mobile/MobileReportEditPage';
import { MobileOutboxPage } from './mobile/MobileOutboxPage';
import { MobileAccountPage } from './mobile/MobileAccountPage';
import { Sprout, Loader2 } from 'lucide-react';
import { Button } from '@/components/ui/button';

const PhenomenaPage = lazy(() => import('./pages/PhenomenaPage'));
const PhenomenaPrintPage = lazy(() => import('./pages/PhenomenaPrintPage'));
const ExternalDataPage = lazy(() => import('./pages/ExternalDataPage'));
const StrategicDataPage = lazy(() => import('./pages/StrategicDataPage'));

function RequireAuth({ children }: { children: React.ReactNode }) {
  const { isAuthenticated } = useAuth();
  if (!isAuthenticated) {
    return <Navigate to="/login" replace />;
  }
  return <>{children}</>;
}

/**
 * Guard level-route: halaman admin tidak bisa dibuka lewat URL langsung bila pengguna
 * tidak punya permission/role yang sama dengan syarat menu di AppShell.
 * (Backend tetap menjadi penegak utama; ini mencegah UI kosong/eror bagi pengguna.)
 */
const NON_PETUGAS_ROLES = ['superadmin', 'admin', 'operator', 'statistisi', 'viewer'];

function RequireAccess({
  permission,
  roles,
  children,
}: {
  permission?: string;
  roles?: string[];
  children: React.ReactNode;
}) {
  const { user, hasPermission } = useAuth();
  const allowedByPermission = !permission || hasPermission(permission);
  const allowedByRole = !roles || (!!user && roles.some((role) => user.roles.includes(role)));
  if (!allowedByPermission || !allowedByRole) {
    return <Navigate to="/" replace />;
  }
  return <>{children}</>;
}

function PageLoader() {
  return (
    <div className="flex h-64 items-center justify-center">
      <Loader2 size={32} className="animate-spin text-tinta3" />
    </div>
  );
}

function NotFound() {
  return (
    <div className="flex flex-col items-center justify-center gap-3 py-20 text-center">
      <Sprout size={40} className="text-tinta3" aria-hidden="true" />
      <h1 className="font-display text-2xl font-bold text-tinta">Halaman tidak ditemukan</h1>
      <p className="max-w-sm text-sm text-tinta2">Alamat yang Anda buka tidak tersedia. Periksa kembali tautan Anda.</p>
      <Button asChild className="mt-2 inline-flex min-h-11 items-center rounded-md bg-cta px-5 text-sm font-bold text-ctafg hover:bg-cta/90">
        <a href="/">Kembali ke Beranda</a>
      </Button>
    </div>
  );
}

export default function App() {
  const [client] = useState(
    () =>
      new QueryClient({
        defaultOptions: {
          queries: { retry: 1, staleTime: 30_000, refetchOnWindowFocus: false },
        },
      }),
  );

  return (
    <QueryClientProvider client={client}>
      <ThemeProvider>
        <AuthProvider>
          <BrowserRouter>
            <Routes>
              <Route path="/login" element={<LoginPage />} />
              <Route
                path="/fenomena/cetak"
                element={
                  <RequireAuth>
                    <Suspense fallback={<PageLoader />}>
                      <PhenomenaPrintPage />
                    </Suspense>
                  </RequireAuth>
                }
              />
              {/* Tampilan mobile petugas lapangan (PWA). MobileShell menjaga login & permission reports.create. */}
              <Route path="/m" element={<MobileShell />}>
                <Route index element={<MobileHomePage />} />
                <Route path="laporan" element={<MobileReportsPage />} />
                <Route path="laporan/baru" element={<MobileReportNewPage />} />
                <Route path="laporan/:id" element={<MobileReportDetailPage />} />
                <Route path="laporan/:id/edit" element={<MobileReportEditPage />} />
                <Route path="antrian" element={<MobileOutboxPage />} />
                <Route path="akun" element={<MobileAccountPage />} />
                <Route path="*" element={<Navigate to="/m" replace />} />
              </Route>
              <Route element={<AppShell />}>
                <Route path="/" element={<HomePage />} />
                <Route path="/reports" element={<ReportsPage />} />
                <Route
                  path="/reports/new"
                  element={
                    <RequireAccess permission="reports.create">
                      <ReportNewPage />
                    </RequireAccess>
                  }
                />
                <Route path="/reports/:id" element={<ReportDetailPage />} />
                <Route path="/reports/:id/edit" element={<ReportEditPage />} />
                <Route
                  path="/wilayah"
                  element={
                    <RequireAccess roles={NON_PETUGAS_ROLES}>
                      <WilayahPage />
                    </RequireAccess>
                  }
                />
                <Route path="/opts" element={<OptsPage />} />
                <Route
                  path="/users"
                  element={
                    <RequireAccess permission="users.manage">
                      <UsersPage />
                    </RequireAccess>
                  }
                />
                <Route path="/peta" element={<MapPage />} />
                <Route
                  path="/fenomena"
                  element={
                    <Suspense fallback={<PageLoader />}>
                      <PhenomenaPage />
                    </Suspense>
                  }
                />
                <Route
                  path="/harga-iklim"
                  element={
                    <RequireAccess permission="reference-data.view" roles={NON_PETUGAS_ROLES}>
                      <Suspense fallback={<PageLoader />}>
                        <ExternalDataPage />
                      </Suspense>
                    </RequireAccess>
                  }
                />
                <Route
                  path="/data-strategis"
                  element={
                    <RequireAccess permission="reference-data.view" roles={NON_PETUGAS_ROLES}>
                      <Suspense fallback={<PageLoader />}>
                        <StrategicDataPage />
                      </Suspense>
                    </RequireAccess>
                  }
                />
                <Route
                  path="/referensi/import"
                  element={
                    <RequireAccess permission="reference-data.manage">
                      <ReferenceImportPage />
                    </RequireAccess>
                  }
                />
                <Route
                  path="/audit-logs"
                  element={
                    <RequireAccess permission="audit.view">
                      <AuditLogsPage />
                    </RequireAccess>
                  }
                />
                <Route
                  path="/status"
                  element={
                    <RequireAccess roles={['superadmin', 'admin', 'operator']}>
                      <StatusPage />
                    </RequireAccess>
                  }
                />
                <Route path="/akun" element={<AkunPage />} />
                <Route path="*" element={<NotFound />} />
              </Route>
              <Route path="*" element={<Navigate to="/" replace />} />
            </Routes>
          </BrowserRouter>
        </AuthProvider>
      </ThemeProvider>
    </QueryClientProvider>
  );
}
