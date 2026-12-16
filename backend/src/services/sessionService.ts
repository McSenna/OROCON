/**
 * Session handling.
 *
 * The legacy backend used PHP filesystem sessions, which cannot survive on an
 * ephemeral serverless runtime and have no SQL equivalent in the authoritative
 * schema. Rather than invent a sessions table, sessions are stateless signed
 * cookies that carry the account's `auth_version` — the same field the legacy
 * CredentialVersion helper checked on every request.
 *
 * That preserves the original revocation semantics exactly:
 *   - bumping users.auth_version invalidates every existing session at once
 *     (password change, reset, administrative revocation);
 *   - suspension and loss of resident verification are re-checked per request,
 *     so neither waits for the cookie to expire.
 */
import { env } from "../config/env.ts";
import { base64UrlDecode, base64UrlEncode, sign, timingSafeEqual } from "../utils/crypto.ts";

export type SessionPayload = {
  /** users.id */
  uid: number;
  /** users.auth_version at the time of issue. */
  av: number;
  /** Issued-at, epoch seconds. */
  iat: number;
  /** Expiry, epoch seconds. */
  exp: number;
};

const VERSION = "v1";

/** Produces the signed cookie value for an authenticated account. */
export function issueSessionToken(userId: number, authVersion: number, ttlSeconds = env.sessionTtlSeconds): string {
  const now = Math.floor(Date.now() / 1000);
  const payload: SessionPayload = { uid: userId, av: authVersion, iat: now, exp: now + ttlSeconds };
  const body = base64UrlEncode(JSON.stringify(payload));
  return `${VERSION}.${body}.${sign([VERSION, body])}`;
}

/**
 * Verifies signature and expiry. Returns null for anything malformed, which the
 * caller treats as "not signed in" — it never throws, so a tampered cookie
 * cannot turn into a 500.
 */
export function readSessionToken(token: string | undefined | null): SessionPayload | null {
  if (!token) return null;
  const parts = token.split(".");
  if (parts.length !== 3) return null;
  const [version, body, signature] = parts;
  if (version !== VERSION) return null;
  if (!timingSafeEqual(signature, sign([version, body]))) return null;

  let payload: SessionPayload;
  try {
    payload = JSON.parse(base64UrlDecode(body)) as SessionPayload;
  } catch {
    return null;
  }

  if (
    typeof payload?.uid !== "number" ||
    typeof payload?.av !== "number" ||
    typeof payload?.exp !== "number" ||
    !Number.isInteger(payload.uid) ||
    payload.uid < 1
  ) {
    return null;
  }
  if (payload.exp <= Math.floor(Date.now() / 1000)) return null;
  return payload;
}

/** Cookie attributes shared by the session and CSRF cookies. */
export function cookieOptions(maxAgeSeconds: number) {
  return {
    path: "/",
    httpOnly: true,
    secure: env.cookieSecure,
    sameSite: env.cookieSameSite,
    maxAge: maxAgeSeconds,
  } as const;
}

/** Attributes for clearing a cookie. */
export function expiredCookieOptions() {
  return { ...cookieOptions(0), maxAge: 0 } as const;
}
