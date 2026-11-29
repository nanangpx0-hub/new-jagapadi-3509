import { useEffect, useMemo, useRef, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { MapContainer, TileLayer, GeoJSON, Marker, Tooltip, useMap } from 'react-leaflet';
import L from 'leaflet';
import type { Feature, Geometry } from 'geojson';
import { ChevronDown, ChevronUp, Layers, MapPinned, TriangleAlert } from 'lucide-react';
import {
  getDistrictGeo,
  type DistrictGeoCollection,
  type DistrictGeoProperties,
  type PhenomenonMatrixRow,
  type PhenomenonSummary,
} from '../../lib/api';
import {
  CHOROPLETH_SPECIAL,
  getChoroplethBins,
  getChoroplethColor,
  isSuppressed,
  safeNum,
  useChartColors,
} from '../../lib/phenomenaCharts';
import { Button } from '@/components/ui/button';
import {
  Card,
  CardHeader,
  CardTitle,
  CardDescription,
  CardContent,
} from '@/components/ui/card';

interface ChoroplethProps {
  summary: PhenomenonSummary;
  selectedDistrictId: string;
  onSelectDistrict: (id: string) => void;
  onMapReady?: () => void;
  isPrint?: boolean;
}

const JEMBER_CENTER: [number, number] = [-8.24, 113.68];

function AnomalyMarker({
  lat,
  lng,
  name,
  code,
  anomalies,
  onClick,
}: {
  lat: number;
  lng: number;
  name: string;
  code: string;
  anomalies: string[];
  onClick: () => void;
}) {
  const icon = useMemo(() => {
    return L.divIcon({
      className: 'custom-anomaly-pin',
      html: `
        <div style="
          background-color: #dc2626;
          color: white;
          width: 22px;
          height: 22px;
          border-radius: 9999px;
          display: flex;
          align-items: center;
          justify-content: center;
          box-shadow: 0 2px 5px rgba(0,0,0,0.3);
          border: 2px solid white;
          font-weight: bold;
          font-size: 11px;
        " title="Anomali KSA: ${name.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;')}">
          ⚠
        </div>
      `,
      iconSize: [22, 22],
      iconAnchor: [11, 11],
    });
  }, [name]);

  return (
    <Marker
      position={[lat, lng]}
      icon={icon}
      eventHandlers={{
        click: onClick,
      }}
    >
      <Tooltip direction="top" offset={[0, -10]}>
        <div className="text-xs">
          <p className="font-bold text-red-600">⚠ Anomali KSA: {code} — {name}</p>
          <ul className="mt-1 list-disc pl-3 text-[10px]">
            {anomalies.map((a, i) => (
              <li key={i}>{a}</li>
            ))}
          </ul>
        </div>
      </Tooltip>
    </Marker>
  );
}

function MapNotifier({ onReady }: { onReady?: () => void }) {
  const map = useMap();
  useMemo(() => {
    if (onReady) {
      map.whenReady(onReady);
    }
  }, [map, onReady]);
  return null;
}

/**
 * Sesuaikan tampilan ke batas 31 kecamatan sekali saat data batas tersedia, dan aktifkan
 * zoom roda-mouse hanya setelah peta diklik (agar menggulir halaman tidak men-zoom peta).
 */
function FitToDistricts({ data, interactive }: { data: DistrictGeoCollection | undefined; interactive: boolean }) {
  const map = useMap();
  const fitted = useRef(false);

  useEffect(() => {
    if (!data || fitted.current) return;
    const withGeometry = data.features.filter((f) => f.geometry);
    if (withGeometry.length === 0) return;
    const bounds = L.geoJSON({ type: 'FeatureCollection', features: withGeometry } as GeoJSON.FeatureCollection).getBounds();
    if (bounds.isValid()) {
      // Sisi kiri diberi ruang selebar kotak legenda (kiri bawah) agar kecamatan barat
      // (Kencong, Gumukmas, Puger) tidak tertutup; mode cetak tanpa ruang tambahan.
      map.fitBounds(bounds, interactive
        ? { paddingTopLeft: [200, 12], paddingBottomRight: [12, 12] }
        : { padding: [12, 12] });
      fitted.current = true;
    }
  }, [data, map]);

  useEffect(() => {
    if (!interactive) return;
    const enable = () => map.scrollWheelZoom.enable();
    const disable = () => map.scrollWheelZoom.disable();
    map.on('click', enable);
    map.on('mouseout', disable);
    return () => {
      map.off('click', enable);
      map.off('mouseout', disable);
    };
  }, [map, interactive]);

  return null;
}

export function DistrictChoropleth({
  summary,
  selectedDistrictId,
  onSelectDistrict,
  onMapReady,
  isPrint = false,
}: ChoroplethProps) {
  const { isDark } = useChartColors();
  const legendRef = useRef<HTMLDivElement | null>(null);

  // Mobile (<640px) default terlipat; desktop (>=640px) default terbuka; print selalu terbuka
  const [isLegendOpen, setIsLegendOpen] = useState<boolean>(() => {
    if (isPrint) return true;
    if (typeof window !== 'undefined') {
      return window.innerWidth >= 640;
    }
    return true;
  });

  const legendExpanded = isPrint || isLegendOpen;

  // Cegah klik/scroll pada legenda menggeser atau men-zoom peta Leaflet
  useEffect(() => {
    const el = legendRef.current;
    if (!el) return;
    L.DomEvent.disableClickPropagation(el);
    L.DomEvent.disableScrollPropagation(el);
  }, []);

  const { data: geoData, isLoading, isError } = useQuery<DistrictGeoCollection>({
    queryKey: ['district-geo'],
    queryFn: () => getDistrictGeo(0.001),
    staleTime: 1000 * 60 * 60, // 1 jam
  });

  // Map district_id ke data matriks
  const matrixMap = useMemo(() => {
    const map = new Map<number, PhenomenonMatrixRow>();
    for (const row of summary.matrix) {
      map.set(row.district_id, row);
    }
    return map;
  }, [summary.matrix]);

  // Max laporan untuk gradasi warna
  const maxReports = useMemo(() => {
    let max = 0;
    for (const row of summary.matrix) {
      if (row.district_id === 0) continue;
      const count = safeNum(row.total_reports);
      if (count && count > max) max = count;
    }
    return Math.max(max, 5);
  }, [summary.matrix]);

  // Satu sumber kebenaran kelas warna & warna status khusus
  const bins = useMemo(() => getChoroplethBins(maxReports, isDark), [maxReports, isDark]);
  const specialColors = isDark ? CHOROPLETH_SPECIAL.dark : CHOROPLETH_SPECIAL.light;
  const polygonFillOpacity = isDark ? 0.75 : 0.65;

  // KSA anomalies per district
  const anomaliesMap = useMemo(() => {
    const map = new Map<number, string[]>();
    for (const item of summary.ksa_crosscheck ?? []) {
      const list = map.get(item.district_id) ?? [];
      list.push(`${item.type}: ${item.explanation}`);
      map.set(item.district_id, list);
    }
    return map;
  }, [summary.ksa_crosscheck]);

  // Style Leaflet GeoJSON feature
  const styleFeature = (feature?: Feature<Geometry, DistrictGeoProperties>) => {
    if (!feature) return {};
    const dId = feature.properties.id;
    const row = matrixMap.get(dId);
    const count = row ? row.total_reports : 0;
    const suppressed = row ? isSuppressed(row.total_reports) : false;
    const isBlankSpot = !suppressed && (safeNum(count) ?? 0) <= 0;
    const isSelected = String(dId) === selectedDistrictId;

    const fillColor = getChoroplethColor(count, maxReports, suppressed, isDark);

    return {
      fillColor,
      weight: isSelected ? 2.5 : 1,
      opacity: 1,
      dashArray: isBlankSpot && !isSelected ? '4 3' : undefined,
      color: isSelected
        ? isDark
          ? '#38bdf8'
          : '#0284c7'
        : isBlankSpot
          ? specialColors.blankSpotBorder
          : isDark
            ? '#475569'
            : '#94a3b8',
      fillOpacity: polygonFillOpacity,
    };
  };

  const onEachFeature = (feature: Feature<Geometry, DistrictGeoProperties>, layer: L.Layer) => {
    const p = feature.properties;
    const row = matrixMap.get(p.id);
    const count = row ? row.total_reports : 0;
    const verified = row ? row.verified_reports : 0;
    const suppressed = row ? isSuppressed(row.total_reports) : false;
    const pestHa = row
      ? isSuppressed(row.affected_pest_ha)
        ? '<3'
        : (safeNum(row.affected_pest_ha) ?? 0).toFixed(2)
      : '0.00';

    const countText = suppressed ? '<3 (tersupresi)' : `${count} laporan`;
    const verifiedText = suppressed ? '<3' : `${verified}`;

    const esc = (s: string) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    layer.bindTooltip(
      `
      <div style="padding: 2px 4px; font-family: inherit;">
        <strong style="font-size: 12px;">${esc(String(p.code ?? ''))} — ${esc(String(p.name ?? ''))}</strong><br/>
        <span style="font-size: 11px;">Total: <b>${countText}</b> (Terverifikasi: ${verifiedText})</span><br/>
        <span style="font-size: 11px;">Terdampak OPT: <b>${pestHa} Ha</b></span>
      </div>
      `,
      { sticky: true },
    );

    layer.on({
      click: () => {
        onSelectDistrict(String(p.id) === selectedDistrictId ? '' : String(p.id));
      },
      mouseover: (e) => {
        const target = e.target as L.Path;
        target.setStyle({ weight: 2.5, fillOpacity: 0.9 });
      },
      mouseout: (e) => {
        const target = e.target as L.Path;
        const isSelected = String(p.id) === selectedDistrictId;
        target.setStyle({
          weight: isSelected ? 2.5 : 1,
          fillOpacity: polygonFillOpacity,
        });
      },
    });
  };

  // Anomaly markers with valid centroid
  const anomalyMarkers = useMemo(() => {
    if (!geoData?.features) return [];
    const markers: Array<{
      id: number;
      code: string;
      name: string;
      lat: number;
      lng: number;
      anomalies: string[];
    }> = [];

    for (const f of geoData.features) {
      const dId = f.properties.id;
      const anom = anomaliesMap.get(dId);
      if (anom && anom.length > 0 && f.properties.centroid) {
        markers.push({
          id: dId,
          code: f.properties.code,
          name: f.properties.name,
          lat: f.properties.centroid.latitude,
          lng: f.properties.centroid.longitude,
          anomalies: anom,
        });
      }
    }
    return markers;
  }, [geoData, anomaliesMap]);

  const swatchBorder = isDark ? 'rgba(255, 255, 255, 0.22)' : 'rgba(0, 0, 0, 0.16)';
  const swatchTileBase = isDark ? '#1e293b' : '#ffffff';

  return (
    <Card
      role="img"
      aria-label="Peta Choropleth Sebaran Laporan Fenomena per Kecamatan Kabupaten Jember"
      className="relative flex flex-col rounded-xl border-garis bg-panel text-foreground shadow-sm"
    >
      <CardHeader className="flex flex-col space-y-0 border-b border-garis p-3.5">
        <div className="flex items-center justify-between gap-2">
          <div>
            <CardTitle className="text-sm font-bold leading-normal text-foreground">
              Sebaran Laporan per Kecamatan
            </CardTitle>
            <CardDescription className="text-[11px] text-muted-foreground">
              Klik poligon kecamatan untuk memfilter halaman analitik ini.
            </CardDescription>
          </div>
          {selectedDistrictId && (
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={() => onSelectDistrict('')}
              className="h-auto rounded-md border-garis bg-panel2 px-2 py-1 text-[11px] font-bold text-cta hover:bg-garis"
            >
              Hapus Filter Kecamatan
            </Button>
          )}
        </div>
      </CardHeader>

      <CardContent className="relative p-0">
        {/* Map Area */}
        <div className="relative h-[340px] w-full overflow-hidden bg-panel2">
          {isLoading ? (
            <div className="flex h-full items-center justify-center text-xs text-muted-foreground">
              Memuat batas wilayah kecamatan...
            </div>
          ) : isError ? (
            <div className="flex h-full items-center justify-center text-xs text-chip-ditolak-fg">
              Gagal memuat batas wilayah.
            </div>
          ) : (
            <MapContainer
              center={JEMBER_CENTER}
              zoom={9}
              scrollWheelZoom={false}
              dragging={!isPrint}
              className="district-choropleth h-full w-full"
              attributionControl={!isPrint}
            >
              <MapNotifier onReady={onMapReady} />
              <FitToDistricts data={geoData} interactive={!isPrint} />
              <TileLayer
                attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OSM</a>'
                url={
                  isDark
                    ? 'https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png'
                    : 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png'
                }
              />
              {geoData && (
                <GeoJSON
                  key={`geojson-${selectedDistrictId}-${isDark}-${summary.period_label}-${summary.regency.total_reports}-${summary.regency.affected_pest_ha}`}
                  data={geoData as GeoJSON.GeoJsonObject}
                  style={styleFeature}
                  onEachFeature={onEachFeature}
                />
              )}
              {anomalyMarkers.map((m) => (
                <AnomalyMarker
                  key={`anomaly-${m.id}`}
                  lat={m.lat}
                  lng={m.lng}
                  name={m.name}
                  code={m.code}
                  anomalies={m.anomalies}
                  onClick={() => onSelectDistrict(String(m.id))}
                />
              ))}
            </MapContainer>
          )}

          {/* Kotak Legenda Peta (kiri bawah agar tidak menutupi atribusi OSM di kanan bawah) */}
          <div
            ref={legendRef}
            role="group"
            aria-label="Legenda peta sebaran laporan"
            onMouseDown={(e) => e.stopPropagation()}
            onWheel={(e) => e.stopPropagation()}
            className={`pointer-events-auto absolute bottom-2 left-2 z-[1000] max-w-[220px] overflow-hidden rounded-lg border border-garis shadow-lg ring-1 ring-black/5 dark:ring-white/10 ${
              isPrint ? '' : 'backdrop-blur-sm'
            }`}
            style={{
              background: isPrint
                ? 'var(--panel)'
                : 'linear-gradient(180deg, color-mix(in srgb, var(--panel) 97%, transparent), color-mix(in srgb, var(--panel-2) 97%, transparent))',
              WebkitPrintColorAdjust: 'exact',
              printColorAdjust: 'exact',
            }}
          >
            {/* Header Legenda Berpita */}
            <Button
              type="button"
              variant="ghost"
              size="sm"
              aria-expanded={legendExpanded}
              disabled={isPrint}
              onClick={() => setIsLegendOpen((prev) => !prev)}
              className="flex h-auto w-full items-center justify-between gap-2 rounded-md px-2.5 py-1.5 text-left text-[11px] font-bold hover:bg-transparent disabled:opacity-100 sm:text-xs"
              style={{
                backgroundColor: 'var(--sawah-700)',
                color: '#ffffff',
                WebkitPrintColorAdjust: 'exact',
                printColorAdjust: 'exact',
              }}
            >
              <span className="inline-flex items-center gap-1.5">
                <Layers size={13} aria-hidden="true" />
                <span>Legenda Peta</span>
              </span>
              {!isPrint && (
                <span className="sm:hidden" aria-hidden="true">
                  {legendExpanded ? <ChevronDown size={13} /> : <ChevronUp size={13} />}
                </span>
              )}
            </Button>

            {/* Isi Legenda */}
            {legendExpanded && (
              <div className="space-y-2 p-2.5 text-[11px] sm:text-xs">
                {/* Kelompok 1: Jumlah laporan */}
                <div>
                  <p className="mb-1 text-[10px] font-bold uppercase tracking-wider text-muted-foreground">
                    Jumlah laporan
                  </p>
                  <div className="space-y-1">
                    {bins.map((bin) => (
                      <div key={bin.key} className="flex items-center justify-between gap-2">
                        <span className="inline-flex items-center gap-1.5 text-foreground">
                          <span
                            aria-hidden="true"
                            className="h-3.5 w-5 shrink-0 overflow-hidden rounded-[3px] border"
                            style={{
                              borderColor: swatchBorder,
                              backgroundColor: swatchTileBase,
                              WebkitPrintColorAdjust: 'exact',
                              printColorAdjust: 'exact',
                            }}
                          >
                            <span
                              className="block h-full w-full"
                              style={{
                                backgroundColor: bin.color,
                                opacity: polygonFillOpacity,
                                WebkitPrintColorAdjust: 'exact',
                                printColorAdjust: 'exact',
                              }}
                            />
                          </span>
                          <span>{bin.label}</span>
                        </span>
                        <span className="font-mono tabular-nums text-right text-muted-foreground">
                          {bin.min === bin.max ? `${bin.min}` : `${bin.min}–${bin.max}`}
                        </span>
                      </div>
                    ))}
                  </div>
                </div>

                {/* Kelompok 2: Status khusus */}
                <div className="border-t border-garis pt-2">
                  <p className="mb-1 text-[10px] font-bold uppercase tracking-wider text-muted-foreground">
                    Status khusus
                  </p>
                  <div className="space-y-1">
                    {/* Blank-spot (arsir diagonal + border putus-putus) */}
                    <div className="flex items-center justify-between gap-2">
                      <span className="inline-flex items-center gap-1.5 text-foreground">
                        <span
                          aria-hidden="true"
                          className="h-3.5 w-5 shrink-0 rounded-[3px] border border-dashed"
                          style={{
                            borderColor: specialColors.blankSpotBorder,
                            backgroundColor: swatchTileBase,
                            backgroundImage: `repeating-linear-gradient(45deg, ${specialColors.blankSpot} 0 3px, transparent 3px 6px)`,
                            WebkitPrintColorAdjust: 'exact',
                            printColorAdjust: 'exact',
                          }}
                        />
                        <span>Blank-spot</span>
                      </span>
                      <span className="font-mono tabular-nums text-right text-muted-foreground">0</span>
                    </div>

                    {/* Tersupresi */}
                    <div className="flex items-center justify-between gap-2">
                      <span className="inline-flex items-center gap-1.5 text-foreground">
                        <span
                          aria-hidden="true"
                          className="h-3.5 w-5 shrink-0 overflow-hidden rounded-[3px] border"
                          style={{
                            borderColor: swatchBorder,
                            backgroundColor: swatchTileBase,
                            WebkitPrintColorAdjust: 'exact',
                            printColorAdjust: 'exact',
                          }}
                        >
                          <span
                            className="block h-full w-full"
                            style={{
                              backgroundColor: specialColors.suppressed,
                              opacity: polygonFillOpacity,
                              WebkitPrintColorAdjust: 'exact',
                              printColorAdjust: 'exact',
                            }}
                          />
                        </span>
                        <span>Tersupresi</span>
                      </span>
                      <span className="font-mono tabular-nums text-right text-muted-foreground">&lt;3, privasi</span>
                    </div>

                    {/* Anomali KSA */}
                    <div className="flex items-center justify-between gap-2">
                      <span className="inline-flex items-center gap-1.5 font-semibold text-red-700 dark:text-red-400">
                        <span className="flex w-5 shrink-0 items-center justify-center" aria-hidden="true">
                          <span
                            className="flex h-3.5 w-3.5 items-center justify-center rounded-full border-2 border-white bg-red-600 text-[8px] font-bold leading-none text-white shadow-sm"
                            style={{
                              WebkitPrintColorAdjust: 'exact',
                              printColorAdjust: 'exact',
                            }}
                          >
                            ⚠
                          </span>
                        </span>
                        <span>Anomali KSA</span>
                      </span>
                    </div>
                  </div>
                </div>
              </div>
            )}
          </div>
        </div>

        {/* Blank Spot Details Collapsible */}
        <div className="border-t border-garis p-3">
          <details className="group">
            <summary className="flex cursor-pointer items-center justify-between text-xs font-semibold text-foreground hover:text-cta">
              <span className="inline-flex items-center gap-1.5 text-chip-warn-fg">
                <TriangleAlert size={14} aria-hidden="true" />
                <span>Daftar {summary.coverage.blank_spot_districts.length} Kecamatan Blank-Spot (0 Laporan)</span>
              </span>
              <span className="text-[10px] text-muted-foreground group-open:hidden">Klik untuk melihat</span>
              <span className="text-[10px] text-muted-foreground hidden group-open:inline">Tutup</span>
            </summary>
            <div className="mt-2.5 flex flex-wrap gap-1.5 pt-1">
              {summary.coverage.blank_spot_districts.length === 0 ? (
                <p className="text-xs text-muted-foreground">Seluruh {summary.coverage.total_districts} kecamatan telah melapor.</p>
              ) : (
                summary.coverage.blank_spot_districts.map((d) => (
                  <Button
                    key={d.id}
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => onSelectDistrict(String(d.id))}
                    className="h-auto gap-1 rounded-full border-chip-warn-bg bg-chip-warn-bg px-2 py-0.5 text-[10px] font-medium text-chip-warn-fg transition-opacity hover:opacity-85"
                  >
                    <MapPinned size={11} aria-hidden="true" /> {d.code} — {d.name}
                  </Button>
                ))
              )}
            </div>
          </details>
        </div>
      </CardContent>
    </Card>
  );
}
