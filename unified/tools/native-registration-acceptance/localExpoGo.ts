/** Disposable workspace override ONLY: USB adb reverse, no LAN/production fallback. */
export function localExpoGoBase(development: boolean, enabled: unknown, configured: unknown): string | null {
  return development && enabled === '1' && configured === 'http://127.0.0.1:33939/api/index.php'
    ? configured : null;
}
export function localExpoGoEnabled(): boolean { return !!localExpoGoApiBase(); }
export function localExpoGoApiBase(): string | null {
  return typeof process === 'undefined' ? null : localExpoGoBase(__DEV__,
    process.env.EXPO_PUBLIC_LOCAL_EXPO_GO, process.env.EXPO_PUBLIC_UNIFIED_API_BASE);
}
