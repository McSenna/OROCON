/**
 * OROCONNECT — user-facing messages for failed API calls (especially LAN / device tests).
 */

import { isAxiosError } from 'axios';
import { Alert } from 'react-native';

import { getApiBaseUrl } from '@/src/config/api';

/**
 * Maps Axios failures to clear alerts. Prefer server JSON `message` when the server responded.
 */
export function showAxiosFailure(err: unknown, contextTitle = 'Error'): void {
  if (isAxiosError(err)) {
    if (err.message === 'Network Error') {
      Alert.alert(
        'Server not reachable',
        `Check WiFi, IP (${getApiBaseUrl()}), and that XAMPP is running. Your phone and PC must be on the same network.`
      );
      return;
    }

    const msg = err.message ?? '';
    if (err.code === 'ECONNABORTED' || msg.toLowerCase().includes('timeout')) {
      Alert.alert(
        'Server not reachable',
        'The request timed out. Check your WiFi connection and backend URL.'
      );
      return;
    }

    const body = err.response?.data as { message?: string } | undefined;
    if (body && typeof body.message === 'string' && body.message.trim() !== '') {
      Alert.alert(contextTitle, body.message);
      return;
    }

    if (msg) {
      Alert.alert(contextTitle, msg);
      return;
    }
  }

  if (err instanceof Error && err.message) {
    Alert.alert(contextTitle, err.message);
    return;
  }

  Alert.alert(
    'Server not reachable',
    'Something went wrong. Check WiFi connection and backend URL.'
  );
}
