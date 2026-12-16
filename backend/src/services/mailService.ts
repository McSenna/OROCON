/**
 * Email delivery.
 *
 * Returns a three-way outcome rather than a boolean. A transport error after
 * the message may already have been handed to the provider is reported as
 * `unknown`, never as sent or failed: the scheduled_email_dispatches ledger
 * stores that state so a retry can be decided deliberately instead of blindly
 * re-sending.
 *
 * The types and the message copy live in ./mail/ so they can be tested without
 * importing config/env.ts; they are re-exported here so existing callers are
 * unaffected.
 */
import nodemailer, { type Transporter } from "nodemailer";
import { env } from "../config/env.ts";
import type { DeliveryOutcome, MailMessage } from "./mail/types.ts";

export type { DeliveryOutcome, MailMessage, MailBody } from "./mail/types.ts";
export { otpEmail, plainEmail } from "./mail/templates.ts";

let transporter: Transporter | null = null;

function getTransporter(): Transporter | null {
  if (!env.smtp.enabled) return null;
  transporter ??= nodemailer.createTransport({
    host: env.smtp.host,
    port: env.smtp.port,
    secure: env.smtp.port === 465,
    auth: env.smtp.user ? { user: env.smtp.user, pass: env.smtp.password } : undefined,
  });
  return transporter;
}

/**
 * Sends one message. With no SMTP host configured the message is logged and
 * reported as `rejected` with an explicit reason — never as delivered, so a
 * development environment cannot produce a false delivery record.
 */
export async function sendEmail(message: MailMessage): Promise<DeliveryOutcome> {
  const transport = getTransporter();
  if (!transport) {
    console.warn(`[mail] SMTP not configured; not sent: "${message.subject}" to ${message.to}`);
    return { state: "rejected", providerResponse: "smtp_not_configured" };
  }

  try {
    const info = await transport.sendMail({
      from: env.smtp.from,
      to: message.to,
      subject: message.subject,
      text: message.text,
      html: message.html,
    });

    // The provider accepted the envelope but named no recipient as accepted.
    if (info.accepted?.length === 0) {
      return { state: "rejected", providerResponse: `rejected: ${info.rejected?.join(", ") || "unknown"}` };
    }
    return { state: "accepted", providerResponse: info.response ?? "accepted" };
  } catch (err) {
    const error = err as { code?: string; responseCode?: number; message: string };
    // A 5xx SMTP reply is a definite refusal. A timeout or dropped connection
    // leaves it genuinely unknown whether the message went out.
    if (error.responseCode && error.responseCode >= 500 && error.responseCode < 600) {
      return { state: "rejected", providerResponse: `smtp ${error.responseCode}: ${error.message}` };
    }
    console.error("[mail] delivery outcome unknown", error.message);
    return { state: "unknown", providerResponse: `transport_error: ${error.code ?? error.message}` };
  }
}
