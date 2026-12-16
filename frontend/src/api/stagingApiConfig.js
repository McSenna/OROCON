/**
 * Where the admin dashboard finds the API.
 *
 * The backend is the Node/TypeScript service in backend/, which serves routes
 * directly off its own origin (…/login, …/residents). There is no PHP
 * dispatcher in the path any more, so a configured base URL that still ends in
 * a .php script is refused rather than quietly rewritten: it would point at a
 * backend that no longer exists.
 *
 * The guards that matter are unchanged — HTTPS in production, no loopback, no
 * embedded credentials, no query string or fragment — because the session
 * cookie travels with every request to this origin.
 */
export const STAGING_API_BASE = 'https://oroconnect-staging.test:8443'
export const STAGING_ADMIN_ORIGIN = 'https://oroconnect-staging.test:8444'

/**
 * Development fallback. The API is a separate process on its own port, not a
 * path under the Vite dev server, so this is an absolute origin rather than
 * something derived from the page.
 */
export const DEFAULT_DEV_API_BASE = 'http://localhost:5000'

/** Trailing slashes would produce `…//login` once axios appends a route. */
function normalize(value) {
  return value.replace(/\/+$/, '')
}

export function resolveApiBaseUrl({ mode, configured, pageOrigin, production = mode === 'production' }) {
  const value = typeof configured === 'string' ? configured.trim() : ''

  if (mode === 'staging') {
    if (normalize(value) !== STAGING_API_BASE || pageOrigin !== STAGING_ADMIN_ORIGIN) {
      throw new Error('Staging API or admin origin is missing or not allowlisted.')
    }
    const url = new URL(value)
    if (url.protocol !== 'https:' || url.username || url.password || url.search || url.hash) {
      throw new Error('Staging API URL must be the exact HTTPS endpoint.')
    }
    return STAGING_API_BASE
  }

  if (production) {
    let url
    try {
      url = new URL(value)
    } catch {
      throw new Error('Production requires an explicit HTTPS VITE_API_BASE_URL.')
    }
    const loopback =
      url.hostname === 'localhost' ||
      url.hostname.endsWith('.localhost') ||
      /^127\./.test(url.hostname) ||
      ['[::1]', '0.0.0.0'].includes(url.hostname)
    if (url.protocol !== 'https:' || loopback || url.username || url.password || url.search || url.hash) {
      throw new Error(
        'Production requires an explicit HTTPS VITE_API_BASE_URL, without loopback, credentials, query or fragment.',
      )
    }
    if (/\.php$/i.test(url.pathname)) {
      throw new Error('VITE_API_BASE_URL points at a PHP entry point; the API is now served without one.')
    }
    return normalize(url.href)
  }

  if (value) {
    if (/\.php$/i.test(value)) {
      throw new Error('VITE_API_BASE_URL points at a PHP entry point; the API is now served without one.')
    }
    return normalize(value)
  }
  // `pageOrigin` is accepted for compatibility with callers that still pass it;
  // the development API no longer lives under the page's own origin.
  void pageOrigin
  return DEFAULT_DEV_API_BASE
}
