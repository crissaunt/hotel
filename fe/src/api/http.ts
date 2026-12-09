import axios, { AxiosError } from 'axios'

const TOKEN_KEY = 'hotel.apiToken'

/** Base URL of the Laravel API. Set VITE_API_URL in fe/.env to point somewhere else. */
export const apiBaseUrl = import.meta.env.VITE_API_URL ?? 'http://127.0.0.1:8000/api'

export const http = axios.create({
  baseURL: apiBaseUrl,
  headers: { Accept: 'application/json' },
})

export function getToken() {
  try {
    return localStorage.getItem(TOKEN_KEY)
  } catch {
    return null
  }
}

export function setToken(token: string | null) {
  try {
    if (token) localStorage.setItem(TOKEN_KEY, token)
    else localStorage.removeItem(TOKEN_KEY)
  } catch {
    // Storage can be unavailable (private mode); the session then lasts until reload.
  }
}

http.interceptors.request.use((config) => {
  const token = getToken()
  if (token) config.headers.Authorization = `Bearer ${token}`
  return config
})

/** Called when the API rejects the token, so the app can send staff back to the login screen. */
let onUnauthorized: (() => void) | null = null
export function setUnauthorizedHandler(handler: () => void) {
  onUnauthorized = handler
}

http.interceptors.response.use(undefined, (error: AxiosError) => {
  if (error.response?.status === 401 && !String(error.config?.url || '').includes('auth/login')) {
    setToken(null)
    onUnauthorized?.()
  }
  return Promise.reject(error)
})

/** Turns any API failure into one sentence a desk clerk can act on. */
export function apiErrorMessage(error: unknown, fallback = 'Something went wrong. Please try again.') {
  if (!axios.isAxiosError(error)) return error instanceof Error ? error.message : fallback
  if (!error.response) return `Cannot reach the hotel server at ${apiBaseUrl}. Check that the backend is running.`
  const data = error.response.data as { message?: string; errors?: Record<string, string[]> } | undefined
  if (error.response.status === 403) return 'Your role does not allow this action.'
  const firstFieldError = data?.errors ? Object.values(data.errors)[0]?.[0] : undefined
  return firstFieldError || data?.message || fallback
}
