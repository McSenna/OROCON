/**
 * Security headers and the central error handler.
 */
import type { ErrorHandler, MiddlewareHandler } from "hono";
import { env } from "../config/env.ts";
import { isAppError } from "../errors/AppError.ts";
import { failure } from "../http/respond.ts";
import type { AppEnv } from "./auth.ts";

/**
 * Hardening headers. This API serves JSON and files for download only, never
 * HTML, so the CSP can forbid everything and `sandbox` can neutralise any
 * content type sniffed as a document.
 */
export const securityHeaders: MiddlewareHandler<AppEnv> = async (c, next) => {
  await next();
  c.header("X-Content-Type-Options", "nosniff");
  c.header("X-Frame-Options", "DENY");
  c.header("Referrer-Policy", "no-referrer");
  c.header("Cross-Origin-Resource-Policy", "same-site");
  c.header("Content-Security-Policy", "default-src 'none'; frame-ancestors 'none'; sandbox");
  c.header("Permissions-Policy", "camera=(), geolocation=(), microphone=()");
  // Personal data, government IDs and official documents must not be cached by
  // a shared proxy or written to disk by the browser.
  if (!c.res.headers.has("Cache-Control")) {
    c.header("Cache-Control", "no-store");
  }
  if (env.isProduction) {
    c.header("Strict-Transport-Security", "max-age=31536000; includeSubDomains");
  }
};

/**
 * Maps every thrown error to the standard envelope.
 *
 * Deliberate AppErrors keep their message. Anything else is logged server-side
 * and reported as a generic failure: a stack trace, SQL statement or connection
 * string must never reach a client.
 */
export const errorHandler: ErrorHandler<AppEnv> = (err, c) => {
  if (isAppError(err)) {
    return failure(c, err.status as 400, err.message, err.code, err.errors, err.data ?? {});
  }

  const code = (err as { code?: string }).code;

  // Immutability triggers from the schema surface as a conflict, with the
  // trigger's own message, which names the rule that was violated.
  if (code === "45000") {
    return failure(c, 409, (err as Error).message, "IMMUTABLE_RECORD");
  }
  // Unique violation that no handler claimed.
  if (code === "23505") {
    return failure(c, 409, "That record already exists.", "CONFLICT");
  }
  // Foreign key or check violation from a payload that slipped past validation.
  if (code === "23503" || code === "23514") {
    return failure(c, 422, "The request references data that is not valid.", "VALIDATION_ERROR");
  }
  // Statement timeout / admin shutdown / connection failure.
  if (code === "57014" || code === "57P01" || code === "08006" || code === "08003") {
    console.error("[error] database unavailable", (err as Error).message);
    return failure(c, 503, "The service is temporarily unavailable. Please try again.", "SERVICE_UNAVAILABLE");
  }

  console.error("[error]", (err as Error).stack ?? err);
  return failure(c, 500, "The request could not be completed.", "INTERNAL_ERROR");
};

/** 404 for an unmatched route, in the same envelope as everything else. */
export const notFoundHandler = (c: Parameters<ErrorHandler<AppEnv>>[1]) =>
  failure(c, 404, "Endpoint not found.", "NOT_FOUND");
