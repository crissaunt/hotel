/** Where admins land. Admin accounts only use the admin portal. */
export const ADMIN_HOME = '/admin/overview'

/** True for `/admin` and every screen under `/admin/`, not look-alikes such as `/administrator`. */
export function isAdminPortalPath(path: string): boolean {
  return path === '/admin' || path.startsWith('/admin/')
}

/**
 * Where to send a user before they open `path`: null when they may stay, otherwise the admin overview.
 * Only admins are redirected; every other role is left to the normal permission checks.
 */
export function adminPortalRedirect(path: string, isAdmin: boolean): string | null {
  return !isAdmin || isAdminPortalPath(path) ? null : ADMIN_HOME
}

/**
 * How a deposit can be paid when booking. Cash goes into the staff member's open till, and admins
 * have no till (Cashiering is outside the admin portal), so they are not offered cash.
 */
export function depositMethods(isAdmin: boolean): string[] {
  return ['Card', ...(isAdmin ? [] : ['Cash']), 'Mobile money', 'Bank transfer']
}
