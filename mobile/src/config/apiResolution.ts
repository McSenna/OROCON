// The backend is the Node/TypeScript service in backend/: it serves its routes
// directly off its own origin, with no PHP entry point in the path.
export const STAGING_API_BASE = 'https://oroconnect-staging.test:8443';
export const CLOUD_STAGING_API_BASE = 'https://staging.oroconnect.tech/api';
/** LAN fallback for a physical device in development: the API's own port. */
export const DEFAULT_LAN_API_BASE = 'http://10.31.121.32:5000';

type ApiResolutionOptions = {
  stagingProfile?: string;
  envApiBase?: string;
  envApiBaseUrl?: string;
  extraApiBase?: string;
  development: boolean;
};

export function resolveApiBaseUrl(options: ApiResolutionOptions): string {
  if (options.stagingProfile === 'cloud-ocr-v1') {
    if (options.extraApiBase !== CLOUD_STAGING_API_BASE
      || [options.envApiBase, options.envApiBaseUrl].some((value) => value !== undefined && value !== '' && value !== CLOUD_STAGING_API_BASE)) {
      throw new Error('Cloud staging API is missing or conflicts with its pinned HTTPS endpoint.');
    }
    return CLOUD_STAGING_API_BASE;
  }
  const fromEnv = options.envApiBase?.trim() || options.envApiBaseUrl?.trim() || '';
  if (options.stagingProfile === 'staging-v1') {
    if (options.extraApiBase !== STAGING_API_BASE || (fromEnv !== '' && fromEnv !== STAGING_API_BASE)) {
      throw new Error('Staging API origin is missing or not allowlisted.');
    }
    return STAGING_API_BASE;
  }
  const selected = fromEnv || options.extraApiBase?.trim() || DEFAULT_LAN_API_BASE;
  if (!isValidApiBaseUrl(selected, options.development)) {
    throw new Error('A valid HTTPS API endpoint is required outside development builds.');
  }
  return normalizeBaseUrl(selected);
}

export function normalizeBaseUrl(url: string): string {
  const trimmed = url.trim().replace(/\/+$/, '');
  return /^https?:\/\//i.test(trimmed) ? trimmed : DEFAULT_LAN_API_BASE;
}

export function isValidApiBaseUrl(url: string, development: boolean = typeof __DEV__ !== 'undefined' && __DEV__): boolean {
  try {
    const parsed = new URL(url);
    if (parsed.username !== '' || parsed.password !== '') return false;
    // A base that still names a PHP entry point addresses a backend that no
    // longer exists; fail closed rather than send requests into a 404.
    if (/[.]php$/i.test(parsed.pathname)) return false;
    return parsed.protocol === 'https:' || (development && parsed.protocol === 'http:');
  } catch {
    return false;
  }
}
