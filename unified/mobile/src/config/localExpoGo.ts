/** Explicit fictional LAN development; never a production transport fallback. */
/** Separate fictional-data demonstration server; never the official application API. */
export const PUBLIC_DEMO_API = 'https://srv2145834.hstgr.cloud/api/index.php';
export function localExpoGoBase(development: boolean, enabled: unknown, configured: unknown): string | null {
  if (enabled === 'public-demo') return !development && configured === PUBLIC_DEMO_API ? PUBLIC_DEMO_API : null;
  if (!development || enabled !== '1' || typeof configured !== 'string') return null;
  try {
    const u = new URL(configured), parts = u.hostname.split('.');
    if (parts.length !== 4 || parts.some(p => !/^(0|[1-9][0-9]{0,2})$/.test(p) || Number(p)>255)) return null;
    const n = parts.map(Number), privateIp = n[0]===10 || (n[0]===172 && n[1]>=16 && n[1]<=31) || (n[0]===192 && n[1]===168);
    return privateIp && u.protocol==='http:' && u.port==='33939' && u.pathname==='/api/index.php'
      && !u.username && !u.password && !u.search && !u.hash && u.href===configured ? configured : null;
  } catch { return null; }
}
export function localExpoGoEnabled(): boolean {
  return !!localExpoGoApiBase();
}
export function localExpoGoApiBase(): string | null {
  return typeof process === 'undefined' ? null
    : localExpoGoBase(__DEV__, process.env.EXPO_PUBLIC_LOCAL_EXPO_GO, process.env.EXPO_PUBLIC_UNIFIED_API_BASE);
}
/** True only in a release build compiled for the separate public demonstration server. */
export function publicDemoEnabled(): boolean {
  return localExpoGoApiBase() === PUBLIC_DEMO_API;
}
