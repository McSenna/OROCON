/**
 * Typed, validated environment configuration. Every secret the backend uses is
 * read here and nowhere else, so nothing reaches a client bundle.
 *
 * Fails fast at import time on a missing required variable rather than at the
 * first request that happens to need it.
 */

import { resolveMailProvider, resolveMailTimeoutMs } from "./mailProvider.ts";
import { resolveOtpMaxRequests, resolveOtpWindowSeconds } from "./otpLimits.ts";

function required(name: string): string {
  const value = process.env[name]?.trim();
  if (!value) throw new Error(`${name} is not set`);
  return value;
}

function optional(name: string, fallback = ""): string {
  return process.env[name]?.trim() || fallback;
}

function integer(name: string, fallback: number): number {
  const raw = process.env[name]?.trim();
  if (!raw) return fallback;
  const parsed = Number.parseInt(raw, 10);
  if (!Number.isFinite(parsed)) throw new Error(`${name} must be an integer`);
  return parsed;
}

function list(name: string, fallback: string[]): string[] {
  const raw = process.env[name]?.trim();
  if (!raw) return fallback;
  return raw.split(",").map((v) => v.trim()).filter(Boolean);
}

const nodeEnv = optional("NODE_ENV", "development");
const isProduction = nodeEnv === "production";

/**
 * Secret used to sign session and CSRF tokens. In production it must be set
 * explicitly: a process-random fallback would silently invalidate every session
 * on each cold start of a serverless isolate.
 */
function appSecret(): string {
  const configured = optional("APP_SECRET");
  if (configured) {
    if (configured.length < 32) throw new Error("APP_SECRET must be at least 32 characters");
    return configured;
  }
  if (isProduction) throw new Error("APP_SECRET is required in production");
  // Development only: derived from the database URL so it is stable across
  // restarts on one machine without needing extra setup.
  return `dev-only-secret:${optional("DATABASE_URL", "local")}`;
}

export const env = {
  nodeEnv,
  isProduction,
  isDevelopment: !isProduction,
  port: integer("PORT", 5000),

  /** Pooled connection, for request traffic. */
  databaseUrl: required("DATABASE_URL"),
  /** Direct connection, for migrations and long operations. */
  directDatabaseUrl: optional("DATABASE_URL_UNPOOLED") || optional("DIRECT_DATABASE_URL"),
  poolMax: integer("DATABASE_POOL_MAX", 5),
  statementTimeoutMs: integer("DATABASE_STATEMENT_TIMEOUT_MS", 15_000),

  appSecret: appSecret(),
  sessionCookieName: optional("SESSION_COOKIE_NAME", "oroconnect_session"),
  csrfCookieName: optional("CSRF_COOKIE_NAME", "oroconnect_csrf"),
  sessionTtlSeconds: integer("SESSION_TTL_SECONDS", 60 * 60 * 8),
  /** Cross-site cookies are required when the mobile app and API differ in origin. */
  cookieSameSite: optional("COOKIE_SAME_SITE", isProduction ? "None" : "Lax") as "None" | "Lax" | "Strict",
  cookieSecure: optional("COOKIE_SECURE", isProduction ? "true" : "false") === "true",

  allowedOrigins: list("ALLOWED_ORIGINS", ["http://localhost:5173"]),

  /** Object storage bucket declared in neon.ts. Private; never public-read. */
  storageBucket: optional("S3_BUCKET", "oroconnect"),
  maxUploadBytes: integer("MAX_UPLOAD_BYTES", 4_000_000),

  smtp: {
    host: optional("SMTP_HOST"),
    port: integer("SMTP_PORT", 587),
    user: optional("SMTP_USER"),
    password: optional("SMTP_PASSWORD"),
    from: optional("MAIL_FROM", "OroConnect <no-reply@oroconnect.local>"),
    /** With no SMTP host configured, mail is logged instead of sent. */
    get enabled(): boolean {
      return Boolean(optional("SMTP_HOST"));
    },
  },

  mail: {
    /**
     * Chosen transport. Resolved at import so a misconfiguration (brevo with
     * no key, an unknown provider name) stops the process here rather than at
     * the first resident who cannot receive a code.
     */
    provider: resolveMailProvider(
      optional("MAIL_PROVIDER"),
      Boolean(optional("BREVO_API_KEY")),
      Boolean(optional("SMTP_HOST")),
    ),
    /** Brevo transactional API key. Server-side only; never sent to a client. */
    brevoApiKey: optional("BREVO_API_KEY"),
    /** Brevo rejects any sender address or domain it has not verified. */
    from: optional("MAIL_FROM", "OroConnect <no-reply@oroconnect.local>"),
    replyTo: optional("MAIL_REPLY_TO"),
    timeoutMs: resolveMailTimeoutMs(optional("MAIL_TIMEOUT_MS"), 10_000),
  },

  otp: {
    /**
     * Codes that may be sent per subject per window. 0 removes the throttle
     * entirely, which is appropriate for development and is an abuse vector in
     * production: a one-time code is mail the recipient never asked for.
     */
    maxRequests: resolveOtpMaxRequests(optional("OTP_MAX_REQUESTS"), 5),
    requestWindowSeconds: resolveOtpWindowSeconds(optional("OTP_REQUEST_WINDOW_SECONDS"), 60 * 60),
  },

  /** Resident-facing scheduling timezone. Never change without owner approval. */
  timezone: "Asia/Manila",
} as const;

export type Env = typeof env;
