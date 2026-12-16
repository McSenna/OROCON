/**
 * Email delivery.
 *
 * Returns a three-way outcome rather than a boolean. A transport error after
 * the message may already have been handed to the provider is reported as
 * `unknown`, never as sent or failed: the scheduled_email_dispatches ledger
 * stores that state so a retry can be decided deliberately instead of blindly
 * re-sending.
 *
 * This module only chooses a transport. The outcome mapping lives with each
 * transport, and the types and copy live in ./mail/ so they can be tested
 * without importing config/env.ts; all are re-exported here so existing
 * callers are unaffected.
 */
import nodemailer, { type Transporter } from "nodemailer";
import { env } from "../config/env.ts";
import {
  BREVO_ENDPOINT,
  parseSender,
  sendViaBrevo,
  type BrevoConfig,
} from "./mail/brevoTransport.ts";
import type { DeliveryOutcome, MailMessage } from "./mail/types.ts";

export type { DeliveryOutcome, MailMessage, MailBody } from "./mail/types.ts";
export { otpEmail, plainEmail } from "./mail/templates.ts";

// -- Brevo --------------------------------------------------------------------

let brevoConfig: BrevoConfig | null = null;

function getBrevoConfig(): BrevoConfig {
  if (!brevoConfig) {
    const sender = parseSender(env.mail.from);
    brevoConfig = {
      apiKey: env.mail.brevoApiKey,
      fromEmail: sender.email,
      fromName: sender.name,
      replyTo: env.mail.replyTo,
      timeoutMs: env.mail.timeoutMs,
      endpoint: BREVO_ENDPOINT,
    };
  }
  return brevoConfig;
}

// -- SMTP ---------------------------------------------------------------------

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

async function sendViaSmtp(message: MailMessage): Promise<DeliveryOutcome> {
  const transport = getTransporter();
  if (!transport) {
    console.warn(`[mail] SMTP not configured; not sent: "${message.subject}" to ${message.to}`);
    return { state: "rejected", providerResponse: "smtp_not_configured" };
  }

  try {
    const info = await transport.sendMail({
      from: env.mail.from,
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

// -- Dispatch -----------------------------------------------------------------

/**
 * Sends one message through the configured provider.
 *
 * With no provider configured the message is logged and reported as
 * `rejected` with an explicit reason — never as delivered, so a development
 * environment cannot produce a false delivery record.
 */
export async function sendEmail(message: MailMessage): Promise<DeliveryOutcome> {
  switch (env.mail.provider) {
    case "brevo":
      return sendViaBrevo(message, getBrevoConfig());
    case "smtp":
      return sendViaSmtp(message);
    default:
      console.warn(`[mail] no provider configured; not sent: "${message.subject}" to ${message.to}`);
      return { state: "rejected", providerResponse: "mail_not_configured" };
  }
}
