/**
 * Brevo transactional email transport.
 *
 * Uses Brevo's HTTP API rather than its SMTP relay: this backend runs on Neon
 * Functions, where outbound SMTP is unreliable and a cold TCP+TLS handshake per
 * message adds latency to a time-critical one-time code.
 *
 * Config and `fetch` are parameters, not imports, so this module never reaches
 * config/env.ts and can be tested without network access.
 */
import type { DeliveryOutcome, MailMessage } from "./types.ts";

export const BREVO_ENDPOINT = "https://api.brevo.com/v3/smtp/email";

/** The notification ledger stores the provider response; keep it bounded. */
export const MAX_PROVIDER_RESPONSE = 500;

export type BrevoConfig = {
  apiKey: string;
  fromEmail: string;
  fromName: string;
  replyTo: string;
  timeoutMs: number;
  endpoint: string;
};

/**
 * Splits a sender into the two fields Brevo expects.
 *
 * Accepts the RFC-style `Name <address>` that MAIL_FROM has always used, as
 * well as a bare address, which yields an empty name.
 */
export function parseSender(from: string): { name: string; email: string } {
  const match = /^\s*(.*?)\s*<\s*([^>]+?)\s*>\s*$/.exec(from);
  if (!match) return { name: "", email: from.trim() };
  const name = (match[1] ?? "").trim().replace(/^"(.*)"$/, "$1").trim();
  return { name, email: match[2] ?? "" };
}

/** The fields this transport reads from a Brevo response, success or error. */
type BrevoResponseBody = { messageId?: string; code?: string; message?: string };

function truncate(value: string): string {
  if (value.length <= MAX_PROVIDER_RESPONSE) return value;
  return `${value.slice(0, MAX_PROVIDER_RESPONSE - 1)}…`;
}

/**
 * Removes the API key from provider text.
 *
 * Brevo does not echo keys back today, but its error body is third-party text
 * and the provider response is persisted to the notification ledger. Stripping
 * the key is a line; auditing every future Brevo error shape is not.
 */
function redact(value: string, secret: string): string {
  return secret ? value.replaceAll(secret, "[redacted]") : value;
}

async function readBody(response: Response): Promise<BrevoResponseBody | null> {
  try {
    return (await response.json()) as BrevoResponseBody;
  } catch {
    return null;
  }
}

/**
 * Sends one message through Brevo and maps the result onto the three-way
 * delivery outcome.
 *
 * The mapping is the point of this function:
 *   2xx                      -> accepted (the message is Brevo's problem now)
 *   4xx                      -> rejected (a definite refusal: bad address, bad
 *                               key, or rate limit — nothing was queued)
 *   5xx, timeout, network    -> unknown  (it may well have been queued; neither
 *                               outcome may be claimed, so the ledger records
 *                               the ambiguity instead of guessing)
 *
 * Every provider response is built from the HTTP status and the parsed Brevo
 * body only — never from the config or the request — so the API key cannot
 * leak into the notification ledger.
 */
export async function sendViaBrevo(
  message: MailMessage,
  config: BrevoConfig,
  fetchImpl: typeof fetch = globalThis.fetch,
): Promise<DeliveryOutcome> {
  const payload: Record<string, unknown> = {
    sender: config.fromName
      ? { name: config.fromName, email: config.fromEmail }
      : { email: config.fromEmail },
    to: [{ email: message.to }],
    subject: message.subject,
    textContent: message.text,
  };
  if (message.html) payload.htmlContent = message.html;
  if (config.replyTo) payload.replyTo = { email: config.replyTo };

  let response: Response;
  try {
    response = await fetchImpl(config.endpoint, {
      method: "POST",
      headers: {
        "api-key": config.apiKey,
        "content-type": "application/json",
        accept: "application/json",
      },
      body: JSON.stringify(payload),
      signal: AbortSignal.timeout(config.timeoutMs),
    });
  } catch (err) {
    // AbortError is the timeout; anything else is a network-level failure.
    // Either way the request may have reached Brevo, so this is not a refusal.
    const reason = err instanceof Error ? err.name : "unknown_error";
    console.error(`[mail] brevo delivery outcome unknown (${reason})`);
    return { state: "unknown", providerResponse: truncate(`transport_error: ${reason}`) };
  }

  const body = await readBody(response);

  if (response.ok) {
    // A body that will not parse after an acceptance is still an acceptance:
    // a parsing failure here must never be reported as a delivery failure.
    return { state: "accepted", providerResponse: truncate(body?.messageId ?? "accepted") };
  }

  const detail = [body?.code, body?.message].filter(Boolean).join(": ");
  const summary = truncate(redact(`brevo ${response.status}${detail ? `: ${detail}` : ""}`, config.apiKey));

  // Log every refusal. The OTP flows do not write a notification_logs row, so
  // without this line a resident who never receives a code leaves an operator
  // no evidence anywhere that Brevo turned the message down.
  console.error(`[mail] brevo did not accept the message: ${summary}`);

  if (response.status >= 500) {
    return { state: "unknown", providerResponse: summary };
  }
  return { state: "rejected", providerResponse: summary };
}
