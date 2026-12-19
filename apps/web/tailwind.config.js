import animate from 'tailwindcss-animate';

/**
 * Resolusi token warna CSS variable untuk Tailwind v3:
 * - Tanpa modifier opasitas (mis. `bg-popover`) -> `var(--popover)` solid (tanpa `color-mix` + `--tw-bg-opacity`).
 * - Dengan modifier opasitas (mis. `bg-primary/10`) -> `color-mix(in srgb, var(--primary) 10%, transparent)`.
 */
const alphaVar =
  (cssVar) =>
  ({ opacityValue }) => {
    if (opacityValue === undefined || String(opacityValue).startsWith('var(')) {
      return `var(${cssVar})`;
    }
    const pct = Number.isFinite(Number(opacityValue))
      ? `${Math.round(Number(opacityValue) * 10000) / 100}%`
      : `calc(${opacityValue} * 100%)`;
    return `color-mix(in srgb, var(${cssVar}) ${pct}, transparent)`;
  };

export default {
  darkMode: ['class', '.theme-dark'],
  content: ['./index.html', './src/**/*.{ts,tsx}'],
  theme: {
    extend: {
      colors: {
        // ---- Token shadcn/ui (dipetakan ke variabel tema JAGAPADI di index.css) ----
        border: alphaVar('--border'),
        input: alphaVar('--input'),
        ring: alphaVar('--ring'),
        background: alphaVar('--background'),
        foreground: alphaVar('--foreground'),
        primary: { DEFAULT: alphaVar('--primary'), foreground: alphaVar('--primary-foreground') },
        secondary: { DEFAULT: alphaVar('--secondary'), foreground: alphaVar('--secondary-foreground') },
        destructive: { DEFAULT: alphaVar('--destructive'), foreground: alphaVar('--destructive-foreground') },
        muted: { DEFAULT: alphaVar('--muted'), foreground: alphaVar('--muted-foreground') },
        accent: { DEFAULT: alphaVar('--accent'), foreground: alphaVar('--accent-foreground') },
        popover: { DEFAULT: alphaVar('--popover'), foreground: alphaVar('--popover-foreground') },
        card: { DEFAULT: alphaVar('--card'), foreground: alphaVar('--card-foreground') },
        brand: { DEFAULT: alphaVar('--padi-400'), deep: alphaVar('--sawah-950') },
        // ---- Token lama JAGAPADI (tetap tersedia) ----
        latar: 'var(--latar)',
        panel: 'var(--panel)',
        panel2: 'var(--panel-2)',
        tinta: 'var(--tinta)',
        tinta2: 'var(--tinta-2)',
        tinta3: 'var(--tinta-3)',
        sawah950: 'var(--sawah-950)',
        sawah800: 'var(--sawah-800)',
        sawah700: 'var(--sawah-700)',
        cta: 'var(--cta)',
        ctafg: 'var(--cta-fg)',
        padi: 'var(--padi-400)',
        garis: 'var(--garis)',
        ok: 'var(--ok)',
        err: 'var(--err)',
        chip: {
          draf: { bg: 'var(--chip-draf-bg)', fg: 'var(--chip-draf-fg)' },
          dikirim: { bg: 'var(--chip-dikirim-bg)', fg: 'var(--chip-dikirim-fg)' },
          verifikasi: { bg: 'var(--chip-verifikasi-bg)', fg: 'var(--chip-verifikasi-fg)' },
          ditolak: { bg: 'var(--chip-ditolak-bg)', fg: 'var(--chip-ditolak-fg)' },
          arsip: { bg: 'var(--chip-arsip-bg)', fg: 'var(--chip-arsip-fg)' },
          warn: { bg: 'var(--chip-warn-bg)', fg: 'var(--chip-warn-fg)' },
        },
        kpi: {
          green: { bg: 'var(--kpi-green-bg)', fg: 'var(--kpi-green-fg)' },
          amber: { bg: 'var(--kpi-amber-bg)', fg: 'var(--kpi-amber-fg)' },
          blue: { bg: 'var(--kpi-blue-bg)', fg: 'var(--kpi-blue-fg)' },
        },
        sidebar: {
          bg: 'var(--sidebar-bg)',
          fg: 'var(--sidebar-fg)',
          dim: 'var(--sidebar-fg-dim)',
          'fg-dim': 'var(--sidebar-fg-dim)',
          active: 'var(--sidebar-active)',
          activefg: 'var(--sidebar-active-fg)',
          'active-fg': 'var(--sidebar-active-fg)',
          card: 'var(--sidebar-card)',
          border: 'var(--sidebar-border)',
          accent: 'var(--sidebar-accent)',
        },
      },
      fontFamily: {
        display: ['"Bricolage Grotesque Variable"', 'system-ui', 'sans-serif'],
        body: ['"Public Sans Variable"', 'system-ui', 'sans-serif'],
        mono: ['"IBM Plex Mono"', 'ui-monospace', 'monospace'],
      },
      borderRadius: { lg: 'var(--radius)', md: 'calc(var(--radius) - 2px)', sm: 'calc(var(--radius) - 4px)', xl: 'calc(var(--radius) + 4px)' },
      boxShadow: {
        card: '0 10px 30px rgb(19 61 43 / .10)',
        pop: '0 16px 40px rgb(19 61 43 / .18)',
      },
    },
  },
  plugins: [animate],
};
