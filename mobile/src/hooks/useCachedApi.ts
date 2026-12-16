import { useFocusEffect } from '@react-navigation/native';
import { useCallback, useLayoutEffect, useMemo, useRef, useSyncExternalStore } from 'react';

import { useAuth } from '@/src/context/AuthContext';
import { protectedCache } from '@/src/services/protectedCache';
import { createCachedResource } from '@/src/utils/cachedResource';

export function useCachedApi<T>(cacheKey: string, loader: (signal?: AbortSignal) => Promise<T>, validate?: (value: unknown) => T | null) {
  const { cacheSession } = useAuth();
  const latestLoader = useRef(loader);
  const validator = useRef(validate);
  useLayoutEffect(() => { validator.current = validate; }, [validate]);
  useLayoutEffect(() => { latestLoader.current = loader; }, [loader]);
  const resource = useMemo(() => createCachedResource(protectedCache, cacheSession, cacheKey,
    (signal) => latestLoader.current(signal), (value) => validator.current ? validator.current(value) : value as T), [cacheSession, cacheKey]);
  useFocusEffect(useCallback(() => {
    resource.activate();
    return resource.deactivate;
  }, [resource]));
  const state = useSyncExternalStore(resource.subscribe, resource.getSnapshot, resource.getSnapshot);
  return { ...state, refresh: resource.refresh };
}
