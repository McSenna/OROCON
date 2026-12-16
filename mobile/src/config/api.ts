import Constants from 'expo-constants'
import { DEFAULT_LAN_API_BASE, resolveApiBaseUrl } from './apiResolution'
export { isValidApiBaseUrl, normalizeBaseUrl, resolveApiBaseUrl, STAGING_API_BASE } from './apiResolution'

/** Default LAN fallback — replace with your PC IP for physical devices. */
export { DEFAULT_LAN_API_BASE }

const UNREACHABLE_DEVICE_HOSTS = ['10.53.126.32', 'localhost', '127.0.0.1'] as const

let hasWarnedUnreachableBase = false

/** Dev-only: warn when the resolved base is unlikely to work on a physical device. */
export function warnIfUnreachableApiBase(base: string): void {
  if (!__DEV__ || hasWarnedUnreachableBase) return

  const lower = base.toLowerCase()
  if (UNREACHABLE_DEVICE_HOSTS.some((host) => lower.includes(host))) {
    hasWarnedUnreachableBase = true
    console.warn('[WARNING] API base may not be reachable from physical device')
  }
}

/**
 * The Node/TypeScript API base. Routes resolve as <base>/login, <base>/me.
 * Priority: EXPO_PUBLIC_API_BASE → EXPO_PUBLIC_API_BASE_URL → app.json extra → LAN fallback.
 */
export function getApiBaseUrl(): string {
  const extra = Constants.expoConfig?.extra as { apiBase?: string; stagingProfile?: string } | undefined
  const resolved = resolveApiBaseUrl({
    stagingProfile: extra?.stagingProfile,
    envApiBase: process.env.EXPO_PUBLIC_API_BASE,
    envApiBaseUrl: process.env.EXPO_PUBLIC_API_BASE_URL,
    extraApiBase: extra?.apiBase,
    development: __DEV__,
  })
  warnIfUnreachableApiBase(resolved)
  return resolved
}

export function buildApiUrl(path: string): string {
  const base = getApiBaseUrl()
  const p = path.startsWith('/') ? path : `/${path}`
  return `${base}${p}`
}

// There is deliberately no uploads base URL. Selfies, government ID images,
// complaint photos and generated documents live in a private bucket and are
// read only through authenticated routes that re-check who is asking, never
// from a static path the device could construct for itself.
