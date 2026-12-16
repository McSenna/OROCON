/** Resident authority is restored only through a fresh server /me response. */
import React, { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react';

import api from '@/src/services/api';
import { protectedCache } from '@/src/services/protectedCache';
import type { User } from '@/src/types/user';
import { normalizeUser } from '@/src/utils/normalizeUser';
import type { CacheSession } from '@/src/utils/protectedCache';
import { advanceSession, getSessionEpoch, subscribeAuthenticationFailure } from '@/src/utils/sessionBoundary';

export type SetUserArg = User | null | ((prev: User | null) => User | null);
type SessionState = { user: User | null; sessionEpoch: number; cacheSession: CacheSession | null };
type AuthContextValue = SessionState & {
  setUser: (next: SetUserArg) => void;
  signOut: () => Promise<void>;
  refreshSession: (expectedEpoch?: number) => Promise<void>;
  isReady: boolean;
};
const AuthContext = createContext<AuthContextValue | undefined>(undefined);

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [state, setState] = useState<SessionState>(() => ({ user: null, sessionEpoch: getSessionEpoch(), cacheSession: null }));
  const current = useRef(state);
  const [isReady, setIsReady] = useState(false);
  const pendingRefresh = useRef<{ epoch: number; promise: Promise<void> } | null>(null);

  const commit = useCallback((raw: User | null, preserveCache = false, forceReset = false) => {
    const candidate = normalizeUser(raw);
    const user = candidate?.role === 'resident' && candidate.verification_status === 'verified' ? candidate : null;
    const previous = current.current;
    if (!forceReset && JSON.stringify(previous.user) === JSON.stringify(user)) return;
    const newSession = forceReset || previous.user?.id !== user?.id || (user !== null && previous.cacheSession === null);
    const next = {
      user,
      sessionEpoch: newSession ? advanceSession() : previous.sessionEpoch,
      cacheSession: newSession ? protectedCache.startSession(user?.id ?? null, preserveCache) : previous.cacheSession,
    };
    current.current = next;
    setState(next);
  }, []);

  const setUser = useCallback((next: SetUserArg) => {
    commit(typeof next === 'function' ? next(current.current.user) : next);
  }, [commit]);

  useEffect(() => subscribeAuthenticationFailure(() => {
    if (current.current.user) commit(null, false, true);
  }), [commit]);

  useEffect(() => {
    let active = true;
    const epoch = getSessionEpoch();
    api.get('/me').then((response) => {
      if (!active || epoch !== getSessionEpoch()) return;
      const user = response.data?.success ? normalizeUser(response.data?.data?.user) : null;
      commit(user, true, true);
    }).catch(() => {
      if (active && epoch === getSessionEpoch()) commit(null, false, true);
    }).finally(() => { if (active) setIsReady(true); });
    return () => { active = false; };
  }, [commit]);

  const refreshSession = useCallback((expectedEpoch = getSessionEpoch()): Promise<void> => {
    if (expectedEpoch !== getSessionEpoch() || !current.current.user) return Promise.reject(new Error('Session changed.'));
    if (pendingRefresh.current?.epoch === expectedEpoch) return pendingRefresh.current.promise;
    const userId = current.current.user.id;
    const promise = (async () => {
      try {
        const response = await api.get('/me');
        if (expectedEpoch !== getSessionEpoch()) throw new Error('Session changed.');
        const user = response.data?.success ? normalizeUser(response.data?.data?.user) : null;
        if (!user || user.id !== userId) throw new Error('Account response did not match.');
        commit(user);
      } catch (error) {
        if (expectedEpoch === getSessionEpoch() && current.current.user?.id === userId) {
          commit({ ...current.current.user, service_capabilities: undefined });
        }
        throw error;
      } finally {
        if (pendingRefresh.current?.epoch === expectedEpoch) pendingRefresh.current = null;
      }
    })();
    pendingRefresh.current = { epoch: expectedEpoch, promise };
    return promise;
  }, [commit]);

  const signOut = useCallback(async () => {
    // Block the guest login form until the old cookie logout has settled.
    setIsReady(false);
    commit(null, false, true);
    const epoch = getSessionEpoch();
    try { await api.post('/logout'); }
    finally {
      await protectedCache.whenIdle();
      if (getSessionEpoch() === epoch) setIsReady(true);
    }
  }, [commit]);

  const value = useMemo(() => ({ ...state, setUser, signOut, refreshSession, isReady }), [state, setUser, signOut, refreshSession, isReady]);
  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthContextValue {
  const context = useContext(AuthContext);
  if (!context) throw new Error('useAuth must be used within an AuthProvider');
  return context;
}
