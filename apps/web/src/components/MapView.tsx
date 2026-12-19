import { useState } from 'react';
import type { Feature, Geometry } from 'geojson';
import L from 'leaflet';
import { CircleMarker, GeoJSON, MapContainer, Popup, TileLayer, Tooltip, useMap } from 'react-leaflet';
import { Link } from 'react-router-dom';
import { Crosshair, RotateCcw } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import { SlsBoundaryLayer } from './SlsBoundaryLayer';
import { BASEMAP_OPTIONS, DEFAULT_BASEMAP_ID, MAP_BASEMAPS, type BasemapId } from '../lib/mapBasemaps';
import { REPORT_TYPE_LABEL, type Report, type ReportType, type SlsGeoCollection } from '../lib/types';

const TYPE_COLOR: Record<ReportType, string> = {
  pest: '#16A34A',
  irrigation: '#2563EB',
  fertilizer: '#7C3AED',
  harvest: '#65A30D',
  weather: '#0EA5E9',
  equipment: '#78716C',
};

const JEMBER_CENTER: [number, number] = [-8.172, 113.7];

export interface PestClusterFeatureProps {
  cluster_id: string;
  opt_id: number;
  opt_name: string;
  point_count: number;
  total_affected_ha: number;
  buffer_radius_m: number;
  days: number;
}

export interface PestClusterCollection {
  type: 'FeatureCollection';
  features: Array<{
    type: 'Feature';
    properties: PestClusterFeatureProps;
    geometry: Geometry | null;
  }>;
  meta?: {
    days: number;
    cluster_count: number;
    total_points: number;
  };
}

function escapeHtml(value: string): string {
  return value
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

function formatNumber(value: number | string | null | undefined, maximumFractionDigits = 2): string {
  if (value == null || value === '') return '-';
  const n = Number(value);
  if (!Number.isFinite(n)) return String(value);
  return n.toLocaleString('id-ID', { maximumFractionDigits });
}

function reportHoverText(report: Report): string {
  const type = REPORT_TYPE_LABEL[report.report_type];
  const area = report.district?.name ?? report.location_name ?? 'Lokasi belum diisi';
  const ref = report.report_number ?? 'Draf';
  return `${type} · ${area} · ${ref}`;
}

export function ClusterLayer({ clusters }: { clusters: PestClusterCollection }) {
  const style: L.StyleFunction = () => ({
    color: '#ea580c',
    weight: 2,
    opacity: 0.95,
    dashArray: '6 4',
    fillColor: '#f97316',
    fillOpacity: 0.2,
  });

  const onEachFeature = (feature: Feature<Geometry, PestClusterFeatureProps>, layer: L.Layer) => {
    const p = feature.properties;
    const optName = escapeHtml(String(p.opt_name ?? 'OPT tidak diketahui'));
    const totalHa = formatNumber(p.total_affected_ha, 2);
    layer.bindPopup(
      `<div style="min-width:210px;font-size:12px;line-height:1.55">`
      + `<div style="display:flex;align-items:center;gap:8px;margin-bottom:6px">`
      + `<span style="display:inline-flex;align-items:center;border-radius:999px;background:#fff7ed;color:#c2410c;border:1px solid #fdba74;padding:2px 8px;font-size:10px;font-weight:700;letter-spacing:.02em">Potensi Outbreak</span>`
      + `</div>`
      + `<div style="font-weight:700;color:#9a3412;margin-bottom:4px">${optName}</div>`
      + `<div style="color:#475569">Titik laporan: <strong style="color:#0f172a">${p.point_count}</strong></div>`
      + `<div style="color:#475569">Total terdampak: <strong style="color:#0f172a">${totalHa} ha</strong></div>`
      + `<div style="color:#475569">Rentang: <strong style="color:#0f172a">${p.days} hari</strong></div>`
      + `</div>`,
    );
  };

  const layerKey = `clusters-${clusters.meta?.days ?? 0}-${clusters.features.length}-${clusters.features.map((f) => f.properties.cluster_id).join(',')}`;

  return (
    <GeoJSON
      key={layerKey}
      data={clusters as unknown as GeoJSON.GeoJsonObject}
      style={style}
      onEachFeature={onEachFeature}
    />
  );
}

function BasemapSwitcher({
  value,
  onChange,
}: {
  value: BasemapId;
  onChange: (next: BasemapId) => void;
}) {
  return (
    <div
      className="rounded-xl border border-border/70 bg-background/90 p-1.5 shadow-md backdrop-blur-md"
      aria-label="Pilihan basemap"
      role="group"
    >
      <p className="px-1 pb-1 text-[10px] font-semibold uppercase tracking-[0.08em] text-muted-foreground">Basemap</p>
      <div className="flex max-w-[220px] flex-wrap gap-1">
        {BASEMAP_OPTIONS.map((item) => {
          const active = item.id === value;
          return (
            <button
              key={item.id}
              type="button"
              aria-label={`Basemap ${item.label}`}
              aria-pressed={active}
              onClick={() => onChange(item.id)}
              className={`rounded-lg px-2 py-1 text-[11px] font-medium transition-colors ${
                active
                  ? 'bg-primary text-primary-foreground shadow-sm'
                  : 'bg-muted/50 text-foreground hover:bg-accent'
              }`}
            >
              {item.label}
            </button>
          );
        })}
      </div>
    </div>
  );
}

function MapQuickActions({ points }: { points: Report[] }) {
  const map = useMap();

  const focusPoints = () => {
    if (points.length === 0) {
      map.flyTo(JEMBER_CENTER, 10, { duration: 0.8 });
      return;
    }
    const bounds = L.latLngBounds(points.map((r) => [Number(r.latitude), Number(r.longitude)] as [number, number]));
    map.fitBounds(bounds.pad(0.2), { maxZoom: 15, animate: true });
  };

  const resetJember = () => {
    map.flyTo(JEMBER_CENTER, 10, { duration: 0.8 });
  };

  const btnClass =
    'inline-flex items-center gap-1.5 rounded-lg border border-border/70 bg-background/90 px-2.5 py-1.5 text-[11px] font-medium text-foreground shadow-md backdrop-blur-md transition-colors hover:bg-accent';

  return (
    <div className="flex flex-col gap-2">
      <button type="button" className={btnClass} onClick={focusPoints} aria-label="Fokus ke titik laporan">
        <Crosshair className="h-3.5 w-3.5" aria-hidden="true" />
        Fokus Titik
      </button>
      <button type="button" className={btnClass} onClick={resetJember} aria-label="Reset tampilan ke Jember">
        <RotateCcw className="h-3.5 w-3.5" aria-hidden="true" />
        Reset Jember
      </button>
    </div>
  );
}

function ReportPopupCard({ report }: { report: Report }) {
  const color = TYPE_COLOR[report.report_type];
  const typeLabel = REPORT_TYPE_LABEL[report.report_type];
  const location = [report.village?.name, report.district?.name].filter(Boolean).join(', ') || report.location_name || 'Lokasi belum diisi';

  return (
    <div className="min-w-[230px] space-y-2 p-1 text-xs leading-5 text-card-foreground">
      <div className="flex items-start justify-between gap-2">
        <span
          className="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-semibold text-white shadow-sm"
          style={{ backgroundColor: color }}
        >
          {typeLabel}
        </span>
        <span className="font-mono text-[10px] font-semibold text-muted-foreground">{report.report_number ?? 'Draf'}</span>
      </div>
      <div>
        <p className="font-medium text-foreground">{location}</p>
        {report.address_detail && <p className="text-[11px] text-muted-foreground">{report.address_detail}</p>}
      </div>
      <div className="space-y-0.5 rounded-lg bg-muted/40 px-2 py-1.5 text-[11px]">
        {report.pestDetail?.intensity_level && (
          <p><span className="text-muted-foreground">Keparahan:</span> <span className="font-medium">{report.pestDetail.intensity_level}</span></p>
        )}
        {report.pestDetail?.affected_area_ha != null && report.pestDetail.affected_area_ha !== '' && (
          <p><span className="text-muted-foreground">Luas terdampak:</span> <span className="font-medium">{formatNumber(report.pestDetail.affected_area_ha)} ha</span></p>
        )}
        {report.irrigationDetail?.physical_condition && (
          <p><span className="text-muted-foreground">Kondisi fisik:</span> <span className="font-medium">{report.irrigationDetail.physical_condition}</span></p>
        )}
        {report.harvestDetail?.commodity && (
          <p><span className="text-muted-foreground">Komoditas:</span> <span className="font-medium">{report.harvestDetail.commodity}</span></p>
        )}
        {!report.pestDetail?.intensity_level && !report.pestDetail?.affected_area_ha && !report.irrigationDetail?.physical_condition && !report.harvestDetail?.commodity && (
          <p className="text-muted-foreground">Tidak ada metadata tambahan.</p>
        )}
      </div>
      <Link className="inline-flex items-center font-semibold text-primary underline decoration-primary/40 underline-offset-2 hover:decoration-primary" to={`/reports/${report.id}`}>
        Buka detail laporan →
      </Link>
    </div>
  );
}

export function MapView({
  reports,
  clusters,
  slsBoundary,
  showClusters = false,
  heightClass = 'h-[380px] sm:h-[420px]',
}: {
  reports: Report[];
  clusters?: PestClusterCollection | null;
  slsBoundary?: SlsGeoCollection | null;
  showClusters?: boolean;
  heightClass?: string;
}) {
  const [basemap, setBasemap] = useState<BasemapId>(DEFAULT_BASEMAP_ID);
  const points = reports.filter((r) => r.latitude != null && r.longitude != null);
  const active = MAP_BASEMAPS[basemap];

  return (
    <Card className={`relative z-0 isolate w-full overflow-hidden rounded-xl border border-garis shadow-none ${heightClass}`}>
      <MapContainer
        center={JEMBER_CENTER}
        zoom={10}
        scrollWheelZoom={false}
        className="h-full w-full"
        attributionControl
      >
        <TileLayer
          key={basemap}
          url={active.url}
          attribution={active.attribution}
          maxZoom={active.maxZoom}
          className={active.tileClassName}
          {...(active.subdomains ? { subdomains: active.subdomains } : {})}
        />
        <SlsBoundaryLayer data={slsBoundary ?? null} />
        {points.map((report) => {
          const color = TYPE_COLOR[report.report_type];
          return (
            <CircleMarker
              key={report.id}
              center={[Number(report.latitude), Number(report.longitude)]}
              radius={8}
              pathOptions={{
                color: '#ffffff',
                weight: 2,
                fillColor: color,
                fillOpacity: 0.95,
              }}
            >
              <Tooltip direction="top" offset={[0, -8]} opacity={1}>
                <span className="text-[11px] font-medium">{reportHoverText(report)}</span>
              </Tooltip>
              <Popup>
                <ReportPopupCard report={report} />
              </Popup>
            </CircleMarker>
          );
        })}
        {clusters && showClusters && <ClusterLayer clusters={clusters} />}
        <div className="leaflet-top leaflet-right">
          <div className="leaflet-control !m-3">
            <BasemapSwitcher value={basemap} onChange={setBasemap} />
          </div>
        </div>
        <div className="leaflet-bottom leaflet-left">
          <div className="leaflet-control !m-3 !mb-10">
            <MapQuickActions points={points} />
          </div>
        </div>
      </MapContainer>
    </Card>
  );
}

export function MapLegend({ types, showSls = false }: { types: ReportType[]; showSls?: boolean }) {
  return (
    <ul className="flex flex-wrap items-center gap-2">
      {types.map((type) => (
        <li
          key={type}
          className="inline-flex items-center gap-2 rounded-full border border-border/60 bg-muted/60 px-2.5 py-1 text-[11px] font-medium text-muted-foreground"
        >
          <span
            aria-hidden="true"
            className="inline-block h-2.5 w-2.5 rounded-full shadow-[0_0_0_2px_rgba(255,255,255,0.9)]"
            style={{ backgroundColor: TYPE_COLOR[type] }}
          />
          <Badge variant="outline" className="border-transparent bg-transparent px-0 py-0 text-[11px] font-medium text-muted-foreground shadow-none">
            {REPORT_TYPE_LABEL[type]}
          </Badge>
        </li>
      ))}
      <li className="inline-flex items-center gap-2 rounded-full border border-border/60 bg-muted/60 px-2.5 py-1 text-[11px] font-medium text-muted-foreground">
        <span aria-hidden="true" className="inline-block h-2.5 w-2.5 rounded-full bg-orange-500 shadow-[0_0_0_2px_rgba(255,237,213,0.9)]" />
        <Badge variant="outline" className="border-transparent bg-transparent px-0 py-0 text-[11px] font-medium text-muted-foreground shadow-none">
          Zona Waspada / Kluster
        </Badge>
      </li>
      {showSls && (
        <li className="inline-flex items-center gap-2 rounded-full border border-border/60 bg-muted/60 px-2.5 py-1 text-[11px] font-medium text-muted-foreground">
          <span aria-hidden="true" className="inline-block h-3 w-3 rounded-sm border border-teal-700 bg-teal-500/25" />
          <Badge variant="outline" className="border-transparent bg-transparent px-0 py-0 text-[11px] font-medium text-muted-foreground shadow-none">
            Batas SLS
          </Badge>
        </li>
      )}
    </ul>
  );
}
