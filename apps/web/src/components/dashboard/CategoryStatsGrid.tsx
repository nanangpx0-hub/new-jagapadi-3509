import { Bug, Droplets, FlaskConical, Leaf, Sprout, Wrench } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { DashboardCategories } from '../../lib/dashboardApi';

type CategoryKey = keyof DashboardCategories;

interface CategoryCardConfig {
  key: CategoryKey;
  reportType: string;
  title: string;
  icon: LucideIcon;
  color: string;
}

const CARDS: CategoryCardConfig[] = [
  { key: 'hama', reportType: 'pest', title: 'Laporan Hama / OPT', icon: Bug, color: 'text-emerald-700 bg-emerald-50 border-emerald-200' },
  { key: 'alsintan', reportType: 'equipment', title: 'Laporan Alsintan', icon: Wrench, color: 'text-stone-700 bg-stone-50 border-stone-200' },
  { key: 'pupuk', reportType: 'fertilizer', title: 'Laporan Pupuk', icon: FlaskConical, color: 'text-violet-700 bg-violet-50 border-violet-200' },
  { key: 'bibit', reportType: 'bibit', title: 'Laporan Bibit / Benih', icon: Sprout, color: 'text-lime-700 bg-lime-50 border-lime-200' },
  { key: 'irigasi', reportType: 'irrigation', title: 'Laporan Irigasi', icon: Droplets, color: 'text-blue-700 bg-blue-50 border-blue-200' },
  { key: 'lainnya', reportType: 'lainnya', title: 'Laporan Lainnya', icon: Leaf, color: 'text-amber-700 bg-amber-50 border-amber-200' },
];

function formatHa(value: number): string {
  return value.toLocaleString('id-ID', { maximumFractionDigits: 2 });
}

function summarizeMap(map: Record<string, number>, emptyLabel: string): string {
  const entries = Object.entries(map).filter(([, v]) => v > 0);
  if (entries.length === 0) return emptyLabel;
  return entries
    .slice(0, 3)
    .map(([k, v]) => `${k}: ${v}`)
    .join(' · ');
}

export function CategoryStatsGrid({
  categories,
  activeCategory,
  onSelectCategory,
  isViewer,
}: {
  categories: DashboardCategories;
  activeCategory: string;
  onSelectCategory: (reportType: string) => void;
  isViewer: boolean;
}) {
  return (
    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
      {CARDS.map((card) => {
        const data = categories[card.key];
        const active = activeCategory === card.reportType;
        const Icon = card.icon;
        const pending = Math.max(0, data.total - data.verified - data.rejected - data.draft);
        return (
          <button
            key={card.key}
            type="button"
            onClick={() => onSelectCategory(active ? '' : card.reportType)}
            className={`group rounded-lg border bg-panel p-4 text-left shadow-card transition-all hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cta/50 ${
              active ? 'border-cta ring-2 ring-cta/30' : 'border-garis'
            }`}
            aria-pressed={active}
            aria-label={`Filter kategori ${card.title}`}
          >
            <div className="flex items-start justify-between gap-3">
              <div className="min-w-0">
                <p className="text-[11px] font-semibold uppercase tracking-wider text-tinta3">{card.title}</p>
                <p className="mt-1 font-display text-2xl font-bold tabular-nums text-tinta">{data.total}</p>
              </div>
              <span className={`inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-md border ${card.color}`}>
                <Icon size={18} aria-hidden="true" />
              </span>
            </div>

            <div className="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px]">
              <span className="font-semibold text-chip-verifikasi-fg">
                Terverifikasi: <span className="tabular-nums">{data.verified}</span>
              </span>
              {!isViewer && pending > 0 && (
                <span className="font-medium text-chip-dikirim-fg">
                  Menunggu: <span className="tabular-nums">{pending}</span>
                </span>
              )}
              {!isViewer && data.rejected > 0 && (
                <span className="font-medium text-chip-ditolak-fg">
                  Ditolak: <span className="tabular-nums">{data.rejected}</span>
                </span>
              )}
            </div>

            <div className="mt-3 space-y-1 text-[11px] text-tinta2">
              {card.key === 'hama' && 'affected_area_ha' in data && (
                <>
                  <p>Luas terserang: <span className="font-semibold tabular-nums text-tinta">{formatHa(data.affected_area_ha)} ha</span></p>
                  <p>Luas terancam: <span className="font-semibold tabular-nums text-tinta">{formatHa(data.threatened_area_ha)} ha</span></p>
                  <p className="truncate" title={summarizeMap(data.by_intensity, 'Belum ada data intensitas')}>
                    Intensitas: <span className="font-medium text-tinta">{summarizeMap(data.by_intensity, '—')}</span>
                  </p>
                </>
              )}
              {card.key === 'alsintan' && 'total_units' in data && (
                <>
                  <p>Total unit: <span className="font-semibold tabular-nums text-tinta">{data.total_units} unit</span></p>
                  <p className="truncate" title={summarizeMap(data.by_condition, 'Belum ada data kondisi')}>
                    Kondisi: <span className="font-medium text-tinta">{summarizeMap(data.by_condition, '—')}</span>
                  </p>
                </>
              )}
              {card.key === 'pupuk' && 'by_availability' in data && (
                <p className="truncate" title={summarizeMap(data.by_availability, 'Belum ada data ketersediaan')}>
                  Ketersediaan: <span className="font-medium text-tinta">{summarizeMap(data.by_availability, '—')}</span>
                </p>
              )}
              {card.key === 'bibit' && 'top_varieties' in data && (
                <>
                  <p className="truncate" title={data.top_varieties.map((v) => `${v.name} (${v.count})`).join(', ') || data.note}>
                    Varietas teratas:{' '}
                    <span className="font-medium text-tinta">
                      {data.top_varieties.length > 0
                        ? data.top_varieties.slice(0, 2).map((v) => v.name).join(', ')
                        : '—'}
                    </span>
                  </p>
                  <p className="truncate text-tinta3">{data.note}</p>
                </>
              )}
              {card.key === 'irigasi' && 'service_area_ha' in data && (
                <>
                  <p>Luas layanan: <span className="font-semibold tabular-nums text-tinta">{formatHa(data.service_area_ha)} ha</span></p>
                  <p className="truncate" title={summarizeMap(data.by_condition, 'Belum ada data kondisi')}>
                    Kondisi fisik: <span className="font-medium text-tinta">{summarizeMap(data.by_condition, '—')}</span>
                  </p>
                </>
              )}
              {card.key === 'lainnya' && 'breakdown' in data && (
                <p>
                  Panen: <span className="font-semibold tabular-nums text-tinta">{data.breakdown.harvest}</span>
                  <span className="mx-1.5 text-tinta3">·</span>
                  Cuaca: <span className="font-semibold tabular-nums text-tinta">{data.breakdown.weather}</span>
                  {data.breakdown.other > 0 && (
                    <>
                      <span className="mx-1.5 text-tinta3">·</span>
                      Lain: <span className="font-semibold tabular-nums text-tinta">{data.breakdown.other}</span>
                    </>
                  )}
                </p>
              )}
            </div>

            {active && (
              <p className="mt-3 text-[10px] font-semibold uppercase tracking-wider text-cta">Filter aktif · klik untuk reset</p>
            )}
          </button>
        );
      })}
    </div>
  );
}
