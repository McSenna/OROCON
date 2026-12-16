import { unifiedApiBase } from './unifiedApi'
import { localExpoGoBase } from './localExpoGo'
import { officialApplicationEnabled, OFFICIAL_REGISTRATION_API } from './registrationRelease'
export { isValidApiBaseUrl, normalizeBaseUrl, resolveApiBaseUrl, STAGING_API_BASE } from './apiResolution'

/** Default LAN fallback — replace with your PC IP for physical devices. */
export { DEFAULT_LAN_API_BASE } from './apiResolution'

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
 * Core PHP API entry (PATH_INFO: …/index.php/<route>).
 * Priority: EXPO_PUBLIC_API_BASE → EXPO_PUBLIC_API_BASE_URL → app.json extra → LAN fallback.
 */
export function getApiBaseUrl(): string {
  if (officialApplicationEnabled()) return OFFICIAL_REGISTRATION_API
  const local = localExpoGoBase(__DEV__, process.env.EXPO_PUBLIC_LOCAL_EXPO_GO, process.env.EXPO_PUBLIC_UNIFIED_API_BASE)
  if (local) return local
  return unifiedApiBase(process.env.EXPO_PUBLIC_UNIFIED_LAB, process.env.EXPO_PUBLIC_UNIFIED_API_BASE, process.env.EXPO_PUBLIC_GENUINE_DEVELOPMENT) || 'https://unconfigured.invalid/index.php'
}

export function buildApiUrl(path: string): string {
  const base = getApiBaseUrl()
  const p = path.startsWith('/') ? path : `/${path}`
  return `${base}${p}`
}

/** Backend static files (uploads) — strip /index.php from API base. */
export function getUploadsBaseUrl(): string {
  const base = getApiBaseUrl()
  return base.replace(/\/index\.php$/i, '')
}
