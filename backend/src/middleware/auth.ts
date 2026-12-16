/**
 * Authentication and authorization middleware.
 *
 * Session state is re-validated against the database on every request, not just
 * read from the cookie: `auth_version` must still match, the account must not
 * be suspended, and a resident must still be verified. These are exactly the
 * checks the legacy oroconnect_session_user_id() performed.
 */
import type { MiddlewareHandler } from "hono";
import { getCookie, setCookie } from "hono/cookie";
import { env } from "../config/env.ts";
import { forbidden, unauthenticated } from "../errors/AppError.ts";
import * as users from "../repositories/userRepository.ts";
import { expiredCookieOptions, readSessionToken } from "../services/sessionService.ts";
import type { AuthenticatedUser } from "../types/models.ts";

export type AppEnv = {
  Variables: {
    /** Present only once requireAuth (or a role guard) has run. */
    user: AuthenticatedUser;
    /** Set by loadSession for every request; null when not signed in. */
    sessionUser: AuthenticatedUser | null;
  };
};

/** Clears a session cookie that no longer corresponds to a usable account. */
function clearSession(c: Parameters<MiddlewareHandler<AppEnv>>[0]): void {
  setCookie(c, env.sessionCookieName, "", expiredCookieOptions());
}

/**
 * Resolves the caller's session if there is one. Never rejects: routes that
 * require a session use requireAuth, and public routes still benefit from
 * knowing who is calling.
 */
export const loadSession: MiddlewareHandler<AppEnv> = async (c, next) => {
  c.set("sessionUser", null);

  const payload = readSessionToken(getCookie(c, env.sessionCookieName));
  if (!payload) {
    await next();
    return;
  }

  const row = await users.findById(payload.uid);
  if (!row) {
    clearSession(c);
    await next();
    return;
  }

  // A password change, reset or administrative revocation bumps auth_version,
  // which retires every cookie issued before it.
  if (Number(row.auth_version) !== payload.av) {
    clearSession(c);
    await next();
    return;
  }

  // A suspended account loses access at once, without waiting for expiry.
  if (row.verification_status === "suspended") {
    clearSession(c);
    await next();
    return;
  }

  c.set("sessionUser", {
    id: row.id,
    name: row.name,
    email: row.email,
    role: row.role,
    verificationStatus: row.verification_status,
    authVersion: row.auth_version,
  });

  await next();
};

/** Requires any authenticated account. */
export const requireAuth: MiddlewareHandler<AppEnv> = async (c, next) => {
  const user = c.get("sessionUser");
  if (!user) throw unauthenticated();
  c.set("user", user);
  await next();
};

/** Requires an administrator. Barangay staff use the administrator role. */
export const requireAdmin: MiddlewareHandler<AppEnv> = async (c, next) => {
  const user = c.get("sessionUser");
  if (!user) throw unauthenticated();
  if (user.role !== "admin") throw forbidden("Administrator access is required.");
  c.set("user", user);
  await next();
};

/**
 * Requires a verified resident. An unverified, pending or rejected resident can
 * still read their own registration status, but cannot transact.
 */
export const requireVerifiedResident: MiddlewareHandler<AppEnv> = async (c, next) => {
  const user = c.get("sessionUser");
  if (!user) throw unauthenticated();
  if (user.role !== "resident") throw forbidden("This action is available to residents only.");
  if (user.verificationStatus !== "verified") {
    throw forbidden("Your account is still being verified. This action is unavailable until it is approved.");
  }
  c.set("user", user);
  await next();
};

/**
 * Ownership guard for `/<resource>/user/:userId` style routes: a resident may
 * read only their own records, an administrator may read anyone's. Without this
 * the id in the path would be an insecure direct object reference.
 */
export function assertCanAccessUser(caller: AuthenticatedUser, targetUserId: number): void {
  if (caller.role === "admin") return;
  if (caller.id !== targetUserId) throw forbidden("You can only access your own records.");
}
