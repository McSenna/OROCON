export const STAGING_API_BASE = 'https://oroconnect-staging.test:8443/index.php'
export const STAGING_ADMIN_ORIGIN = 'https://oroconnect-staging.test:8444'
export const DEFAULT_API_PATH = '/oroconnect/backend/index.php'

function developmentApiBase(pageOrigin) {
  try {
    const origin = new URL(pageOrigin || (typeof window !== 'undefined' ? window.location.origin : '')).origin
    return `${origin}${DEFAULT_API_PATH}`
  } catch {
    return DEFAULT_API_PATH
  }
}

export function resolveApiBaseUrl({ mode, configured, pageOrigin, production = mode === 'production' }) {
  const value = typeof configured === 'string' ? configured.trim() : ''
  if (mode === 'staging') {
    if (value !== STAGING_API_BASE || pageOrigin !== STAGING_ADMIN_ORIGIN) throw new Error('Staging API or admin origin is missing or not allowlisted.')
    const url = new URL(value)
    if (url.protocol !== 'https:' || url.username || url.password || url.search || url.hash) {
      throw new Error('Staging API URL must be the exact HTTPS endpoint.')
    }
    return value
  }
  if (production) {
    let url
    try { url = new URL(value) } catch { throw new Error('Production requires an explicit HTTPS VITE_API_BASE_URL ending in /index.php.') }
    const loopback = url.hostname === 'localhost' || url.hostname.endsWith('.localhost') || /^127\./.test(url.hostname) || ['[::1]', '0.0.0.0'].includes(url.hostname)
    if (url.protocol !== 'https:' || loopback || url.username || url.password || url.search || url.hash || !url.pathname.endsWith('/index.php')) {
      throw new Error('Production requires an explicit HTTPS VITE_API_BASE_URL ending in /index.php, without loopback, credentials, query or fragment.')
    }
    return url.href
  }
  return value || developmentApiBase(pageOrigin)
}
