/** Preferensi tampilan: petugas di layar sempit otomatis memakai versi mobile (/m). */
export type ViewPreference = 'mobile' | 'desktop';

const STORAGE_KEY = 'jagapadi-view';
const NARROW_QUERY = '(max-width: 767px)';

export function readViewPreference(): ViewPreference | null {
  try {
    const value = localStorage.getItem(STORAGE_KEY);
    return value === 'mobile' || value === 'desktop' ? value : null;
  } catch {
    return null;
  }
}

export function setViewPreference(value: ViewPreference): void {
  try {
    localStorage.setItem(STORAGE_KEY, value);
  } catch {
    // Mode privat/penyimpanan penuh: preferensi hanya berlaku sesi ini.
  }
}

function isNarrowScreen(): boolean {
  return typeof window !== 'undefined' && typeof window.matchMedia === 'function' && window.matchMedia(NARROW_QUERY).matches;
}

/** Halaman awal setelah login: `/m` untuk petugas (layar sempit atau memilih mobile), selain itu `/`. */
export function homePathFor(roles: readonly string[] | undefined): string {
  if (!roles?.includes('petugas')) return '/';
  const preference = readViewPreference();
  if (preference) return preference === 'mobile' ? '/m' : '/';
  return isNarrowScreen() ? '/m' : '/';
}
