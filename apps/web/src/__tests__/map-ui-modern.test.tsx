import type { ReactNode } from 'react';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { MemoryRouter } from 'react-router-dom';
import { MapLegend, MapView } from '../components/MapView';
import { REPORT_TYPE_LABEL, type Report } from '../lib/types';

vi.mock('react-leaflet', () => ({
  MapContainer: ({ children, className }: { children: ReactNode; className?: string }) => (
    <div data-testid="map-container" className={className}>{children}</div>
  ),
  TileLayer: ({
    url,
    attribution,
    subdomains,
    className,
  }: {
    url: string;
    attribution?: string;
    subdomains?: string | string[];
    className?: string;
  }) => (
    <div
      data-testid="tile-layer"
      data-url={url}
      data-attribution={attribution ?? ''}
      data-subdomains={subdomains === undefined ? '__undefined__' : String(subdomains)}
      data-has-subdomains-prop={subdomains === undefined ? 'no' : 'yes'}
      data-classname={className ?? ''}
    />
  ),
  CircleMarker: ({
    children,
    center,
    pathOptions,
  }: {
    children?: ReactNode;
    center: [number, number];
    pathOptions?: { fillColor?: string };
  }) => (
    <div
      data-testid="circle-marker"
      data-lat={center[0]}
      data-lng={center[1]}
      data-color={pathOptions?.fillColor ?? ''}
    >
      {children}
    </div>
  ),
  Popup: ({ children }: { children: ReactNode }) => <div data-testid="popup">{children}</div>,
  Tooltip: ({ children }: { children: ReactNode }) => <div data-testid="tooltip">{children}</div>,
  GeoJSON: () => <div data-testid="geojson" />,
  useMap: () => ({
    fitBounds: vi.fn(),
    flyTo: vi.fn(),
  }),
}));

vi.mock('../components/SlsBoundaryLayer', () => ({
  SlsBoundaryLayer: () => <div data-testid="sls-boundary-layer" />,
}));

const reports: Report[] = [
  {
    id: 1,
    report_number: 'LH-001',
    report_type: 'pest',
    status: 'Submitted',
    report_date: '2026-12-01',
    district_id: 1,
    village_id: null,
    sls_id: null,
    location_name: 'Kencong',
    address_detail: null,
    latitude: -8.17,
    longitude: 113.7,
    is_coordinate_mismatch: false,
    notes: null,
    created_at: '2026-12-01T08:00:00Z',
    user_id: 10,
    user: { id: 10, name: 'Petugas A', email: 'a@jagapadi.test' },
    district: { id: 1, code: '3509010', name: 'Kencong', latitude: -8.17, longitude: 113.7 },
    pestDetail: {
      opt_id: 1,
      crop_type: 'padi',
      crop_age_days: 45,
      crop_phase: 'Vegetatif',
      intensity_level: 'Ringan',
      affected_area_ha: 1.2,
      threatened_area_ha: 0.5,
      control_recommendation: null,
    },
  },
];

afterEach(() => {
  cleanup();
});

function getTile() {
  return screen.getByTestId('tile-layer');
}

describe('Map UI modern', () => {
  it('default basemap modern (Esri World Topo) tanpa cartocdn dan tanpa subdomains undefined', () => {
    render(
      <MemoryRouter>
        <MapView reports={reports} />
      </MemoryRouter>,
    );

    expect(screen.getByRole('button', { name: /Peta Modern/i })).toBeTruthy();
    const tile = getTile();
    const url = tile.getAttribute('data-url') ?? '';
    expect(url).not.toMatch(/cartocdn\.com/i);
    expect(url).toMatch(/World_Topo_Map|arcgisonline/i);
    // Bug kontrak: subdomains tidak boleh diteruskan sebagai undefined.
    expect(tile.getAttribute('data-has-subdomains-prop')).toBe('no');
    expect(tile.getAttribute('data-subdomains')).toBe('__undefined__');
  });

  it('semua 5 basemap dapat dipilih tanpa error dan URL tile sesuai', () => {
    render(
      <MemoryRouter>
        <MapView reports={reports} />
      </MemoryRouter>,
    );

    const cases: Array<{ label: RegExp; url: RegExp; expectSubdomains?: boolean; className?: string }> = [
      { label: /Satelit/i, url: /World_Imagery|arcgisonline/i, expectSubdomains: false },
      { label: /OSM/i, url: /tile\.openstreetmap\.org/i, expectSubdomains: true, className: 'map-tiles-osm-clean' },
      { label: /Gelap/i, url: /tile\.openstreetmap\.org/i, expectSubdomains: true, className: 'map-tiles-dark' },
      { label: /Minimalis/i, url: /World_Light_Gray|Canvas|arcgisonline/i, expectSubdomains: false },
      { label: /Peta Modern/i, url: /World_Topo_Map|arcgisonline/i, expectSubdomains: false },
    ];

    for (const c of cases) {
      const btn = screen.getByRole('button', { name: c.label });
      fireEvent.click(btn);
      const tile = getTile();
      const url = tile.getAttribute('data-url') ?? '';
      expect(url).toMatch(c.url);
      expect(url).not.toMatch(/cartocdn\.com/i);

      const hasSubdomains = tile.getAttribute('data-has-subdomains-prop') === 'yes';
      if (c.expectSubdomains) {
        expect(hasSubdomains).toBe(true);
        expect(tile.getAttribute('data-subdomains')).not.toBe('__undefined__');
      } else {
        // Tidak boleh meneruskan subdomains=undefined (penyebab crash Leaflet).
        expect(hasSubdomains).toBe(false);
      }

      if (c.className) {
        expect(tile.getAttribute('data-classname') ?? '').toContain(c.className);
      }
    }
  });

  it('MapLegend menampilkan label jenis laporan, zona waspada/kluster, dan batas SLS saat showSls aktif', () => {
    render(<MapLegend types={['pest', 'harvest']} showSls />);

    expect(screen.getByText(REPORT_TYPE_LABEL.pest)).toBeTruthy();
    expect(screen.getByText(REPORT_TYPE_LABEL.harvest)).toBeTruthy();
    expect(screen.getByText('Zona Waspada / Kluster')).toBeTruthy();
    expect(screen.getByText('Batas SLS')).toBeTruthy();
  });
});
