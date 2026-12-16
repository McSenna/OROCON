export const UNIFIED_LAB_API = 'http://127.0.0.1:33939/api/index.php';
/** One synthetic laptop/device-adb-reverse origin. No production or inherited LAN fallback. */
export function unifiedApiBase(enabled: unknown, configured: unknown, genuine: unknown = undefined): string | null {
  if (enabled !== '1') return null;
  if (configured === UNIFIED_LAB_API && genuine !== '1') return UNIFIED_LAB_API;
  if (genuine !== '1' || typeof configured !== 'string') return null;
  try {
    const url = new URL(configured);
    if (url.protocol !== 'https:' || url.username || url.password || url.search || url.hash || url.port
      || url.pathname !== '/api/index.php' || !/^(?:[a-z0-9-]+\.)+[a-z]{2,}$/.test(url.hostname)
      || /(?:^|\.)(?:oroconnect\.tech|localhost|local|test|invalid|example)$/.test(url.hostname)
      || /(?:^|\.)example\.(?:com|org|net)$/.test(url.hostname)) return null;
    return configured === url.href ? configured : null;
  } catch { return null; }
}
