import { Loader2, X } from 'lucide-react';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SelectField } from '@/components/ui/select-field';
import { Textarea } from '@/components/ui/textarea';
import { useState } from 'react';
import {
  approveOptProposal,
  createOpt,
  updateOpt,
  uploadOptPhoto,
  type OptFormPayload,
  type OptProposal,
} from '../lib/api';
import { OPT_CATEGORIES, OPT_DANGER_LEVELS, OPT_TARGET_CROPS } from '../lib/optCatalog';
import type { OptItem } from '../lib/types';

export type OptEditorState =
  | { mode: 'create' }
  | { mode: 'edit'; opt: OptItem }
  | { mode: 'approve'; proposal: OptProposal };

const TITLE: Record<OptEditorState['mode'], string> = {
  create: 'Tambah Master OPT',
  edit: 'Edit Master OPT',
  approve: 'Tinjau & Setujui Usulan OPT',
};

const inputClass = 'w-full rounded-md border border-garis bg-panel2 px-3 py-2.5 text-sm text-tinta';
const labelClass = 'mb-1 block text-xs font-semibold text-tinta2';

function initialForm(state: OptEditorState) {
  const source: Partial<OptItem> =
    state.mode === 'edit' ? state.opt : state.mode === 'approve' ? (state.proposal as unknown as Partial<OptItem>) : {};
  return {
    code: state.mode === 'edit' ? state.opt.code : '',
    name: source.name ?? '',
    scientific_name: source.scientific_name ?? '',
    local_name: source.local_name ?? '',
    category: source.category ?? 'hama',
    target_crop: source.target_crop ?? 'padi',
    danger_level: source.danger_level ?? 'Sedang',
    etl_reference: source.etl_reference != null ? String(source.etl_reference) : '',
    etl_unit: source.etl_unit ?? '',
    description: source.description ?? '',
    attack_signs: source.attack_signs ?? '',
    management: source.management ?? '',
  };
}

/** Satu form OPT lengkap untuk tambah, edit, dan setujui usulan (dengan koreksi). */
export function OptFormModal({
  state,
  onClose,
  onSaved,
}: {
  state: OptEditorState;
  onClose: () => void;
  onSaved: () => void;
}) {
  const [form, setForm] = useState(() => initialForm(state));
  const [photo, setPhoto] = useState<File | null>(null);
  const [credit, setCredit] = useState({ photo_credit: '', photo_license: '', photo_license_url: '', photo_source_url: '' });
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  const set = (key: keyof typeof form) => (
    event: React.ChangeEvent<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>,
  ) => setForm((prev) => ({ ...prev, [key]: event.target.value }));

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    setError(null);
    if (photo && !credit.photo_credit.trim()) {
      setError('Isi nama pembuat / sumber foto (kredit wajib).');
      return;
    }
    if (form.etl_reference !== '' && !form.etl_unit.trim()) {
      setError('Satuan ambang kendali wajib diisi bila nilai ambang diisi.');
      return;
    }
    const payload: OptFormPayload = {
      name: form.name.trim(),
      scientific_name: form.scientific_name.trim() || null,
      local_name: form.local_name.trim() || null,
      category: form.category,
      target_crop: form.target_crop,
      danger_level: form.danger_level,
      etl_reference: form.etl_reference !== '' ? Number(form.etl_reference) : null,
      etl_unit: form.etl_unit.trim() || null,
      description: form.description.trim() || null,
      attack_signs: form.attack_signs.trim() || null,
      management: form.management.trim() || null,
    };
    const code = form.code.trim();

    setSaving(true);
    try {
      let optId: number | null = null;
      if (state.mode === 'create') {
        optId = (await createOpt({ ...payload, code, is_active: true })).id;
      } else if (state.mode === 'edit') {
        optId = (await updateOpt(state.opt.id, { ...payload, code })).id;
      } else {
        const approved = await approveOptProposal(state.proposal.id, { ...payload, ...(code ? { code } : {}) });
        optId = approved.created_opt?.id ?? approved.created_opt_id ?? null;
      }
      if (photo && optId) {
        await uploadOptPhoto(optId, photo, {
          photo_credit: credit.photo_credit.trim(),
          photo_license: credit.photo_license.trim() || undefined,
          photo_license_url: credit.photo_license_url.trim() || undefined,
          photo_source_url: credit.photo_source_url.trim() || undefined,
        });
      }
      onSaved();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Gagal menyimpan OPT.');
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/55 p-4" onClick={onClose}>
      <form
        onSubmit={(e) => void submit(e)}
        onClick={(e) => e.stopPropagation()}
        role="dialog"
        aria-modal="true"
        aria-labelledby="opt-form-title"
        className="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-lg bg-panel p-6 shadow-pop"
      >
        <div className="mb-4 flex items-center justify-between gap-3">
          <h2 id="opt-form-title" className="font-display text-lg font-bold text-tinta">{TITLE[state.mode]}</h2>
          <Button type="button" onClick={onClose} aria-label="Tutup" className="flex h-10 w-10 items-center justify-center rounded-md text-tinta3 hover:bg-panel2">
            <X size={20} aria-hidden="true" />
          </Button>
        </div>
        {state.mode === 'approve' && (
          <Alert className="mb-3 rounded-md border border-garis bg-panel2 px-3 py-2 text-xs text-tinta2">
            Diusulkan oleh {state.proposal.user?.name ?? `#${state.proposal.user_id}`}. Periksa dan lengkapi data di bawah —
            OPT langsung masuk katalog setelah disimpan.
          </Alert>
        )}
        {error && (
          <Alert variant="destructive" className="mb-3 rounded-md border border-chip-ditolak-bg bg-chip-ditolak-bg/40 px-3 py-2 text-xs font-semibold text-chip-ditolak-fg">
            {error}
          </Alert>
        )}

        <div className="grid gap-3 sm:grid-cols-2">
          <Label className="block">
            <span className={labelClass}>Kode OPT {state.mode === 'approve' ? '' : '*'}</span>
            <Input
              required={state.mode !== 'approve'}
              value={form.code}
              onChange={set('code')}
              placeholder={state.mode === 'approve' ? `Kosongkan → OPT-U${String(state.proposal.id).padStart(3, '0')}` : 'OPT-PADI-XXX'}
              className={inputClass}
            />
          </Label>
          <Label className="block">
            <span className={labelClass}>Nama OPT *</span>
            <Input required value={form.name} onChange={set('name')} className={inputClass} />
          </Label>
          <Label className="block">
            <span className={labelClass}>Nama ilmiah</span>
            <Input value={form.scientific_name} onChange={set('scientific_name')} className={`${inputClass} italic`} />
          </Label>
          <Label className="block">
            <span className={labelClass}>Nama lokal</span>
            <Input value={form.local_name} onChange={set('local_name')} placeholder="mis. sundep, beluk" className={inputClass} />
          </Label>
          <Label className="block">
            <span className={labelClass}>Kategori *</span>
            <SelectField value={form.category} onChange={set('category')} className={inputClass}>
              {OPT_CATEGORIES.map(({ value, label }) => <option key={value} value={value}>{label}</option>)}
            </SelectField>
          </Label>
          <Label className="block">
            <span className={labelClass}>Komoditas sasaran *</span>
            <SelectField value={form.target_crop} onChange={set('target_crop')} className={inputClass}>
              {OPT_TARGET_CROPS.map(({ value, label }) => <option key={value} value={value}>{label}</option>)}
            </SelectField>
          </Label>
          <Label className="block">
            <span className={labelClass}>Tingkat bahaya</span>
            <SelectField value={form.danger_level} onChange={set('danger_level')} className={inputClass}>
              {OPT_DANGER_LEVELS.map((level) => <option key={level} value={level}>{level}</option>)}
            </SelectField>
          </Label>
          <div className="grid grid-cols-2 gap-2">
            <Label className="block">
              <span className={labelClass}>Ambang kendali</span>
              <Input type="number" min={0} step="any" inputMode="decimal" value={form.etl_reference} onChange={set('etl_reference')} className={inputClass} />
            </Label>
            <Label className="block">
              <span className={labelClass}>Satuan</span>
              <Input value={form.etl_unit} onChange={set('etl_unit')} placeholder="ekor/rumpun" className={inputClass} />
            </Label>
          </div>
          <Label className="block sm:col-span-2">
            <span className={labelClass}>Deskripsi</span>
            <Textarea rows={2} value={form.description} onChange={set('description')} className={inputClass} />
          </Label>
          <Label className="block sm:col-span-2">
            <span className={labelClass}>Gejala serangan</span>
            <Textarea rows={2} value={form.attack_signs} onChange={set('attack_signs')} className={inputClass} />
          </Label>
          <Label className="block sm:col-span-2">
            <span className={labelClass}>Panduan pengendalian (PHT)</span>
            <Textarea rows={3} value={form.management} onChange={set('management')} className={inputClass} />
            <span className="mt-1 block text-[11px] text-tinta3">Pisahkan tiap langkah dengan titik koma ( ; ).</span>
          </Label>

          <fieldset className="sm:col-span-2 rounded-md border border-garis p-3">
            <legend className="px-1 text-xs font-semibold text-tinta2">
              Foto OPT {state.mode === 'edit' && state.opt.photo_url ? '(kosongkan untuk mempertahankan foto sekarang)' : '(opsional)'}
            </legend>
            <Input
              type="file"
              accept="image/jpeg,image/png,image/webp"
              onChange={(e) => setPhoto(e.target.files?.[0] ?? null)}
              className="block w-full text-xs text-tinta2 file:mr-3 file:rounded-md file:border-0 file:bg-panel2 file:px-3 file:py-2 file:text-xs file:font-semibold"
            />
            {photo && (
              <div className="mt-3 grid gap-2 sm:grid-cols-2">
                <Label className="block sm:col-span-2">
                  <span className={labelClass}>Pembuat / sumber foto *</span>
                  <Input value={credit.photo_credit} onChange={(e) => setCredit({ ...credit, photo_credit: e.target.value })} placeholder="mis. POPT Kec. Puger" className={inputClass} />
                </Label>
                <Label className="block">
                  <span className={labelClass}>Lisensi</span>
                  <Input value={credit.photo_license} onChange={(e) => setCredit({ ...credit, photo_license: e.target.value })} placeholder="mis. CC BY 4.0 / milik instansi" className={inputClass} />
                </Label>
                <Label className="block">
                  <span className={labelClass}>Tautan lisensi</span>
                  <Input type="url" value={credit.photo_license_url} onChange={(e) => setCredit({ ...credit, photo_license_url: e.target.value })} className={inputClass} />
                </Label>
                <Label className="block sm:col-span-2">
                  <span className={labelClass}>Tautan sumber foto</span>
                  <Input type="url" value={credit.photo_source_url} onChange={(e) => setCredit({ ...credit, photo_source_url: e.target.value })} className={inputClass} />
                </Label>
                <p className="sm:col-span-2 text-[11px] text-tinta3">
                  Pastikan Anda berhak memakai foto ini. Foto diperkecil otomatis (maks. 1280 px, WebP).
                </p>
              </div>
            )}
          </fieldset>

          <Button
            type="submit"
            disabled={saving}
            className="sm:col-span-2 inline-flex min-h-11 items-center justify-center rounded-md bg-cta px-4 text-sm font-bold text-ctafg disabled:opacity-60"
          >
            {saving ? (
              <Loader2 size={17} className="animate-spin" aria-hidden="true" />
            ) : state.mode === 'approve' ? (
              'Setujui & Simpan ke Katalog'
            ) : (
              'Simpan Master OPT'
            )}
          </Button>
        </div>
      </form>
    </div>
  );
}
