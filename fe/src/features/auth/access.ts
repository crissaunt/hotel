import type { RouteLocationNormalized, RouteLocationResolved } from 'vue-router'
import type { Permission } from '@/api/types'
import { can } from '@/features/auth/session'

/**
 * Which permission a screen needs. Set on routes as `meta.permission`: one permission, or a list that must all be held.
 * Department pages that are not built yet fall back to their department's permission.
 */
/** `{ anyOf: [...] }` opens the screen when the user holds any one of them. */
export type RoutePermission = Permission | Permission[] | { anyOf: Permission[] }

export function isAnyOf(permission: RoutePermission): permission is { anyOf: Permission[] } {
  return typeof permission === 'object' && permission !== null && !Array.isArray(permission) && 'anyOf' in permission
}

const DEPARTMENT_PERMISSIONS: [prefix: string, permission: Permission][] = [
  ['/housekeeping', 'use-housekeeping'],
  ['/restaurant', 'use-restaurant'],
  ['/events', 'use-events'],
  ['/admin', 'manage-settings'],
]

export function requiredPermissions(route: RouteLocationNormalized | RouteLocationResolved): Permission[] {
  const declared = [...route.matched].reverse().find((record) => record.meta.permission)?.meta.permission as RoutePermission | undefined
  if (declared && isAnyOf(declared)) return []
  if (declared) return Array.isArray(declared) ? declared : [declared]
  const department = DEPARTMENT_PERMISSIONS.find(([prefix]) => route.path.startsWith(prefix))
  return department ? [department[1]] : []
}

/** True when the signed-in user may open the screen. The API enforces the same rules on every request. */
export function routeAllowed(route: RouteLocationNormalized | RouteLocationResolved) {
  const declared = [...route.matched].reverse().find((record) => record.meta.permission)?.meta.permission as RoutePermission | undefined
  if (declared && isAnyOf(declared)) return declared.anyOf.some((permission) => can(permission))
  return requiredPermissions(route).every((permission) => can(permission))
}
