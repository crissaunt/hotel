import { computed, ref } from 'vue'
import { api } from '@/api/frontOffice'
import { getToken, setToken } from '@/api/http'
import type { ApiUser, Permission } from '@/api/types'
import { currentCashier } from '@/features/front-office/stores/cashier'

/** The signed-in staff member and their roles. */
export const currentUser = ref<ApiUser | null>(null)
export const isSignedIn = computed(() => Boolean(currentUser.value))

/** Admin accounts are kept inside the admin portal: they cannot open Front Office or any other department's screens. */
export const isAdmin = computed(() => currentUser.value?.roles.includes('admin') ?? false)

function remember(user: ApiUser) {
  currentUser.value = user
  currentCashier.value = user.name
}

export async function signIn(email: string, password: string) {
  const { token, user } = await api.login(email, password)
  setToken(token)
  remember(user)
}

/** Restores the session from a saved token. Returns false when there is no valid token. */
export async function restoreSession() {
  if (currentUser.value) return true
  if (!getToken()) return false
  try {
    remember(await api.me())
    return true
  } catch {
    setToken(null)
    return false
  }
}

export async function signOut() {
  try {
    await api.logout()
  } catch {
    // The token may already be gone; signing out locally is what matters.
  }
  setToken(null)
  currentUser.value = null
  currentCashier.value = ''
}

/**
 * True when the signed-in user holds any of the permissions. This only decides what the app shows:
 * the API checks every request against the same role map, so hiding a screen is not the security boundary.
 */
export function can(...permissions: Permission[]) {
  const granted = currentUser.value?.permissions || []
  return permissions.some((permission) => granted.includes(permission))
}

export function hasRole(...roles: string[]) {
  const held = currentUser.value?.roles || []
  return roles.some((role) => held.includes(role))
}
