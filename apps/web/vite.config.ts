import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import { VitePWA } from 'vite-plugin-pwa';
import { fileURLToPath, URL } from 'node:url';

// Header keamanan untuk PWA (disajikan Vite di belakang Cloudflare Tunnel).
// script-src 'unsafe-inline' diperlukan oleh preamble React Refresh di mode dev;
// style-src 'unsafe-inline' diperlukan Leaflet/Recharts (atribut style dinamis).
// Tile peta: OpenStreetMap & CARTO. connect-src ws/wss untuk HMR Vite.
const csp = [
  "default-src 'self'",
  "script-src 'self' 'unsafe-inline'",
  "style-src 'self' 'unsafe-inline'",
  "img-src 'self' data: blob: https://*.tile.openstreetmap.org https://*.basemaps.cartocdn.com https://server.arcgisonline.com",
  "font-src 'self' data:",
  "connect-src 'self' ws: wss:",
  "worker-src 'self' blob:",
  "manifest-src 'self'",
  "object-src 'none'",
  "base-uri 'self'",
  "form-action 'self'",
  "frame-ancestors 'none'",
].join('; ');
const securityHeaders = {
  'Content-Security-Policy': csp,
  'X-Content-Type-Options': 'nosniff',
  'X-Frame-Options': 'DENY',
  'Referrer-Policy': 'strict-origin-when-cross-origin',
  'Permissions-Policy': 'camera=(self), geolocation=(self), microphone=()',
};

export default defineConfig({
  resolve: { alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) } },
  plugins: [react(), VitePWA({
    registerType: 'autoUpdate',
    includeAssets: ['icon.svg'],
    manifest: {
      name: 'JAGAPADI Kabupaten Jember 3509', short_name: 'JAGAPADI',
      theme_color: '#133D2B', background_color: '#F2F7F0', display: 'standalone',
      start_url: '/', scope: '/', lang: 'id',
      description: 'Sistem pelaporan dan analitik pertanian Kabupaten Jember (mitra statistik BPS)',
      icons: [{ src: '/icon.svg', sizes: 'any', type: 'image/svg+xml', purpose: 'any' }],
    },
    workbox: {
      navigateFallback: '/index.html', navigateFallbackDenylist: [/^\/(api|sanctum|storage)(\/|$)/], globPatterns: ['**/*.{js,css,html,svg,webmanifest}'],
      // Foto OPT (±800 KB total) tidak di-precache; disimpan saat pertama dilihat agar tetap tampil offline.
      runtimeCaching: [{
        urlPattern: ({ url }) => url.pathname.startsWith('/opt/foto/'),
        handler: 'CacheFirst',
        options: { cacheName: 'opt-photos', expiration: { maxEntries: 60, maxAgeSeconds: 60 * 60 * 24 * 90 } },
      }],
    },
  })],
  preview: { headers: securityHeaders },
  server: { host: '127.0.0.1', port: 5173, strictPort: true, headers: securityHeaders, proxy: {
    '/api': { target: 'http://127.0.0.1:8000', changeOrigin: true },
    '/sanctum': { target: 'http://127.0.0.1:8000', changeOrigin: true },
    '/storage': { target: 'http://127.0.0.1:8000', changeOrigin: true },
  } },
});
