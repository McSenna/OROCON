/**
 * Reading a nodemailer result as a delivery outcome.
 *
 * Pure and structurally typed, so it carries no nodemailer import and can be
 * tested directly — which matters, because getting this wrong produces the one
 * outcome the design forbids: a false `accepted`.
 */
import type { DeliveryOutcome } from "./types.ts";

export type SmtpResult = { accepted?: unknown[]; rejected?: unknown[]; response?: string };

export function smtpOutcome(info: SmtpResult): DeliveryOutcome {
  // `!length`, not `=== 0`: a transport that omits `accepted` entirely would
  // make `undefined === 0` false and fall through to a delivery record for a
  // message nobody confirmed receiving.
  if (!info.accepted?.length) {
    const who = info.rejected?.length ? info.rejected.join(", ") : "unknown";
    return { state: "rejected", providerResponse: `rejected: ${who}` };
  }
  return { state: "accepted", providerResponse: info.response ?? "accepted" };
}
