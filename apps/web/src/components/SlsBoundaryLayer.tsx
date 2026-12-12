import type { Feature, FeatureCollection, Geometry } from 'geojson';
import L from 'leaflet';
import { useEffect } from 'react';
import { GeoJSON, MapContainer, TileLayer, useMap } from 'react-leaflet';
import { Card } from '@/components/ui/card';
import { MAP_BASEMAPS, DEFAULT_BASEMAP_ID } from '../lib/mapBasemaps';
import { formatSlsCode, type SlsGeoCollection, type SlsGeoProperties } from '../lib/types';

const JEMBER_CENTER: [number, number] = [-8.172, 113.7];

const SLS_STYLE: L.PathOptions = {
  color: '#0f766e',
  weight: 1.2,
  opacity: 0.9,
  fillColor: '#14b8a6',
  fillOpacity: 0.1,
  dashArray: '3 2',
};

const SLS_HOVER_STYLE: L.PathOptions = {
  weight: 2.2,
  opacity: 1,
  fillOpacity: 0.22,
  color: '#0d9488',
};

function escapeHtml(value: string): string {
  return value
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

/**
 * Layer poligon batas SLS (RT/RW/Dusun) untuk peta Leaflet.
 * Digambar di bawah marker laporan agar titik tetap terlihat.
 */
export function SlsBoundaryLayer({ data }: { data: SlsGeoCollection | null }) {
  if (!data || data.features.length === 0) return null;

  const onEachFeature = (feature: Feature<Geometry, SlsGeoProperties>, layer: L.Layer) => {
    const p = feature.properties;
    const luas = p.luas != null
      ? `${Number(p.luas).toLocaleString('id-ID', { maximumFractionDigits: 3 })} ha`
      : '—';
    const kk = p.kk != null ? p.kk.toLocaleString('id-ID') : '—';
    layer.bindPopup(
      `<div style="font-size:12px;line-height:1.6">`
      + `<strong style="color:#0f766e">${escapeHtml(p.name)}</strong>`
      + (p.idsubsls ? ` <span style="color:#64748b">(${escapeHtml(formatSlsCode(p))})</span>` : '')
      + `<br/>`
      + `<span style="color:#475569">${escapeHtml(p.village_name)}, ${escapeHtml(p.district_name)}</span><br/>`
      + `<span>Luas: ${luas} · KK: ${kk}</span></div>`,
    );

    const path = layer as L.Path;
    path.on({
      mouseover: () => path.setStyle(SLS_HOVER_STYLE),
      mouseout: () => path.setStyle(SLS_STYLE),
    });
  };

  const slsKey = `sls-${data.features.length}-${data.features[0]?.properties?.idsubsls ?? ''}-${data.features[data.features.length - 1]?.properties?.idsubsls ?? ''}`;

  return (
    <GeoJSON
      key={slsKey}
      data={data as unknown as FeatureCollection}
      style={() => ({ ...SLS_STYLE })}
      onEachFeature={onEachFeature}
    />
  );
}

/** Sesuaikan tampilan peta dengan cakupan batas SLS yang dimuat. */
export function FitBoundsToSls({ data }: { data: SlsGeoCollection | null }) {
  const map = useMap();

  useEffect(() => {
    if (!data || data.features.length === 0) return;
    const bounds = L.geoJSON(data as unknown as FeatureCollection).getBounds();
    if (bounds.isValid()) {
      map.fitBounds(bounds, { padding: [24, 24] });
    }
  }, [data, map]);

  return null;
}

/** Peta mandiri khusus menampilkan batas SLS (dipakai di Halaman Wilayah). */
export function SlsBoundaryMap({
  data,
  heightClass = 'h-[420px]',
}: {
  data: SlsGeoCollection | null;
  heightClass?: string;
}) {
  const basemap = MAP_BASEMAPS[DEFAULT_BASEMAP_ID];
  return (
    <Card className={`relative z-0 isolate w-full overflow-hidden rounded-md border border-garis shadow-none ${heightClass}`}>
      <MapContainer center={JEMBER_CENTER} zoom={12} scrollWheelZoom={false} className="h-full w-full">
        <TileLayer
          url={basemap.url}
          attribution={basemap.attribution}
          maxZoom={basemap.maxZoom}
          className={basemap.tileClassName}
          {...(basemap.subdomains ? { subdomains: basemap.subdomains } : {})}
        />
        <SlsBoundaryLayer data={data} />
        <FitBoundsToSls data={data} />
      </MapContainer>
    </Card>
  );
}
