/**
 * OROCONNECT — Axios client for Core PHP (PATH_INFO URLs: …/index.php/<route>).
 *
 * Use LAN IP for real devices. Override with:
 *   EXPO_PUBLIC_API_BASE_URL=http://192.168.1.21/oroconnect/backend/index.php
 *
 * Endpoints must start with `/` (e.g. `/login`) so the final URL is never malformed.
 */

import { create, getAdapter, CanceledError, type InternalAxiosRequestConfig } from 'axios';
import { csrfAdapter } from './csrf';

import { getApiBaseUrl, isValidApiBaseUrl } from '@/src/config/api';
import { getSessionEpoch, reportUnauthorized } from '@/src/utils/sessionBoundary';

type ScopedConfig = InternalAxiosRequestConfig & { residentSessionEpoch?: number };

/** Single source of truth — no trailing slash */
const baseURL = getApiBaseUrl();

if (__DEV__) {
  console.log('[API BASE]', baseURL, isValidApiBaseUrl(baseURL) ? 'ok' : 'invalid');
}

const api = create({
  baseURL,
  timeout: 15_000,
  withCredentials: true,
  headers: {
    'Content-Type': 'application/json',
    Accept: 'application/json',
  },
});

api.interceptors.request.use((config) => {
  if (baseURL === 'https://unconfigured.invalid/index.php') {
    throw new CanceledError('Unified development endpoint is not admitted. No request sent.');
  }
  (config as ScopedConfig).residentSessionEpoch = getSessionEpoch();
  const requestEpoch=getSessionEpoch();
  config.adapter=csrfAdapter(getAdapter(config.adapter),baseURL,()=>{
    if (requestEpoch!==getSessionEpoch()) throw new CanceledError('Session changed.');
  });
  if (__DEV__) {
    try {
      const full = api.getUri(config);
      console.log('[API REQUEST]', (config.method ?? 'get').toUpperCase(), full);
    } catch {
      const path = config.url?.startsWith('/') ? config.url : `/${config.url ?? ''}`;
      const full = `${baseURL}${path}`;
      console.log('[API REQUEST]', (config.method ?? 'get').toUpperCase(), full);
    }
  }
  return config;
}, undefined, { synchronous: true });

api.interceptors.response.use(
  (res) => {
    if ((res.config as ScopedConfig).residentSessionEpoch !== getSessionEpoch()) throw new CanceledError('Session changed.');
    return res;
  },
  (err) => {
    const requestEpoch = (err.config as ScopedConfig | undefined)?.residentSessionEpoch;
    if (requestEpoch !== undefined && requestEpoch !== getSessionEpoch()) return Promise.reject(new CanceledError('Session changed.'));
    // This legacy endpoint also uses 401 for incorrect current-password proof.
    const passwordProofFailure = err.config?.url === '/profile/change-password' && err.response?.data?.message === 'Current password is incorrect.';
    if (err.response?.status === 401 && !passwordProofFailure) reportUnauthorized(requestEpoch);
    if (__DEV__) {
      const path = err?.config?.url ?? '';
      let fullUrl = path;
      try {
        fullUrl = err?.config ? api.getUri(err.config) : path;
      } catch {
        fullUrl = path.startsWith('/') ? `${baseURL}${path}` : path;
      }
      console.log('[API ERROR]', err.message, fullUrl, err.code ?? '', err.response?.status ?? 'no-response');
    }
    return Promise.reject(err);
  }
);

export default api;
export { baseURL };
