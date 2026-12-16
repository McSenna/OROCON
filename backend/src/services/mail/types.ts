/**
 * Shared mail types.
 *
 * Kept apart from mailService.ts so that templates, transports and their tests
 * can import them without pulling in config/env.ts, which throws at import time
 * when DATABASE_URL is unset.
 */

/**
 * The outcome of one delivery attempt.
 *
 * Deliberately three-way. A transport error after the message may already have
 * been handed to the provider is reported as `unknown`, never as sent or
 * failed: the scheduled_email_dispatches ledger stores that state so a retry
 * can be decided deliberately instead of blindly re-sending.
 */
export type DeliveryOutcome =
  | { state: "accepted"; providerResponse: string }
  | { state: "rejected"; providerResponse: string }
  | { state: "unknown"; providerResponse: string };

export type MailMessage = { to: string; subject: string; text: string; html?: string };

/** Message body without a recipient; the caller supplies `to`. */
export type MailBody = Omit<MailMessage, "to">;
