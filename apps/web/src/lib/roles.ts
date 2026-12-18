/**
 * Role yang boleh membuka menu data BPS: Statistik Harga & Iklim, Data Strategis BPS,
 * dan Master Wilayah & SLS. Viewer dan admin sengaja tidak termasuk.
 */
export const BPS_DATA_ROLES = ['superadmin', 'operator', 'statistisi'];

/** Role yang membaca laporan semua orang (selaras dengan User::ROLES_VIEW_ALL_REPORTS di API). */
const VIEW_ALL_ROLES = ['superadmin', 'admin', 'operator', 'statistisi'];

/**
 * Petugas lapangan murni: hanya melihat laporan miliknya.
 * Pengawas KSA memegang petugas + operator, sehingga tidak dibatasi.
 * Akun `viewer` (pimpinan) juga tidak dibatasi karena hak baca global.
 */
export function isFieldOfficerOnly(roles: readonly string[] | undefined): boolean {
  return !!roles?.includes('petugas') && !roles.some((role) => VIEW_ALL_ROLES.includes(role)) && !roles.includes('viewer');
}

/**
 * Mengembalikan true bila akun memiliki peran `petugas` DAN `viewer` (dobel role).
 * Digunakan untuk menampilkan menu pelaporan (Buat Laporan Baru, /m) di samping menu analitik viewer.
 */
export function isOfficerAndViewer(roles: readonly string[] | undefined): boolean {
  return !!roles?.includes('petugas') && roles.includes('viewer') && !roles.some((role) => VIEW_ALL_ROLES.includes(role));
}

/** Role yang menggunakan dashboard analitik eksekutif (Admin & Viewer). */
export function isAdminOrViewer(roles: readonly string[] | undefined): boolean {
  return !!roles?.some((role) => role === 'admin' || role === 'viewer');
}
