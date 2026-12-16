import { useCallback } from 'react';
import { useAuth } from '@/src/context/AuthContext';

/** /me supplies both current status and server-derived service capabilities. */
export function useRefreshVerification(userId: number | undefined) {
  const { refreshSession, sessionEpoch } = useAuth();
  return useCallback(async () => {
    if (userId) await refreshSession(sessionEpoch);
  }, [userId, refreshSession, sessionEpoch]);
}
