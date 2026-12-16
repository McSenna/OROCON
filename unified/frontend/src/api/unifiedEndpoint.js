export const UNIFIED_ADMIN_API = 'http://127.0.0.1:33939/api/index.php'
export const UNIFIED_ADMIN_ORIGIN = 'http://127.0.0.1:33940'
/** Separate fictional-data demonstration site; never the official application origin. */
export const PUBLIC_DEMO_ORIGIN = 'https://srv2145834.hstgr.cloud'
export const PUBLIC_DEMO_API = PUBLIC_DEMO_ORIGIN + '/api/index.php'
export function unifiedAdminEndpoint(configured, pageOrigin, trial = {}) {
  if (trial.demo === '1') return trial.official !== '1' && trial.enabled !== '1' && configured === PUBLIC_DEMO_API && pageOrigin === PUBLIC_DEMO_ORIGIN ? PUBLIC_DEMO_API : null
  if (trial.official === '1') return /^[a-f0-9]{64}$/.test(trial.releaseSha256 || '') && configured === 'https://oroconnect.tech/api/index.php'
    && pageOrigin === 'https://oroconnect.tech' ? configured : null
  if (trial.enabled !== '1') return configured === UNIFIED_ADMIN_API && pageOrigin === UNIFIED_ADMIN_ORIGIN ? UNIFIED_ADMIN_API : null
  if (!/^[a-f0-9]{64}$/.test(trial.reviewSha256 || '') || typeof configured !== 'string') return null
  try {
    const url = new URL(configured)
    if (url.protocol !== 'https:' || url.username || url.password || url.port || url.search || url.hash || url.pathname !== '/api/index.php'
      || !/^(?:[a-z0-9-]+\.)+[a-z]{2,}$/.test(url.hostname) || /(?:^|\.)(?:oroconnect\.tech|localhost|local|test|invalid|example)$/.test(url.hostname)
      || /(?:^|\.)example\.(?:com|org|net)$/.test(url.hostname) || pageOrigin !== url.origin) return null
    return configured === url.href ? configured : null
  } catch { return null }
}
