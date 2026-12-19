/** Konfigurasi basemap Leaflet yang dipakai lintas komponen peta JAGAPADI. */

export type BasemapId = 'modern' | 'minimalis' | 'satellite' | 'dark' | 'osm';

export interface BasemapConfig {
  id: BasemapId;
  label: string;
  url: string;
  attribution: string;
  subdomains?: string | string[];
  maxZoom: number;
  /** Class CSS opsional untuk filter tile (mis. `map-tiles-dark`, `map-tiles-osm-clean`). */
  tileClassName?: string;
}

const OSM_ATTR = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';
const OSM_SUBDOMAINS = 'abc';

export const MAP_BASEMAPS: Record<BasemapId, BasemapConfig> = {
  modern: {
    id: 'modern',
    label: 'Peta Modern',
    url: 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Topo_Map/MapServer/tile/{z}/{y}/{x}',
    maxZoom: 19,
    attribution: 'Tiles &copy; Esri &mdash; Esri World Topo Map',
  },
  minimalis: {
    id: 'minimalis',
    label: 'Minimalis',
    url: 'https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Light_Gray_Base/MapServer/tile/{z}/{y}/{x}',
    maxZoom: 16,
    attribution: 'Tiles &copy; Esri &mdash; Esri Light Gray Canvas',
  },
  satellite: {
    id: 'satellite',
    label: 'Satelit',
    url: 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
    maxZoom: 19,
    attribution:
      'Tiles &copy; Esri &mdash; Source: Esri, Maxar, Earthstar Geographics, and the GIS User Community',
  },
  dark: {
    id: 'dark',
    label: 'Gelap',
    url: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
    subdomains: OSM_SUBDOMAINS,
    maxZoom: 19,
    attribution: OSM_ATTR,
    tileClassName: 'map-tiles-dark',
  },
  osm: {
    id: 'osm',
    label: 'OSM',
    url: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
    subdomains: OSM_SUBDOMAINS,
    maxZoom: 19,
    attribution: OSM_ATTR,
    tileClassName: 'map-tiles-osm-clean',
  },
};

export const DEFAULT_BASEMAP_ID: BasemapId = 'modern';

export const BASEMAP_OPTIONS: BasemapConfig[] = [
  MAP_BASEMAPS.modern,
  MAP_BASEMAPS.minimalis,
  MAP_BASEMAPS.satellite,
  MAP_BASEMAPS.dark,
  MAP_BASEMAPS.osm,
];
