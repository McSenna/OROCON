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

  // Unset: infer from what is configured, preserving the behaviour that
  // existed before a provider could be named explicitly.
  return hasSmtpHost ? "smtp" : "none";
}
