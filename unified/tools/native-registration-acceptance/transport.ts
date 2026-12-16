/** Test harness only. No transport fallback is imported by production. */
export const LOCAL_API = 'http://127.0.0.1:33939/api/index.php/';
const ROUTES = new Set([
  'csrf-token', 'register/basic-capabilities', 'register/intake-policy',
  'register/intake', 'register/intake/evidence', 'register/intake/extract',
  'register/intake/review', 'register/email-otp/request',
  'register/email-otp/verify', 'register/intake/submit', 'register/intake/cancel',
]);
export function admittedUrl(value: string): boolean {
  try {
    const u = new URL(value);
    const route = u.pathname.slice('/api/index.php/'.length);
    return value.startsWith(LOCAL_API) && u.origin === 'http://127.0.0.1:33939'
      && !u.username && !u.password && !u.hash && ROUTES.has(route)
      && (u.search === '' || (route === 'register/intake/review'
        && /^\?intake_id=[a-f0-9]{32}$/.test(u.search)));
  } catch { return false; }
}
export function harnessAllowed(development: boolean, platform: string, extra: unknown): boolean {
  if (!extra || typeof extra !== 'object') return false;
  const v = extra as Record<string, unknown>;
  return development && platform === 'android' && v.nativeRegistrationAcceptance === true
    && v.fictionalOnly === true && v.apiBase === LOCAL_API.slice(0, -1)
    && v.registrationDevelopmentMode === 'synthetic-only'
    && v.genuineBiometricCallsAuthorized === false && v.localKycCaptureAuthorized === false;
}
export function localFetcher(underlying: typeof fetch): typeof fetch {
  return (async (input: RequestInfo | URL, init?: RequestInit) => {
    if (typeof input !== 'string' || !admittedUrl(input)
      || !['GET', 'POST'].includes(init?.method ?? 'GET') || init?.redirect !== 'error'
      || init?.credentials !== 'include') throw Error('LOCAL_ACCEPTANCE_TRANSPORT_DENIED');
    const response = await underlying(input, init);
    if (response.redirected || (response.url && !admittedUrl(response.url)))
      throw Error('LOCAL_ACCEPTANCE_REDIRECT_DENIED');
    return response;
  }) as typeof fetch;
}
