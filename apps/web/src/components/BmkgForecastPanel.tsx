import { useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Cloud, CloudFog, CloudLightning, CloudRain, CloudSun, Loader2, Sun, TriangleAlert, type LucideIcon } from 'lucide-react';
import { Panel } from './Panel';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { SelectField } from '@/components/ui/select-field';
import {
  formatTanggalPendek,
  getBmkgAlerts,
  getBmkgForecast,
  kondisiIkon,
  type BmkgDaySummary,
  type KondisiIkon,
} from '../lib/bmkg';

const ICONS: Record<KondisiIkon, LucideIcon> = {
  cerah: Sun,
  'cerah-berawan': CloudSun,
  berawan: Cloud,
  hujan: CloudRain,
  'hujan-lebat': CloudLightning,
  kabut: CloudFog,
};

const fmt = (n: number | null | undefined, digits = 1) =>
  n === null || n === undefined ? '—' : n.toLocaleString('id-ID', { maximumFractionDigits: digits });

function DayCard({ day }: { day: BmkgDaySummary }) {
  const kind = kondisiIkon(day.kondisi_dominan);
  const Icon = ICONS[kind];
  const heavy = day.desa_hujan_lebat > 0;
  return (
    <Card
      className={`rounded-md border p-3 ${heavy ? 'border-chip-warn-bg' : 'border-garis bg-panel2'}`}
      style={heavy ? { background: 'color-mix(in srgb, var(--chip-warn-bg) 30%, var(--panel))' } : undefined}
    >
      <p className="text-[11px] font-semibold uppercase tracking-wider text-tinta3">{formatTanggalPendek(day.tanggal)}</p>
      <div className="mt-1.5 flex items-center gap-2">
        <Icon size={26} className={heavy ? 'text-chip-warn-fg' : 'text-cta'} aria-hidden="true" />
        <span className="text-sm font-bold text-tinta">{day.kondisi_dominan ?? '—'}</span>
      </div>
      <dl className="mt-2 space-y-0.5 text-[12px] text-tinta2">
        <div className="flex justify-between gap-2">
          <dt>Hujan rata-rata</dt>
          <dd className="font-mono tabular-nums text-tinta">{fmt(day.hujan_rata_mm)} mm</dd>
        </div>
        <div className="flex justify-between gap-2">
          <dt>Hujan tertinggi</dt>
          <dd className="font-mono tabular-nums text-tinta" title={day.desa_hujan_maks ?? undefined}>
            {fmt(day.hujan_maks_mm)} mm
          </dd>
        </div>
        <div className="flex justify-between gap-2">
          <dt>Suhu</dt>
          <dd className="font-mono tabular-nums text-tinta">
            {fmt(day.suhu_min_c, 0)}–{fmt(day.suhu_maks_c, 0)} °C
          </dd>
        </div>
      </dl>
      {heavy && (
        <p className="mt-2 inline-flex items-center gap-1 text-[11px] font-semibold text-chip-warn-fg">
          <TriangleAlert size={12} aria-hidden="true" /> {day.desa_hujan_lebat} desa berpotensi hujan lebat/petir
        </p>
      )}
    </Card>
  );
}

/**
 * Prakiraan cuaca 3 hari dari BMKG. Tampil ringkasan kabupaten atau satu kecamatan,
 * ditambah daftar kecamatan dengan prakiraan hujan tertinggi hari ini.
 */
export function BmkgForecastPanel({ defaultDistrictId, className = '' }: { defaultDistrictId?: number | null; className?: string }) {
  const [districtId, setDistrictId] = useState<number | ''>(defaultDistrictId ?? '');

  const query = useQuery({
    queryKey: ['bmkg-forecast'],
    queryFn: () => getBmkgForecast({ days: 3 }),
    staleTime: 1000 * 60 * 30,
  });

  const alertsQuery = useQuery({
    queryKey: ['bmkg-alerts'],
    queryFn: getBmkgAlerts,
    staleTime: 1000 * 60 * 5,
    refetchInterval: 1000 * 60 * 10,
  });

  const data = query.data;
  const selected = useMemo(
    () => (districtId === '' ? null : data?.data.find((d) => d.district_id === districtId) ?? null),
    [data, districtId],
  );
  const days = selected ? selected.hari : data?.kabupaten ?? [];

  const topToday = useMemo(() => {
    const today = data?.kabupaten[0]?.tanggal;
    if (!data || !today) return [];
    return data.data
      .map((d) => ({ nama: d.nama, id: d.district_id, day: d.hari.find((h) => h.tanggal === today) }))
      .filter((d) => d.day && (d.day.hujan_rata_mm ?? 0) > 0)
      .sort((a, b) => (b.day?.hujan_rata_mm ?? 0) - (a.day?.hujan_rata_mm ?? 0))
      .slice(0, 5);
  }, [data]);

  const updated = data?.meta.ditarik_pada
    ? new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(data.meta.ditarik_pada))
    : null;

  return (
    <Panel
      className={className}
      title="Prakiraan Cuaca 3 Hari"
      subtitle={selected ? `Kecamatan ${selected.nama}` : 'Ringkasan Kabupaten Jember'}
      actions={
        data && data.data.length > 0 ? (
          <Label className="text-xs">
            <span className="sr-only">Pilih kecamatan</span>
            <SelectField
              value={districtId}
              onChange={(e) => setDistrictId(e.target.value === '' ? '' : Number(e.target.value))}
              className="min-h-9 rounded-md border border-garis bg-panel2 px-2 text-xs text-tinta focus:outline-none focus:ring-2 focus:ring-cta"
            >
              <option value="">Seluruh kabupaten</option>
              {data.data.map((d) => (
                <option key={d.district_id} value={d.district_id}>
                  {d.nama}
                </option>
              ))}
            </SelectField>
          </Label>
        ) : undefined
      }
    >
      {(() => {
        const active = (alertsQuery.data?.data ?? []).filter(
          (a) => a.aktif && (districtId === '' || a.kecamatan.some((k) => k.id === districtId)),
        );
        if (active.length === 0) return null;
        const jam = (iso: string | null) =>
          iso ? new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }).format(new Date(iso)) : '—';
        return (
          <Alert role="alert" className="mb-4 space-y-2 border-0 bg-transparent p-0">
            {active.map((a) => (
              <div
                key={a.id}
                className="rounded-md border border-chip-ditolak-bg px-3 py-2 text-sm"
                style={{ background: 'color-mix(in srgb, var(--chip-ditolak-bg) 30%, var(--panel))' }}
              >
                <p className="flex items-center gap-1.5 font-bold text-chip-ditolak-fg">
                  <TriangleAlert size={15} aria-hidden="true" /> Peringatan Dini BMKG: {a.kejadian}
                </p>
                <p className="mt-0.5 text-xs text-tinta">
                  Kecamatan: <strong>{a.kecamatan.map((k) => k.nama).join(', ')}</strong> · berlaku {jam(a.mulai)} – {jam(a.berakhir)} WIB
                </p>
                {a.infografis && (
                  <a href={a.infografis} target="_blank" rel="noopener noreferrer" className="mt-0.5 inline-block text-xs font-semibold text-cta underline underline-offset-2">
                    Lihat infografis BMKG
                  </a>
                )}
              </div>
            ))}
          </Alert>
        );
      })()}

      {query.isLoading ? (
        <div className="flex h-32 items-center justify-center">
          <Loader2 size={22} className="animate-spin text-tinta3" aria-hidden="true" />
        </div>
      ) : query.isError ? (
        <p className="text-sm text-chip-ditolak-fg">Gagal memuat prakiraan BMKG.</p>
      ) : days.length === 0 ? (
        <p className="text-sm text-tinta2">Belum ada data prakiraan BMKG. Data ditarik otomatis pukul 07.30 dan 19.30 WIB.</p>
      ) : (
        <div className="space-y-4">
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
            {days.map((day) => (
              <DayCard key={day.tanggal} day={day} />
            ))}
          </div>

          {!selected && topToday.length > 0 && (
            <div>
              <p className="mb-1.5 text-[11px] font-semibold uppercase tracking-wider text-tinta3">Prakiraan hujan tertinggi hari ini</p>
              <ul className="divide-y divide-garis rounded-md border border-garis">
                {topToday.map((d) => (
                  <li key={d.id}>
                    <Button
                      type="button"
                      onClick={() => setDistrictId(d.id)}
                      variant="ghost"
                      size="sm"
                      className="flex w-full items-center justify-between gap-3 px-3 py-2 text-left text-sm hover:bg-panel2"
                    >
                      <span className="font-semibold text-tinta">{d.nama}</span>
                      <span className="font-mono text-xs tabular-nums text-tinta2">
                        {fmt(d.day?.hujan_rata_mm)} mm · {d.day?.kondisi_dominan}
                      </span>
                    </Button>
                  </li>
                ))}
              </ul>
            </div>
          )}
        </div>
      )}

      <p className="mt-4 border-t border-garis pt-2 text-[11px] text-tinta3">
        <strong className="text-tinta2">Sumber: BMKG</strong> · prakiraan, bukan hasil pengamatan lapangan
        {updated ? ` · diperbarui ${updated}` : ''}
        {data?.meta.kedaluwarsa && data.data.some((d) => d.hari.length > 0) && (
          <span className="ml-1 font-semibold text-chip-warn-fg">· data belum diperbarui &gt;18 jam</span>
        )}
      </p>
    </Panel>
  );
}
