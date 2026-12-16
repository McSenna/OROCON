/**
 * How many one-time codes may be sent, and over what window.
 *
 * Separate from env.ts so it is unit-testable: env.ts throws at import when
 * DATABASE_URL is unset.
 *
 * The throttle exists because a one-time code is an email the sender did not
 * ask for: without a cap, anyone who knows an address can have this system
 * deliver unlimited mail to it, and can exhaust the provider's daily
 * allowance so that genuine codes stop going out for everybody. It is
 * loosened deliberately, never by accident — which is why a malformed value
 * fails at import instead of quietly disabling the limit.
 */

/** A limit of 0 disables the throttle. Anything else must be a positive count. */
export function resolveOtpMaxRequests(raw: string, fallback: number): number {
  const value = raw.trim();
  if (!value) return fallback;
  if (!/^\d+$/.test(value)) {
    throw new Error(`OTP_MAX_REQUESTS must be a whole number, or 0 for no limit (got "${raw}")`);
  }
  return Number.parseInt(value, 10);
}

export function resolveOtpWindowSeconds(raw: string, fallback: number): number {
  const value = raw.trim();
  if (!value) return fallback;
  if (!/^\d+$/.test(value) || Number.parseInt(value, 10) <= 0) {
    throw new Error(
      `OTP_REQUEST_WINDOW_SECONDS must be a positive whole number of seconds (got "${raw}")`,
    );
  }
  return Number.parseInt(value, 10);
}

/**
 * Whether this request is over the limit, given how many went out in the
 * window before it. `maxRequests` of 0 means there is no limit.
 */
export function otpLimitExceeded(priorRequests: number, maxRequests: number): boolean {
  if (maxRequests <= 0) return false;
  return priorRequests >= maxRequests;
}
