let epoch = 0;
const failures = new Set<() => void>();
const clearMemory = new Set<() => void>();
export const getSessionEpoch = () => epoch;
export function advanceSession() { epoch += 1; clearMemory.forEach((clear) => clear()); return epoch; }
export function subscribeAuthenticationFailure(listener: () => void) {
  failures.add(listener); return () => { failures.delete(listener); };
}
export function registerProtectedMemory(clear: () => void) { clearMemory.add(clear); }
export function reportUnauthorized(requestEpoch: number | undefined) {
  if (requestEpoch === epoch) failures.forEach((listener) => listener());
}
