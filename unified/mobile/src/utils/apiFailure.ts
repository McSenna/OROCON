export type FailureKind = 'authentication' | 'restricted' | 'server' | 'network' | 'timeout' | 'cancelled' | 'request';
export function apiFailure(error: unknown): { kind: FailureKind; message: string; fallback: boolean } {
  const failure = error as { response?: { status?: number }; code?: string; isAxiosError?: boolean; request?: unknown } | null;
  const status = failure?.response?.status;
  if (status === 401) return { kind: 'authentication', message: 'Your session expired. Sign in again.', fallback: false };
  if (status === 403) return { kind: 'restricted', message: 'Access to this information is restricted. Refresh your account status or contact the barangay office.', fallback: false };
  if (status && status >= 500) return { kind: 'server', message: 'The service is temporarily unavailable. Please retry.', fallback: false };
  if (status) return { kind: 'request', message: 'This information could not be loaded. Please retry.', fallback: false };
  if (failure?.code === 'ERR_CANCELED') return { kind: 'cancelled', message: '', fallback: false };
  if (failure?.code === 'ECONNABORTED' || failure?.code === 'ETIMEDOUT') return { kind: 'timeout', message: 'The request timed out. Please retry.', fallback: true };
  if (failure?.code === 'ERR_NETWORK' || (failure?.isAxiosError && failure.request)) return { kind: 'network', message: 'Unable to connect. Check your connection and retry.', fallback: true };
  return { kind: 'request', message: 'This information could not be loaded. Please retry.', fallback: false };
}
