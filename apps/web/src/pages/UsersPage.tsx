import {
  Loader2,
  Plus,
  Search,
  Trash2,
  UserCog,
  X,
} from 'lucide-react';
import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { EmptyState } from '../components/EmptyState';
import { Alert } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SelectField } from '@/components/ui/select-field';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { TablePagination } from '@/components/ui/table-pagination';
import {
  createUser,
  deleteUser,
  listDistricts,
  listUsers,
  resetUserPassword,
  toggleUserStatus,
  updateUser,
  type UserItem,
} from '../lib/api';
import { useAuth } from '../lib/auth';
import type { Institution } from '../lib/types';

const ROLES = ['superadmin', 'admin', 'operator', 'statistisi', 'petugas', 'viewer'];

const INSTITUTION_OPTIONS: Array<{ value: 'all' | Institution; label: string }> = [
  { value: 'all', label: 'Semua instansi' },
  { value: 'bps', label: 'BPS' },
  { value: 'dinas_tphp', label: 'Dinas TPHP' },
];

const INSTITUTION_LABEL: Record<Institution, string> = {
  bps: 'BPS',
  dinas_tphp: 'Dinas TPHP',
};

function formatDateId(value: string | null): string {
  if (!value) return '—';
  return new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(value));
}

export function UsersPage() {
  const { hasPermission, hasRole } = useAuth();
  const isSuperAdmin = hasRole('superadmin');
  const queryClient = useQueryClient();

  const [roleFilter, setRoleFilter] = useState<string>('all');
  const [institutionFilter, setInstitutionFilter] = useState<'all' | Institution>('all');
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(10);
  const [modal, setModal] = useState<{ mode: 'create' | 'edit'; user?: UserItem } | null>(null);
  const [formError, setFormError] = useState<string | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);
  const [tempPassword, setTempPassword] = useState<{ name: string; password: string } | null>(null);
  const [busy, setBusy] = useState(false);

  const query = useQuery({
    queryKey: ['users', { role: roleFilter, institution: institutionFilter, search, page, per_page: perPage }],
    queryFn: () =>
      listUsers({
        role: roleFilter === 'all' ? undefined : roleFilter,
        institution: institutionFilter === 'all' ? undefined : institutionFilter,
        search: search.trim() || undefined,
        page,
        per_page: perPage,
      }),
    placeholderData: (previous) => previous,
    enabled: hasPermission('users.manage'),
  });
  const users = query.data?.data ?? [];
  const meta = query.data?.meta;
  const districtsQuery = useQuery({ queryKey: ['districts'], queryFn: listDistricts });
  const districts = districtsQuery.data ?? [];

  const toggleMutation = useMutation({
    mutationFn: (id: number) => toggleUserStatus(id),
    onSuccess: () => {
      setActionError(null);
      void queryClient.invalidateQueries({ queryKey: ['users'] });
    },
    onError: (err) => {
      setActionError(err instanceof Error ? err.message : 'Gagal mengubah status pengguna.');
    },
  });
  const deleteMutation = useMutation({
    mutationFn: (id: number) => deleteUser(id),
    onSuccess: () => {
      setActionError(null);
      void queryClient.invalidateQueries({ queryKey: ['users'] });
    },
    onError: (err) => {
      setActionError(err instanceof Error ? err.message : 'Gagal menghapus pengguna.');
    },
  });
  const resetMutation = useMutation({
    mutationFn: (target: { id: number; name: string }) => resetUserPassword(target.id),
    onSuccess: (password, target) => {
      setActionError(null);
      setTempPassword({ name: target.name, password });
      void queryClient.invalidateQueries({ queryKey: ['users'] });
    },
    onError: (err) => {
      setActionError(err instanceof Error ? err.message : 'Gagal mereset kata sandi pengguna.');
    },
  });

  const invalidate = () => void queryClient.invalidateQueries({ queryKey: ['users'] });

  const handleSave = async (payload: {
    name: string;
    email: string;
    phone: string | null;
    nip: string | null;
    password: string;
    role: string;
    assigned_district_id: number | null;
    institution: Institution;
    editId?: number;
  }) => {
    setFormError(null);
    setBusy(true);
    try {
      if (payload.editId) {
        await updateUser(payload.editId, {
          name: payload.name,
          email: payload.email,
          phone: payload.phone,
          nip: payload.nip,
          role: payload.role,
          assigned_district_id: payload.assigned_district_id,
          institution: payload.institution,
        });
      } else {
        await createUser({
          name: payload.name,
          email: payload.email,
          phone: payload.phone,
          nip: payload.nip,
          password: payload.password,
          role: payload.role,
          assigned_district_id: payload.assigned_district_id,
          institution: payload.institution,
        });
      }
      setModal(null);
      invalidate();
    } catch (err) {
      setFormError(err instanceof Error ? err.message : 'Gagal menyimpan pengguna.');
    } finally {
      setBusy(false);
    }
  };

  if (!hasPermission('users.manage')) {
    return (
      <div className="space-y-4">
        <h1 className="font-display text-2xl font-semibold tracking-tight text-foreground">Manajemen Pengguna</h1>
        <Alert variant="destructive" className="rounded-md border border-chip-ditolak-bg bg-chip-ditolak-bg/40 px-4 py-3 text-sm font-semibold text-chip-ditolak-fg">
          Anda tidak memiliki hak akses ke halaman ini.
        </Alert>
      </div>
    );
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="font-display text-2xl font-semibold tracking-tight text-foreground">Manajemen Pengguna</h1>
          <p className="mt-0.5 text-xs text-muted-foreground">
            {meta ? `${meta.total} akun terdaftar` : 'Memuat…'}
          </p>
        </div>
        <Button
          type="button"
          onClick={() => {
            setFormError(null);
            setModal({ mode: 'create' });
          }}
          className="inline-flex min-h-11 items-center gap-2 rounded-md bg-primary px-4 text-sm font-bold text-primary-foreground shadow-pop transition-colors hover:bg-primary/90"
        >
          <Plus size={17} aria-hidden="true" />
          Tambah Pengguna
        </Button>
      </div>

      {/* Filter */}
      <div className="-mx-1 flex flex-wrap items-center gap-1.5 px-1 pb-1">
        {['all', ...ROLES].map((role) => {
          const active = roleFilter === role;
          const label = role === 'all' ? 'Semua' : role;
          return (
            <Button
              key={role}
              onClick={() => {
                setRoleFilter(role);
                setPage(1);
              }}
              className={`min-h-10 rounded-full border px-4 text-xs font-bold capitalize transition-colors ${
                active ? 'border-primary bg-primary text-primary-foreground' : 'border-border bg-card text-muted-foreground hover:text-foreground'
              }`}
            >
              {label}
            </Button>
          );
        })}
        <Label className="block">
          <span className="sr-only">Filter instansi</span>
          <SelectField
            aria-label="Filter instansi"
            value={institutionFilter}
            onChange={(e) => {
              setInstitutionFilter(e.target.value as 'all' | Institution);
              setPage(1);
            }}
            className="min-h-11 rounded-md border border-border bg-card px-3 text-xs font-semibold text-muted-foreground focus:outline-none focus:ring-2 focus:ring-ring"
          >
            {INSTITUTION_OPTIONS.map((item) => (
              <option key={item.value} value={item.value}>
                {item.label}
              </option>
            ))}
          </SelectField>
        </Label>
        <Label className="relative ml-auto block">
          <span className="sr-only">Cari pengguna</span>
          <Search size={16} className="absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
          <Input
            type="search"
            value={search}
            onChange={(e) => {
              setSearch(e.target.value);
              setPage(1);
            }}
            placeholder="Cari nama / email / NIP…"
            className="min-h-11 w-56 rounded-md border border-border bg-card py-2 pl-9 pr-3 text-sm text-foreground placeholder:text-muted-foreground focus:outline-none focus:ring-2 focus:ring-ring"
          />
        </Label>
      </div>

      {tempPassword && (
        <Alert className="flex items-center justify-between gap-3 rounded-md border border-border bg-muted px-4 py-3 text-sm">
          <span>
            Sandi sementara <strong>{tempPassword.name}</strong>:{' '}
            <code className="select-all rounded bg-card px-2 py-0.5 font-mono">{tempPassword.password}</code>{' '}
            — sampaikan secara pribadi; hanya ditampilkan sekali.
          </span>
          <Button
            type="button"
            onClick={() => setTempPassword(null)}
            aria-label="Tutup sandi sementara"
            className="flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-muted-foreground hover:bg-card"
          >
            <X size={16} aria-hidden="true" />
          </Button>
        </Alert>
      )}

      {actionError && (
        <Alert variant="destructive" className="flex items-center justify-between gap-3 rounded-md border border-chip-ditolak-bg bg-chip-ditolak-bg/40 px-4 py-3 text-sm font-semibold text-chip-ditolak-fg">
          <span>{actionError}</span>
          <Button
            type="button"
            onClick={() => setActionError(null)}
            aria-label="Tutup pesan error"
            className="flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-chip-ditolak-fg/80 transition-colors hover:bg-chip-ditolak-bg/60 hover:text-chip-ditolak-fg"
          >
            <X size={16} aria-hidden="true" />
          </Button>
        </Alert>
      )}

      {query.isLoading ? (
        <div className="flex h-48 items-center justify-center">
          <Loader2 size={28} className="animate-spin text-muted-foreground" aria-hidden="true" />
        </div>
      ) : query.isError ? (
        <Alert variant="destructive" className="rounded-md border border-chip-ditolak-bg bg-chip-ditolak-bg/40 px-4 py-3 text-sm font-semibold text-chip-ditolak-fg">
          Gagal memuat daftar pengguna.
        </Alert>
      ) : users.length === 0 ? (
        <EmptyState
          icon={UserCog}
          title="Tidak ada pengguna"
          description="Tidak ada akun yang cocok dengan filter. Tambahkan pengguna baru."
        />
      ) : (
        <>
          {/* Tabel — desktop */}
          <div className="hidden overflow-hidden rounded-xl border border-border bg-card shadow-sm md:block">
            <Table className="w-full text-sm">
              <TableHeader>
                <TableRow className="border-b border-border text-left text-[11px] uppercase tracking-wider text-muted-foreground">
                  <TableHead className="px-4 py-3 font-semibold">Nama &amp; NIP</TableHead>
                  <TableHead className="px-4 py-3 font-semibold">Kontak</TableHead>
                  <TableHead className="px-4 py-3 font-semibold">Peran</TableHead>
                  <TableHead className="px-4 py-3 font-semibold">Instansi</TableHead>
                  <TableHead className="px-4 py-3 font-semibold">Kecamatan Tugas</TableHead>
                  <TableHead className="px-4 py-3 font-semibold">Status</TableHead>
                  <TableHead className="px-4 py-3 font-semibold">Dibuat</TableHead>
                  <TableHead className="px-4 py-3 font-semibold">Aksi</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody className="divide-y divide-border">
                {users.map((user) => (
                  <TableRow key={user.id} className="transition-colors hover:bg-muted">
                    <TableCell className="px-4 py-3">
                      <p className="font-semibold text-foreground">{user.name}</p>
                      <p className="font-mono text-[11px] text-muted-foreground">{user.nip ?? '—'}</p>
                    </TableCell>
                    <TableCell className="px-4 py-3 text-muted-foreground">
                      <p>{user.email}</p>
                      <p className="text-[11px] text-muted-foreground">{user.phone ?? '—'}</p>
                    </TableCell>
                    <TableCell className="px-4 py-3">
                      {user.roles.map((role) => (
                        <Badge
                          key={role}
                          variant="outline"
                          className="mr-1 inline-flex rounded-full border-kpi-blue-bg bg-kpi-blue-bg px-2 py-0.5 text-[10px] font-bold capitalize text-kpi-blue-fg"
                        >
                          {role}
                        </Badge>
                      ))}
                    </TableCell>
                    <TableCell className="px-4 py-3">
                      <Badge
                        variant="outline"
                        className={`inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold ${
                          user.institution === 'dinas_tphp'
                            ? 'bg-chip-warn-bg/40 text-chip-warn-fg'
                            : 'bg-panel2 text-muted-foreground'
                        }`}
                      >
                        {INSTITUTION_LABEL[user.institution ?? 'bps']}
                      </Badge>
                    </TableCell>
                    <TableCell className="px-4 py-3 text-xs text-muted-foreground">
                      {user.assigned_district?.name ?? 'Semua / Kabupaten'}
                    </TableCell>
                    <TableCell className="px-4 py-3">
                      <Badge
                        variant="outline"
                        className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-bold ${
                          user.is_active ? 'bg-chip-verifikasi-bg text-chip-verifikasi-fg' : 'bg-chip-draf-bg text-chip-draf-fg'
                        }`}
                      >
                        {user.is_active ? 'Aktif' : 'Nonaktif'}
                      </Badge>
                    </TableCell>
                    <TableCell className="px-4 py-3 text-xs text-muted-foreground">{formatDateId(user.created_at)}</TableCell>
                    <TableCell className="px-4 py-3">
                      {user.roles.includes('superadmin') && !isSuperAdmin ? (
                        <Badge variant="outline" className="inline-flex rounded-full border-chip-draf-bg bg-chip-draf-bg px-2.5 py-0.5 text-[10px] font-bold text-chip-draf-fg">
                          Terlindungi
                        </Badge>
                      ) : (
                        <div className="flex items-center gap-1">
                          <Button
                            type="button"
                            onClick={() => {
                              setFormError(null);
                              setModal({ mode: 'edit', user });
                            }}
                            aria-label="Edit"
                            className="flex h-9 w-9 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                          >
                            <PencilIcon />
                          </Button>
                          <Button
                            type="button"
                            onClick={() => {
                              if (window.confirm(`Reset kata sandi ${user.name}? Sandi sementara acak akan dibuat dan wajib diganti saat login.`)) {
                                setActionError(null);
                                resetMutation.mutate({ id: user.id, name: user.name });
                              }
                            }}
                            aria-label="Reset password"
                            className="flex h-9 w-9 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                          >
                            <KeyIcon />
                          </Button>
                          <Button
                            type="button"
                            onClick={() => {
                              if (window.confirm(user.is_active ? 'Nonaktifkan akun ini?' : 'Aktifkan kembali akun ini?')) {
                                setActionError(null);
                                toggleMutation.mutate(user.id);
                              }
                            }}
                            aria-label={user.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                            className="flex h-9 w-9 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                          >
                            <PowerIcon />
                          </Button>
                          <Button
                            type="button"
                            onClick={() => {
                              if (window.confirm('Hapus akun (soft delete)?')) {
                                setActionError(null);
                                deleteMutation.mutate(user.id);
                              }
                            }}
                            aria-label="Hapus"
                            className="flex h-9 w-9 items-center justify-center rounded-md text-muted-foreground transition-colors hover:text-destructive"
                          >
                            <Trash2 size={16} aria-hidden="true" />
                          </Button>
                        </div>
                      )}
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>

          {/* Kartu — mobile */}
          <ul className="grid gap-2 md:hidden">
            {users.map((user) => (
              <li key={user.id}>
                <Card className="rounded-xl border border-border bg-card p-4 shadow-sm">
                <div className="flex items-start justify-between gap-3">
                  <div className="min-w-0">
                    <p className="font-semibold text-foreground">{user.name}</p>
                    <p className="text-[11px] text-muted-foreground">{user.email}</p>
                    <p className="mt-0.5 text-[11px] text-muted-foreground">
                      Kecamatan tugas: {user.assigned_district?.name ?? 'Semua / Kabupaten'}
                    </p>
                    <div className="mt-1.5 flex flex-wrap gap-1">
                      {user.roles.map((role) => (
                        <Badge
                          key={role}
                          variant="outline"
                          className="rounded-full border-kpi-blue-bg bg-kpi-blue-bg px-2 py-0.5 text-[10px] font-bold capitalize text-kpi-blue-fg"
                        >
                          {role}
                        </Badge>
                      ))}
                      <Badge
                        variant="outline"
                        className={`rounded-full px-2 py-0.5 text-[10px] font-bold ${
                          user.is_active ? 'bg-chip-verifikasi-bg text-chip-verifikasi-fg' : 'bg-chip-draf-bg text-chip-draf-fg'
                        }`}
                      >
                        {user.is_active ? 'Aktif' : 'Nonaktif'}
                      </Badge>
                      <Badge
                        variant="outline"
                        className={`rounded-full px-2 py-0.5 text-[10px] font-bold ${
                          user.institution === 'dinas_tphp'
                            ? 'bg-chip-warn-bg/40 text-chip-warn-fg'
                            : 'bg-panel2 text-muted-foreground'
                        }`}
                      >
                        {INSTITUTION_LABEL[user.institution ?? 'bps']}
                      </Badge>
                    </div>
                  </div>
                </div>
                <div className="mt-3 flex flex-wrap gap-2">
                  {user.roles.includes('superadmin') && !isSuperAdmin ? (
                    <Badge variant="outline" className="inline-flex rounded-full border-chip-draf-bg bg-chip-draf-bg px-2.5 py-1 text-[11px] font-bold text-chip-draf-fg">
                      Terlindungi
                    </Badge>
                  ) : (
                    <>
                      <Button
                        type="button"
                        onClick={() => {
                          setFormError(null);
                          setModal({ mode: 'edit', user });
                        }}
                        className="min-h-10 rounded-md border border-border px-3 text-xs font-bold text-muted-foreground"
                      >
                        Edit
                      </Button>
                      <Button
                        type="button"
                        onClick={() => {
                          if (window.confirm(`Reset kata sandi ${user.name}? Sandi sementara acak akan dibuat dan wajib diganti saat login.`)) {
                            setActionError(null);
                            resetMutation.mutate({ id: user.id, name: user.name });
                          }
                        }}
                        className="min-h-10 rounded-md border border-border px-3 text-xs font-bold text-muted-foreground"
                      >
                        Reset sandi
                      </Button>
                      <Button
                        type="button"
                        onClick={() => {
                          if (window.confirm(user.is_active ? 'Nonaktifkan?' : 'Aktifkan?')) {
                            setActionError(null);
                            toggleMutation.mutate(user.id);
                          }
                        }}
                        className="min-h-10 rounded-md border border-border px-3 text-xs font-bold text-muted-foreground"
                      >
                        {user.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                      </Button>
                      <Button
                        type="button"
                        onClick={() => {
                          if (window.confirm('Hapus akun?')) {
                            setActionError(null);
                            deleteMutation.mutate(user.id);
                          }
                        }}
                        className="min-h-10 rounded-md border border-border px-3 text-xs font-bold text-destructive"
                      >
                        Hapus
                      </Button>
                    </>
                  )}
                </div>
                </Card>
              </li>
            ))}
          </ul>

          {meta && meta.total > 0 && (
            <TablePagination
              page={meta.current_page}
              pageCount={meta.last_page}
              total={meta.total}
              pageSize={perPage}
              onPageChange={(p) => setPage(p)}
              onPageSizeChange={(n) => {
                setPerPage(n);
                setPage(1);
              }}
              itemLabel="akun"
              disabled={query.isFetching}
            />
          )}
        </>
      )}

      {modal && (
        <UserFormModal
          mode={modal.mode}
          user={modal.user}
          districts={districts}
          isSuperAdmin={isSuperAdmin}
          busy={busy}
          error={formError}
          onClose={() => {
            if (!busy) setModal(null);
          }}
          onSave={handleSave}
        />
      )}
    </div>
  );
}

function UserFormModal({
  mode,
  user,
  districts,
  isSuperAdmin,
  busy,
  error,
  onClose,
  onSave,
}: {
  mode: 'create' | 'edit';
  user?: UserItem;
  districts: Array<{ id: number; code: string; name: string }>;
  isSuperAdmin: boolean;
  busy: boolean;
  error: string | null;
  onClose: () => void;
  onSave: (payload: {
    name: string;
    email: string;
    phone: string | null;
    nip: string | null;
    password: string;
    role: string;
    assigned_district_id: number | null;
    institution: Institution;
    editId?: number;
  }) => void;
}) {
  const [assignedDistrictId, setAssignedDistrictId] = useState(
    user?.assigned_district_id ? String(user.assigned_district_id) : '',
  );
  const [institution, setInstitution] = useState<Institution>(user?.institution ?? 'bps');
  const [name, setName] = useState(user?.name ?? '');
  const [email, setEmail] = useState(user?.email ?? '');
  const [phone, setPhone] = useState(user?.phone ?? '');
  const [nip, setNip] = useState(user?.nip ?? '');
  const [password, setPassword] = useState('');
  const [role, setRole] = useState(user?.roles[0] ?? 'petugas');

  const submit = (event: React.FormEvent) => {
    event.preventDefault();
    onSave({
      name: name.trim(),
      email: email.trim().toLowerCase(),
      phone: phone.trim() || null,
      nip: nip.trim() || null,
      password,
      role,
      assigned_district_id: assignedDistrictId ? Number(assignedDistrictId) : null,
      institution,
      editId: mode === 'edit' ? user?.id : undefined,
    });
  };

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center bg-black/55 p-4"
      role="dialog"
      aria-modal="true"
      onClick={onClose}
    >
      <form
        onSubmit={submit}
        onClick={(e) => e.stopPropagation()}
        className="w-full max-w-lg rounded-xl border border-border bg-card p-6 shadow-pop"
      >
        <div className="mb-4 flex items-center justify-between">
          <h2 className="font-display text-lg font-semibold text-foreground">
            {mode === 'create' ? 'Tambah Pengguna Baru' : 'Edit Pengguna'}
          </h2>
          <Button
            type="button"
            onClick={onClose}
            aria-label="Tutup"
            className="flex h-10 w-10 items-center justify-center rounded-md text-muted-foreground hover:text-foreground"
          >
            <X size={20} aria-hidden="true" />
          </Button>
        </div>

        {error && (
          <Alert variant="destructive" className="mb-3 rounded-md border border-chip-ditolak-bg bg-chip-ditolak-bg/40 px-3 py-2 text-xs font-semibold text-chip-ditolak-fg">
            {error}
          </Alert>
        )}

        <div className="grid gap-3 sm:grid-cols-2">
          <Label className="block sm:col-span-2">
            <span className="mb-1 block text-xs font-semibold text-muted-foreground">Nama lengkap</span>
            <Input
              required
              value={name}
              onChange={(e) => setName(e.target.value)}
              className="w-full rounded-md border border-border bg-muted px-3 py-2.5 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-ring"
            />
          </Label>
          <Label className="block sm:col-span-2">
            <span className="mb-1 block text-xs font-semibold text-muted-foreground">Email</span>
            <Input
              type="email"
              required
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              className="w-full rounded-md border border-border bg-muted px-3 py-2.5 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-ring"
            />
          </Label>
          <Label className="block">
            <span className="mb-1 block text-xs font-semibold text-muted-foreground">NIP</span>
            <Input
              value={nip}
              onChange={(e) => setNip(e.target.value)}
              className="w-full rounded-md border border-border bg-muted px-3 py-2.5 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-ring"
            />
          </Label>
          <Label className="block">
            <span className="mb-1 block text-xs font-semibold text-muted-foreground">Telepon</span>
            <Input
              value={phone}
              onChange={(e) => setPhone(e.target.value)}
              className="w-full rounded-md border border-border bg-muted px-3 py-2.5 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-ring"
            />
          </Label>
          <Label className="block">
            <span className="mb-1 block text-xs font-semibold text-muted-foreground">Peran</span>
            <SelectField
              value={role}
              onChange={(e) => setRole(e.target.value)}
              className="w-full rounded-md border border-border bg-muted px-3 py-2.5 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-ring"
            >
              {ROLES.filter((r) => isSuperAdmin || r !== 'superadmin').map((r) => (
                <option key={r} value={r}>
                  {r}
                </option>
              ))}
            </SelectField>
          </Label>
          <Label className="block">
            <span className="mb-1 block text-xs font-semibold text-muted-foreground">Instansi</span>
            <SelectField
              value={institution}
              onChange={(e) => setInstitution(e.target.value as Institution)}
              className="w-full rounded-md border border-border bg-muted px-3 py-2.5 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-ring"
            >
              <option value="bps">BPS</option>
              <option value="dinas_tphp">Dinas TPHP</option>
            </SelectField>
          </Label>
          <Label className="block sm:col-span-2">
            <span className="mb-1 block text-xs font-semibold text-muted-foreground">Kecamatan Tugas (Petugas/Mitra)</span>
            <SelectField
              value={assignedDistrictId}
              onChange={(e) => setAssignedDistrictId(e.target.value)}
              className="w-full rounded-md border border-border bg-muted px-3 py-2.5 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-ring"
            >
              <option value="">-- Semua / Tingkat Kabupaten --</option>
              {districts.map((district) => (
                <option key={district.id} value={district.id}>
                  {district.code} — {district.name}
                </option>
              ))}
            </SelectField>
          </Label>
          {mode === 'create' && (
            <Label className="block">
              <span className="mb-1 block text-xs font-semibold text-muted-foreground">Kata sandi awal</span>
              <Input
                type="password"
                required
                minLength={8}
                value={password}
                onChange={(e) => setPassword(e.target.value)}
                className="w-full rounded-md border border-border bg-muted px-3 py-2.5 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-ring"
              />
            </Label>
          )}
        </div>

        <div className="mt-5 flex justify-end gap-2">
          <Button
            type="button"
            onClick={onClose}
            disabled={busy}
            className="min-h-11 rounded-md border border-border px-4 text-sm font-semibold text-muted-foreground disabled:opacity-60"
          >
            Batal
          </Button>
          <Button
            type="submit"
            disabled={busy}
            className="inline-flex min-h-11 items-center gap-2 rounded-md bg-primary px-5 text-sm font-bold text-primary-foreground shadow-pop transition-colors hover:bg-primary/90 disabled:opacity-60"
          >
            {busy && <Loader2 size={16} className="animate-spin" aria-hidden="true" />}
            Simpan
          </Button>
        </div>
      </form>
    </div>
  );
}

function PencilIcon() {
  return <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z" /><path d="m15 5 4 4" /></svg>;
}

function KeyIcon() {
  return <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><circle cx="7.5" cy="15.5" r="5.5" /><path d="m21 2-9.6 9.6" /><path d="m15.5 7.5 3 3L22 7l-3-3" /></svg>;
}

function PowerIcon() {
  return <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M12 2v10" /><path d="M18.4 6.6a9 9 0 1 1-12.77.04" /></svg>;
}
