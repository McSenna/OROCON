/**
 * CSRF protection.
 *
 * Contract fixed by the existing clients (frontend/src/api/csrf.js and
 * mobile/src/services/csrf.ts): before every POST/PUT/PATCH/DELETE they call
 * GET /csrf-token, read `data.csrf_token`, require it to match /^[a-f0-9]{64}$/
 * and send it as X-CSRF-Token. Tokens are never persisted client-side.
 *
 * The token is an HMAC over a random value held in an httpOnly cookie, so a
 * third-party site can neither read it nor compute it. Binding to that cookie
 * also stops a token minted for one browser being replayed from another.
 */
import type { MiddlewareHandler } from "hono";
import { getCookie, setCookie } from "hono/cookie";
import { env } from "../config/env.ts";
import { csrfInvalid } from "../errors/AppError.ts";
import { cookieOptions } from "../services/sessionService.ts";
import { randomToken, sign, timingSafeEqual } from "../utils/crypto.ts";
import type { AppEnv } from "./auth.ts";

const MUTATING_METHODS = new Set(["POST", "PUT", "PATCH", "DELETE"]);
/** Tokens roll hourly; the previous bucket stays valid so a request in flight
 *  across the boundary is not rejected. */
const BUCKET_SECONDS = 3600;

function bucket(offset = 0): string {
  return String(Math.floor(Date.now() / 1000 / BUCKET_SECONDS) - offset);
}

function tokenFor(seed: string, offset = 0): string {
  return sign(["csrf", seed, bucket(offset)]);
}

/**
 * Ensures the CSRF seed cookie exists and returns it. Needed for anonymous
 * callers too: login, registration and password recovery are all mutations
 * performed while signed out.
 */
export function ensureCsrfSeed(c: Parameters<MiddlewareHandler<AppEnv>>[0]): string {
  const existing = getCookie(c, env.csrfCookieName);
  if (existing && /^[a-f0-9]{64}$/.test(existing)) return existing;

  const seed = randomToken(32);
  // Lives as long as a session; the seed carries no account information.
  setCookie(c, env.csrfCookieName, seed, cookieOptions(env.sessionTtlSeconds));
  return seed;
}

/** Mints the token served by GET /csrf-token. */
export function issueCsrfToken(c: Parameters<MiddlewareHandler<AppEnv>>[0]): string {
  return tokenFor(ensureCsrfSeed(c));
}

/**
 * Rejects a mutation whose X-CSRF-Token does not match the caller's seed
 * cookie. Safe methods pass through untouched.
 */
export const verifyCsrf: MiddlewareHandler<AppEnv> = async (c, next) => {
  if (!MUTATING_METHODS.has(c.req.method)) {
    await next();
    return;
  }

  const seed = getCookie(c, env.csrfCookieName);
  if (!seed || !/^[a-f0-9]{64}$/.test(seed)) {
    throw csrfInvalid("Request security bootstrap required.");
  }

  const presented = c.req.header("x-csrf-token");
  if (!presented || !/^[a-f0-9]{64}$/.test(presented)) {
    throw csrfInvalid("Request security check failed.");
  }

  // Accept the current bucket or the one before it.
  if (!timingSafeEqual(presented, tokenFor(seed)) && !timingSafeEqual(presented, tokenFor(seed, 1))) {
    throw csrfInvalid("Request security check failed.");
  }

  await next();
};
