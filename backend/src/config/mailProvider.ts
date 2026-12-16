/**
 * Which mail transport the backend uses.
 *
 * Kept out of env.ts so it can be unit-tested: env.ts throws at import time on
 * a missing DATABASE_URL, which would make any test importing it unrunnable.
 */

export type MailProvider = "brevo" | "smtp" | "none";

/**
 * Resolves the configured provider, failing fast on a configuration that would
 * otherwise only reveal itself when a resident stopped receiving codes.
 *
 * With nothing set the result is "none", and mail is logged rather than sent.
 * That is the correct default for a development machine: no real resident is
 * ever contacted from one, and no false delivery record can be produced.
 */
export function resolveMailProvider(
  raw: string,
  hasKey: boolean,
  hasSmtpHost: boolean,
): MailProvider {
  const configured = raw.trim().toLowerCase();

  if (configured === "brevo") {
    if (!hasKey) throw new Error("MAIL_PROVIDER=brevo requires BREVO_API_KEY to be set");
    return "brevo";
  }

  if (configured === "smtp") {
    if (!hasSmtpHost) throw new Error("MAIL_PROVIDER=smtp requires SMTP_HOST to be set");
    return "smtp";
  }

  if (configured === "none") return "none";

  if (configured !== "") {
    throw new Error(`MAIL_PROVIDER must be one of brevo, smtp, none (got "${raw}")`);
  }

  // Unset: infer from what is configured. A key alone selects brevo just as a
  // host alone selects smtp — the asymmetry would otherwise silently demote an
  // operator who pasted a key but left MAIL_PROVIDER blank down to "none".
  if (hasKey) return "brevo";
  return hasSmtpHost ? "smtp" : "none";
}

/**
 * Validates the provider timeout.
 *
 * Rejects anything that is not a plain positive integer. A zero or negative
 * value makes AbortSignal.timeout fire immediately or throw, turning every
 * send into `unknown` — which tells an operator the message may already be
 * queued when in fact nothing was ever sent. That is the most misleading state
 * this system can produce, so it fails at import instead.
 */
export function resolveMailTimeoutMs(raw: string, fallback: number): number {
  const value = raw.trim();
  if (!value) return fallback;
  if (!/^\d+$/.test(value)) {
    throw new Error(`MAIL_TIMEOUT_MS must be a positive whole number of milliseconds (got "${raw}")`);
  }
  const parsed = Number.parseInt(value, 10);
  if (parsed <= 0 || parsed > 600_000) {
    throw new Error(`MAIL_TIMEOUT_MS must be between 1 and 600000 milliseconds (got "${raw}")`);
  }
  return parsed;
}
