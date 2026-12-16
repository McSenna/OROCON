import type { ScreenProtectionNative } from './screenProtection';
type CaptureModule = { preventScreenCapture(): Promise<void>; allowScreenCapture(): Promise<void> };
/** Shared refcount prevents one local screen from exposing another. No production fallback. */
export function expoGoProtection(module: CaptureModule, token: () => string): ScreenProtectionNative {
  const owners = new Set<string>();
  let sequence: Promise<unknown> = Promise.resolve();
  function serial<T>(operation: () => Promise<T>): Promise<T> {
    const result = sequence.then(operation); sequence = result.catch(() => {}); return result;
  }
  return {
    protectScreen: () => serial(async () => {
      const id=token(); if (!/^[a-f0-9]{8}(-[a-f0-9]{4}){3}-[a-f0-9]{12}$/.test(id) || owners.has(id)) throw Error('SCREEN_PROTECTION_UNAVAILABLE');
      await module.preventScreenCapture(); owners.add(id); return id;
    }),
    releaseScreen: id => serial(async () => {
      if (!owners.has(id)) return;
      if (owners.size===1) { await module.allowScreenCapture(); owners.delete(id); }
      else owners.delete(id);
    }),
  };
}
