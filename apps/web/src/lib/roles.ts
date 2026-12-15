/** Role yang membaca laporan semua orang (selaras dengan User::ROLES_VIEW_ALL_REPORTS di API). */
const VIEW_ALL_ROLES = ['superadmin', 'admin', 'operator', 'statistisi'];

/**
 * Petugas lapangan murni: hanya melihat laporan miliknya.
 * Pengawas KSA memegang petugas + operator, sehingga tidak dibatasi.
 */
export function isFieldOfficerOnly(roles: readonly string[] | undefined): boolean {
  return !!roles?.includes('petugas') && !roles.some((role) => VIEW_ALL_ROLES.includes(role));
}
