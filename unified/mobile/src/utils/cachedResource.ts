import { apiFailure, type FailureKind } from '@/src/utils/apiFailure';
import type { CacheSession, ProtectedCache } from '@/src/utils/protectedCache';

type Snapshot<T> = { data: T | null; loading: boolean; refreshing: boolean; error: string; offline: boolean; failureKind: FailureKind | null };
export function createCachedResource<T>(cache: ProtectedCache, session: CacheSession | null, key: string, loader: (signal: AbortSignal) => Promise<T>, validate: (value: unknown) => T | null = (value) => value as T) {
  const empty = (): Snapshot<T> => ({ data: null, loading: true, refreshing: false, error: '', offline: false, failureKind: null });
  let state = empty(), active = false, generation = 0, controller: AbortController | null = null;
  const listeners = new Set<() => void>();
  const publish = (next: Snapshot<T>) => { state = next; listeners.forEach((listener) => listener()); };
  const invalidate = () => { generation += 1; controller?.abort(); controller = null; };
  return {
    getSnapshot: () => state,
    subscribe: (listener: () => void) => { listeners.add(listener); return () => { listeners.delete(listener); }; },
    activate: () => { active = true; },
    deactivate: () => { active = false; invalidate(); publish(empty()); },
    refresh: async () => {
      if (!active || !session || !cache.isCurrent(session)) return;
      invalidate(); const request = generation;
      controller = new AbortController(); const signal = controller.signal;
      const current = () => active && request === generation && cache.isCurrent(session);
      publish({ ...empty(), refreshing: true });
      try {
        const value = await loader(signal);
        if (!current()) return;
        publish({ data: value, loading: false, refreshing: false, error: '', offline: false, failureKind: null });
        await cache.write(session, key, value).catch(() => undefined);
      } catch (error) {
        if (!current()) return;
        const failure = apiFailure(error);
        let data: T | null = null;
        if (failure.kind === 'authentication' || failure.kind === 'restricted') await cache.remove(session, key).catch(() => undefined);
        if (failure.fallback) {
          const stored = await cache.read<unknown>(session, key).catch(() => null);
          if (stored !== null) data = validate(stored);
        }
        if (!current()) return;
        publish({ data, loading: false, refreshing: false, error: failure.message, offline: failure.fallback && data !== null, failureKind: failure.kind });
      } finally {
        if (current()) controller = null;
      }
    },
  };
}
