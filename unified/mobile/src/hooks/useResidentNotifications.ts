import { useFocusEffect } from '@react-navigation/native';
import { useCallback, useState } from 'react';

import { useAuth } from '@/src/context/AuthContext';
import api from '@/src/services/api';
import { residentNotificationRows, type ResidentNotification } from '@/src/utils/residentNotifications';
import { getSessionEpoch } from '@/src/utils/sessionBoundary';

type Status = 'loading' | 'error' | 'ready';
type Result = { userId?: number; epoch?: number; reload?: number; status: Status; rows: ResidentNotification[] };

/** Memory-only, focus-refreshed feed. Late responses cannot cross a session boundary. */
export function useResidentNotifications() {
  const { user, sessionEpoch } = useAuth();
  const userId = user?.id;
  const [reload, setReload] = useState(0);
  const [result, setResult] = useState<Result>({ status: 'loading', rows: [] });
  const refresh = useCallback(() => setReload(value => value + 1), []);

  useFocusEffect(useCallback(() => {
    let active = true;
    const controller = new AbortController();
    const current = () => active && sessionEpoch === getSessionEpoch() && !controller.signal.aborted;
    const scope = { userId, epoch: sessionEpoch, reload };
    if (userId && current()) {
      setResult({ ...scope, status: 'loading', rows: [] });
      api.get('/notifications/my', { signal: controller.signal })
        .then(response => {
          if (!current()) return;
          const rows = residentNotificationRows(response.data);
          setResult({ ...scope, status: 'ready', rows });
        })
        .catch(() => {
          if (current()) setResult({ ...scope, status: 'error', rows: [] });
        });
    }
    return () => { active = false; controller.abort(); };
  }, [userId, sessionEpoch, reload]));

  const owned = !!userId && sessionEpoch === getSessionEpoch() && result.userId === userId
    && result.epoch === sessionEpoch && result.reload === reload;
  return {
    rows: owned ? result.rows : [],
    status: !userId ? 'ready' as const : owned ? result.status : 'loading' as const,
    refresh,
  };
}
