import { Bug, Camera, Check, Loader2, Pencil, Plus, Search, Trash2, X, XCircle, ExternalLink } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { EmptyState } from '../components/EmptyState';
import { Alert } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SelectField } from '@/components/ui/select-field';
import { Textarea } from '@/components/ui/textarea';
import { OptFormModal, type OptEditorState } from '../components/OptFormModal';
import { Panel } from '../components/Panel';
import {
  createOptProposal,
  deleteOpt,
  listOptProposals,
  listOpts,
  rejectOptProposal,
  type OptProposal,
} from '../lib/api';
import { useAuth } from '../lib/auth';
import { OPT_CATEGORIES, OPT_CROP_LABEL, OPT_TARGET_CROPS } from '../lib/optCatalog';
import { compressPhoto } from '../offline/compress-image';
import type { OptItem } from '../lib/types';

type CommodityTab = 'all' | 'padi' | 'jagung' | 'kedelai' | 'umbi';

const COMMODITY_TABS: Array<{ value: CommodityTab; label: string }> = [
  { value: 'all', label: 'Semua Pangan' },
  { value: 'padi', label: 'Padi' },
  { value: 'jagung', label: 'Jagung' },
  { value: 'kedelai', label: 'Kedelai' },
  { value: 'umbi', label: 'Umbi-umbian' },
];

const CROP_LABEL = OPT_CROP_LABEL;

const isUmbi = (crop: string) => crop === 'ubi_kayu' || crop === 'ubi_jalar';

export function OptsPage() {
  const { hasPermission } = useAuth();
  const queryClient = useQueryClient();
  const [tab, setTab] = useState<CommodityTab>('all');
  const [search, setSearch] = useState('');
  const [category, setCategory] = useState<'all' | 'hama' | 'penyakit' | 'gulma'>('all');
  const [selected, setSelected] = useState<OptItem | null>(null);

  const [editor, setEditor] = useState<OptEditorState | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<OptItem | null>(null);
  const [proposalOpen, setProposalOpen] = useState(false);
  const [rejectTarget, setRejectTarget] = useState<OptProposal | null>(null);
  const [rejectNotes, setRejectNotes] = useState('');
  const [formError, setFormError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  const canManage = hasPermission('opts.manage');
  // Form Usulan OPT
  const [proposalForm, setProposalForm] = useState({
    name: '', scientific_name: '', local_name: '', category: 'hama', target_crop: 'padi',
    attack_signs: '', description: '',
  });
  const [proposalPhoto, setProposalPhoto] = useState<File | null>(null);
  const [proposalPhotoUrl, setProposalPhotoUrl] = useState<string | null>(null);
  const proposalPhotoUrlRef = useRef<string | null>(null);
  const proposalPhotoInputRef = useRef<HTMLInputElement | null>(null);

  const query = useQuery({ queryKey: ['opts'], queryFn: () => listOpts() });
  const allOpts = query.data ?? [];
  const proposalsQuery = useQuery({
    queryKey: ['opt-proposals'],
    queryFn: listOptProposals,
    enabled: hasPermission('opt-proposals.create') || hasPermission('opt-proposals.review'),
  });
  const proposals = proposalsQuery.data ?? [];

  const refresh = () => {
    void queryClient.invalidateQueries({ queryKey: ['opts'] });
    void queryClient.invalidateQueries({ queryKey: ['opt-proposals'] });
  };

  const deleteMutation = useMutation({
    mutationFn: (id: number) => deleteOpt(id),
    onSuccess: () => { setDeleteTarget(null); setSelected(null); refresh(); },
  });
  const rejectMutation = useMutation({
    mutationFn: ({ id, notes }: { id: number; notes: string }) => rejectOptProposal(id, notes),
    onSuccess: () => { setRejectTarget(null); setRejectNotes(''); refresh(); },
  });

  const revokeProposalPhotoUrl = () => {
    if (proposalPhotoUrlRef.current) {
      URL.revokeObjectURL(proposalPhotoUrlRef.current);
      proposalPhotoUrlRef.current = null;
    }
  };

  const setProposalPhotoFile = (file: File | null) => {
    revokeProposalPhotoUrl();
    setProposalPhoto(file);
    if (file) {
      const url = URL.createObjectURL(file);
      proposalPhotoUrlRef.current = url;
      setProposalPhotoUrl(url);
    } else {
      setProposalPhotoUrl(null);
    }
  };

  const resetProposalPhoto = () => {
    setProposalPhotoFile(null);
    if (proposalPhotoInputRef.current) proposalPhotoInputRef.current.value = '';
  };

  const openProposalForm = () => {
    setFormError(null);
    resetProposalPhoto();
    setProposalOpen(true);
  };

  const closeProposalForm = () => {
    resetProposalPhoto();
    setProposalOpen(false);
  };

  // Lepaskan object URL terakhir saat halaman ditinggalkan.
  useEffect(() => () => {
    if (proposalPhotoUrlRef.current) URL.revokeObjectURL(proposalPhotoUrlRef.current);
  }, []);

  const submitProposal = async (event: React.FormEvent) => {
    event.preventDefault();
    setFormError(null);
    if (!proposalPhoto) {
      setFormError('Foto OPT wajib diunggah.');
      return;
    }
    setSaving(true);
    try {
      // compressPhoto hanya menerima JPEG/PNG; WebP dikirim apa adanya (server mengubahnya ke WebP ≤1280 px).
      const isWebp = proposalPhoto.type === 'image/webp';
      const compressed = isWebp
        ? { blob: proposalPhoto as Blob }
        : await compressPhoto(proposalPhoto);
      await createOptProposal({
        name: proposalForm.name.trim(),
        scientific_name: proposalForm.scientific_name.trim() || null,
        local_name: proposalForm.local_name.trim() || null,
        category: proposalForm.category,
        target_crop: proposalForm.target_crop,
        attack_signs: proposalForm.attack_signs.trim() || null,
        description: proposalForm.description.trim() || null,
        photo: compressed.blob,
        photoName: 'foto-opt.webp',
      });
      closeProposalForm();
      refresh();
    } catch (err) {
      setFormError(err instanceof Error ? err.message : 'Gagal mengirim usulan.');
    } finally {
      setSaving(false);
    }
  };

  const filtered = allOpts.filter((opt) => {
    const matchTab =
      tab === 'all' || (tab === 'umbi' ? isUmbi(opt.target_crop) : opt.target_crop === tab);
    const matchCategory = category === 'all' || opt.category === category;
    const q = search.trim().toLowerCase();
    const matchSearch =
      !q ||
      [opt.name, opt.scientific_name, opt.local_name, opt.description, opt.attack_signs, opt.code]
        .filter(Boolean)
        .some((field) => field!.toLowerCase().includes(q));
    return matchTab && matchCategory && matchSearch;
  });

  // Tutup modal dengan Escape
  useEffect(() => {
    if (!selected) return;
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') setSelected(null);
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [selected]);

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="font-display text-2xl font-bold tracking-tight text-tinta">Katalog OPT Pangan</h1>
          <p className="mt-0.5 text-xs text-tinta2">
            Organisme Pengganggu Tanaman komoditas pangan — padi, jagung, kedelai, ubi kayu &amp; ubi jalar
          </p>
        </div>
        <Label className="relative block w-full sm:w-auto">
          <span className="sr-only">Cari OPT</span>
          <Search size={16} className="absolute left-3 top-1/2 -translate-y-1/2 text-tinta3" aria-hidden="true" />
          <Input
            type="search"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Cari nama / kode / gejala OPT…"
            className="min-h-11 w-full rounded-md sm:w-64 border border-garis bg-panel py-2 pl-9 pr-3 text-sm text-tinta placeholder:text-tinta3 focus:outline-none focus:ring-2 focus:ring-cta"
          />
        </Label>
        <div className="flex flex-wrap gap-2">
          {canManage && (
            <Button
              type="button"
              onClick={() => setEditor({ mode: 'create' })}
              className="inline-flex min-h-11 items-center gap-1.5 rounded-md bg-cta px-3 py-2 text-xs font-bold text-ctafg transition-colors hover:bg-sawah800"
            >
              <Plus size={15} aria-hidden="true" /> Tambah OPT
            </Button>
          )}
          {/* Pengelola menambah langsung lewat "Tambah OPT"; usulan hanya untuk petugas lapangan. */}
          {hasPermission('opt-proposals.create') && !canManage && (
            <Button
              type="button"
              onClick={openProposalForm}
              className="inline-flex min-h-11 items-center gap-1.5 rounded-md border border-garis bg-panel px-3 py-2 text-xs font-bold text-tinta2 transition-colors hover:border-cta hover:text-cta"
            >
              <Plus size={15} aria-hidden="true" /> Usulkan OPT Baru
            </Button>
          )}
        </div>
      </div>

      {/* Tab komoditas pangan & filter kategori */}
      <div className="flex flex-col gap-3 rounded-lg border border-garis bg-panel p-3 md:flex-col md:gap-2 md:rounded-none md:border-0 md:bg-transparent md:p-0 xl:flex-row xl:items-center">
        <div className="space-y-1.5 md:space-y-0">
          <span className="block text-[11px] font-semibold uppercase tracking-wider text-tinta3 md:hidden">
            Komoditas
          </span>
          <div
            className="flex flex-wrap items-center gap-1.5 md:-mx-1 md:flex-nowrap md:overflow-x-auto md:px-1 md:pb-1"
            role="tablist"
            aria-label="Filter komoditas"
          >
            {COMMODITY_TABS.map(({ value, label }) => {
              const active = tab === value;
              return (
                <Button
                  key={value}
                  type="button"
                  variant="ghost"
                  role="tab"
                  aria-selected={active}
                  onClick={() => setTab(value)}
                  className={`min-h-10 shrink-0 rounded-full border px-3.5 text-xs font-bold transition-colors md:px-4 ${
                    active
                      ? 'border-cta bg-cta text-ctafg hover:bg-cta/90 hover:text-ctafg'
                      : 'border-garis bg-panel2 text-tinta2 hover:bg-panel2/80 hover:text-tinta md:bg-panel'
                  }`}
                >
                  {label}
                </Button>
              );
            })}
          </div>
        </div>
        <div className="space-y-1.5 md:space-y-0">
          <span className="block text-[11px] font-semibold uppercase tracking-wider text-tinta3 md:hidden">
            Kategori OPT
          </span>
          <div
            className="grid grid-cols-4 gap-1 rounded-lg border border-garis bg-panel2 p-1 md:flex md:flex-wrap md:items-center md:gap-1 md:rounded-none md:border-0 md:bg-transparent md:p-0 xl:border-l xl:border-garis xl:pl-2"
            role="group"
            aria-label="Filter kategori"
          >
            {(['all', 'hama', 'penyakit', 'gulma'] as const).map((value) => {
              const active = category === value;
              return (
                <Button
                  key={value}
                  type="button"
                  variant="ghost"
                  aria-pressed={active}
                  onClick={() => setCategory(value)}
                  className={`min-h-10 shrink-0 rounded-md px-2 text-xs font-semibold capitalize transition-colors md:rounded-full md:px-3 md:text-[11px] ${
                    active
                      ? 'bg-cta text-ctafg shadow-sm hover:bg-cta/90 hover:text-ctafg md:bg-chip-draf-bg md:text-chip-draf-fg md:shadow-none md:hover:bg-chip-draf-bg'
                      : 'bg-transparent text-tinta2 hover:bg-panel hover:text-tinta md:text-tinta3 md:hover:bg-transparent'
                  }`}
                >
                  {value === 'all' ? 'Semua' : value}
                </Button>
              );
            })}
          </div>
        </div>
      </div>

      {query.isLoading ? (
        <div className="flex h-48 items-center justify-center">
          <Loader2 size={26} className="animate-spin text-tinta3" aria-hidden="true" />
        </div>
      ) : query.isError ? (
        <Alert variant="destructive" className="rounded-md border border-chip-ditolak-bg bg-chip-ditolak-bg/40 px-4 py-3 text-sm font-semibold text-chip-ditolak-fg">
          Gagal memuat katalog OPT.
        </Alert>
      ) : filtered.length === 0 ? (
        <EmptyState
          icon={Bug}
          title="Tidak ada OPT ditemukan"
          description="Coba kata kunci, komoditas, atau kategori lain."
        />
      ) : (
        <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
          {filtered.map((opt) => (
            <li
              key={opt.id}
              className="flex flex-col overflow-hidden rounded-lg border border-garis bg-panel shadow-card transition-shadow hover:shadow-pop"
            >
              <div className="relative h-40 overflow-hidden border-b border-garis bg-panel2">
                <OptImage opt={opt} className="h-full w-full object-cover" lazy />
                {opt.photo_credit && (
                  <span className="absolute bottom-0 right-0 max-w-full truncate rounded-tl-md bg-black/55 px-2 py-0.5 text-[9px] text-white">
                    {opt.photo_license} · Foto: {opt.photo_credit}
                  </span>
                )}
                <Badge
                  variant="outline"
                  className={`absolute left-3 top-3 rounded-full px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider text-white ${
                    opt.danger_level === 'Tinggi' ? 'bg-chip-ditolak-fg' : 'bg-chip-warn-fg'
                  }`}
                >
                  {opt.danger_level}
                </Badge>
                <span className="absolute right-3 top-3 rounded-full bg-black/60 px-2.5 py-1 text-[10px] font-bold text-white">
                  {CROP_LABEL[opt.target_crop] ?? opt.target_crop}
                </span>
              </div>
              <div className="flex flex-1 flex-col gap-1.5 p-4">
                <div className="flex items-baseline justify-between gap-2">
                  <h2 className="font-display text-base font-bold leading-snug text-tinta">{opt.name}</h2>
                  <span className="shrink-0 font-mono text-[10px] font-semibold text-tinta3">{opt.code}</span>
                </div>
                {opt.scientific_name && (
                  <p className="text-[11px] italic text-tinta3">{opt.scientific_name}</p>
                )}
                <p className="mt-1 line-clamp-2 text-xs leading-5 text-tinta2">{opt.description}</p>
                {opt.attack_signs && (
                  <p className="line-clamp-2 text-[11px] leading-4 text-tinta2">
                    <span className="font-semibold text-tinta">Gejala: </span>
                    {opt.attack_signs}
                  </p>
                )}
                <div className="mt-auto flex items-center gap-2 border-t border-garis/70 pt-3">
                  <Button
                    type="button"
                    onClick={() => setSelected(opt)}
                    className="inline-flex min-h-10 flex-1 items-center justify-between gap-2 rounded-md bg-cta px-3.5 text-xs font-bold text-ctafg shadow-sm transition-colors hover:bg-cta/90"
                  >
                    <span>Lihat Detail &amp; Panduan PHT</span>
                    <ExternalLink size={14} className="shrink-0" aria-hidden="true" />
                  </Button>
                  {canManage && (
                    <div className="flex shrink-0 items-center gap-1.5">
                      <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        onClick={() => setEditor({ mode: 'edit', opt })}
                        aria-label={`Edit ${opt.name}`}
                        title="Edit"
                        className="h-10 w-10 rounded-md border-garis bg-panel text-tinta2 transition-colors hover:border-cta hover:bg-panel2 hover:text-cta"
                      >
                        <Pencil size={15} aria-hidden="true" />
                      </Button>
                      <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        onClick={() => setDeleteTarget(opt)}
                        aria-label={`Hapus ${opt.name}`}
                        title="Hapus"
                        className="h-10 w-10 rounded-md border-garis bg-panel text-tinta2 transition-colors hover:border-chip-ditolak-fg hover:bg-panel2 hover:text-chip-ditolak-fg"
                      >
                        <Trash2 size={15} aria-hidden="true" />
                      </Button>
                    </div>
                  )}
                </div>
              </div>
            </li>
          ))}
        </ul>
      )}
      <p className="text-center text-[10px] text-tinta3">
        Foto dari Wikimedia Commons dengan lisensi terbuka (pembuat &amp; lisensi tercantum di tiap foto); ilustrasi
        skematis JAGAPADI dipakai bila foto belum tersedia. Gunakan sebagai panduan awal, konfirmasi di lapangan.
      </p>

      {/* Usulan OPT Lapangan */}
      {(hasPermission('opt-proposals.create') || hasPermission('opt-proposals.review')) && (
        <Panel title="Usulan OPT Lapangan" subtitle="Usulan dari petugas untuk ditinjau admin/operator" bodyClassName="p-0">
          {proposals.length === 0 ? (
            <div className="p-4">
              <EmptyState icon={Bug} title="Belum ada usulan" description="Usulan OPT dari lapangan akan tampil di sini." />
            </div>
          ) : (
            <ul className="divide-y divide-garis">
              {proposals.map((proposal) => (
                <li key={proposal.id} className="flex flex-wrap items-start justify-between gap-3 p-4">
                  <div className="flex min-w-0 items-start gap-3">
                    {proposal.photo_url && (
                      <a
                        href={proposal.photo_url}
                        target="_blank"
                        rel="noopener noreferrer"
                        aria-label={`Buka foto usulan ${proposal.name}`}
                        className="shrink-0"
                      >
                        <img
                          src={proposal.photo_url}
                          alt={`Foto usulan ${proposal.name}`}
                          className="h-16 w-16 rounded-md border border-garis object-cover"
                        />
                      </a>
                    )}
                    <div className="min-w-0">
                      <p className="text-sm font-bold text-tinta">{proposal.name}</p>
                      <p className="text-[11px] text-tinta2">
                        {proposal.scientific_name || '—'} · {proposal.category} · {CROP_LABEL[proposal.target_crop] ?? proposal.target_crop}
                      </p>
                      <p className="mt-0.5 text-[11px] text-tinta3">
                        Diajukan oleh {proposal.user?.name ?? `#${proposal.user_id}`} · Status: {proposal.status}
                        {proposal.review_notes ? ` · Catatan: ${proposal.review_notes}` : ''}
                      </p>
                    </div>
                  </div>
                  {hasPermission('opt-proposals.review') && proposal.status === 'Menunggu' && (
                    <div className="flex flex-wrap gap-2">
                      <Button
                        type="button"
                        onClick={() => setEditor({ mode: 'approve', proposal })}
                        className="inline-flex min-h-10 items-center gap-1 rounded-md bg-cta px-3 py-2 text-xs font-bold text-ctafg disabled:opacity-60"
                      >
                        <Check size={14} aria-hidden="true" /> Tinjau &amp; Setujui
                      </Button>
                      <Button
                        type="button"
                        onClick={() => { setRejectTarget(proposal); setRejectNotes(''); }}
                        className="inline-flex min-h-10 items-center gap-1 rounded-md border border-chip-ditolak-fg/40 px-3 py-2 text-xs font-bold text-chip-ditolak-fg"
                      >
                        <XCircle size={14} aria-hidden="true" /> Tolak
                      </Button>
                    </div>
                  )}
                </li>
              ))}
            </ul>
          )}
        </Panel>
      )}

      {/* Form OPT lengkap: tambah / edit / setujui usulan */}
      {editor && (
        <OptFormModal
          key={editor.mode === 'edit' ? `e${editor.opt.id}` : editor.mode === 'approve' ? `a${editor.proposal.id}` : 'new'}
          state={editor}
          onClose={() => setEditor(null)}
          onSaved={() => { setEditor(null); setSelected(null); refresh(); }}
        />
      )}

      {/* Konfirmasi hapus OPT */}
      {deleteTarget && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/55 p-4" onClick={() => setDeleteTarget(null)}>
          <div
            role="alertdialog"
            aria-modal="true"
            aria-labelledby="opt-delete-title"
            onClick={(e) => e.stopPropagation()}
            className="w-full max-w-md rounded-lg bg-panel p-6 shadow-pop"
          >
            <h2 id="opt-delete-title" className="font-display text-lg font-bold text-tinta">Hapus {deleteTarget.name}?</h2>
            <p className="mt-2 text-sm text-tinta2">
              OPT {deleteTarget.code} disembunyikan dari katalog dan pilihan form laporan. Laporan lama yang memakai
              OPT ini tetap tersimpan. Data bisa dipulihkan oleh admin dari database.
            </p>
            {deleteMutation.isError && (
              <Alert variant="destructive" className="mt-3 text-xs font-semibold text-chip-ditolak-fg">
                {deleteMutation.error instanceof Error ? deleteMutation.error.message : 'Gagal menghapus OPT.'}
              </Alert>
            )}
            <div className="mt-5 flex justify-end gap-2">
              <Button type="button" variant="outline" onClick={() => setDeleteTarget(null)} className="min-h-10 rounded-md border border-garis px-4 text-sm font-semibold text-tinta hover:bg-panel2 hover:text-tinta">
                Batal
              </Button>
              <Button
                type="button"
                autoFocus
                disabled={deleteMutation.isPending}
                onClick={() => deleteMutation.mutate(deleteTarget.id)}
                className="inline-flex min-h-10 items-center gap-1.5 rounded-md bg-chip-ditolak-fg px-4 text-sm font-bold text-white disabled:opacity-60"
              >
                <Trash2 size={15} aria-hidden="true" /> Hapus
              </Button>
            </div>
          </div>
        </div>
      )}

      {/* Modal Usulan OPT */}
      {proposalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/55 p-4" onClick={closeProposalForm}>
          <form
            onSubmit={(e) => void submitProposal(e)}
            onClick={(e) => e.stopPropagation()}
            className="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-lg bg-panel p-6 shadow-pop"
          >
            <div className="mb-4 flex items-center justify-between">
              <h2 className="font-display text-lg font-bold text-tinta">Usulkan OPT Baru</h2>
              <Button type="button" onClick={closeProposalForm} aria-label="Tutup">
                <X size={20} aria-hidden="true" />
              </Button>
            </div>
            {formError && <Alert variant="destructive" className="mb-3 rounded-md border border-chip-ditolak-bg bg-chip-ditolak-bg/40 px-3 py-2 text-xs font-semibold text-chip-ditolak-fg">{formError}</Alert>}
            <div className="grid gap-3 sm:grid-cols-2">
              <Label className="block sm:col-span-2">
                <span className="mb-1 block text-xs font-semibold text-tinta2">Nama OPT yang ditemukan *</span>
                <Input required value={proposalForm.name} onChange={(e) => setProposalForm({ ...proposalForm, name: e.target.value })} className="w-full rounded-md border border-garis bg-panel2 px-3 py-2.5 text-sm text-tinta" />
              </Label>
              <Label className="block sm:col-span-2">
                <span className="mb-1 block text-xs font-semibold text-tinta2">Foto OPT *</span>
                {proposalPhotoUrl && (
                  <div className="mb-2 space-y-2">
                    <img
                      src={proposalPhotoUrl}
                      alt="Pratinjau foto OPT"
                      className="h-40 w-full rounded-md border border-garis object-cover"
                    />
                    <div className="flex flex-wrap gap-2">
                      <Button
                        type="button"
                        variant="outline"
                        onClick={() => proposalPhotoInputRef.current?.click()}
                        className="inline-flex min-h-10 items-center gap-1.5 rounded-md px-3 text-xs font-bold"
                      >
                        <Camera size={14} aria-hidden="true" /> Ganti foto
                      </Button>
                      <Button
                        type="button"
                        variant="outline"
                        onClick={resetProposalPhoto}
                        className="inline-flex min-h-10 items-center gap-1.5 rounded-md px-3 text-xs font-bold"
                      >
                        <X size={14} aria-hidden="true" /> Hapus foto
                      </Button>
                    </div>
                  </div>
                )}
                <Input
                  ref={proposalPhotoInputRef}
                  type="file"
                  accept="image/jpeg,image/png,image/webp"
                  required
                  onChange={(event) => {
                    event.currentTarget.setCustomValidity('');
                    setProposalPhotoFile(event.target.files?.[0] ?? null);
                  }}
                  onInvalid={(event) => event.currentTarget.setCustomValidity('Foto OPT wajib diunggah.')}
                  className="w-full rounded-md border border-garis bg-panel2 px-3 py-2 text-sm text-tinta file:mr-3 file:rounded-md file:border-0 file:bg-cta file:px-3 file:py-1.5 file:text-xs file:font-bold file:text-ctafg"
                />
                <span className="mt-1 block text-[11px] text-tinta3">
                  Wajib. Foto jelas gejala/hama di lapangan (JPEG/PNG/WebP).
                </span>
              </Label>
              <Label className="block sm:col-span-2">
                <span className="mb-1 block text-xs font-semibold text-tinta2">Nama ilmiah</span>
                <Input value={proposalForm.scientific_name} onChange={(e) => setProposalForm({ ...proposalForm, scientific_name: e.target.value })} placeholder="Bila diketahui" className="w-full rounded-md border border-garis bg-panel2 px-3 py-2.5 text-sm text-tinta" />
              </Label>
              <Label className="block sm:col-span-2">
                <span className="mb-1 block text-xs font-semibold text-tinta2">Nama lokal</span>
                <Input value={proposalForm.local_name} onChange={(e) => setProposalForm({ ...proposalForm, local_name: e.target.value })} placeholder="Sebutan petani setempat" className="w-full rounded-md border border-garis bg-panel2 px-3 py-2.5 text-sm text-tinta" />
              </Label>
              <Label className="block">
                <span className="mb-1 block text-xs font-semibold text-tinta2">Kategori</span>
                <SelectField value={proposalForm.category} onChange={(e) => setProposalForm({ ...proposalForm, category: e.target.value })} className="w-full rounded-md border border-garis bg-panel2 px-3 py-2.5 text-sm text-tinta">
                  {OPT_CATEGORIES.map(({ value, label }) => <option key={value} value={value}>{label}</option>)}
                </SelectField>
              </Label>
              <Label className="block">
                <span className="mb-1 block text-xs font-semibold text-tinta2">Komoditas sasaran</span>
                <SelectField value={proposalForm.target_crop} onChange={(e) => setProposalForm({ ...proposalForm, target_crop: e.target.value })} className="w-full rounded-md border border-garis bg-panel2 px-3 py-2.5 text-sm text-tinta">
                  {OPT_TARGET_CROPS.map(({ value, label }) => <option key={value} value={value}>{label}</option>)}
                </SelectField>
              </Label>
              <Label className="block sm:col-span-2">
                <span className="mb-1 block text-xs font-semibold text-tinta2">Gejala serangan</span>
                <Textarea value={proposalForm.attack_signs} onChange={(e) => setProposalForm({ ...proposalForm, attack_signs: e.target.value })} className="w-full rounded-md border border-garis bg-panel2 px-3 py-2.5 text-sm text-tinta" />
              </Label>
              <Label className="block sm:col-span-2">
                <span className="mb-1 block text-xs font-semibold text-tinta2">Deskripsi</span>
                <Textarea value={proposalForm.description} onChange={(e) => setProposalForm({ ...proposalForm, description: e.target.value })} className="w-full rounded-md border border-garis bg-panel2 px-3 py-2.5 text-sm text-tinta" />
              </Label>
              <Button type="submit" disabled={saving} className="sm:col-span-2 inline-flex min-h-11 items-center justify-center rounded-md bg-cta px-4 text-sm font-bold text-ctafg disabled:opacity-60">
                {saving ? <Loader2 size={17} className="animate-spin" aria-hidden="true" /> : 'Kirim Usulan'}
              </Button>
            </div>
          </form>
        </div>
      )}

      {/* Modal Tolak Usulan */}
      {rejectTarget && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/55 p-4" onClick={() => setRejectTarget(null)}>
          <form
            onSubmit={(e) => {
              e.preventDefault();
              rejectMutation.mutate({ id: rejectTarget.id, notes: rejectNotes });
            }}
            onClick={(e) => e.stopPropagation()}
            className="w-full max-w-md rounded-lg bg-panel p-6 shadow-pop"
          >
            <div className="mb-4 flex items-center justify-between">
              <h2 className="font-display text-lg font-bold text-tinta">Tolak Usulan OPT</h2>
              <Button type="button" onClick={() => setRejectTarget(null)} aria-label="Tutup">
                <X size={20} aria-hidden="true" />
              </Button>
            </div>
            <Label className="block">
              <span className="mb-1 block text-xs font-semibold text-tinta2">Catatan penolakan *</span>
              <Textarea required minLength={5} value={rejectNotes} onChange={(e) => setRejectNotes(e.target.value)} className="w-full rounded-md border border-garis bg-panel2 px-3 py-2.5 text-sm text-tinta" placeholder="Alasan penolakan (minimal 5 karakter)" />
            </Label>
            <Button type="submit" disabled={rejectMutation.isPending} className="mt-4 inline-flex min-h-11 w-full items-center justify-center rounded-md bg-chip-ditolak-fg px-4 text-sm font-bold text-white disabled:opacity-60">
              Kirim Penolakan
            </Button>
          </form>
        </div>
      )}

      {/* Modal detail PHT */}
      {selected && (
        <div
          className="fixed inset-0 z-50 flex items-end justify-center bg-black/55 p-0 sm:items-center sm:p-6"
          role="dialog"
          aria-modal="true"
          aria-labelledby="opt-modal-title"
          onClick={() => setSelected(null)}
        >
          <div
            className="max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded-t-lg bg-panel sm:rounded-lg"
            onClick={(e) => e.stopPropagation()}
          >
            <div className="sticky top-0 flex items-start justify-between gap-4 border-b border-garis bg-panel px-6 py-4">
              <div>
                <p className="text-[10px] font-bold uppercase tracking-wider text-tinta3">
                  {CROP_LABEL[selected.target_crop] ?? selected.target_crop} · {selected.category}
                </p>
                <h2 id="opt-modal-title" className="mt-0.5 font-display text-xl font-bold text-tinta">
                  {selected.name}
                </h2>
                {selected.scientific_name && (
                  <p className="text-xs italic text-tinta3">{selected.scientific_name}</p>
                )}
              </div>
              <Button
                type="button"
                onClick={() => setSelected(null)}
                autoFocus
                aria-label="Tutup"
                variant="ghost"
                size="icon"
                className="shrink-0 text-tinta2 hover:bg-panel2 hover:text-tinta"
              >
                <X size={22} aria-hidden="true" />
              </Button>
            </div>
            <div className="px-6 py-5">
              {(selected.photo_url || selected.illustration_url) && (
                <figure>
                  <OptImage
                    key={selected.id}
                    opt={selected}
                    className="h-56 w-full rounded-md border border-garis bg-panel2 object-contain sm:h-72"
                  />
                  {selected.photo_credit && (
                    <figcaption className="mt-1.5 text-[11px] leading-4 text-tinta3">
                      Foto:{' '}
                      {selected.photo_source_url ? (
                        <a href={selected.photo_source_url} target="_blank" rel="noopener noreferrer" className="underline underline-offset-2 hover:text-tinta">
                          {selected.photo_credit}
                        </a>
                      ) : selected.photo_credit}
                      {' · '}
                      {selected.photo_license_url ? (
                        <a href={selected.photo_license_url} target="_blank" rel="noopener noreferrer license" className="underline underline-offset-2 hover:text-tinta">
                          {selected.photo_license}
                        </a>
                      ) : selected.photo_license}
                      {' · via Wikimedia Commons, diperkecil & dikonversi ke WebP'}
                    </figcaption>
                  )}
                </figure>
              )}
              <Section title="Deskripsi">{selected.description}</Section>
              {selected.attack_signs && (
                <Section title="Jenis / Gejala Serangan">{selected.attack_signs}</Section>
              )}
              {selected.management && (
                <Section title="Panduan Pengendalian Terpadu (PHT)">
                  <ol className="list-decimal space-y-1.5 pl-5 text-sm leading-6 text-tinta">
                    {selected.management.split(';').map((step, index) => (
                      <li key={index}>{step.trim()}</li>
                    ))}
                  </ol>
                </Section>
              )}
            </div>
          </div>
        </div>
      )}
    </div>
  );
}

/** Foto asli bila ada; jatuh ke ilustrasi skematis bila foto kosong / gagal dimuat. */
function OptImage({ opt, className, lazy = false }: { opt: OptItem; className: string; lazy?: boolean }) {
  const [failed, setFailed] = useState(false);
  const usePhoto = !!opt.photo_url && !failed;
  const src = usePhoto ? opt.photo_url : opt.illustration_url;
  if (!src) {
    return (
      <div className="flex h-full items-center justify-center">
        <Bug size={56} className="text-tinta3" aria-hidden="true" />
      </div>
    );
  }
  return (
    <img
      src={src}
      alt={usePhoto ? `Foto ${opt.name}` : `Ilustrasi skematis ${opt.name}`}
      loading={lazy ? 'lazy' : undefined}
      onError={() => setFailed(true)}
      className={usePhoto ? className : className.replace('object-cover', 'object-contain')}
    />
  );
}

function Section({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <section className="mt-4">
      <h3 className="text-[11px] font-bold uppercase tracking-wider text-tinta3">{title}</h3>
      <div className="mt-1.5 text-sm leading-6 text-tinta2">{children}</div>
    </section>
  );
}
